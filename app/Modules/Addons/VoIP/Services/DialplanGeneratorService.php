<?php

namespace App\Modules\Addons\VoIP\Services;

use App\Modules\Addons\VoIP\Models\GrupoTimbrado;
use App\Modules\Addons\VoIP\Models\IaBotConfig;
use App\Modules\Addons\VoIP\Services\Voz\AudioSocketServer;
use App\Modules\Addons\VoIP\Models\Troncal;
use App\Modules\Core\Voice\TextoAsterisk;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Genera megaisp_grupos.conf a partir de los datos en BD (grupos de timbrado
 * y binding troncal→grupo), y aplica los contextos Asterisk correspondientes
 * en ps_endpoints via realtime.
 *
 * Patrón: regenerar-todo idempotente. Llamar en cada save de grupo o troncal.
 */
class DialplanGeneratorService
{
    private string $gruposFile;
    private string $dialplanFile;

    public function __construct()
    {
        // #9990718 §6 — fuera del árbol de la aplicación web. Antes esto era
        // storage_path('app/asterisk/…') y /etc/asterisk lo incluía por ruta
        // absoluta: la configuración que Asterisk lee no debe depender de dónde
        // esté instalado MegaISP, y un proceso root no debe leer configuración
        // de un directorio escribible por www-data.
        $dir = rtrim(config('requisitos-voip.asterisk.generados_dir', '/etc/asterisk/megaisp.d'), '/');

        $this->gruposFile   = $dir . '/megaisp_grupos.conf';
        $this->dialplanFile = $dir . '/megaisp_dialplan.conf';
    }

    // ─────────────────────────────────────────────────────────────────────────
    // PUNTO DE ENTRADA PÚBLICO
    // ─────────────────────────────────────────────────────────────────────────

