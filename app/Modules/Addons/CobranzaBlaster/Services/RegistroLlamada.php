<?php

namespace App\Modules\Addons\CobranzaBlaster\Services;

use App\Modules\Addons\CobranzaBlaster\Models\CobranzaLlamada;
use App\Modules\Addons\CobranzaBlaster\Models\CobranzaLlamadaRegistro;
use App\Modules\Addons\CobranzaBlaster\Models\VoipConfiguracion;
use App\Modules\Addons\VoIP\Services\LogAsterisk;
use App\Modules\Core\Voice\HistorialSip;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * «Ver registro» de una llamada de prueba del Sandbox (21-dic, pedido del usuario): todo lo que hace falta
 * para saber qué pasó con ella, sin ir a Logs de terceros a adivinar qué líneas son suyas:
 *  - el motivo, en palabras (MotivoLlamada);
 *  - la conversación con el proveedor (HistorialSip): es donde se ve un rechazo;
 *  - lo que anotó Asterisk en messages.log mientras duró, separado lo de esta llamada de lo de otras;
 *  - lo que anotó el sistema (log de Laravel) de Campañas en ese rato;
 *  - los eventos de la llamada (su bitácora).
 *
 * Se guarda al terminar la llamada (guardarPendientes). De una que no lo tiene guardado (las de antes,
 * o una en curso) se arma en el momento con lo que todavía esté en los logs, sin la conversación.
 *
 * Los teléfonos que no son el de la prueba salen tapados: en ese rato puede haber llamadas de clientes.
 */
class RegistroLlamada
{
    private const DIAS_GUARDADOS = 30;

    private const MAX_LINEAS = 40;

    /** Lo que se lee del final de cada log. Uno de prod puede medir gigas. */
    private const COLA_LOG = 6 * 1024 * 1024;

    /** De qué líneas del log de Laravel se trata una llamada de campaña. */
    private const DEL_SISTEMA = '/\bSandbox\b|\bAMI\b|CobranzaBlaster|\bcobranza[:_-]|\bBlast(?:er|CampanaJob)\b|CallResultJob|GuardarRegistroPrueba|voip:/u';

    /** Cuánto se espera a que el registro de una que acaba de terminar se guarde (la cola puede ir atrasada). */
    private const SEGUNDOS_PARA_GUARDAR = 90;

    /** Hasta cuándo se espera a que termine una llamada de la prueba: una contestada puede durar mucho. */
    public const SEGUNDOS_MAXIMO = 240;

    /**
     * Cuánto se graba para una prueba (HistorialSip::usar). Más que SEGUNDOS_MAXIMO, con margen para el cron: si se le
     * vence antes de guardarse, la siguiente prueba vacía el historial y su conversación se pierde.
     */
    public const SEGUNDOS_GRABANDO = self::SEGUNDOS_MAXIMO + 300;

    /** Tope de cada comando a la central cuando guarda la pantalla: si no contesta, se reintenta después. */
    private const ESPERA_PANTALLA = 2.0;

    /** Las pruebas cuyo registro falta guardar: [quien => ['ids' => [...], 'desde' => hora unix, 'grabo' => bool]]. */
    private const PENDIENTES = 'cobranza.sandbox.registros_pendientes';

    public function __construct(private HistorialSip $historial, private ?string $carpetaLogs = null, private ?string $logAsterisk = null)
    {
        $this->carpetaLogs ??= storage_path('logs');
    }

    /** ¿Ya terminó? Una contestada termina al colgar, o a la hora si se perdió la noticia (como canalesEnUso). */
    public static function termino(CobranzaLlamada $l): bool
    {
        if (in_array($l->estado, ['pendiente', 'marcando'], true)) {
            return false;
        }

        return $l->estado !== 'contestada'
            || $l->ultimo_intento_at?->lt(now()->subMinutes(CobranzaLlamada::MINUTOS_MAX_EN_LINEA))
            || $l->eventos()->where('evento', 'HANGUP')->exists();
    }

