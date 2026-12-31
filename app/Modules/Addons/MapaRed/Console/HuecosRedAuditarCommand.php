<?php

namespace App\Modules\Addons\MapaRed\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * #3195 — SOLO LECTURA. Huecos de la red que no cubre mapared:uniones-sin-dato (#2056, tramos «sin dato»):
 * cajas sin enlazar (sin entradas, o ninguna con ruta) y entradas con buffer incompleto.
 * CSV con ids fijos (caja, entrada, motivo); sin nombres de clientes. No corrige nada.
 */
class HuecosRedAuditarCommand extends Command
{
    protected $signature = 'mapared:huecos-red {--csv= : archivo CSV (relativo = storage/app)}';

    protected $description = '#3195: lista (solo lectura) cajas sin enlazar y entradas con buffer incompleto. No toca datos.';

    public function handle(): int
    {
        $filas = $this->huecos();

        $this->table(['caja_id', 'entrada_id', 'motivo', 'detalle'], $filas);
        $this->info('Huecos: '.count($filas));

        if ($csv = $this->option('csv')) {
            $ruta = str_starts_with($csv, '/') ? $csv : storage_path('app/'.$csv);
            $fh = fopen($ruta, 'w');
            fputcsv($fh, ['caja_id', 'entrada_id', 'motivo', 'detalle']);
            foreach ($filas as $f) {
                fputcsv($fh, $f);
            }
            fclose($fh);
            $this->info("CSV: $ruta");
        }

        return self::SUCCESS;
    }

    /** @return array<int, array{0:int,1:?int,2:string,3:string}> */
    public function huecos(): array
    {
        $filas = [];
        $cajas = DB::table('mapared_layers')->whereIn('dialog', ['service_box', 'junction_box'])->where('type', 'marker')->pluck('id');
        $entradas = DB::table('mapared_caja_entradas')->whereIn('layer_id', $cajas)->get(['id', 'layer_id', 'ruta_id'])->groupBy('layer_id');

        foreach ($cajas as $caja) {
            $es = $entradas->get($caja, collect());
            if ($es->isEmpty()) {
                $filas[] = [$caja, null, 'caja_sin_entradas', ''];
            } elseif ($es->whereNotNull('ruta_id')->isEmpty()) {
                $filas[] = [$caja, null, 'caja_sin_ruta', $es->count().' entradas sin ruta'];
            }
        }

        // Entrada con ruta: sin hilos, o buffers con distinta cantidad de hilos que el buffer más completo.
        $conteo = DB::table('mapared_caja_hilos as h')->leftJoin('mapared_fibers as f', 'f.id', '=', 'h.fiber_id')
            ->whereIn('h.layer_id', $cajas)->groupBy('h.entrada_id', 'f.buffer')
            ->get(['h.entrada_id', 'f.buffer', DB::raw('count(*) as n')])->groupBy('entrada_id');

        foreach ($entradas as $caja => $es) {
            foreach ($es->whereNotNull('ruta_id') as $e) {
                $bs = $conteo->get($e->id, collect());
                if ($bs->isEmpty()) {
                    $filas[] = [$caja, $e->id, 'entrada_sin_hilos', ''];
                    continue;
                }
                $max = $bs->max('n');
                $cortos = $bs->filter(fn ($b) => $b->n < $max)->map(fn ($b) => 'buffer '.($b->buffer ?? '?').': '.$b->n.'/'.$max);
                if ($cortos->isNotEmpty()) {
                    $filas[] = [$caja, $e->id, 'buffer_incompleto', $cortos->implode('; ')];
                }
            }
        }

        return $filas;
    }
}
