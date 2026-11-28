<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;

/** #1402 (M-S6) — hoja de material del site (estimación con los precios capturados). */
class MapaRedMaterialExport implements FromArray, WithHeadings
{
    public function __construct(private readonly array $material)
    {
    }

    public function headings(): array
    {
        return ['Categoría', 'Concepto', 'Unidad', 'Cantidad', 'Precio unitario (MXN)', 'Subtotal (MXN)'];
    }

    public function array(): array
    {
        $m = $this->material;
        $filas = array_map(fn ($l) => [
            $l['categoria'], $l['concepto'], $l['unidad'], $l['cantidad'],
            $l['sin_precio'] ? 'sin precio' : $l['precio_unitario'], $l['sin_precio'] ? 'sin precio' : $l['subtotal'],
        ], $m['lineas']);
        $filas[] = ['', '', '', '', 'Subtotal', $m['subtotal']];
        $filas[] = ['', '', '', '', 'IVA ' . $m['ajustes']['iva_pct'] . ' %', $m['iva']];
        $filas[] = ['', '', '', '', 'Total', $m['total']];
        $filas[] = ['Estimación con los precios capturados'];

        return $filas;
    }
}