    /**
     * Guarda el registro de una llamada con su conversación con el proveedor.
     *
     * @param  bool  $grabo  la central confirmó que grababa; si no, no hay conversación que leer
     * @param  int  $desde  hora unix de la primera llamada de la prueba
     * @param  int  $posicion  cuál de las llamadas de la prueba a ese mismo número (HistorialSip::conversacion)
     */
    /**
     * ProbarCampanaJob, antes de marcar: el registro de estas llamadas se guarda cuando terminen.
     *
     * 21-dic: antes lo esperaba un trabajo en la cola. En producción la cola es «sync» (docs/config-critica-produccion.md):
     * el trabajo corría en el acto, antes de marcar, no encontraba nada terminado y no volvía, así que ninguna llamada
     * guardaba su conversación. Ahora la prueba se anota aquí y guarda quien llegue primero: la pantalla del Sandbox
     * (pregunta cada 4 s mientras falta alguno), el cron de cada minuto o, con un worker, GuardarRegistroPruebaJob.
     *
     * @param  int[]  $ids  las de la prueba, en el orden en que se marcan
     * @param  string  $quien  con qué nombre se apuntó en el historial SIP
     * @param  bool  $grabo  la central confirmó que está grabando
     */
    public static function esperar(array $ids, string $quien, int $desde, bool $grabo): void
    {
        Cache::lock(self::PENDIENTES . '.candado', 10)->block(5, function () use ($ids, $quien, $desde, $grabo) {
            Cache::put(self::PENDIENTES, [$quien => ['ids' => array_values($ids), 'desde' => $desde, 'grabo' => $grabo]] + self::pendientes(), now()->addDay());
        });
    }

    /**
     * Guarda el registro de las llamadas de prueba que ya terminaron y, cuando una prueba ya no tiene ninguna por
     * guardar, deja de grabar para ella. Si otro lo está haciendo en ese momento, no espera.
     *
     * @param  float|null  $segundos  tope para la pantalla, que pregunta cada 4 s y no se queda esperando a la central
     *                                (12-dic): pasado el tope no empieza otra llamada y lo demás queda para la siguiente
     * @return bool si quedó alguna por guardar
     */
    public function guardarPendientes(?float $segundos = null): bool
    {
        $hasta = $segundos === null ? null : microtime(true) + $segundos;
        if (self::pendientes() === []) {
            return false;
        }
        $candado = Cache::lock(self::PENDIENTES . '.guardando', 120);
        if (! $candado->get()) {
            return true;
        }
        try {
            // De la más vieja a la más nueva: al terminar una, se vacía el historial si nadie más lo usa.
            $pendientes = self::pendientes();
            uasort($pendientes, fn ($a, $b) => ($a['desde'] ?? 0) <=> ($b['desde'] ?? 0));
            foreach ($pendientes as $quien => $prueba) {
                try {
                    $falta = $this->guardarPrueba($prueba, $hasta);
                } catch (\Throwable $e) {
                    // Una que falla no detiene a las demás; si sigue fallando, se deja de intentar.
                    report($e);
                    $falta = now()->timestamp < (int) ($prueba['desde'] ?? 0) + self::SEGUNDOS_GRABANDO;
                }
                if ($falta) {
                    continue;
                }
                Cache::lock(self::PENDIENTES . '.candado', 10)->block(5, function () use ($quien) {
                    $quedan = self::pendientes();
                    unset($quedan[$quien]);
                    $quedan === [] ? Cache::forget(self::PENDIENTES) : Cache::put(self::PENDIENTES, $quedan, now()->addDay());
                });
                // Ya está guardado: se vacía de la memoria de Asterisk. Si no se puede, lo apaga el cron.
                rescue(fn () => $this->historial->soltar((string) $quien, vaciar: true), report: false);
            }
        } finally {
            $candado->release();
        }

        return self::pendientes() !== [];
    }

    /** @return bool si falta alguna de la prueba por terminar o por guardar */
    private function guardarPrueba(array $prueba, ?float $hasta): bool
    {
        $ids = (array) ($prueba['ids'] ?? []);
        $desde = (int) ($prueba['desde'] ?? 0);
        $todas = CobranzaLlamada::whereIn('id', $ids)->where('prueba', true)->orderBy('id')->get();
        $listas = CobranzaLlamadaRegistro::whereIn('llamada_id', $ids)->pluck('llamada_id')->flip();
        $seAcabo = now()->timestamp >= $desde + self::SEGUNDOS_MAXIMO;

        $alMismo = [];   // cuántas de la prueba van ya a ese número: su lugar en el historial, terminen cuando terminen
        $esperan = false;
        foreach ($todas as $llamada) {
            $lugar = $alMismo[$llamada->telefono] ?? 0;
            if ($llamada->ami_uniqueid !== null) {
                $alMismo[$llamada->telefono] = $lugar + 1;
            }
            if ($listas->has($llamada->id)) {
                continue;
            }
            if ($hasta !== null && microtime(true) > $hasta) {
                $esperan = true;
            } elseif ($seAcabo || self::termino($llamada)) {
                // Si la central no enseñó la conversación, se vuelve a pedir; al plazo se guarda lo que haya.
                $esperan = ! $this->guardar($llamada, (bool) ($prueba['grabo'] ?? false), $desde, $lugar, definitivo: $seAcabo,
                    espera: $hasta === null ? null : self::ESPERA_PANTALLA) || $esperan;
            } else {
                $esperan = true;
            }
        }

        return $esperan;
    }

