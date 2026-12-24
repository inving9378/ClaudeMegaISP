<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Console\Concerns\ConCandadoProduccion;
use App\Modules\Addons\MapaRed\Services\RenumerarEntradasService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * #3276 (F2 de #3250) — renumera las entradas fijas de las cajas. Simula por defecto; --aplicar respalda (JSON) y
 * escribe en una transacción; --deshacer revierte el último respaldo. Fuera de dev exige el candado (#2461).
 * Los csv y el respaldo quedan en storage/app/mapared/renumerar (fuera del repo) y solo llevan ids, códigos y conteos.
 * Pasos para producción: docs/mapared/entradas-fijas-caja.md.
 */
class EntradasRenumerarCommand extends Command
{
    use ConCandadoProduccion;

    protected $signature = 'mapared:entradas-renumerar {--caja=* : solo estas cajas (id de capa)}
        {--aplicar : Escribe (sin esto solo simula)} {--deshacer : Revierte el último respaldo}
        {--confirmar-produccion= : fuera de dev, la frase de confirmación del candado}';

    protected $description = 'Renumera las entradas de las cajas según por dónde llega la luz (simula por defecto).';

    public function tablasQueEscribe(): array
    {
        return ['mapared_layers_routes', 'mapared_fibers_cut', 'mapared_devices_ports_connections', 'mapared_historial'];
    }

    public function handle(RenumerarEntradasService $servicio): int
    {
        if ($this->option('aplicar') && $this->option('deshacer')) {
            $this->error('Usa --aplicar o --deshacer, no los dos.');

            return self::FAILURE;
        }
        if (($this->option('aplicar') || $this->option('deshacer')) && ! $this->abrirCandado()) {
            return self::FAILURE;
        }

        return $this->option('deshacer') ? $this->deshacer($servicio) : $this->renumerar($servicio);
    }

    private function renumerar(RenumerarEntradasService $servicio): int
    {
        $cajas = array_map('intval', (array) $this->option('caja')) ?: $servicio->cajas();
        $cambian = $revisar = [];
        foreach ($cajas as $caja) {
            $plan = $servicio->plan($caja);
            if ($plan['estado'] === 'cambia') {
                $cambian[$caja] = $plan;
            } elseif ($plan['estado'] === 'revisar') {
                $revisar[$caja] = $plan['motivo'];
            }
        }
        $aplicar = (bool) $this->option('aplicar');
        $sello = now()->format('Ymd-His');
        $fallidas = 0;
        if ($aplicar && $cambian) {
            $respaldo = $this->dir()."/respaldo-$sello.json";
            // Todo o nada; el respaldo queda escrito antes de confirmar. Una caja que falle se deshace sola.
            DB::transaction(function () use ($servicio, &$cambian, &$revisar, &$fallidas, $respaldo) {
                $hechas = [];
                foreach ($cambian as $caja => $plan) {
                    try {
                        $hechas[] = $servicio->aplicar($plan);
                    } catch (\Throwable $e) {
                        report($e);
                        $revisar[$caja] = 'no se pudo aplicar ('.class_basename($e).')';
                        unset($cambian[$caja]);
                        $fallidas++;
                    }
                }
                if (file_put_contents($respaldo, json_encode(['creado' => now()->toIso8601String(), 'cajas' => $hechas])) === false) {
                    throw new \RuntimeException('No se pudo guardar el respaldo.');
                }
            });
            $this->bitacoraCandado(['cajas' => count($cambian), 'respaldo_propio' => $respaldo]);
        }

        $filas = [];
        foreach ($cambian as $caja => $plan) {
            foreach ($plan['cambios'] as $id => $c) {
                $filas[] = [$caja, $id, $c['cable'], $c['antes'], $c['despues'], 'renumerada'];
            }
            foreach ($plan['unidas'] as $sobra => $queda) {
                $filas[] = [$caja, $sobra, '', '', '', "unida a la fila $queda"];
            }
        }
        $csvCambios = $this->csv("cambios-$sello", ['caja_id', 'fila_id', 'cable_id', 'antes', 'despues', 'accion'], $filas);
        $csvRevisar = $this->csv("revisar-$sello", ['caja_id', 'motivo'], array_map(fn ($c, $m) => [$c, $m], array_keys($revisar), $revisar));

        $this->line($aplicar ? 'APLICADO' : 'SIMULACIÓN (usa --aplicar para escribir)');
        $this->line('  cajas revisadas: '.count($cajas).' · '.($aplicar ? 'cambiadas' : 'por cambiar').': '.count($cambian)
            .' · sin cambios: '.(count($cajas) - count($cambian) - count($revisar)).' · a revisar a mano: '.count($revisar));
        foreach (array_count_values($revisar) as $motivo => $n) {
            $this->line("    $n × $motivo");
        }
        $this->line("  cambios: $csvCambios");
        $this->line("  revisar a mano: $csvRevisar");
        if ($aplicar && $cambian) {
            $this->line('  Para revertir: php artisan mapared:entradas-renumerar --deshacer');
        }

        return $fallidas ? self::FAILURE : self::SUCCESS;
    }

    private function deshacer(RenumerarEntradasService $servicio): int
    {
        $archivos = glob($this->dir().'/respaldo-*.json') ?: [];
        sort($archivos);
        $archivo = end($archivos);
        $r = $archivo ? json_decode((string) file_get_contents($archivo), true) : null;
        if (! is_array($r) || ! isset($r['cajas'])) {
            $this->error($archivo ? 'El respaldo está dañado: '.basename($archivo) : 'No hay respaldo que revertir.');

            return self::FAILURE;
        }
        $omitidas = DB::transaction(fn () => array_sum(array_map(fn ($c) => $servicio->revertir($c), array_reverse($r['cajas']))));
        rename($archivo, $archivo.'.deshecho');
        $this->bitacoraCandado(['cajas' => count($r['cajas']), 'reversa_de' => $archivo]);
        $this->line('DESHECHO: '.count($r['cajas']).' caja(s) desde '.$archivo);
        if ($omitidas) {
            $this->warn("$omitidas referencia(s) cambiaron después de aplicar y no se pisaron.");
        }

        return self::SUCCESS;
    }

    private function csv(string $nombre, array $encabezado, array $filas): string
    {
        $ruta = $this->dir()."/$nombre.csv";
        $f = fopen($ruta, 'w');
        foreach (array_merge([$encabezado], $filas) as $fila) {
            fputcsv($f, $fila);
        }
        fclose($f);

        return $ruta;
    }

    private function dir(): string
    {
        // Carpeta configurable para que las pruebas usen una propia y nunca toquen el respaldo real.
        $d = (string) config('mapared.renumerar_dir', storage_path('app/mapared/renumerar'));
        if (! is_dir($d)) {
            mkdir($d, 0775, true);
        }

        return $d;
    }
}