    public function regenerar(): void
    {
        $this->ensureGruposInclude();

        $grupos    = GrupoTimbrado::with(['extensiones' => fn ($q) => $q->orderByPivot('orden')])
                        ->where('activo', true)
                        ->get();

        $troncales = Troncal::whereNotNull('grupo_entrante_id')->with('grupoEntrante')->get();

        $content = $this->buildContent($grupos, $troncales);
        file_put_contents($this->gruposFile, $content, LOCK_EX);

        $this->applyEndpointContexts($grupos);

        // Sin esto el archivo nuevo quedaba escrito pero Asterisk seguía con el plan
        // anterior hasta la siguiente recarga por otra razón.
        $recargado = app(AsteriskProvisioningService::class)->reloadDialplan();
        if (! $recargado) {
            Log::warning('VoIP: plan de marcado regenerado pero Asterisk no confirmó la recarga (pbx_config).');
        }

        Log::info(sprintf(
            'VoIP: megaisp_grupos.conf regenerado — %d grupos, %d troncales con ruteo entrante.',
            $grupos->count(),
            $troncales->count()
        ));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // CONSTRUCCIÓN DEL ARCHIVO
    // ─────────────────────────────────────────────────────────────────────────

    private function buildContent($grupos, $troncales): string
    {
        $lines = [];
        $lines[] = '; MegaISP — Grupos de Timbrado — generado automáticamente. No editar manualmente.';
        $lines[] = '; Regenerado: ' . now()->toDateTimeString();
        $lines[] = '';

        // Un contexto de entrada por cada troncal con grupo asignado. También si ese grupo está apagado o
        // ya no existe (12-dic): Troncal::contextoEntrante() le da inbound-trunk-N igual, y sin este
        // contexto Asterisk rechazaba sus llamadas.
        foreach ($troncales as $troncal) {
            $lines[] = $this->buildInboundTrunkContext($troncal, $grupos);
        }

        // Troncales sin grupo de entrada (y las que mandaban a un grupo apagado). Antes no existía.
        $lines[] = $this->contextoFromTrunk($grupos);

        // Contexto del grupo para cada grupo activo
        foreach ($grupos as $grupo) {
            $lines[] = $this->buildGrupoContext($grupo);
        }

        // Troncal propia de Campañas/Blaster (entrantes y salientes de las campañas)
        $lines[] = $this->contextosCampanas($grupos);

        // Llamadas del personal a la calle (el restringido no las tiene)
        $lines[] = $this->contextoSalida($this->troncalSalida());

        // Contexto restringido (bloqueado): internos sí, troncal no
        $lines[] = $this->buildContextoRestringido();

        return implode("\n", $lines);
    }

    /**
     * Entrada de una troncal con grupo de entrada. Si su grupo está apagado o ya no existe (12-dic), va
     * al primer grupo activo; sin ninguno, se le avisa y se cuelga (antes saltaba a un grupo-N que no
     * estaba en el plan: contestaba, grababa un segundo y colgaba).
     *
     * @param \Illuminate\Support\Collection<int, GrupoTimbrado> $grupos los grupos activos
     */
    private function buildInboundTrunkContext(Troncal $troncal, $grupos): string
    {
        $pedido  = (int) $troncal->grupo_entrante_id;
        $destino = self::grupoDeEntrada($pedido, $grupos);
        // Los nombres vienen de la pantalla: limpios, nunca tal cual (ver TextoAsterisk).
        $nombre = TextoAsterisk::dato($troncal->nombre);

        if ($destino && (int) $destino->id === $pedido) {
            $titulo = "→ grupo-{$destino->id} (" . TextoAsterisk::dato($destino->nombre) . ')';
        } elseif ($destino) {
            $titulo = "→ su grupo #{$pedido} está apagado o ya no existe; va al primer grupo activo, grupo-{$destino->id} ("
                . TextoAsterisk::dato($destino->nombre) . ')';
        } else {
            $titulo = "→ su grupo #{$pedido} está apagado o ya no existe y no hay ningún grupo activo: aviso y cuelga";
        }

        return $this->contextoEntrada("inbound-trunk-{$troncal->id}", $nombre, $destino, ";── Entrante troncal: {$nombre} {$titulo} ──");
    }

    /**
     * [from-trunk] (12-dic): el contexto de las troncales sin grupo de entrada (el de siempre de
     * voip_troncales.contexto) y al que Troncal::contextoEntrante() manda las que apuntaban a un grupo
     * apagado. No existía en ningún plan: Asterisk rechazaba esas llamadas. Va al primer grupo activo; sin
     * ninguno, aviso y cuelga. Si la línea de Campañas usa este mismo nombre, su plan ya lo define.
     *
     * @param \Illuminate\Support\Collection<int, GrupoTimbrado> $grupos los grupos activos
     */
    private function contextoFromTrunk($grupos): string
    {
        if ((string) config('voip.trunk_context', 'from-servnet') === 'from-trunk') {
            return '';
        }
        $destino = self::grupoDeEntrada(null, $grupos);
        $titulo  = $destino
            ? "→ primer grupo activo, grupo-{$destino->id} (" . TextoAsterisk::dato($destino->nombre) . ')'
            : '→ no hay ningún grupo activo: aviso y cuelga';

        return $this->contextoEntrada('from-trunk', 'troncal sin grupo', $destino, ";── Entrante de troncales sin grupo de entrada (from-trunk) {$titulo} ──");
    }

    /**
     * El grupo al que va una llamada de la calle: el pedido si está activo; si no (o no se pidió), el
     * primer grupo activo; null si no hay ninguno. Pura.
     *
     * @param \Illuminate\Support\Collection<int, GrupoTimbrado> $grupos los grupos activos
     */
    public static function grupoDeEntrada(?int $grupoId, $grupos): ?GrupoTimbrado
    {
        $grupos = collect($grupos);

        return ($grupoId ? $grupos->first(fn (GrupoTimbrado $g) => (int) $g->id === $grupoId) : null)
            ?? $grupos->sortBy('id')->first();
    }

    /**
     * Contexto de entrada: contesta, graba, marca la fila como entrante y pasa al grupo; sin grupo, le
     * dice que nadie puede atenderle y cuelga (nunca cuelga callado).
     *
     * @param string $nombre ya limpio (TextoAsterisk::dato)
     */
    private function contextoEntrada(string $contexto, string $nombre, ?GrupoTimbrado $destino, string $titulo): string
    {
        $hacia = $destino
            ? [" same = n,Goto(grupo-{$destino->id},s,1)"]
            : [' same = n,Playback(' . self::AVISO_NADIE . ')', ' same = n,Hangup()'];

        return implode("\n", [
            $titulo,
            "[{$contexto}]",
            "exten = s,1,NoOp(Entrante {$nombre}: CallerID=\${CALLERID(all)})",
            " same = n,Answer()",
            ...self::lineasGrabar(),
            " same = n,Wait(1)",
            " same = n,Set(CDR(userfield)=inbound)",
            ...$hacia,
            "",
            "exten = _X.,1,NoOp(DID entrante {$nombre}: \${EXTEN})",
            " same = n,Answer()",
            ...self::lineasGrabar(),
            " same = n,Wait(1)",
            " same = n,Set(CDR(userfield)=inbound)",
            ...$hacia,
            // Un DID con «+» (11-dic, auditoría) no entraba a _X. y se colgaba: se le quita el «+».
            "exten = _+X.,1,Goto(\${EXTEN:1},1)",
            "",
            "exten = i,1,Hangup()",
            "exten = t,1,Hangup()",
            "",
        ]);
    }

    private function buildGrupoContext(GrupoTimbrado $grupo): string
    {
        $lines    = [];
        $ringTime = $grupo->ring_time ?? 20;
        // 11-dic (auditoría): el número va crudo dentro de Dial(); solo dígitos. Un número con
        // ${SHELL(...)} o un salto de línea ejecutaba comandos o metía líneas al plan de marcado.
        $miembros = $grupo->extensiones->filter(fn ($e) => ctype_digit((string) $e->numero))->values();

        $nombre   = TextoAsterisk::dato($grupo->nombre);
        $lines[] = ";── Grupo: {$nombre} (id={$grupo->id}, estrategia={$grupo->estrategia}) ──";
        $lines[] = "[grupo-{$grupo->id}]";
        // Revisión 4 (14-dic): una troncal con contexto «grupo-N» cuyo proveedor manda el número marcado (en la
        // petición) no tenía a dónde entrar y Asterisk la rechazaba (404). Ese número no cambia a quién timbra.
        $lines[] = 'exten = _X.,1,Goto(s,1)';
        $lines[] = 'exten = _+X.,1,Goto(s,1)';

        if ($miembros->isEmpty()) {
            $lines[] = "exten = s,1,NoOp(Grupo {$grupo->id} sin miembros)";
            array_push($lines, ...$this->lineasRespaldo($grupo, true));
            $lines[] = "";
            $lines[] = "exten = i,1,Hangup()";
            $lines[] = "exten = t,1,Hangup()";
            $lines[] = "";
            return implode("\n", $lines);
        }

        if ($grupo->es_cola) {
            return implode("\n", array_merge($lines, $this->buildColaExten($grupo, $ringTime)));
        }

        $lines[] = "exten = s,1,NoOp(Grupo {$grupo->id} — {$nombre} — {$grupo->estrategia})";
        array_push($lines, ...self::lineasInicioVuelta($grupo));
        array_push($lines, ...self::lineasGrabar());

        if ($grupo->estrategia === 'ringall') {
            // Todos timbran a la vez
            $dialStr  = $miembros->map(fn ($e) => "PJSIP/{$e->numero}")->implode('&');
            $lines[] = " same = n,Dial({$dialStr},{$ringTime})";
        } else {
            // hunt / memoryhunt: secuencial por orden de pivot
            foreach ($miembros as $ext) {
                $lines[] = " same = n,Dial(PJSIP/{$ext->numero},{$ringTime})";
            }
        }

        array_push($lines, ...$this->lineasRespaldo($grupo));
        $lines[] = "";
        $lines[] = "exten = i,1,Hangup()";
        $lines[] = "exten = t,1,Hangup()";
        $lines[] = "";

        return implode("\n", $lines);
    }

    /**
     * MegaVoz Fase 3 — "regla de oro" (revisada 23-sep-2026 por David): el
     * asistente SIEMPRE contesta primero, haya o no agente libre — nunca se
     * timbra directo a los agentes. Solo se entra a la cola real después de
     * contestar. `Playback(beep)` es el contestador de RELLENO — es donde se
     * conecta la IA de voz en tiempo real cuando exista (Fase 6); se eligió
     * un sonido core de Asterisk (garantizado presente en cualquier
     * instalación) en vez de un prompt en español para no depender de un
     * archivo que podría no existir en este servidor.
     *
     * `QUEUE_MEMBER(cola,ready)` se puede leer ANTES de Answer() y ANTES de
     * intentar Queue() — confirmado que no depende del estado del canal.
     * "ready" y no "logged" a propósito: "logged" solo cuenta miembros
     * CONFIGURADOS en la cola, sin importar si su teléfono está de verdad
     * conectado — con eso la regla de oro habría dado luz verde aunque nadie
     * pudiera contestar en realidad. "ready" excluye a quien esté
     * desconectado/ocupado — es la que refleja disponibilidad real.
     * Además `joinempty=no` en la propia cola (AsteriskProvisioningService::
     * provisionarCola) es un segundo candado, a nivel de Asterisk, por si
     * este chequeo de dialplan se saltara por algún camino no previsto.
     *
     * Grabación (`MixMonitor`) arranca justo después de `Answer()`, ANTES del
     * `Playback(beep)` — cubre la llamada completa, incluido el contestador
     * (relleno hoy, la IA real en Fase 6), no solo el tramo con el agente.
     * El nombre de archivo es `${UNIQUEID}.wav` (único por diseño de
     * Asterisk, sin colisiones) y se guarda también como `CDR(grabacion)`
     * para que quede ligado a la fila de `voip_llamadas` sin necesidad de
     * derivarlo después. Formato WAV porque el servidor no trae compilado
     * `format_mp3`: la conversión a MP3 es un paso aparte sobre el archivo ya
     * cerrado (`megavoz:comprimir-grabaciones`, cada 5 min), no parte de este
     * dialplan.
     *
     * MegaVoz Fase 6 (conectar el motor real) — `AudioSocket()` se emite
     * SOLO si `ia_bot_config.enabled` está en true AL GENERAR este archivo
     * (`IaBotController::saveConfig()` ya llama `regenerar()` cada vez que
     * cambia). El % de piloto y el horario de oficina NO viven aquí — los
     * evalúa el daemon EN VIVO por cada llamada
     * (`IaBotConfig::debeAtenderAhora()`), porque son una tirada aleatoria y
     * una ventana de horario, no algo que tenga sentido congelar en texto
     * estático. Si el daemon SÍ está corriendo y decide no atender (fuera
     * del piloto, fuera de horario) cierra el socket casi de inmediato sin
     * decir nada — confirmado en el código fuente de Asterisk
     * (`app_audiosocket.c`: el cierre remoto se detecta como hangup y
     * `AudioSocket()` regresa 0, "normal exit") — y el dialplan sigue
     * exactamente igual que si Fase 6 no existiera.
     *
     * ⚠️ PERO si el daemon simplemente NO ESTÁ CORRIENDO (crash, aún no
     * arrancado, puerto equivocado), `ast_audiosocket_connect()` falla y
     * `audiosocket_exec()` regresa `-1` ANTES de intentar nada más — y un
     * valor negativo de una app de dialplan es la convención clásica de
     * Asterisk para "colgar el canal", NO "seguir a la siguiente
     * prioridad". Confirmado en vivo (2026-09-24): un `channel originate`
     * contra `grupo-1` con el daemon apagado colgó el canal sin que
     * apareciera NUNCA un `ENTERQUEUE` en `queue_log` — la regla de oro
     * (`Answer()` primero, cola después SIEMPRE) se rompía en silencio
     * justo en el caso más probable de estar mal (daemon caído). Por eso
     * el `TrySystem(nc)` de abajo: es un candado de PRE-VUELO barato (nc ya
     * viene en el sistema) que decide, con la MISMA convención segura que
     * ya usa toda la cola (`SYSTEMSTATUS`, que `TrySystem` nunca deja
     * colgar el canal pase lo que pase), si vale la pena intentar
     * `AudioSocket()` siquiera. Sin este candado, dejar `enabled=true` sin
     * el daemon corriendo como servicio persistente (systemd, aún
     * pendiente) desconectaría clientes reales en silencio.
     * `Playback(beep)` sigue sonando SIEMPRE primero, la atienda María o
     * no — es el mismo "algo está pasando" para el que llama en los dos
     * casos, no dos contestadores distintos.
     */
    /**
     * La puerta de la cola: entra si hay alguien libre; si no, va al respaldo sin encolar (así estaba).
     *
     * 24-dic (auditoría de extensiones que no suenan): «libre» no cuenta a quien tiene el teléfono
     * timbrando. Mientras una primera llamada les timbraba a todos, la segunda encontraba «cero libres»
     * y se iba al respaldo (colgar, mensaje…) aunque todo el grupo estuviera sentado sin atender a nadie.
     * Ahora, si nadie está libre pero alguno está timbrando —en segundos queda libre: o contesta uno y
     * los demás se sueltan, o se acaba el timbre— la llamada entra a la cola y espera su turno, como
     * mucho el tiempo de timbre del grupo; después sigue al respaldo de siempre. Con todos en llamada
     * o desconectados no cambia nada: respaldo directo.
     *
     * Los miembros se leen de la cola en el momento (QUEUE_MEMBER_LIST), no al generar el plan: agregar o
     * quitar a alguien no obliga a regenerarlo. Sin la función DEVICE_STATE el estado sale vacío y se
     * comporta como antes.
     *
     * @return string[]
     */
    public static function lineasPuertaCola(string $nombreCola, int $ringTime): array
    {
        return [
            ...self::lineasHayQuienAtienda($nombreCola, 'con_agente', 'sin_agente'),
            " same = n(con_agente),Queue({$nombreCola},t,,,{$ringTime})",
        ];
    }

    /**
     * ¿Hay en la cola alguien libre, o timbrando (a punto de quedar libre)? Salta a `$si` o a `$no`.
     * La usan la puerta del grupo y el conmutador de Campañas: la misma regla en los dos lados.
     * `$cola` puede ser un nombre fijo (cola_7) o una variable del canal (${COB_COLA}).
     *
     * @return string[]
     */
    private static function lineasHayQuienAtienda(string $cola, string $si, string $no): array
    {
        return [
            " same = n,GotoIf(\$[\${QUEUE_MEMBER({$cola},ready)} > 0]?{$si})",
            " same = n,Set(COLA_MIEMBROS=\${QUEUE_MEMBER_LIST({$cola})})",
            " same = n(otro_miembro),GotoIf(\$[\"\${COLA_MIEMBROS}\" = \"\"]?{$no})",
            " same = n,Set(COLA_MIEMBRO=\${CUT(COLA_MIEMBROS,\\,,1)})",
            " same = n,Set(COLA_MIEMBROS=\${CUT(COLA_MIEMBROS,\\,,2-)})",
            " same = n,GotoIf(\$[\"\${DEVICE_STATE(\${COLA_MIEMBRO})}\" = \"RINGING\"]?{$si}:otro_miembro)",
        ];
    }

    private function buildColaExten(GrupoTimbrado $grupo, int $ringTime): array
    {
        $nombreCola = $grupo->nombreCola();
        $botHabilitado = IaBotConfig::current()->enabled;
        $botHost = config('voip.bot_voz.host', '127.0.0.1');
        $botPort = config('voip.bot_voz.port', 9099);
        $botHostPuerto = "{$botHost}:{$botPort}";

        return [
            "exten = s,1,NoOp(Grupo {$grupo->id} — " . TextoAsterisk::dato($grupo->nombre) . " — cola real, MegaVoz Fase 3)",
            ...self::lineasInicioVuelta($grupo),
            " same = n,Answer()",
            ...self::lineasGrabar(),
            // Una vez por llamada (11-dic, auditoría): con «volver a timbrar» sonaba otra vez en cada vuelta.
            " same = n,ExecIf(\$[\"\${PITIDO_HECHO}\" = \"\"]?Playback(beep))  ; contestador — María (si le toca esta llamada) sigue justo después",
            " same = n,Set(PITIDO_HECHO=1)",
            ...($botHabilitado ? [
                // Una sola vez por llamada (29-nov): con el respaldo «repetir» la llamada vuelve a s,1 y
                // la asistente contestaba de nuevo justo después de decir «te comunico con una persona».
                " same = n,GotoIf(\$[\"\${BOT_HECHO}\" = \"1\"]?sigue_bot)",
                // Antes del pre-vuelo (11-dic, auditoría): con la asistente caída y «volver a timbrar», cada
                // vuelta (cada 5 s) volvía a lanzar un proceso del sistema para probarla.
                " same = n,Set(BOT_HECHO=1)",
                " same = n,TrySystem(nc -z -w1 {$botHost} {$botPort})  ; Fase 6 — pre-vuelo: sin esto, un AudioSocket() a un daemon caído cuelga el canal en vez de seguir a la cola (ver nota arriba)",
                " same = n,GotoIf(\$[\"\${SYSTEMSTATUS}\" != \"SUCCESS\"]?sigue_bot)",
                // AudioSocket solo manda el UUID: ahí va el número del que llama (27-nov) para que
                // la asistente sepa si es cliente. xxxxxxxx-xxxx-ca11-NNNN-NNNNNNNNNNNN, el número
                // rellenado con «f» a la izquierda (AudioSocketServer::numeroQueLlama). Solo dígitos
                // y «f»: siempre es un UUID válido (uno inválido haría que AudioSocket colgara).
                " same = n,Set(BOT_NUM=ffffffffffffffff\${FILTER(0-9,\${CALLERID(num)})})",
                " same = n,Set(BOT_NUM=\${BOT_NUM:-16})",
                " same = n,Set(BOT_UUID=\${UUID():0:14}" . AudioSocketServer::MARCA_NUMERO . "-\${BOT_NUM:0:4}-\${BOT_NUM:4:12})",
                " same = n,AudioSocket(\${BOT_UUID},{$botHostPuerto})  ; el daemon decide en vivo si atiende (piloto/horario)",
                " same = n(sigue_bot),NoOp(Fase 6 — fin del intento de bot)",
            ] : []),
            ...self::lineasPuertaCola($nombreCola, $ringTime),
            " same = n,Goto(s,fallback)",
            " same = n(sin_agente),NoOp(Sin agentes libres en {$nombreCola} — no se intenta encolar)",
            ...$this->lineasRespaldo($grupo, false, 'fallback'),
            "",
            "exten = i,1,Hangup()",
            "exten = t,1,Hangup()",
            "",
        ];
    }

    /**
     * Campañas/Blaster tiene SU troncal (Config. VoIP del módulo, endpoint
     * voip.trunk_endpoint_id) y las campañas ya no eligen otra (Irving, 23-nov). Lo que
     * entra por ella timbra en el grupo elegido ahí, o en el primer grupo activo.
     */
    private function contextosCampanas($grupos): string
    {
        if (! Schema::hasTable('voip_configuracion')) {
            return '';
        }

        $elegido = Schema::hasColumn('voip_configuracion', 'grupo_entrante_id')
            ? DB::table('voip_configuracion')->orderBy('id')->value('grupo_entrante_id')
            : null;
        $grupo = $grupos->firstWhere('id', $elegido) ?? $grupos->sortBy('id')->first();

        return $this->planCampanas(
            (string) config('voip.trunk_context', 'from-servnet'),
            (string) config('voip.ami_context', 'cobranza-blaster'),
            $grupo?->id,
            $grupo?->nombre,
            self::colasActivas($grupos)
        );
    }

    /**
     * Grupos activos que son cola: id => nombre de la cola. El conmutador revisa que tengan a alguien
     * libre antes de pasarles la llamada (planConmutador).
     *
     * @return array<int, string>
     */
    public static function colasActivas($grupos): array
    {
        return collect($grupos)->filter(fn (GrupoTimbrado $g) => (bool) $g->es_cola)
            ->sortBy('id')
            ->mapWithKeys(fn (GrupoTimbrado $g) => [(int) $g->id => $g->nombreCola()])
            ->all();
    }

    /**
     * Entrada: [contexto de la troncal] → grupo. Salida: el blaster origina por
     * PJSIP/<troncal>/<número> y, al contestar, la llamada cae en [contexto del blaster],
     * que reproduce el audio de la campaña (antes stubs/extensions-cobranza-blaster.conf,
     * que había que copiar a mano y nunca llegó a ninguna central).
     */
    /**
     * @param array<int, string> $colas grupos activos que son cola (colasActivas): id => nombre de la cola
     */
    public function planCampanas(string $ctxEntrada, string $ctxBlaster, ?int $grupoId, ?string $grupoNombre, array $colas = []): string
    {
        $endpoint = (string) config('voip.trunk_endpoint_id', 'servnet');
        $grupoNombre = TextoAsterisk::dato($grupoNombre);

        $entrada = $grupoId
            ? [
                ";── Entrante troncal de Campañas/Blaster ({$endpoint}) → grupo-{$grupoId} ({$grupoNombre}) ──",
                "[{$ctxEntrada}]",
                'exten = s,1,NoOp(Entrante Campañas/Blaster: CallerID=${CALLERID(all)})',
                ' same = n,Answer()',
                ...self::lineasGrabar(),
                ' same = n,Wait(1)',
                ' same = n,Set(CDR(userfield)=inbound)',
                " same = n,Goto(grupo-{$grupoId},s,1)",
                '',
                'exten = _X.,1,NoOp(DID entrante Campañas/Blaster: ${EXTEN})',
                ' same = n,Answer()',
                ...self::lineasGrabar(),
                ' same = n,Wait(1)',
                ' same = n,Set(CDR(userfield)=inbound)',
                " same = n,Goto(grupo-{$grupoId},s,1)",
                'exten = _+X.,1,Goto(${EXTEN:1},1)',
            ]
            // 12-dic: sin ningún grupo activo colgaba sin decir nada; ahora contesta, avisa
            // («en este momento nadie está libre») y cuelga, como las troncales de VoIP (A4).
            : [
                ";── Entrante troncal de Campañas/Blaster ({$endpoint}): no hay grupo de timbrado activo: aviso y cuelga ──",
                "[{$ctxEntrada}]",
                'exten = s,1,NoOp(Entrante Campañas/Blaster sin grupo de timbrado activo)',
                ' same = n,Answer()',
                ...self::lineasGrabar(),
                ' same = n,Wait(1)',
                ' same = n,Set(CDR(userfield)=inbound)',
                ' same = n,Playback(' . self::AVISO_NADIE . ')',
                ' same = n,Hangup()',
                'exten = _X.,1,Goto(s,1)',
                'exten = _+X.,1,Goto(s,1)',
            ];

        return implode("\n", array_merge($entrada, [
            '',
            'exten = i,1,Hangup()',
            'exten = t,1,Hangup()',
            '',
            ";── Salientes de Campañas/Blaster: Originate por PJSIP/{$endpoint}/<número> ──",
            '; ' . self::MARCA_CONMUTADOR,
            "[{$ctxBlaster}]",
            ...$this->planConmutador($colas),
        ]));
    }

    /**
     * Marca del plan de Campañas con conmutador. Si el archivo generado no la tiene (una central que no
     * se ha vuelto a generar desde que se publicó), planCampanasAlDia() lo vuelve a generar.
     */
    public const MARCA_CONMUTADOR = 'plan-campanas: conmutador v5';

    /** Cómo queda en el registro de la llamada (CDR userfield) lo que calificó el cliente: «calificacion-4». */
    public const MARCA_CALIFICACION = 'calificacion-';

    /**
     * La llamada de campaña (6-dic, pedido de Irving: conmutador por campaña). Lee el mensaje y, si la
     * campaña tiene conmutador, sus opciones («Para hablar con un asesor, marque 1…»). Lo que hace cada
     * tecla llega en la llamada misma (ConmutadorCampana::variables), así que este plan es igual para
     * todas las campañas y no hay que volver a generarlo al cambiar una:
     *
     *   COB_MENU     audio de las opciones (vacío = sin conmutador: como antes, una tecla cuelga)
     *   COB_OP_<n>   lo que hace la tecla n: grupo:<id>, extension:<número>, promociones, colgar o calificar
     *   COB_PROMOS   audio de las promociones · COB_ADIOS despedida · COB_NADIE «nadie puede atenderle»
     *   COB_GRACIAS  lo que se dice al calificar
     *   COBRANZA_TELEFONO el número del cliente: al pasarlo, el grupo o la extensión ven quién llama
     *
     * Sin respuesta, las opciones se repiten; a la tercera vez sin marcar (o con teclas que no son opción)
     * se despide y cuelga. Al pasar a una extensión que no contesta (o a un grupo que ya no existe, o a una
     * cola sin nadie libre) se le dice que nadie puede atenderle y vuelve a las opciones. Escuchar las
     * promociones regresa a las opciones. La grabación sigue (MixMonitor es del canal del cliente).
     *
     * 12-dic (decisión de Irving): un grupo que es cola sin nadie libre (QUEUE_MEMBER(…,ready), la misma
     * revisión que hace el grupo) ya no recibe la llamada: va a «nadie». Antes entraba y, con «colgar», se
     * colgaba tras un pitido sin decirle nada. Una línea por cola activa: el plan sabe cuáles son al
     * generarse (cambiar «Es cola» vuelve a generar el plan). Los grupos que no son cola, igual que antes.
     *
     * 24-dic (auditoría de extensiones que no suenan): «nadie libre» contaba como ocupados a quienes solo
     * tenían el teléfono timbrando con otra llamada, y el cliente oía «nadie puede atenderle» con todo el
     * grupo sentado. Ahora, si alguno está timbrando, la llamada pasa al grupo y espera su turno en la cola
     * (lineasHayQuienAtienda, la misma regla de la puerta del grupo). Con todos en llamada o desconectados
     * sigue yendo a «nadie», como se decidió el 12-dic.
     *
     * 25-dic (campaña «Calificación de atención»): «calificar» deja la tecla en el registro de la llamada
     * (CDR userfield «calificacion-4»), agradece y cuelga. Va antes de agradecer: si el cliente cuelga en cuanto marca, la
     * nota ya quedó. La lee CalificacionAtencion::recoger.
     *
     * @param array<int, string> $colas id del grupo => nombre de su cola
     * @return string[]
     */
    private function planConmutador(array $colas = []): array
    {
        $sinMenu = '$["${COB_MENU}" = ""]';
        // Qué cola es la del grupo que marcó (una línea por cola activa) y, si es cola, la misma revisión
        // que hace el grupo. COB_COLA se limpia cada vez: en la misma llamada puede marcar otra tecla.
        $colaSinNadie = [];
        if ($colas !== []) {
            $colaSinNadie[] = ' same = n,Set(COB_COLA=)';
            foreach ($colas as $id => $cola) {
                $colaSinNadie[] = ' same = n,ExecIf($["${COB_DESTINO}" = "' . (int) $id . '"]?Set(COB_COLA=' . $cola . '))';
            }
            $colaSinNadie[] = ' same = n,GotoIf($["${COB_COLA}" = ""]?pasa)';
            array_push($colaSinNadie, ...self::lineasHayQuienAtienda('${COB_COLA}', 'pasa', 'nadie'));
        }

        return [
            'exten = s,1,NoOp(Campaña: llamada ${COBRANZA_LLAMADA_ID} -> ${COBRANZA_NOMBRE})',
            ' same = n,Answer()',
            ...self::lineasGrabar(),
            ' same = n,Wait(1)',
            ' same = n,Set(AUDIO_BASE=${CUT(COBRANZA_AUDIO,.,1)})',
            ' same = n,Set(COB_VUELTAS=0)',
            ' same = n,Background(${AUDIO_BASE})',
            " same = n(menu),GotoIf({$sinMenu}?espera)",
            ' same = n,Background(${CUT(COB_MENU,.,1)})',
            " same = n(espera),WaitExten(\${IF({$sinMenu}?8:6)})",
            // WaitExten que se agota con una prioridad después NO va a «t»: sigue a esa prioridad
            // (probado en Asterisk 22). Con Hangup() aquí no se repetían las opciones ni se despedía.
            ' same = n,Goto(t,1)',
            '',
            '; Una tecla: lo que diga su opción (COB_OP_<tecla>). Sin opción: como si no hubiera marcado.',
            'exten = _[0-9],1,NoOp(Campaña: llamada ${COBRANZA_LLAMADA_ID} marcó ${EXTEN})',
            ' same = n,Set(COB_OP=${COB_OP_${EXTEN}})',
            ' same = n,Set(COB_ACCION=${CUT(COB_OP,:,1)})',
            ' same = n,Set(COB_DESTINO=${FILTER(0-9,${CUT(COB_OP,:,2)})})',
            ' same = n,GotoIf($["${COB_ACCION}" = "grupo" & "${COB_DESTINO}" != ""]?grupo)',
            ' same = n,GotoIf($["${COB_ACCION}" = "extension" & "${COB_DESTINO}" != ""]?extension)',
            ' same = n,GotoIf($["${COB_ACCION}" = "promociones"]?promociones)',
            ' same = n,GotoIf($["${COB_ACCION}" = "colgar"]?colgar)',
            ' same = n,GotoIf($["${COB_ACCION}" = "calificar"]?calificar)',
            ' same = n,Goto(t,1)',
            ' same = n(grupo),GotoIf($[${DIALPLAN_EXISTS(grupo-${COB_DESTINO},s,1)} = 0]?nadie)',
            ...$colaSinNadie,
            ' same = n(pasa),Set(CALLERID(num)=${IF($["${COBRANZA_TELEFONO}" != ""]?${COBRANZA_TELEFONO}:${CALLERID(num)})})',
            ' same = n,Set(CALLERID(name)=${COBRANZA_NOMBRE})',
            ' same = n,Goto(grupo-${COB_DESTINO},s,1)',
            ' same = n(extension),Set(CALLERID(num)=${IF($["${COBRANZA_TELEFONO}" != ""]?${COBRANZA_TELEFONO}:${CALLERID(num)})})',
            ' same = n,Set(CALLERID(name)=${COBRANZA_NOMBRE})',
            ' same = n,Dial(PJSIP/${COB_DESTINO},30)',
            ' same = n(nadie),GotoIf($["${COB_NADIE}" = ""]?s,menu)',
            ' same = n,Playback(${CUT(COB_NADIE,.,1)})',
            ' same = n,Goto(s,menu)',
            ' same = n(promociones),GotoIf($["${COB_PROMOS}" = ""]?s,menu)',
            ' same = n,Background(${CUT(COB_PROMOS,.,1)})',
            ' same = n,Goto(s,menu)',
            ' same = n(colgar),Goto(t,adios)',
            ' same = n(calificar),Set(CDR(userfield)=' . self::MARCA_CALIFICACION . '${EXTEN})',
            ' same = n,GotoIf($["${COB_GRACIAS}" = ""]?t,adios)',
            ' same = n,Playback(${CUT(COB_GRACIAS,.,1)})',
            ' same = n,Hangup()',
            '',
            '; Sin marcar (o una tecla que no es opción): las opciones otra vez, hasta tres veces; luego se despide.',
            'exten = t,1,GotoIf(' . $sinMenu . '?fin)',
            // «0${…}»: vacía cuenta como 0 (una expresión con un lado vacío es un error de sintaxis).
            ' same = n,Set(COB_VUELTAS=$[0${COB_VUELTAS} + 1])',
            ' same = n,GotoIf($[0${COB_VUELTAS} < 3]?s,menu)',
            ' same = n(adios),GotoIf($["${COB_ADIOS}" = ""]?fin)',
            ' same = n,Playback(${CUT(COB_ADIOS,.,1)})',
            ' same = n(fin),Hangup()',
            '',
            'exten = i,1,Goto(t,1)',
            '',
        ];
    }

    /**
     * ¿La central ya tiene el plan de Campañas con conmutador? Si el archivo generado no lo tiene (se publicó
     * una versión y nadie ha vuelto a guardar la configuración de VoIP), lo vuelve a generar. Lo llama el
     * marcador antes de llamar con una campaña que tiene conmutador. false si no se pudo leer el archivo
     * (sin permiso, otra central): no se regenera a ciegas.
     */
    public function planCampanasAlDia(): bool
    {
        if (! is_file($this->gruposFile)) {
            return false;
        }
        $contenido = @file_get_contents($this->gruposFile);
        if ($contenido === false) {
            return false;
        }
        if (str_contains($contenido, self::MARCA_CONMUTADOR)) {
            return true;
        }

        Log::info('VoIP: el plan de Campañas no tiene el conmutador; se vuelve a generar el plan de marcado.');
        $this->regenerar();

        return true;
    }

    /**
     * La troncal por la que sale el personal: la primera activa que puede sacar llamadas
     * (dirección saliente o ambas) y no tiene un propósito propio (UCM, cobranza, avisos…).
     */
    public function troncalSalida(): ?Troncal
    {
        return Troncal::where('activo', true)
            ->whereIn('direccion', ['saliente', 'ambas'])
            ->whereNull('proposito')
            ->orderBy('id')
            ->first();
    }

    /**
     * Llamadas del personal a la calle.
     *
     * Reabre [from-internal]: Asterisk junta las extensiones de un contexto aunque esté en
     * dos archivos, así que la regla no depende de extensions.conf (lo escribe root y en
     * algunas centrales está editado a mano). Solo números nacionales de 10 dígitos: nada
     * internacional, que es por donde entra el fraude telefónico si alguien adivina la
     * contraseña de una extensión. El contexto restringido no la incluye: un usuario
     * bloqueado sigue sin poder salir.
     *
     * Marca a la URI del proveedor (host:puerto de la troncal) en vez de al AOR, que en las
     * troncales de registro no lleva contacto fijo; la autenticación y el from_user son los
     * del endpoint de la troncal.
     */
    public function contextoSalida(?Troncal $troncal): string
    {
        if (! $troncal || ! $troncal->host) {
            return ";── Llamadas a la calle: no hay troncal activa de uso general (saliente/ambas, sin propósito) ──\n";
        }
        // El servidor va dentro de Dial(): solo un nombre o una IP (ver TextoAsterisk).
        if (! TextoAsterisk::hostValido($troncal->host)) {
            Log::warning("VoIP: la troncal {$troncal->id} tiene un servidor que no es un nombre ni una IP; no se arma la salida a la calle.");

            return ";── Llamadas a la calle: la troncal #{$troncal->id} tiene un servidor no válido; corrígelo en VoIP → Troncales ──\n";
        }

        $endpoint = $troncal->endpointId();
        $destino  = 'sip:${EXTEN}@' . $troncal->host . ($troncal->puerto ? ':' . (int) $troncal->puerto : '');
        $nombre   = TextoAsterisk::dato($troncal->nombre);

        return implode("\n", [
            ";── Llamadas a la calle por la troncal «{$nombre}» ({$endpoint}) ──",
            '[from-internal]',
            'exten = _[2-9]XXXXXXXXX,1,NoOp(Saliente: ${CALLERID(num)} -> ${EXTEN})',
            ' same = n,Set(CDR(userfield)=saliente)',
            ...self::lineasGrabar(),
            " same = n,Dial(PJSIP/{$endpoint}/{$destino},60)",
            self::lineaSinContestarSinGrabacion(),
            ' same = n,Hangup()',
            '; Mismo número con lada de país o prefijo viejo (como viene en los contactos del',
            '; celular o de Zoiper): se reduce a los 10 dígitos que pide el proveedor.',
            'exten = _52[2-9]XXXXXXXXX,1,Goto(${EXTEN:2},1)',
            'exten = _+52[2-9]XXXXXXXXX,1,Goto(${EXTEN:3},1)',
            'exten = _521[2-9]XXXXXXXXX,1,Goto(${EXTEN:3},1)',
            'exten = _+521[2-9]XXXXXXXXX,1,Goto(${EXTEN:4},1)',
            'exten = _04[45][2-9]XXXXXXXXX,1,Goto(${EXTEN:3},1)',
            'exten = _01[2-9]XXXXXXXXX,1,Goto(${EXTEN:2},1)',
            '; Números 900 (tarifa con cargo extra; 11-dic, auditoría de llamadas): no salen. Le gana a',
            '; _[2-9]XXXXXXXXX por ser más específico, también si llegan con lada o prefijo.',
            'exten = _900XXXXXXX,1,NoOp(BLOQUEADO 900: ${CALLERID(num)} -> ${EXTEN})',
            ' same = n,Hangup(21)',
            '',
        ]);
    }

    private function buildContextoRestringido(): string
    {
        return implode("\n", [
            ';── Contexto restringido: usuario bloqueado (sin salientes a la calle) ──────',
            '[from-internal-restringido]',
            '',
            '; Internos 3 dígitos (100-999)',
            'exten = _[1-9]XX,1,NoOp(Restringido-interno: ${CALLERID(num)} → ${EXTEN})',
            ' same = n,Set(CDR(userfield)=internal_restricted)',
            ...self::lineasGrabar(),
            ' same = n,Dial(PJSIP/${EXTEN},20)',
            self::lineaSinContestarSinGrabacion(),
            ' same = n,Hangup()',
            '',
            '; Internos 4 dígitos (1000-9999)',
            'exten = _[1-9]XXX,1,NoOp(Restringido-interno: ${CALLERID(num)} → ${EXTEN})',
            ' same = n,Set(CDR(userfield)=internal_restricted)',
            ...self::lineasGrabar(),
            ' same = n,Dial(PJSIP/${EXTEN},20)',
            self::lineaSinContestarSinGrabacion(),
            ' same = n,Hangup()',
            '',
            '; Intento de salida a la calle — DENEGADO',
            'exten = _0[0-9].,1,NoOp(BLOQUEADO saliente: ${CALLERID(num)} → ${EXTEN})',
            ' same = n,Playback(pbx-invalid)',
            ' same = n,Hangup()',
            '',
            'exten = i,1,Hangup()',
            'exten = t,1,Hangup()',
            '',
        ]);
    }

    /**
     * Grabación de la llamada (24-nov, pedido de Irving: todas las llamadas se graban y se
     * escuchan). Antes solo la cola grababa, así que en una central con grupos normales
     * (Dial) no quedaba ninguna grabación, y tampoco de salientes, internas ni campañas.
     *
     * Se repite en cada punto por donde entra una llamada (troncal, grupo, cola, salida,
     * campaña). GRABANDO evita una segunda grabación cuando la misma llamada pasa por
     * dos de ellos (troncal → grupo). Va en línea, sin Gosub a un contexto compartido:
     * extensions.conf (plantilla de root) y este archivo se regeneran por separado y una
     * subrutina que todavía no existe cuelga la llamada. El archivo se llama como siempre,
     * <UNIQUEID>.wav, y queda en CDR(grabacion) para ligarlo a su fila de voip_llamadas.
     *
     * @return array<int, string>
     */
    public static function lineasGrabar(): array
    {
        return [
            ' same = n,ExecIf($["${GRABANDO}" = ""]?Set(CDR(grabacion)=${UNIQUEID}.wav))',
            ' same = n,ExecIf($["${GRABANDO}" = ""]?MixMonitor(${GRABACIONES_DIR}/${UNIQUEID}.wav))  ; retención y purga: megavoz:purgar-grabaciones',
            ' same = n,Set(GRABANDO=1)',
        ];
    }

    /** Llamada que sale y nadie contesta: sin grabación en el historial (solo grabó el timbre). */
    public static function lineaSinContestarSinGrabacion(): string
    {
        return ' same = n,ExecIf($["${DIALSTATUS}" != "ANSWER"]?Set(CDR(grabacion)=))';
    }

    /** Segundos que dura como mínimo una vuelta de un grupo con respaldo «volver a timbrar». */
    public const PAUSA_REPETIR = 5;

    /**
     * Vueltas de más que da «volver a timbrar» en una llamada (12-dic, decisión de Irving): antes
     * repetía para siempre y quien llamaba se quedaba oyendo el timbre hasta colgar él.
     */
    public const VUELTAS_REPETIR = 3;

    /**
     * Avisos hablados de la central. Son los de Asterisk en español (core-sounds-es), que instala
     * «Instalar dependencias» de VoIP en toda central: no dependen de la IA ni de la red, así que
     * siempre suenan. Las llamadas de Campañas usan su propio «nadie puede atenderle» (COB_NADIE,
     * con la voz de la campaña), el mismo que dice el conmutador.
     *
     *   vm-nobodyavail  «En este momento nadie está libre para responder a su llamada»
     *   vm-intro        «Por favor deje su mensaje después del tono. Al terminar, cuelgue o presione…»
     */
    public const AVISO_NADIE   = 'vm-nobodyavail';
    public const AVISO_MENSAJE = 'vm-intro';

    /** Lo que se le deja grabar a quien deja un mensaje (respaldo «dejar mensaje»). */
    public const MENSAJE_MAX_SEGUNDOS = 120;

    /** Silencio con el que se da por terminado el mensaje, en milisegundos. */
    public const MENSAJE_SILENCIO_MS = 8000;

    /** CDR(userfield) de la llamada en la que dejaron mensaje: el tablero de llamadas la marca. */
    public const MARCA_MENSAJE = 'mensaje';

    /** Voz seguida con la que se da por empezado el mensaje (WaitForNoise), en milisegundos. */
    public const MENSAJE_HABLA_MS = 300;

    /** Con «volver a timbrar»: la hora en que empezó esta vuelta (la mira lineasRespaldo). */
    private static function lineasInicioVuelta(GrupoTimbrado $grupo): array
    {
        return $grupo->destino_fallback === 'repetir' ? [' same = n,Set(GRUPO_INICIO=${EPOCH})'] : [];
    }

    /**
     * Lo que pasa cuando nadie del grupo contestó: su respaldo.
     *
     * «Volver a timbrar» (6-dic): si la vuelta duró menos de PAUSA_REPETIR segundos (nadie timbró:
     * extensiones desconectadas, grupo sin miembros, cola sin agentes, ocupado), espera ese tiempo con
     * tono de timbre antes de repetir. Antes repetía sin pausa: en una Asterisk 22 fueron 8,564 vueltas
     * en 2 segundos, la llamada girando, la CPU ocupada y el log creciendo con cada vuelta. Se mide con
     * la hora y no con DIALSTATUS, que puede venir de otro Dial (la extensión que intentó el conmutador
     * de Campañas antes de pasar al grupo).
     *
     * 12-dic (decisión de Irving): como mucho VUELTAS_REPETIR vueltas de más por llamada (GRUPO_VUELTAS,
     * variable del canal: cuenta todas las del mismo que llama). Antes repetía para siempre. Después se le
     * dice que nadie puede atenderle (lineasNadie) y, si es de Campañas, vuelve a las opciones; si no,
     * se cuelga.
     *
     * @param bool $sinVuelta true en el grupo sin miembros: no hay línea de inicio de vuelta antes.
     */
    private function lineasRespaldo(GrupoTimbrado $grupo, bool $sinVuelta = false, string $etiqueta = ''): array
    {
        $n = $etiqueta !== '' ? "n({$etiqueta})" : 'n';

        if ($grupo->destino_fallback === 'buzon') {
            return $this->lineasMensaje($grupo, $n);
        }
        if ($grupo->destino_fallback !== 'repetir') {
            return [" same = {$n},Hangup()"];
        }

        $otra = "Goto(grupo-{$grupo->id},s,1)";
        $pausa = self::PAUSA_REPETIR;
        $tope = self::VUELTAS_REPETIR;

        $lineas = [
            // «0${…}»: la primera vez está vacía (una expresión con un lado vacío es un error de sintaxis).
            " same = {$n},Set(GRUPO_VUELTAS=\$[0\${GRUPO_VUELTAS} + 1])",
            " same = n,GotoIf(\$[\${GRUPO_VUELTAS} > {$tope}]?nadie)",
        ];
        if (! $sinVuelta) {
            // Sin miembros nunca timbra nadie: siempre la pausa.
            $lineas[] = " same = n,GotoIf(\$[\${EPOCH} - \${GRUPO_INICIO} >= {$pausa}]?grupo-{$grupo->id},s,1)";
        }
        array_push($lineas, ' same = n,Ringing()', " same = n,Wait({$pausa})", " same = n,{$otra}");

        return array_merge($lineas, $this->lineasNadie("Grupo {$grupo->id}: nadie contestó en {$tope} vueltas más"));
    }

    /**
     * Respaldo «dejar mensaje» (antes «buzón de voz»; 12-dic, decisión de Irving). Antes era
     * VoiceMail(default,u), pero la central no tiene buzones: la llamada se colgaba sin decir nada. Ahora
     * se le pide dejar su mensaje, suena el tono y se le escucha hasta MENSAJE_MAX_SEGUNDOS (o hasta que
     * deje de hablar MENSAJE_SILENCIO_MS); el mensaje queda en la grabación de la llamada (MixMonitor; se
     * arranca aquí si aún no se grababa) y CDR(userfield)=mensaje la marca en VoIP → Llamadas («Dejó
     * mensaje»). Nunca cuelga sin avisar.
     *
     * Revisión 4 (14-dic): la marca se pone cuando empieza a hablar (WaitForNoise), no al sonar el tono.
     * Quien colgaba al oír «deje su mensaje» salía «Dejó mensaje» con una grabación vacía. Si en el mismo
     * silencio con el que se termina un mensaje no dice nada, se cuelga sin marcarla.
     *
     * @return string[]
     */
    private function lineasMensaje(GrupoTimbrado $grupo, string $n): array
    {
        return [
            " same = {$n},NoOp(Grupo {$grupo->id}: nadie contestó; se le pide dejar un mensaje)",
            ...self::lineasGrabar(),
            ' same = n,Playback(' . self::AVISO_MENSAJE . ')',
            ' same = n,Playback(beep)',
            ' same = n,WaitForNoise(' . self::MENSAJE_HABLA_MS . ',1,' . intdiv(self::MENSAJE_SILENCIO_MS, 1000) . ')',
            ' same = n,GotoIf($["${WAITSTATUS}" = "TIMEOUT"]?sin_mensaje)',
            ' same = n,Set(CDR(userfield)=' . self::MARCA_MENSAJE . ')',
            ' same = n,WaitForSilence(' . self::MENSAJE_SILENCIO_MS . ',1,' . self::MENSAJE_MAX_SEGUNDOS . ')',
            ' same = n(sin_mensaje),Hangup()',
        ];
    }

    /**
     * Nadie puede atender la llamada: se le dice y, si es de Campañas (trae las opciones del conmutador,
     * COB_MENU), vuelve a ellas como en el «nadie» del conmutador; si no, se cuelga. Con la voz de la
     * campaña si la trae (COB_NADIE), si no el aviso de Asterisk. Etiqueta «nadie».
     *
     * @return string[]
     */
    private function lineasNadie(string $motivo): array
    {
        $blaster = (string) config('voip.ami_context', 'cobranza-blaster');

        return [
            ' same = n(nadie),NoOp(' . TextoAsterisk::dato($motivo) . ')',
            ' same = n,Set(AVISO_NADIE=${IF($["${COB_NADIE}" = ""]?' . self::AVISO_NADIE . ':${CUT(COB_NADIE,.,1)})})',
            ' same = n,Playback(${AVISO_NADIE})',
            " same = n,GotoIf(\$[\"\${COB_MENU}\" != \"\"]?{$blaster},s,menu)",
            ' same = n,Hangup()',
        ];
    }

    // ─────────────────────────────────────────────────────────────────────────
    // APLICAR CONTEXTOS EN ps_endpoints
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Actualiza ps_endpoints.context para reflejar el ruteo generado.
     * - Trunk con grupo → context = inbound-trunk-{id}
     * - Trunk sin grupo → context = valor de voip_troncales.contexto (o from-trunk; también si era un
     *   grupo-N que ya no está activo, 12-dic)
     *
     * @param \Illuminate\Support\Collection<int, GrupoTimbrado> $grupos los grupos activos
     */
    private function applyEndpointContexts($grupos): void
    {
        $db = DB::connection('asterisk_rt');
        $activos = collect($grupos)->pluck('id')->map(fn ($id) => (int) $id)->all();

        // Con grupo → inbound-trunk-N; sin grupo → el configurado (Troncal::contextoEntrante).
        Troncal::all()->each(function (Troncal $t) use ($db, $activos) {
            $db->table('ps_endpoints')
               ->where('id', $t->endpointId())
               ->update(['context' => $t->contextoEntrante($activos)]);
        });
    }

    // ─────────────────────────────────────────────────────────────────────────
    // INCLUDE IDEMPOTENTE
    // ─────────────────────────────────────────────────────────────────────────

    private function ensureGruposInclude(): void
    {
        if (!file_exists($this->dialplanFile)) {
            return;
        }

        $needle = '#include "' . $this->gruposFile . '"';
        $content = file_get_contents($this->dialplanFile);

        if (!str_contains($content, $needle)) {
            file_put_contents(
                $this->dialplanFile,
                rtrim($content) . "\n\n" . $needle . "\n",
                LOCK_EX
            );
        }
    }
}