    /** @return array<string, array{ids: int[], desde: int, grabo: bool}> */
    private static function pendientes(): array
    {
        return (array) Cache::get(self::PENDIENTES, []);
    }

    /**
     * @param  bool  $definitivo  sin él, si la central no enseña la conversación no se guarda nada (para reintentar)
     * @param  float|null  $espera  tope de cada comando a la central
     * @return bool si quedó guardado (o ya lo estaba: el primero que se guarda no se pisa)
     */
    public function guardar(CobranzaLlamada $l, bool $grabo, int $desde, int $posicion = 0, bool $definitivo = true, ?float $espera = null): bool
    {
        if (CobranzaLlamadaRegistro::where('llamada_id', $l->id)->exists()) {
            return true;
        }
        $sip = null;   // null: no se sabe; []: no salió nada
        if ($l->ami_uniqueid === null) {
            $sip = [];   // no se llegó a marcar
        } elseif ($grabo) {
            // Sin central se guarda lo demás, y la pantalla dice que no se pudo leer.
            $leer = fn () => $this->historial->conversacion((string) $l->telefono, $desde, $posicion);
            $sip = rescue(fn () => $espera === null ? $leer() : $this->historial->conEspera($espera, $leer), null, false);
            if ($sip === null && ! $definitivo) {
                return false;
            }
        }
        $motivo = $this->motivo($l, $sip);

        try {
            CobranzaLlamadaRegistro::create([
                'llamada_id' => $l->id,
                'motivo'     => $motivo !== null ? mb_substr($motivo, 0, 500) : null,
                'datos'      => self::limpio(['linea' => self::linea(), 'sip' => $sip] + $this->logs($l)),
            ]);
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            // Otro lo guardó mientras: se queda el suyo, que pudo leer el historial antes de que se vaciara.
        }
        CobranzaLlamadaRegistro::where('created_at', '<', now()->subDays(self::DIAS_GUARDADOS))->delete();

        return true;
    }

    /** Lo que enseña «Ver registro», guardado o armado en el momento. */
    public function ver(CobranzaLlamada $l): array
    {
        $guardado = CobranzaLlamadaRegistro::where('llamada_id', $l->id)->first();
        $datos = $guardado?->datos ?? self::limpio(['linea' => null, 'sip' => null] + $this->logs($l));
        $enCurso = $guardado === null && ! self::termino($l);
        // Recién terminada: su registro llega en unos segundos y la pantalla lo vuelve a pedir.
        $porGuardar = $enCurso || ($guardado === null && $l->ami_uniqueid !== null && time() - $this->fin($l) < self::SEGUNDOS_PARA_GUARDAR);
        $sip = $datos['sip'] ?? null;

        $r = [
            'id'       => (int) $l->id,
            'estado'   => $l->estado,
            'telefono' => $l->telefono,
            'marcada'  => ($l->ultimo_intento_at ?? $l->created_at)?->format('Y-m-d H:i:s'),
            'en_curso' => $enCurso,
            'por_guardar' => $porGuardar,
            'motivo'   => $guardado?->motivo ?? ($enCurso ? null : $this->motivo($l, $sip)),
            'linea'    => $datos['linea'] ?? null,
            'sip'      => array_map(fn ($m) => ['hora' => date('H:i:s', $m['hora'])] + $m, $sip ?? []),
            'sip_nota' => match (true) {
                ! empty($sip)        => null,
                $enCurso             => 'La llamada sigue en curso: la conversación se guarda al terminar.',
                $porGuardar          => 'La llamada terminó: su conversación se está guardando.',
                $l->ami_uniqueid === null => 'La llamada no se llegó a marcar: no hubo conversación.',
                $guardado === null   => 'De esta llamada no se guardó la conversación con el proveedor. Lanza otra prueba y aquí la verás.',
                $sip === null        => 'No se pudo grabar la conversación con el proveedor: la central no respondió.',
                default              => 'La central no le mandó nada al proveedor: la llamada no llegó a salir.',
            },
            'asterisk' => $datos['asterisk'],
            'sistema'  => $datos['sistema'],
            'eventos'  => $this->eventos($l),
        ];
        $r['texto'] = self::texto($r);

        return $r;
    }

