<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * #1402 (M-S6) — Excel de material del site. #2719: libro de dos hojas, «Material» (el detalle con
 * fórmulas, MapaRedMaterialHoja) y «Resumen» (tarjetas, conectores, costo por rack, MapaRedMaterialResumen).
 * Recibe tal cual el resultado de MaterialSiteService::calcular().
 */
class MapaRedMaterialExport implements WithMultipleSheets
{
    public function __construct(private readonly array $material)
    {
    }

    public function sheets(): array
    {
        return [new MapaRedMaterialHoja($this->material), new MapaRedMaterialResumen($this->material)];
    }
}
