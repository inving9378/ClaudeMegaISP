<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Services\UnionesSinDatoService;
use Illuminate\Console\Command;

/** #4441 (de #2098) — SOLO LECTURA: muestra de uniones R2 para que campo confirme. No aplica R2 ni escribe en la BD. */
class UnionesMuestraValidacionCommand extends Command
{
    protected $signature = 'mapared:uniones-muestra-validacion {--regla=R2 : regla a muestrear} {--n=10 : tamaño de la muestra (máx. 10)} {--csv= : archivo CSV (relativo = storage/app)}';

    protected $description = '#4441: muestra (solo lectura) de uniones sin dato para validar en campo, solo con códigos; no aplica R2.';

    public function handle(UnionesSinDatoService $svc): int
    {
        $regla = (string) $this->option('regla');
        $n = max(1, min(10, (int) $this->option('n')));
        $filas = array_values(array_filter($svc->diagnosticar()['filas'], fn ($f) => ($f['regla'] ?? null) === $regla));
        usort($filas, fn ($a, $b) => [$a['union_id'], $a['hilo_id']] <=> [$b['union_id'], $b['hilo_id']]);

        // Una sola fila por unión y, si se puede, de cajas distintas, para que campo visite sitios variados.
        $muestra = [];
        $uniones = [];
        $cajas = [];
        foreach ([true, false] as $soloCajaNueva) {
            foreach ($filas as $f) {
                if (count($muestra) >= $n) {
                    break 2;
                }
                $k = $f['union_id'].'|'.$f['hilo_id'];
                if (isset($uniones[$k]) || ($soloCajaNueva && isset($cajas[$f['caja_id']]))) {
                    continue;
                }
                $uniones[$k] = $cajas[$f['caja_id']] = true;
                $muestra[] = [
                    'union_id' => $f['union_id'],
                    'tipo_union' => $f['causa'],
                    'regla' => $f['regla'],
                    'caja_id' => $f['caja_id'],
                    'cable_id' => $f['cable_id'],
                    'hilo_id' => $f['hilo_id'],
                    'buffer' => $f['buffer'],
                    'hilo' => $f['hilo'],
                    'entrada' => $f['entrada'],
                    'confirmado_campo (si/no)' => '',
                    'observacion' => '',
                ];
            }
        }

        $this->table(['union_id', 'tipo', 'caja_id', 'cable_id', 'hilo_id', 'entrada'],
            array_map(fn ($m) => [$m['union_id'], $m['tipo_union'], $m['caja_id'], $m['cable_id'], $m['hilo_id'], $m['entrada']], $muestra));
        $this->info('Muestra '.$regla.': '.count($muestra).' filas (solo lectura; no se aplicó nada).');

        $ruta = (string) $this->option('csv');
        if ($ruta !== '') {
            if (! str_starts_with($ruta, '/')) {
                $ruta = storage_path('app/'.$ruta);
            }
            if (! is_dir(dirname($ruta)) && ! @mkdir(dirname($ruta), 0775, true)) {
                $this->error('No se pudo crear la carpeta de '.$ruta);

                return self::FAILURE;
            }
            $h = @fopen($ruta, 'w');
            if (! $h) {
                $this->error('No se pudo escribir '.$ruta);

                return self::FAILURE;
            }
            fputcsv($h, array_keys($muestra[0] ?? ['union_id' => 0, 'tipo_union' => 0, 'regla' => 0, 'caja_id' => 0, 'cable_id' => 0, 'hilo_id' => 0, 'buffer' => 0, 'hilo' => 0, 'entrada' => 0, 'confirmado_campo (si/no)' => 0, 'observacion' => 0]));
            foreach ($muestra as $m) {
                fputcsv($h, array_values($m));
            }
            fclose($h);
            $this->info('CSV: '.$ruta);
        }

        return self::SUCCESS;
    }
}