    /** El motivo: el que ya se anotó al no poder marcar, el del proveedor o el que dejó Asterisk al colgar. */
    public function motivo(CobranzaLlamada $l, ?array $sip): ?string
    {
        $eventos = $l->eventos()->orderBy('id')->get(['evento', 'payload'])->map(fn ($e) => ['evento' => $e->evento, 'payload' => $e->payload])->all();
        foreach (array_reverse($eventos) as $e) {
            if ($e['evento'] === 'Originate' && ($e['payload']['success'] ?? null) === false) {
                return $e['payload']['error'] ?? 'La central no aceptó la llamada.';
            }
        }
        if (in_array($l->estado, ['contestada', 'pagada', 'ocupado'], true)) {
            return null;
        }

        // Se grabó y no salió nada: el código con que colgó lo puso Asterisk, no el proveedor.
        if ($sip === [] && $l->estado === 'fallida') {
            $codigo = (int) data_get(collect($eventos)->where('evento', 'HANGUP')->last(), 'payload.TechCause');
            if (in_array($codigo, [502, 503], true)) {
                return 'La llamada no llegó a salir: la central no encontró el servidor del proveedor o no se pudo conectar a él. Revisa en Config. VoIP el servidor y el proxy de salida.';
            }

            return 'La llamada no llegó a salir: la central no le mandó nada al proveedor. Mira en el registro lo que anotó Asterisk.';
        }

        return MotivoLlamada::deSip($sip ?? []) ?? MotivoLlamada::deEventos($eventos);
    }

    /** Cómo estaba la línea al llamar (sin usuario ni contraseña). */
    private static function linea(): ?string
    {
        $c = rescue(fn () => VoipConfiguracion::first(), null, false);
        if (! $c) {
            return null;
        }

        return implode(' · ', array_filter([
            'servidor ' . $c->sip_host . ':' . ($c->sip_port ?: 5060),
            $c->sip_outbound_proxy ? "proxy de salida {$c->sip_outbound_proxy}" : 'sin proxy de salida',
            $c->por_ip ? 'por IP, sin contraseña' : 'con usuario y contraseña',
            'sale por la IP ' . ($c->sip_salida === 'publica' ? 'pública' : 'privada'),
        ]));
    }

    /** @return array{asterisk: array{leido: bool, llega: bool, lineas: string[], otras: string[]}, sistema: string[]} */
    private function logs(CobranzaLlamada $l): array
    {
        $desde = $l->created_at->getTimestamp() - 2;
        // Hasta que se supo que terminó, y un poco más; en curso, ahora mismo.
        $hasta = self::termino($l) ? $this->fin($l) + 10 : time();

        return ['asterisk' => $this->deAsterisk($l, $desde, $hasta), 'sistema' => $this->delSistema($l, $desde, $hasta)];
    }

    /** Cuándo se supo que terminó (hora unix). Sin esa noticia, cuándo se marcó. */
    private function fin(CobranzaLlamada $l): int
    {
        $fin = $l->eventos()->whereIn('evento', ['HANGUP', 'FAILED', 'BUSY', 'NOANSWER'])->max('ocurrido_at');

        return strtotime((string) ($fin ?? $l->ultimo_intento_at ?? $l->created_at));
    }

    private function deAsterisk(CobranzaLlamada $l, int $desde, int $hasta): array
    {
        // Los intentos de los ataques («failed for '1.2.3.4'») no dicen nada de la llamada y son miles.
        $primera = null;
        $log = LogAsterisk::cola(self::COLA_LOG, function ($t) use (&$primera) {
            $primera ??= preg_match('/^\[\w{3} /', $t) ? $t : null;

            return ! str_contains($t, "failed for '");
        }, $this->logAsterisk);
        $ahora = time();
        // ¿Lo leído llega hasta la hora de la llamada? Si no, «nada» sería mentira.
        $archivo = collect([$this->logAsterisk, ...LogAsterisk::RUTAS])->first(fn ($a) => $a && is_readable($a));
        $completo = $archivo !== null && filesize($archivo) <= self::COLA_LOG && date('Y-m-d', $desde) === date('Y-m-d', $ahora);
        $llega = $log->leido && ($completo || ($primera !== null && $ahora - $log->hace($primera) <= $desde));
        $suyas = $otras = [];
        foreach ($log->lineas as $t) {
            $hace = $log->hace($t);
            if ($hace === null || $ahora - $hace < $desde || $ahora - $hace > $hasta) {
                continue;
            }
            if (self::esDeLaLlamada($t, $l)) {
                $suyas[] = self::tapar($t, (string) $l->telefono);
            } else {
                $otras[] = self::tapar($t, (string) $l->telefono);
            }
        }

        return ['leido' => $log->leido, 'llega' => $llega, 'lineas' => array_slice($suyas, -self::MAX_LINEAS), 'otras' => array_slice($otras, -self::MAX_LINEAS)];
    }

