<?php

namespace App\Modules\Addons\VoIP\Services;

use App\Modules\Addons\VoIP\Models\GrupoTimbrado;
use App\Modules\Addons\VoIP\Models\Troncal;
use App\Modules\Core\Voice\AmiClient;
use App\Modules\Core\Voice\HistorialSip;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * «Diagnóstico» de VoIP → Troncales: lo que hace falta para saber por qué no entra o no sale
 * una llamada, en texto para copiar y pegar. Existe porque en producción no hay acceso a la
 * consola de Asterisk: todo lo que antes se miraba con `asterisk -rx` se ve aquí.
 *
 * Solo lee. Lo único que cambia es encender y apagar la grabación del tráfico SIP de Asterisk
 * (`pjsip set history`), que se apaga al ver el resultado y nunca dura más de 10 minutos.
 */
class DiagnosticoLlamadas
{
    private const GRABANDO = 'voip.diagnostico.sip_desde';
    private const MAX_LLAMADAS_SIP = 8;

    public function __construct(
        private AmiClient $ami,
        private AsteriskProvisioningService $prov,
    ) {}

    /** Salida de un comando de la consola de Asterisk (por AMI), sin los encabezados. */
    public function cli(string $comando): string
    {
        try {
            $crudo = $this->ami->send('Command', ['Command' => $comando]);
        } catch (\Throwable $e) {
            return "(Asterisk no respondió: {$e->getMessage()})";
        }
        $salida = [];
        foreach (preg_split('/\r?\n/', $crudo) as $linea) {
            if (str_starts_with($linea, 'Output: ')) {
                $salida[] = substr($linea, 8);
            }
        }

        return implode("\n", $salida);
    }

    // 21-dic: la grabación se comparte con el Sandbox de Campañas (HistorialSip): ninguno se la borra ni se la apaga al otro.
    public function grabar(): void
    {
        rescue(fn () => $this->historial()->usar('diagnostico', 600), report: false);
        Cache::put(self::GRABANDO, now()->format('H:i:s'), now()->addMinutes(10));
    }

    /** Apaga la grabación; lo grabado se queda para leerlo hasta la siguiente. */
    public function detener(): void
    {
        rescue(fn () => $this->historial()->soltar('diagnostico'), report: false);
        Cache::forget(self::GRABANDO);
    }

    public function grabandoDesde(): ?string
    {
        $desde = Cache::get(self::GRABANDO);
        if ($desde === null) {
            // Pasaron los 10 minutos: que no se quede grabando para siempre.
            rescue(fn () => $this->historial()->soltar('diagnostico'), report: false);
        }

        return $desde;
    }

    private function historial(): HistorialSip
    {
        return new HistorialSip($this->ami);
    }

    public function informe(): string
    {
        $s = [];
        $version = rescue(fn () => DB::table('releases')->orderByDesc('id')->value('version'), null, false);
        $s[] = '== Diagnóstico de llamadas · ' . now()->format('Y-m-d H:i:s') . ' · MegaISP ' . ($version ?: '?');
        $s[] = trim(strtok($this->cli('core show version'), "\n") ?: '(sin versión de Asterisk)');
        $s[] = 'Ahora: ' . trim(preg_replace('/\s+/', ' ', $this->cli('core show channels count')));

        foreach (['central', 'troncales', 'plan', 'telefonos', 'registroDeLlamadas', 'traficoSip'] as $seccion) {
            $s = array_merge($s, [''], $this->{$seccion}());
        }

        return implode("\n", $s) . "\n";
    }

