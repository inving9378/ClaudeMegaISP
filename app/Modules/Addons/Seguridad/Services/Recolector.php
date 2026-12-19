<?php

namespace App\Modules\Addons\Seguridad\Services;

use App\Modules\Addons\Seguridad\Models\Bloqueo;
use App\Modules\Addons\Seguridad\Models\Regla;
use App\Modules\Addons\Seguridad\Services\Fuentes\LectorIncremental;
use App\Modules\Addons\Seguridad\Services\Fuentes\Parsers;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Una pasada (cada minuto, `seguridad:recolectar`):
 *   1. lee lo nuevo de los logs (Asterisk, nginx/Apache y el SSH que deja el agente) y el
 *      tráfico por puerto que cuenta el agente, y lo guarda por hora / minuto / IP;
 *   2. registra los bloqueos de fail2ban;
 *   3. aplica las reglas: 24 h a quien pase el límite de su servicio y permanente a quien regresa;
 *   4. le deja al agente la lista de bloqueos;
 *   5. borra lo viejo (actividad de más de 90 días; tráfico sin ataques, 30).
 */
class Recolector
{
    public const LOGS_ASTERISK = ['/var/log/asterisk/messages.log', '/var/log/asterisk/messages'];

    public const LOGS_WEB = ['/var/log/nginx/*access*.log', '/var/log/apache2/*access*.log', '/var/log/httpd/*access_log'];

    /** Dos episodios de bloqueo a menos de esto son el mismo (fail2ban y la regla propia a la vez). */
    private const MISMO_EPISODIO = 1800;

    public function __construct(
        private Agente $agente,
        private LectorIncremental $lector,
        private Bloqueador $bloqueador,
        private Protegidas $protegidas,
    ) {
    }

    /**
     * @param int $maxPorLog bytes por log en esta pasada (desde la pantalla, menos)
     */
    public function correr(int $maxPorLog = 16 * 1024 * 1024): array
    {
        $candado = Cache::lock('seguridad:recolectar', 600);
        if (! $candado->get()) {
            return ['omitido' => 'otra recolección sigue corriendo'];
        }
        try {
            return $this->pasada($maxPorLog);
        } finally {
            $candado->release();
        }
    }

