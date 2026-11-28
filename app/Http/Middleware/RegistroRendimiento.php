<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * #1458 (F0 de #1457) — registra por petición: ruta, método, consultas, tiempo BD, tiempo total,
 * memoria, tamaño de respuesta, %st y carga. Apagado por defecto (config('rendimiento.registro')).
 * Las consultas se normalizan (sin valores) y nunca se guardan datos de la petición.
 */
class RegistroRendimiento
{
    private array $consultas = [];
    private float $tiempoBd = 0.0;
    private float $inicio = 0.0;
    private ?array $stat0 = null;

    public function handle(Request $request, Closure $next)
    {
        if (! config('rendimiento.registro')) {
            return $next($request);
        }

        $this->inicio = microtime(true);
        $this->stat0 = self::leerStat();
        DB::listen(function ($q) {
            $this->tiempoBd += $q->time;
            $n = self::normalizar($q->sql);
            $this->consultas[$n] = ($this->consultas[$n] ?? 0) + 1;
        });

        return $next($request);
    }

    public function terminate(Request $request, $response): void
    {
        if (! config('rendimiento.registro') || $this->inicio === 0.0) {
            return;
        }
        try {
            $umbral = (int) config('rendimiento.umbral_repetidas', 5);
            $repetidas = array_filter($this->consultas, fn ($c) => $c >= $umbral);
            arsort($repetidas);
            $ruta = $request->route();
            Log::channel('rendimiento')->info('req', [
                'ruta' => $ruta ? ($ruta->uri()) : $request->path(),
                'metodo' => $request->method(),
                'estado' => method_exists($response, 'getStatusCode') ? $response->getStatusCode() : null,
                'consultas' => array_sum($this->consultas),
                'ms_bd' => round($this->tiempoBd, 2),
                'ms_total' => round((microtime(true) - $this->inicio) * 1000, 2),
                'mem_mb' => round(memory_get_peak_usage(true) / 1048576, 2),
                'bytes' => method_exists($response, 'getContent') ? strlen((string) $response->getContent()) : null,
                'st_pct' => self::steal($this->stat0, self::leerStat()),
                'carga' => function_exists('sys_getloadavg') ? (sys_getloadavg()[0] ?? null) : null,
                'repetidas' => array_slice($repetidas, 0, 5, true),
            ]);
        } catch (\Throwable $e) {
            // Medir nunca debe romper una respuesta.
        }
    }

    public static function normalizar(string $sql): string
    {
        $sql = preg_replace("/'(?:[^'\\\\]|\\\\.)*'/", '?', $sql);
        $sql = preg_replace('/\b\d+(\.\d+)?\b/', '?', $sql);
        $sql = preg_replace('/\(\s*\?(\s*,\s*\?)+\s*\)/', '(?...)', $sql);
        return substr(trim(preg_replace('/\s+/', ' ', $sql)), 0, 300);
    }

    public static function leerStat(): ?array
    {
        $l = @file('/proc/stat', FILE_IGNORE_NEW_LINES);
        if (! $l || strpos($l[0], 'cpu ') !== 0) {
            return null;
        }
        return array_map('intval', array_slice(preg_split('/\s+/', trim($l[0])), 1));
    }

    /** % de steal entre dos lecturas de /proc/stat (columna 8). */
    public static function steal(?array $a, ?array $b): ?float
    {
        if (! $a || ! $b) {
            return null;
        }
        $total = array_sum($b) - array_sum($a);
        return $total > 0 ? round((($b[7] ?? 0) - ($a[7] ?? 0)) * 100 / $total, 2) : null;
    }
}
