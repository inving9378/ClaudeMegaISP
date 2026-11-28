<?php

namespace App\Console\Commands\Active;

use App\Http\Middleware\RegistroRendimiento;
use Illuminate\Console\Command;

/** #1458 — agrega storage/logs/rendimiento*.log: solo lectura. */
class PerfReporteCommand extends Command
{
    protected $signature = 'perf:reporte {--top=30}';
    protected $description = 'Reporte de rendimiento (rutas lentas, con más consultas, pesadas, consultas repetidas) y %st actual';

    public function handle(): int
    {
        $top = max(1, (int) $this->option('top'));
        $rutas = [];
        $rep = [];
        foreach (glob(storage_path('logs/rendimiento*.log')) ?: [] as $f) {
            foreach (file($f, FILE_IGNORE_NEW_LINES) as $linea) {
                $p = strpos($linea, '.INFO: req ');
                if ($p === false) {
                    continue;
                }
                $d = json_decode(substr($linea, $p + 11, strrpos($linea, '}') - $p - 10), true);
                if (! is_array($d)) {
                    continue;
                }
                $k = $d['metodo'] . ' ' . $d['ruta'];
                $r = &$rutas[$k];
                $r = $r ?? ['n' => 0, 'ms' => 0, 'q' => 0, 'b' => 0];
                $r['n']++; $r['ms'] += $d['ms_total']; $r['q'] += $d['consultas']; $r['b'] += (int) $d['bytes'];
                unset($r);
                foreach ($d['repetidas'] ?? [] as $sql => $c) {
                    $rep[$sql] = ($rep[$sql] ?? 0) + $c;
                }
            }
        }
        $pre = config('rendimiento.presupuestos');
        $this->line('Presupuestos: ' . json_encode($pre));
        $s = RegistroRendimiento::leerStat();
        usleep(500000);
        $st = RegistroRendimiento::steal($s, RegistroRendimiento::leerStat());
        $this->line('%st ahora (0.5 s): ' . ($st === null ? 'n/d' : $st . '%'));
        if (! $rutas) {
            $this->warn('Sin datos: activar RENDIMIENTO_REGISTRO=true y navegar.');
            return self::SUCCESS;
        }
        $tabla = function (string $titulo, string $campo, bool $prom = true) use ($rutas, $top) {
            $f = [];
            foreach ($rutas as $k => $r) {
                $f[] = [$k, $r['n'], round($r[$campo] / ($prom ? $r['n'] : 1), 1)];
            }
            usort($f, fn ($a, $b) => $b[2] <=> $a[2]);
            $this->info($titulo);
            $this->table(['ruta', 'peticiones', 'valor'], array_slice($f, 0, $top));
        };
        $tabla('Más lentas (ms promedio)', 'ms');
        $tabla('Más consultas (promedio)', 'q');
        $tabla('Más pesadas (bytes promedio)', 'b');
        arsort($rep);
        $this->info('Consultas más repetidas');
        $this->table(['consulta', 'repeticiones'], array_map(fn ($k, $v) => [$k, $v], array_keys(array_slice($rep, 0, $top, true)), array_slice($rep, 0, $top)));
        return self::SUCCESS;
    }
}
