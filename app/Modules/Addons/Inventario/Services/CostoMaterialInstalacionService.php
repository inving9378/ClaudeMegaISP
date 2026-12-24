<?php

namespace App\Modules\Addons\Inventario\Services;

use Illuminate\Support\Facades\DB;

/**
 * #2494 (6c de #2488) — costo de material por instalación, solo lectura. Por renglón del checklist de la orden:
 * parte de plantilla = min(usada, consumo_sugerido), excedente = usada - sugerido (si lo hay), valuados con el
 * costo vigente a la fecha del movimiento (#2492). Sin costo registrado → «sin costo», sin backfill.
 * No escribe nada ni toca contabilidad, facturación o nómina.
 */
class CostoMaterialInstalacionService
{
    public function __construct(private CostoUnitarioService $costos) {}

    public function deOrden(int $tareaId): array
    {
        $filas = DB::table('talento_work_order_checklist_items')
            ->where('tarea_id', $tareaId)->whereNotNull('inventory_item_id')->whereNotNull('cantidad_usada')
            ->where('cantidad_usada', '>', 0)->orderBy('sort_order')->get();

        $lineas = [];
        $plantilla = 0.0;
        $excedente = 0.0;
        $sinCosto = 0;
        $vigentes = $this->costos->costosVigentesA(
            $filas->map(fn ($f) => [(int) $f->inventory_item_id, $f->custodia_at ?? $f->checked_at ?? null])->all()
        );
        foreach ($filas as $i => $f) {
            $usada = (float) $f->cantidad_usada;
            $sug = $f->consumo_sugerido !== null ? (float) $f->consumo_sugerido : $usada;
            $cPlantilla = min($usada, $sug);
            $cExced = max(0.0, $usada - $sug);
            $c = $vigentes[$i] ?? null;
            $linea = [
                'inventory_item_id' => (int) $f->inventory_item_id, 'articulo' => $f->label, 'unidad' => $f->unidad,
                'cantidad_plantilla' => $cPlantilla, 'cantidad_excedente' => $cExced,
                'costo_unitario' => $c['costo'] ?? null, 'costo_plantilla' => null, 'costo_excedente' => null,
                'excedente_motivo' => $f->excedente_motivo ?? null,
            ];
            if ($c) {
                $linea['costo_plantilla'] = round($cPlantilla * $c['costo'], 2);
                $linea['costo_excedente'] = round($cExced * $c['costo'], 2);
                $plantilla += $linea['costo_plantilla'];
                $excedente += $linea['costo_excedente'];
            } else {
                $sinCosto++;
            }
            $lineas[] = $linea;
        }

        return [
            'tarea_id' => $tareaId, 'lineas' => $lineas, 'sin_costo' => $sinCosto,
            'costo_plantilla' => round($plantilla, 2), 'costo_excedente' => round($excedente, 2),
            'costo_total' => round($plantilla + $excedente, 2),
        ];
    }
}
