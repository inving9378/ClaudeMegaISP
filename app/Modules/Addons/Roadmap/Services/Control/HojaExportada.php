<?php

namespace App\Modules\Addons\Roadmap\Services\Control;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomCsvSettings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;

/** #2203 — una hoja; comparación estricta para que un 0 no salga como celda vacía; CSV con BOM por los acentos. */
class HojaExportada implements FromArray, WithTitle, WithStrictNullComparison, WithCustomCsvSettings
{
    public function __construct(private readonly string $titulo, private readonly array $filas)
    {
    }

    public function getCsvSettings(): array
    {
        return ['use_bom' => true];
    }

    public function title(): string
    {
        return $this->titulo;
    }

    public function array(): array
    {
        return $this->filas;
    }
}
