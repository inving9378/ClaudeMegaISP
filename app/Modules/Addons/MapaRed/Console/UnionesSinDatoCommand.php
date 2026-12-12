<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Services\UnionesSinDatoService;
use Illuminate\Console\Command;

/** #2056 — SOLO LECTURA sobre el mapa: uniones que la ruta de luz deja «sin dato», por causa y por caja. */
class UnionesSinDatoCommand extends Command
{
    protected $signature = 'mapared:uniones-sin-dato {--csv= : archivo donde escribir el detalle por caja (relativo = storage/app)} {--caja= : solo el detalle de esta caja}';

    protected $description = '#2056: lista (solo lectura) las uniones sobre hilo sin dato para la ruta de luz, con su causa y la regla que las completaría.';

    public function handle(UnionesSinDatoService $svc): int
    {
        $r = $svc->diagnosticar();
        $pct = fn (int $n) => $r['total'] ? round(100 * $n / $r['total'], 1).'%' : '0%';

        $this->info("Extremos de unión sobre hilo: {$r['total']} · con dato: {$r['ok']} · sin dato: {$r['sin_dato']} ({$pct($r['sin_dato'])})");
        $this->line("Cajas con alguna unión sin dato: {$r['cajas']['con_sin_dato']} · de ellas sin ningún corte registrado: {$r['cajas']['sin_ningun_corte']}");
        arsort($r['causas']);
        $this->table(['Causa', 'Extremos', 'Regla', 'Qué significa'], array_map(
            fn ($c, $n) => [$c, $n, UnionesSinDatoService::CAUSAS[$c][1] ?? 'manual', UnionesSinDatoService::CAUSAS[$c][0]],
            array_keys($r['causas']), $r['causas']));

        $this->line('Simulación en memoria (reglas acumuladas; no se escribe nada):');
        $acumulado = [];
        $filas = [];
        foreach ($r['simulacion'] as $regla => $quedan) {
            $acumulado[] = $regla;
            $filas[] = [implode(' + ', $acumulado), $r['pares'][$regla] ?? 0, $r['sin_dato'] - $quedan, $quedan, $pct($quedan), UnionesSinDatoService::REGLAS[$regla]];
        }
        $this->table(['Reglas', 'Cortes nuevos', 'Resueltos', 'Quedan sin dato', '% del total', 'Última regla'], $filas);

        $detalle = $r['filas'];
        if (($caja = (int) $this->option('caja')) > 0) {
            $detalle = array_values(array_filter($detalle, fn ($f) => (int) $f['caja_id'] === $caja));
            $this->table(['Cable', 'Buffer', 'Hilo', 'Entrada', 'Causa', 'Regla'],
                array_map(fn ($f) => [$f['cable'] ?? $f['cable_id'], $f['buffer'], $f['hilo'], $f['entrada'], $f['causa'], $f['regla']], $detalle));
        }

        $ruta = (string) $this->option('csv');
        if ($ruta !== '') {
            if (! str_starts_with($ruta, '/')) {
                $ruta = storage_path('app/'.$ruta);
            }
            if (! $this->escribirCsv($ruta, $detalle)) {
                $this->error('No se pudo escribir '.$ruta);

                return self::FAILURE;
            }
            $this->info('CSV ('.count($detalle).' filas): '.$ruta);
        }

        return self::SUCCESS;
    }

    private function escribirCsv(string $ruta, array $filas): bool
    {
        if (! is_dir(dirname($ruta)) && ! @mkdir(dirname($ruta), 0775, true)) {
            return false;
        }
        $h = @fopen($ruta, 'w');
        if (! $h) {
            return false;
        }
        fputcsv($h, ['caja_id', 'caja', 'caja_sin_ningun_corte', 'cable_id', 'cable', 'hilo_id', 'buffer', 'hilo', 'union_id', 'union_creada', 'entrada', 'entradas_del_cable', 'causa', 'detalle', 'regla']);
        foreach ($filas as $f) {
            // Un nombre capturado que empiece como fórmula no debe ejecutarse al abrir la hoja.
            fputcsv($h, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'".$v : $v, array_values($f)));
        }

        return fclose($h);
    }
}