    /** Ataque SIP y recargas pendientes: lo que el 3-dic impedía que una troncal nueva se cargara. */
    private function central(): array
    {
        $s = ['== Central'];
        $a = app(AtaquesSip::class)->resumen();
        if (! $a['leido']) {
            $s[] = 'Intentos fallidos de afuera: no se pudo leer el log de Asterisk.';
        } else {
            $s[] = "Intentos fallidos de afuera en el último minuto: {$a['por_minuto']}" . ($a['ataque'] ? ' ✘ ATAQUE' : ' ✔');
            foreach ($a['ips'] as $ip) {
                $s[] = "    {$ip['ip']}: {$ip['intentos']}";
            }
        }
        $s[] = 'Protección contra ataques (fail2ban, «Instalar dependencias»): ' . ($a['protegida'] ? 'instalada ✔' : 'NO instalada ✘');
        $pend = [];
        foreach (AsteriskProvisioningService::MODULOS_PENDIENTES as $clave => $modulo) {
            if (($desde = AsteriskProvisioningService::pendienteDesde($clave)) !== null) {
                $pend[] = "{$modulo} (desde hace " . (int) $desde->diffInMinutes(now()) . ' min)';
            }
        }
        $s[] = 'Recargas pendientes: ' . ($pend ? implode(', ', $pend) . ' ✘ (se reintentan cada minuto)' : 'ninguna ✔');

        return $s;
    }

    private function troncales(): array
    {
        $s = ['== Troncales'];
        $rt = DB::connection('asterisk_rt');
        $eps = $rt->table('ps_endpoints')->get()->keyBy('id');
        $ips = $rt->table('ps_endpoint_id_ips')->get()->keyBy('endpoint');

        foreach (Troncal::orderBy('id')->get() as $t) {
            $id = $t->endpointId();
            $ep = $eps[$id] ?? null;
            $s[] = sprintf('#%d «%s» %s · %s:%s · %s · dirección %s%s · grupo de entrada %s',
                $t->id, $t->nombre, $t->activo ? 'ACTIVA' : 'apagada', $t->host, $t->puerto ?: '-', $t->tipo,
                $t->direccion, $t->proposito ? " ({$t->proposito})" : '', $t->grupo_entrante_id ?: '—');
            if (! $t->activo) {
                $s[] = '    en Asterisk: ' . ($ep ? 'SÍ (y debería estar quitada)' : 'no (correcto, está apagada)');
                continue;
            }
            $reg = $t->tipo === 'registro' ? (rescue(fn () => $this->prov->verificarRegistro($t), [], false)['status'] ?? '?') : 'por IP';
            $s[] = '    registro con el proveedor: ' . $reg . ' · en Asterisk: ' . ($ep ? 'sí' : 'NO');
            if ($ep) {
                $actual = (string) ($ep->context ?? '');
                $s[] = '    las llamadas que entran van a: ' . ($actual !== '' ? $actual : '(vacío)')
                    . ($actual === $t->contextoEntrante() ? ' ✔' : ' ✘ deberían ir a ' . $t->contextoEntrante());
                $s[] = '    IPs que reconoce como esta troncal: ' . ($ips[$id]->match ?? '(ninguna)')
                    . ' · se identifica por: ' . ($ep->identify_by ?? '?');
            }
        }

        return $s;
    }

    private function plan(): array
    {
        $s = ['== Plan de marcado'];
        $salida = $this->cli('dialplan show _[2-9]XXXXXXXXX@from-internal');
        $s[] = preg_match('/Dial\(([^)]*)\)/', $salida, $m)
            ? "Llamadas a la calle (10 dígitos): Dial({$m[1]}) ✔"
            : 'Llamadas a la calle (10 dígitos): NO HAY REGLA ✘';

        // Revisión del 12-dic: la entrada de una troncal con su grupo apagado o borrado va al primer grupo activo, y
        // sin ninguno avisa y cuelga (DialplanGeneratorService::buildInboundTrunkContext). Antes aquí se revisaba
        // grupo-N tal cual y salía «NO EXISTE ✘» aunque la llamada sí tuviera a dónde ir.
        $activos = GrupoTimbrado::where('activo', true)->orderBy('id')->get();
        foreach (Troncal::whereNotNull('grupo_entrante_id')->where('activo', true)->orderBy('id')->get() as $t) {
            $contexto = $t->contextoEntrante($activos->pluck('id')->all());
            $pedido   = (int) $t->grupo_entrante_id;
            $destino  = DialplanGeneratorService::grupoDeEntrada($pedido, $activos);
            $debe     = $destino ? "grupo-{$destino->id}" : null;
            $entrada  = $this->cli("dialplan show s@{$contexto}");
            $pasos    = self::pasos($entrada);
            $va       = preg_match('/Goto\((grupo-\d+)/', $entrada, $m) ? $m[1] : null;

            if ($va !== null) {
                $estado = "va a {$va}" . ($va === $debe ? ' ✔' : ' ✘ debería ' . ($debe ? "ir a {$debe}" : 'avisar y colgar (no hay ningún grupo activo)'));
            } elseif (in_array('Hangup', $pasos, true)) {
                $estado = 'avisa y cuelga ✘ ' . ($debe ? "debería ir a {$debe}" : 'no hay ningún grupo activo');
            } else {
                $estado = $pasos ? 'no pasa a ningún grupo ✘' : 'NO EXISTE ✘';
            }
            if ($destino && (int) $destino->id !== $pedido) {
                $estado .= " · su grupo #{$pedido} está apagado o ya no existe: va al primer grupo activo";
            }
            $s[] = "Entrada por «{$t->nombre}» ({$contexto}): {$estado}";

            if ($va !== null) {
                $grupo = self::pasos($this->cli("dialplan show s@{$va}"));
                $s[] = "    {$va}: " . ($grupo ? implode(' → ', $grupo) : 'NO EXISTE ✘');
            }
        }

        return $s;
    }

