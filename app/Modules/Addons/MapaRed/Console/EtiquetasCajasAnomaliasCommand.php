<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Services\EtiquetaCajaService;
use App\Modules\Addons\MapaRed\Support\EtiquetaCaja;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** #3366 — reporte de solo lectura de las cajas cuya etiqueta distrito-zona-caja sale incompleta o dudosa. */
class EtiquetasCajasAnomaliasCommand extends Command
{
    protected $signature = 'mapared:etiquetas-cajas-anomalias {--ids=20 : cuántos ids listar por anomalía (0 = todos)}';

    protected $description = '#3366: cuenta las cajas de clientes con etiqueta incompleta o repetida. Solo lectura.';

    public function handle(EtiquetaCajaService $svc): int
    {
        $anomalias = array_fill_keys(['sin_distrito', 'sin_zona', 'sin_caja', 'variante_w', 'distrito_contradictorio', 'etiqueta_repetida'], []);
        $porEtiqueta = [];
        $total = 0;
        $filas = DB::table('mapared_layers')->where('dialog', 'service_box')
            ->select('id', 'project_id', 'nombre_gen', 'data')->orderBy('id')->cursor();
        foreach ($filas as $f) {
            $total++;
            $p = $svc->partes($f);
            foreach (['distrito', 'zona', 'caja'] as $k) {
                if ($p[$k] === null) {
                    $anomalias["sin_{$k}"][] = $f->id;
                }
            }
            if ($p['agresiva']) {
                $anomalias['variante_w'][] = $f->id;
            }
            if ($p['distrito_contradictorio']) {
                $anomalias['distrito_contradictorio'][] = $f->id;
            }
            if ($p['distrito'] !== null && $p['zona'] !== null && $p['caja'] !== null) {
                $porEtiqueta[EtiquetaCaja::formato($p['distrito'], $p['zona'], $p['caja'])][] = $f->id;
            }
        }
        foreach ($porEtiqueta as $ids) {
            if (count($ids) > 1) {
                array_push($anomalias['etiqueta_repetida'], ...$ids);
            }
        }

        $limite = max(0, (int) $this->option('ids'));
        $this->line("Cajas de clientes revisadas: {$total}");
        $this->table(['Anomalía', 'Cajas', 'Ids'], collect($anomalias)->map(fn ($ids, $k) => [
            $k, count($ids), implode(', ', $limite ? array_slice($ids, 0, $limite) : $ids).($limite && count($ids) > $limite ? ' …' : ''),
        ])->values()->all());

        return self::SUCCESS;
    }
}