    /** ¿Esta línea del log de Asterisk es de la llamada, o de la línea de Campañas? */
    public static function esDeLaLlamada(string $linea, CobranzaLlamada $l): bool
    {
        if (str_contains($linea, (string) $l->telefono) || str_contains($linea, "cob-{$l->id}-")) {
            return true;
        }
        $propios = array_filter([(string) config('voip.trunk_endpoint_id', 'servnet'), (string) config('voip.ami_context', 'cobranza-blaster')]);
        foreach ($propios as $p) {
            if (preg_match('/(?<![\w.-])' . preg_quote($p, '/') . '(?![\w.])/i', $linea)) {
                return true;
            }
        }

        return str_contains($linea, '/cobranza/');   // sus audios
    }

    /** Las líneas de Campañas en el log de Laravel (laravel-AAAA-MM-DD.log) mientras duró la llamada. */
    private function delSistema(CobranzaLlamada $l, int $desde, int $hasta): array
    {
        $lineas = [];
        foreach (array_unique([date('Y-m-d', $desde), date('Y-m-d', $hasta)]) as $dia) {
            $archivo = "{$this->carpetaLogs}/laravel-{$dia}.log";
            if (! is_readable($archivo) || ! ($f = @fopen($archivo, 'rb'))) {
                continue;
            }
            $saltados = max(0, (int) filesize($archivo) - self::COLA_LOG);
            fseek($f, $saltados);
            $primera = null;
            while (($t = fgets($f)) !== false) {
                if (! preg_match('/^\[(\d{4}-\d\d-\d\d[ T]\d\d:\d\d:\d\d)/', $t, $m)) {
                    continue;
                }
                $hora = strtotime($m[1]);
                if ($primera === null && ($primera = $hora) > $desde && $saltados > 0) {
                    $lineas[] = '(el log de ese día es muy grande: solo se leyó desde las ' . date('H:i:s', $hora) . ')';
                }
                if (! preg_match(self::DEL_SISTEMA, $t)) {
                    continue;
                }
                if ($hora >= $desde && $hora <= $hasta) {
                    $lineas[] = self::tapar(mb_strimwidth(mb_scrub(rtrim($t)), 0, 700, '…'), (string) $l->telefono);
                }
            }
            fclose($f);
        }

        return array_slice($lineas, -self::MAX_LINEAS);
    }

    /** La bitácora de la llamada, legible. */
    private function eventos(CobranzaLlamada $l): array
    {
        $que = ['Originate' => 'Se mandó marcar', 'ANSWER' => 'Contestó', 'BUSY' => 'Ocupado', 'NOANSWER' => 'No contestó', 'FAILED' => 'Falló',
                'DTMF' => 'Marcó 1', 'TRANSFER' => 'Se pasó la llamada', 'HANGUP' => 'Colgó'];

        return $l->eventos()->orderBy('id')->get()->map(function ($e) use ($que) {
            $p = (array) $e->payload;
            $detalle = array_filter([
                ($p['success'] ?? null) === false ? 'no salió' : null,
                $p['error'] ?? $p['motivo'] ?? null,
                isset($p['TechCause']) ? "código SIP {$p['TechCause']}" : null,
                isset($p['Cause']) ? "causa {$p['Cause']}" . (! empty($p['Cause-txt']) ? " ({$p['Cause-txt']})" : '') : null,
                isset($p['Reason']) ? "motivo {$p['Reason']}" : null,
            ]);

            return ['hora' => $e->ocurrido_at?->format('H:i:s'), 'que' => $que[$e->evento] ?? $e->evento, 'detalle' => implode(' · ', $detalle)];
        })->all();
    }