    /** Las aplicaciones de la extensión que mostró «dialplan show», en orden; [] si no existe. */
    private static function pasos(string $salida): array
    {
        preg_match_all('/\d+\.\s+([A-Za-z]+)\(/', $salida, $apps);

        return $apps[1];
    }

    private function telefonos(): array
    {
        [$conectados, $equipos] = rescue(fn () => $this->prov->conexiones(), [[], []], false);
        $s = ['== Teléfonos conectados a esta central: ' . count($conectados)];
        foreach ($conectados as $ep) {
            $s[] = "    {$ep}" . (! empty($equipos[$ep]) ? " · {$equipos[$ep]}" : '');
        }
        foreach (GrupoTimbrado::with('extensiones')->where('activo', true)->orderBy('id')->get() as $g) {
            $miembros = $g->extensiones->pluck('numero');
            $en = $miembros->filter(fn ($n) => in_array($n, $conectados, true));
            $s[] = "Grupo «{$g->nombre}» (grupo-{$g->id}" . ($g->es_cola ? ', cola' : '') . "): conectados {$en->count()} de {$miembros->count()}"
                . ($en->isNotEmpty() ? ' → ' . $en->implode(', ') : ' ✘ nadie puede contestar');
        }

        return $s;
    }

    private function registroDeLlamadas(): array
    {
        $estado = $this->cli('cdr show status');
        $s = ['== Registro de llamadas · CDR ' . (preg_match('/Logging:\s+(\w+)/', $estado, $m) ? $m[1] : '?')
            . (str_contains($estado, 'Adaptive ODBC') ? ' (a la base)' : ' ✘ sin el respaldo a la base')];
        try {
            $filas = DB::connection('asterisk_rt')->table('voip_llamadas')->orderByDesc('id')->limit(12)
                ->get(['start', 'src', 'dst', 'dcontext', 'channel', 'dstchannel', 'lastapp', 'disposition']);
        } catch (\Throwable $e) {
            return array_merge($s, ["    no se pudo leer voip_llamadas: {$e->getMessage()}"]);
        }
        if ($filas->isEmpty()) {
            $s[] = '    (ninguna llamada registrada)';
        }
        foreach ($filas as $f) {
            $s[] = sprintf('    %s  %s → %s  [%s]  %s  %s  %s → %s', $f->start, $f->src, $f->dst, $f->dcontext,
                $f->lastapp, $f->disposition, $f->channel, $f->dstchannel ?: '-');
        }

        return $s;
    }

