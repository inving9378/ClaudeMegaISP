<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Services\ReclasificarProyectosARedService;
use Illuminate\Console\Command;

/**
 * #3446 (de #3376) — dry-run comparativo del flag «clave con distrito». SOLO LECTURA: corre
 * ReclasificarProyectosARedService::analizar() con el flag apagado y encendido (en memoria, sin tocar .env)
 * y muestra en tabla qué cambia. Sirve para decidir con datos si se enciende el flag; no escribe nada.
 */
class CompararClaveConDistritoCommand extends Command
{
    protected $signature = 'mapared:comparar-clave-con-distrito {--csv= : nombre de archivo bajo storage/app/reclasificacion-mapared/ con los ids que cambian}';

    protected $description = '#3446: compara criterio anterior vs clave distrito+zona+caja (dry-run, no escribe).';

    public function handle(ReclasificarProyectosARedService $svc): int
    {
        $original = config('mapared.ligar_nomenclatura_clave_con_distrito');
        try {
            config(['mapared.ligar_nomenclatura_clave_con_distrito' => false]);
            $viejo = $svc->analizar();
            config(['mapared.ligar_nomenclatura_clave_con_distrito' => true]);
            $nuevo = $svc->analizar();
        } finally {
            config(['mapared.ligar_nomenclatura_clave_con_distrito' => $original]);
        }

        $filas = [
            ['Pasan a Red', count($viejo['mover']), count($nuevo['mover'])],
            ['Quedan por pendiente', count($viejo['quedan_pendiente']), count($nuevo['quedan_pendiente'])],
        ];
        foreach (array_keys($viejo['ambiguos']) as $k) {
            $filas[] = ['Ambiguos: '.$k, count($viejo['ambiguos'][$k]), count($nuevo['ambiguos'][$k])];
        }
        foreach ($viejo['clientes'] as $k => $v) {
            if ($k[0] !== '_') {
                $filas[] = ['Clientes: '.$k, $v, $nuevo['clientes'][$k] ?? '-'];
            }
        }
        $this->table(['Concepto', 'Flag apagado (hoy)', 'Flag encendido (nuevo)'], $filas);

        $ganan = array_values(array_diff($nuevo['mover'], $viejo['mover']));
        $pierden = array_values(array_diff($viejo['mover'], $nuevo['mover']));
        $this->line('Cajas que el flag DESAMBIGUA (pasarían a Red): '.count($ganan).' · que dejarían de pasar: '.count($pierden));

        if ($csv = $this->option('csv')) {
            $dir = storage_path('app/reclasificacion-mapared');
            @mkdir($dir, 0775, true);
            $fh = fopen($dir.'/'.basename($csv), 'w');
            fputcsv($fh, ['cambio', 'caja_id']);
            foreach ($ganan as $id) {
                fputcsv($fh, ['pasaria_a_red', $id]);
            }
            foreach ($pierden as $id) {
                fputcsv($fh, ['dejaria_de_pasar', $id]);
            }
            fclose($fh);
            $this->line('CSV: '.$dir.'/'.basename($csv));
        }

        return self::SUCCESS;
    }
}