    private function pasada(int $maxPorLog): array
    {
        $t0 = microtime(true);
        $ahora = time();
        $acc = new Acumulador();
        $fuentes = [];

        foreach ($this->rutasAsterisk() as $ruta) {
            $pendientes = [];
            $fuentes[] = $this->leerLog("asterisk:$ruta", $ruta, 'VoIP (Asterisk)', $maxPorLog, $acc,
                function (string $l) use ($ahora, &$pendientes) {
                    return Parsers::asteriskPorPeticion($l, $ahora, $pendientes);
                });
        }
        foreach ($this->rutasWeb() as $ruta) {
            $fuentes[] = $this->leerLog("web:$ruta", $ruta, 'Web', $maxPorLog, $acc, fn ($l) => Parsers::web($l));
        }
        $fuentes[] = $this->leerSsh($maxPorLog, $acc);
        $trafico = $this->leerTrafico($acc);

        $guardado = $acc->guardar();
        $f2b = $this->sincronizarFail2ban();
        $automaticos = $this->aplicarReglas($ahora);
        $reincidentes = $this->aplicarReincidentes();
        $publicado = $this->bloqueador->publicar();
        $this->purgar($ahora);

        $info = [
            't'            => $ahora,
            'duracion_ms'  => (int) ((microtime(true) - $t0) * 1000),
            'fuentes'      => $fuentes,
            'trafico'      => $trafico,
            'eventos'      => $acc->eventos,
            'guardado'     => $guardado,
            'fail2ban'     => $f2b,
            'automaticos'  => $automaticos,
            'reincidentes' => $reincidentes,
            'publicado'    => $publicado,
        ];
        DB::table('seguridad_lecturas')->updateOrInsert(['fuente' => '_recolector'], ['info' => json_encode($info, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);

        return $info;
    }

    public static function ultimaPasada(): ?array
    {
        $fila = DB::table('seguridad_lecturas')->where('fuente', '_recolector')->first();

        return $fila ? json_decode((string) $fila->info, true) : null;
    }

    private function rutasAsterisk(): array
    {
        foreach ((array) config('seguridad.logs_asterisk', self::LOGS_ASTERISK) as $r) {
            if (is_file($r)) {
                return [$r];
            }
        }

        return [];
    }

    private function rutasWeb(): array
    {
        $out = [];
        foreach ((array) config('seguridad.logs_web', self::LOGS_WEB) as $patron) {
            foreach (glob($patron) ?: [] as $r) {
                if (is_file($r) && ! preg_match('/\.(gz|\d+)$/', $r)) {
                    $out[] = $r;
                }
            }
        }

        return array_values(array_unique($out));
    }

    private function leerLog(string $fuente, string $ruta, string $nombre, int $max, Acumulador $acc, callable $parser): array
    {
        $r = $this->lector->leer($fuente, $ruta, $max);
        $antes = $acc->eventos;
        foreach ($r['lineas'] as $l) {
            if (($ev = $parser($l)) !== null) {
                $acc->evento($ev);
            }
        }

        return ['nombre' => $nombre, 'ruta' => $ruta, 'lineas' => count($r['lineas']), 'eventos' => $acc->eventos - $antes, 'error' => $r['error']];
    }

    private function leerSsh(int $max, Acumulador $acc): array
    {
        $ruta = $this->agente->rutaSsh();
        if (! is_file($ruta)) {
            return ['nombre' => 'SSH', 'ruta' => $ruta, 'lineas' => 0, 'eventos' => 0, 'error' => $this->agente->estado() ? null : 'sin el servicio de protección'];
        }
        $r = $this->lector->leer('ssh:spool', $ruta, $max);
        $entradas = [];
        foreach ($r['lineas'] as $l) {
            $e = json_decode($l, true);
            if (is_array($e)) {
                $entradas[] = $e;
            }
        }
        $antes = $acc->eventos;
        foreach (Parsers::ssh($entradas) as $ev) {
            $acc->evento($ev);
        }

        return ['nombre' => 'SSH', 'ruta' => $ruta, 'lineas' => count($r['lineas']), 'eventos' => $acc->eventos - $antes, 'error' => $r['error']];
    }

    /**
     * Lo que sumó cada contador del agente desde la vez anterior. Si la tabla de nftables se
     * volvió a crear, los contadores empezaron de cero.
     */
    private function leerTrafico(Acumulador $acc): array
    {
        $tr = $this->agente->trafico();
        if (! $tr || ! isset($tr['t'], $tr['elementos'])) {
            return ['estado' => 'sin datos'];
        }
        $rutaPrevio = $this->local('trafico-previo.json');
        $previo = is_file($rutaPrevio) ? json_decode((string) file_get_contents($rutaPrevio), true) : null;
        if (is_array($previo) && (int) ($previo['t'] ?? 0) >= (int) $tr['t']) {
            return ['estado' => 'sin cambios'];
        }
        $procesos = [];
        foreach ((array) ($this->agente->estado()['puertos'] ?? []) as $p) {
            $procesos[$p['proto'] . '/' . $p['puerto']] = $p['proceso'] ?? null;
        }
        $base = ! is_array($previo);
        $reinicio = ! $base && ($previo['tabla_creada'] ?? null) !== ($tr['tabla_creada'] ?? null);
        $antes = $base ? [] : (array) ($previo['c'] ?? []);
        $ahora = [];
        $paquetes = 0;
        foreach ($tr['elementos'] as $el) {
            if (! is_array($el) || count($el) < 5) {
                continue;
            }
            [$ip, $proto, $puerto, $pk, $by] = $el;
            $k = "$ip|$proto|$puerto";
            $ahora[$k] = [(int) $pk, (int) $by];
            if ($base) {
                continue;
            }
            $p = $reinicio ? null : ($antes[$k] ?? null);
            [$dpk, $dby] = ($p !== null && $pk >= $p[0]) ? [$pk - $p[0], $by - $p[1]] : [(int) $pk, (int) $by];
            if ($dpk <= 0 || ! ($ipNorm = Red::normalizar((string) $ip))) {
                continue;
            }
            $servicio = Servicios::dePuerto((string) $proto, (int) $puerto, $procesos["$proto/$puerto"] ?? null);
            $acc->trafico((int) $tr['t'], $ipNorm, (string) $proto, (int) $puerto, $servicio, $dpk, max(0, $dby));
            $paquetes += $dpk;
        }
        @mkdir(dirname($rutaPrevio), 0775, true);
        @file_put_contents($rutaPrevio, json_encode(['t' => $tr['t'], 'tabla_creada' => $tr['tabla_creada'] ?? null, 'c' => $ahora]));

        return ['estado' => $base ? 'línea base' : 'ok', 'elementos' => count($ahora), 'paquetes' => $paquetes];
    }

    private function local(string $archivo): string
    {
        return rtrim((string) config('seguridad.local', storage_path('app/seguridad')), '/') . '/' . $archivo;
    }

    /** Lo que fail2ban tiene bloqueado queda en el historial (y en la cuenta de reincidentes). */
    private function sincronizarFail2ban(): array
    {
        $e = $this->agente->estado();
        if (! $e || ! $this->agente->vivo() || ! ($e['fail2ban']['activo'] ?? false)) {
            return ['estado' => 'sin fail2ban'];
        }
        $vistos = [];
        $nuevos = 0;
        // Desbloqueadas desde el panel que el agente todavía no saca de fail2ban: mientras tanto
        // siguen en su lista, pero no son un bloqueo nuevo.
        $hechos = array_map('intval', (array) ($e['fail2ban']['desbloqueos_hechos'] ?? []));
        $porSoltar = Bloqueo::where('origen', Bloqueo::FAIL2BAN)->whereNotNull('quitado_por')
            ->where('quitado_en', '>=', now()->subDay())->get(['id', 'jaula', 'ip'])
            ->reject(fn (Bloqueo $b) => in_array($b->id, $hechos, true))
            ->mapWithKeys(fn (Bloqueo $b) => ["{$b->jaula}|{$b->ip}" => true]);
        foreach ((array) ($e['fail2ban']['jaulas'] ?? []) as $j) {
            $jaula = (string) ($j['nombre'] ?? '');
            foreach ((array) ($j['bloqueadas'] ?? []) as $b) {
                $ip = Red::normalizar((string) ($b['ip'] ?? ''));
                if ($ip === null || $jaula === '') {
                    continue;
                }
                $vistos["$jaula|$ip"] = true;
                $hasta = isset($b['hasta']) && $b['hasta'] !== null ? Carbon::createFromTimestamp((int) $b['hasta']) : null;
                $actual = Bloqueo::where('origen', Bloqueo::FAIL2BAN)->where('jaula', $jaula)->where('ip', $ip)->whereNull('quitado_en')->first();
                if ($actual) {
                    if ($hasta && (! $actual->hasta || ! $actual->hasta->equalTo($hasta))) {
                        $actual->update(['hasta' => $hasta]);
                    }
                    continue;
                }
                if (isset($porSoltar["$jaula|$ip"])) {
                    continue;
                }
                // fail2ban dice «para siempre» con bantime negativo: trae desde pero no hasta.
                $permanente = $hasta === null && ($b['desde'] ?? null) !== null;
                Bloqueo::create([
                    'ip'       => $ip,
                    'tipo'     => $permanente ? Bloqueo::PERMANENTE : Bloqueo::TEMPORAL,
                    'origen'   => Bloqueo::FAIL2BAN,
                    'servicio' => self::servicioDeJaula($jaula),
                    'jaula'    => $jaula,
                    'motivo'   => "fail2ban (jaula $jaula)",
                    'desde'    => isset($b['desde']) && $b['desde'] ? Carbon::createFromTimestamp((int) $b['desde']) : now(),
                    'hasta'    => $permanente ? null : ($hasta ?? now()->addDay()),
                ]);
                $nuevos++;
            }
        }
        $quitados = 0;
        foreach (Bloqueo::where('origen', Bloqueo::FAIL2BAN)->whereNull('quitado_en')->get() as $b) {
            if (! isset($vistos["{$b->jaula}|{$b->ip}"])) {
                $b->update(['quitado_en' => now(), 'quitado_motivo' => 'fail2ban ya no la bloquea']);
                $quitados++;
            }
        }

        return ['estado' => 'ok', 'nuevos' => $nuevos, 'quitados' => $quitados];
    }

    public static function servicioDeJaula(string $jaula): ?string
    {
        return match (true) {
            str_contains($jaula, 'asterisk') || str_contains($jaula, 'sip') || str_contains($jaula, 'voip') => 'voip',
            str_contains($jaula, 'ssh')                                                                    => 'ssh',
            str_contains($jaula, 'nginx') || str_contains($jaula, 'apache') || str_contains($jaula, 'http') => 'web',
            default                                                                                         => null,
        };
    }

    /** Bloqueo temporal a quien juntó más intentos fallidos que el límite de su servicio. */
    private function aplicarReglas(int $ahora): array
    {
        $hechos = [];
        $activos = Bloqueo::activos()->get();
        foreach (Regla::whereIn('clave', ['voip', 'ssh', 'web'])->where('activa', true)->get() as $regla) {
            $desde = date('Y-m-d H:i:00', $ahora - $regla->ventana_seg);
            $filas = DB::table('seguridad_minutos')
                ->where('servicio', $regla->clave)->where('minuto', '>=', $desde)
                ->groupBy('ip')->havingRaw('SUM(intentos) >= ?', [$regla->umbral])
                ->selectRaw('ip, SUM(intentos) AS n')->get();
            foreach ($filas as $f) {
                if ($this->bloqueador->activoPara($f->ip, $activos)) {
                    continue;
                }
                try {
                    $b = $this->bloqueador->bloquear($f->ip, $regla->duracion_seg ?: 86400, Bloqueo::AUTOMATICO,
                        sprintf('%d intentos fallidos de %s en %s', $f->n, Servicios::nombre($regla->clave), self::duracion($regla->ventana_seg)),
                        servicio: $regla->clave, publicar: false);
                    $activos->push($b);
                    $hechos[] = $f->ip;
                } catch (BloqueoRechazado) {
                    // protegida (red privada, proveedor, confiable…): no se bloquea sola.
                }
            }
        }

        return $hechos;
    }

    /** Permanente a la IP bloqueada N veces en la ventana (decisión de Irving: 3 en 7 días). */
    private function aplicarReincidentes(): array
    {
        $regla = Regla::where('clave', Regla::REINCIDENTES)->first();
        if (! $regla || ! $regla->activa) {
            return [];
        }
        $porIp = Bloqueo::where('tipo', Bloqueo::TEMPORAL)
            ->where('desde', '>=', now()->subSeconds($regla->ventana_seg))
            ->orderBy('desde')->get(['ip', 'desde'])->groupBy('ip');
        $activos = Bloqueo::activos()->where('tipo', Bloqueo::PERMANENTE)->get();
        $hechos = [];
        foreach ($porIp as $ip => $filas) {
            $episodios = 0;
            $ultimo = null;
            foreach ($filas as $f) {
                if ($ultimo === null || $f->desde->getTimestamp() - $ultimo > self::MISMO_EPISODIO) {
                    $episodios++;
                    $ultimo = $f->desde->getTimestamp();
                }
            }
            if ($episodios < $regla->umbral || $this->bloqueador->activoPara($ip, $activos)) {
                continue;
            }
            try {
                $b = $this->bloqueador->bloquear($ip, null, Bloqueo::REINCIDENTE,
                    sprintf('bloqueada %d veces en %s', $episodios, self::duracion($regla->ventana_seg)), publicar: false);
                $activos->push($b);
                $hechos[] = $ip;
            } catch (BloqueoRechazado) {
            }
        }

        return $hechos;
    }

    private function purgar(int $ahora): void
    {
        DB::table('seguridad_minutos')->where('minuto', '<', date('Y-m-d H:i:s', $ahora - 7200))->delete();
        $ultima = DB::table('seguridad_lecturas')->where('fuente', '_purga')->value('updated_at');
        if ($ultima && strtotime((string) $ultima) > $ahora - 86400) {
            return;
        }
        $borrar = function ($q) {
            do {
                $n = (clone $q)->limit(5000)->delete();
            } while ($n === 5000);
        };
        $borrar(DB::table('seguridad_actividad')->where('hora', '<', date('Y-m-d H:i:s', $ahora - 90 * 86400)));
        $borrar(DB::table('seguridad_actividad')->where('intentos', 0)->where('hora', '<', date('Y-m-d H:i:s', $ahora - 30 * 86400)));
        $borrar(DB::table('seguridad_ips')->where('ultima_vez', '<', date('Y-m-d H:i:s', $ahora - 90 * 86400))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('seguridad_bloqueos as b')->whereColumn('b.ip', 'seguridad_ips.ip')->whereNull('b.quitado_en')));
        DB::table('seguridad_lecturas')->updateOrInsert(['fuente' => '_purga'], ['updated_at' => now()]);
    }

    public static function duracion(int $seg): string
    {
        return match (true) {
            $seg % 86400 === 0 => ($seg / 86400) . ($seg === 86400 ? ' día' : ' días'),
            $seg % 3600 === 0  => ($seg / 3600) . ($seg === 3600 ? ' hora' : ' horas'),
            $seg % 60 === 0    => ($seg / 60) . ($seg === 60 ? ' minuto' : ' minutos'),
            default            => "$seg segundos",
        };
    }
}