    private function traficoSip(): array
    {
        $desde = $this->grabandoDesde();
        $s = ['== Tráfico SIP de llamadas' . ($desde ? " (grabando desde las {$desde})" : ' (lo último grabado)')];

        $invites = $this->entradas('where sip.msg.request.method = INVITE');
        if (! $invites) {
            $s[] = $desde
                ? '    Aún no hay llamadas grabadas: haz la llamada de prueba y luego «Ver resultado».'
                : '    No hay nada grabado. Pulsa «Grabar llamada de prueba», haz la llamada y luego «Ver resultado».';

            return $s;
        }

        $vistas = [];
        $fallan = rescue(fn () => app(AtaquesSip::class)->ipsQueFallan(), [], false);
        foreach (self::ordenDeLlamadas($invites, $fallan) as $n) {
            $detalle = $this->cli("pjsip show history entry {$n}");
            if (! preg_match('/^Call-ID:\s*(\S+)/mi', $detalle, $c) || isset($vistas[$c[1]])) {
                continue;
            }
            $vistas[$c[1]] = true;
            if (count($vistas) > self::MAX_LLAMADAS_SIP) {
                break;
            }
            $de = preg_match('/^From:\s*(.*)$/mi', $detalle, $f) ? 'de ' . trim($f[1]) : '';
            $a  = preg_match('/^To:\s*(.*)$/mi', $detalle, $to) ? 'a ' . trim($to[1]) : '';
            $s[] = '-- Llamada ' . count($vistas) . ' · ' . trim("{$de} {$a}");

            foreach ($this->entradas('where sip.msg.call-id = ' . $c[1]) as $num => $linea) {
                $s[] = '    ' . $linea;
                // De las respuestas de error se trae el motivo que da el otro lado (401/407
                // son el reto de contraseña normal, no un error).
                if (preg_match('/SIP\/2\.0 ([3-6]\d\d)/', $linea, $cod) && ! in_array($cod[1], ['401', '407'], true)) {
                    foreach (preg_split('/\r?\n/', $this->cli("pjsip show history entry {$num}")) as $h) {
                        if (preg_match('/^(Reason|Warning|Server|User-Agent):/i', $h)) {
                            $s[] = '        ' . trim($h);
                        }
                    }
                }
            }
        }

        return $s;
    }

    /**
     * En qué orden se enseñan las llamadas grabadas: de la más nueva a la más vieja, y al final las que
     * entran de IPs con intentos fallidos.
     *
     * 2026-12-19: solo caben MAX_LLAMADAS_SIP y en prod los ataques mandan unas 16 llamadas falsas por
     * minuto: en medio minuto tapaban la llamada de prueba. Las de IPs que fallan no se esconden: un
     * teléfono con la contraseña mal también está ahí.
     *
     * @param  array<int, string>  $invites  lo que da entradas()
     * @param  array<string, int>  $fallan   IPs con intentos fallidos
     * @return list<int>
     */
    public static function ordenDeLlamadas(array $invites, array $fallan): array
    {
        $buenas = $sospechosas = [];
        foreach ($invites as $n => $linea) {
            $ip = preg_match('/^(?:<==|==>) (\S+):\d+\s/', $linea, $m) ? trim($m[1], '[]') : '';
            if (isset($fallan[$ip]) && ! str_starts_with($linea, '==>')) {
                $sospechosas[] = $n;
            } else {
                $buenas[] = $n;
            }
        }
        rsort($buenas);
        rsort($sospechosas);

        return array_merge($buenas, $sospechosas);
    }

    /**
     * Mensajes del historial SIP como [número => "<== dirección  primera línea"]. Asterisk lo
     * da como lista, pero cuando el filtro deja UN solo mensaje lo da completo: se leen los dos.
     *
     * @return array<int, string>
     */
    private function entradas(string $filtro = ''): array
    {
        $salida = $this->cli(trim("pjsip show history {$filtro}"));
        $lista = [];
        if (preg_match_all('/^(\d{5})\s+\d+\s+\*?\s*(<==|==>)\s+(\S+)\s+(.*)$/m', $salida, $m, PREG_SET_ORDER)) {
            foreach ($m as $e) {
                $lista[(int) $e[1]] = "{$e[2]} {$e[3]}  " . trim($e[4]);
            }
        }
        if (preg_match_all('/^<--- History Entry (\d+) (Received from|Sent to) (\S+) at \d+ --->\s*\R(.*)$/m', $salida, $m, PREG_SET_ORDER)) {
            foreach ($m as $e) {
                $lista[(int) $e[1]] = ($e[2] === 'Sent to' ? '==>' : '<==') . " {$e[3]}  " . trim($e[4]);
            }
        }
        ksort($lista);

        return $lista;
    }
}
