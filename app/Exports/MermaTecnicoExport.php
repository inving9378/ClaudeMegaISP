<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;

/** #2449 — hoja de merma por técnico. */
class MermaTecnicoExport implements FromArray, WithHeadings
{
    public function __construct(private readonly array $filas)
    {
    }

    public function headings(): array
    {
        return ['Técnico', 'Artículo', 'Unidad', 'Recibido', 'Consumido', 'Devuelto', 'Tiene hoy', 'Faltante anotado', 'Metros sugeridos', '% desvío'];
    }

    public function array(): array
    {
        return array_map(fn ($f) => [$f['tecnico'], $f['articulo'], $f['unidad'], $f['recibido'], $f['consumido'],
            $f['devuelto'], $f['tiene_hoy'], $f['faltante'], $f['sugerida'], $f['desvio_pct']], $this->filas);
    }
}
