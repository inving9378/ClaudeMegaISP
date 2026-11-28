<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Services\ReclasificarProyectosARedService;
use App\Modules\Addons\MapaRed\Support\NomenclaturaCaja;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * #1972 (Nomenclatura 5/6, 2/2) — PLAN de SOLO LECTURA: qué cajas `service_box` pasarían de Proyectos a Red
 * (#1930) porque los clientes con nomenclatura caen en la clase «solo_proyectos» (una única caja candidata y
 * está en Proyectos). No escribe nada, no toca nomenclatura y NO tiene opción de aplicar: aplicar es decisión
 * de Irving (nivel B) y se haría con `mapared:reclasificar-proyectos-a-red` / ClasificacionCapaService.
 *
 * La clasificación replica la de `mapared:conciliar-nomenclatura` (#1932): clave Z#C#, distrito solo filtra
 * cuando ambas partes lo traen, variante `W` = normalización agresiva (ambiguo).
 * Salida: conteos e ids de caja; el CSV (storage/app/conciliacion-nomenclatura/) lleva solo ids, sin datos de clientes.
 */
class SoloProyectosARedPlanCommand extends Command
{
    protected $signature = 'mapared:solo-proyectos-plan {--csv= : nombre de archivo CSV (storage/app/conciliacion-nomenclatura/)}';

    protected $description = '#1972: plan (solo lectura, sin aplicar) de las cajas de la clase solo_proyectos que pasarían a Red (#1930).';

    /** @return array{0:?string,1:?string,2:bool} ver NomenclaturaCaja::leer (#2072) */
    public static function claveDe(?string $texto): array
    {
        return NomenclaturaCaja::leer($texto);
    }

    public function handle(): int
    {
        $cajas = [];
        DB::table('mapared_layers')->where('dialog', 'service_box')->orderBy('id')
            ->select('id', 'classification', 'nombre_gen', 'text', 'data')
            ->chunkById(2000, function ($rows) use (&$cajas) {
                foreach ($rows as $r) {
                    $d = json_decode((string) $r->data, true) ?: [];
                    [$dist, $clave] = self::claveDe($r->nombre_gen);
                    if (! $clave && isset($d['zona'], $d['caja'])) {
                        $clave = 'Z'.(int) $d['zona'].'C'.(int) $d['caja'];
                    }
                    if (! $clave) {
                        continue;
                    }
                    $dist = $d['distrito'] ?? $dist;
                    $cajas[$clave][] = [
                        'id' => (int) $r->id,
                        'red' => $r->classification === 'network',
                        'dist' => $dist !== null ? (string) (int) $dist : null,
                        'pendiente' => ReclasificarProyectosARedService::esPendiente($r->nombre_gen, $r->text, $d['name'] ?? null),
                    ];
                }
            });

        $cat = DB::table('nomenclatures')->pluck('name', 'id');
        $porCaja = []; // id caja => [clientes, pendiente]
        $clientes = 0;
        $pen = 0;

        DB::table('client_additional_information')->whereNull('deleted_at')->orderBy('id')
            ->select('id', 'box_nomenclator')
            ->chunkById(2000, function ($rows) use (&$porCaja, &$clientes, &$pen, $cat, $cajas) {
                foreach ($rows as $r) {
                    $valor = trim((string) $r->box_nomenclator);
                    $nombre = $valor === '' ? null : ($cat[(int) $valor] ?? null);
                    if ($nombre === null) {
                        continue;
                    }
                    [$dist, $clave, $agresiva] = self::claveDe($nombre);
                    if (! $clave) {
                        continue;
                    }
                    $cand = array_values(array_filter($cajas[$clave] ?? [], fn ($c) => $dist === null || $c['dist'] === null || $c['dist'] === (string) (int) $dist));
                    if (count($cand) !== 1 || $cand[0]['red']) {
                        continue; // solo_proyectos = exactamente una candidata y en Proyectos
                    }
                    $c = $cand[0];
                    $porCaja[$c['id']]['clientes'] = ($porCaja[$c['id']]['clientes'] ?? 0) + 1;
                    $porCaja[$c['id']]['pendiente'] = $c['pendiente'];
                    $porCaja[$c['id']]['agresiva'] = $agresiva;
                    $clientes++;
                    $pen += $c['pendiente'] ? 1 : 0;
                }
            });

        ksort($porCaja);
        $pasarian = array_filter($porCaja, fn ($c) => ! $c['pendiente'] && ! $c['agresiva']);
        $revisar = array_filter($porCaja, fn ($c) => $c['pendiente'] || $c['agresiva']);
        $nCli = fn (array $a) => array_sum(array_column($a, 'clientes'));

        $this->info('== Plan solo_proyectos → Red (#1972, solo lectura, SIN aplicar) ==');
        $this->line("Clientes en la clase solo_proyectos: {$clientes} · cajas distintas: ".count($porCaja));
        $this->line('Cajas que pasarían a Red: '.count($pasarian).' (clientes que quedarían habilitados: '.$nCli($pasarian).')');
        $this->line('Cajas a revisar antes (marcadas PEN o por normalización W): '.count($revisar).' (clientes: '.$nCli($revisar).')');
        $this->line('Ids de las primeras 20 que pasarían: '.implode(',', array_slice(array_keys($pasarian), 0, 20)));
        $this->comment('Sin escrituras. Aplicar es decisión de Irving (nivel B): mapared:reclasificar-proyectos-a-red --aplicar.');

        if ($this->option('csv')) {
            $dir = storage_path('app/conciliacion-nomenclatura');
            if (! is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
            $ruta = $dir.'/'.basename((string) $this->option('csv'));
            $fh = fopen($ruta, 'w');
            fputcsv($fh, ['caja_id', 'clientes', 'accion_propuesta']);
            foreach ($porCaja as $id => $c) {
                fputcsv($fh, [$id, $c['clientes'], ($c['pendiente'] || $c['agresiva']) ? 'revisar' : 'pasar_a_red']);
            }
            fclose($fh);
            $this->line("Detalle: {$ruta}");
        }

        return self::SUCCESS;
    }
}