    /** Los teléfonos que no son el de la prueba, tapados menos los 4 últimos dígitos. */
    public static function tapar(string $linea, string $telefono): string
    {
        // Sin tocar IPs, decimales ni el identificador de la llamada («cob-12-1797708332»).
        return (string) preg_replace_callback('/\b(?:cob|blaster)-\d+-\d+|(?<![\d.])\+?\d{10,15}(?!\d|\.\d)/', fn ($m) => ! ctype_digit(ltrim($m[0], '+'))
            || ($telefono !== '' && str_ends_with($m[0], $telefono)) ? $m[0] : '······' . substr($m[0], -4), $linea);
    }

    /** Todo en texto, para «Copiar». */
    public static function texto(array $r): string
    {
        $s = ["== Llamada de prueba #{$r['id']} · {$r['marcada']} · {$r['telefono']} · " . (['no_contesto' => 'no contestó', 'fallida' => 'falló'][$r['estado']] ?? $r['estado'])];
        if ($r['motivo']) {
            $s[] = $r['motivo'];
        }
        if ($r['linea']) {
            $s[] = "Línea: {$r['linea']}";
        }
        $s[] = '';
        $s[] = '== Conversación con el proveedor';
        if ($r['sip_nota']) {
            $s[] = $r['sip_nota'];
        }
        foreach ($r['sip'] as $m) {
            $s[] = '';
            $s[] = "-- {$m['hora']} " . ($m['sale'] ? "se mandó a {$m['con']}" : "contestó {$m['con']}");
            $s[] = $m['texto'];
        }
        $secciones = [
            'Asterisk, de esta llamada' => $r['asterisk']['lineas'] ?: [match (true) {
                ! $r['asterisk']['leido'] => '(no se pudo leer el log de Asterisk)',
                ! $r['asterisk']['llega'] => '(el log de Asterisk ya no llega hasta esa hora)',
                default                   => '(nada)',
            }],
            'Asterisk, de otras cosas en ese momento' => $r['asterisk']['otras'],
            'Sistema' => $r['sistema'] ?: ['(nada)'],
            'Eventos' => array_map(fn ($e) => trim("{$e['hora']}  {$e['que']}" . ($e['detalle'] !== '' ? " · {$e['detalle']}" : '')), $r['eventos']),
        ];
        foreach ($secciones as $titulo => $lineas) {
            if ($lineas) {
                array_push($s, '', "== {$titulo}", ...$lineas);
            }
        }

        return implode("\n", $s) . "\n";
    }

    /** Un log puede traer bytes que no son texto y el registro va en JSON. */
    private static function limpio(array $datos): array
    {
        array_walk_recursive($datos, function (&$v) {
            if (is_string($v)) {
                $v = mb_scrub($v);
            }
        });

        return $datos;
    }

    /**
     * Para la lista del Sandbox, de una vez: el motivo de cada una (el guardado o, sin él, lo que Asterisk dejó al
     * colgar; así también lo dicen las de antes del 21-dic) y si su registro está por guardarse, para que la
     * lista siga preguntando hasta tenerlo.
     *
     * @param  \Illuminate\Support\Collection<int, object>  $filas  id, estado, ami_uniqueid, updated_at
     * @return array<int, array{motivo: ?string, pendiente: bool}>
     */
    public static function paraLista(\Illuminate\Support\Collection $filas): array
    {
        $sinExito = $filas->whereIn('estado', ['fallida', 'no_contesto', 'ocupado'])->keyBy('id');
        if ($sinExito->isEmpty()) {
            return [];
        }
        $guardados = CobranzaLlamadaRegistro::whereIn('llamada_id', $sinExito->keys())->pluck('motivo', 'llamada_id');
        $eventos = DB::table('cobranza_llamada_eventos')->whereIn('llamada_id', $sinExito->keys()->diff($guardados->keys()))
            ->where('evento', 'HANGUP')->orderBy('id')->get(['llamada_id', 'evento', 'payload'])->groupBy('llamada_id');
        $limite = now()->subSeconds(self::SEGUNDOS_PARA_GUARDAR)->toDateTimeString();

        return $sinExito->map(fn ($f) => [
            'motivo' => $f->estado === 'ocupado' ? null : ($guardados->has($f->id) ? $guardados[$f->id]
                : MotivoLlamada::deEventos(($eventos[$f->id] ?? collect())->map(fn ($e) => ['evento' => $e->evento, 'payload' => json_decode((string) $e->payload, true)]))),
            'pendiente' => ! $guardados->has($f->id) && $f->ami_uniqueid !== null && (string) $f->updated_at > $limite,
        ])->all();
    }
}
