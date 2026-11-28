<?php

namespace App\Modules\Addons\Roadmap\Services\Control;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/** #2203 — libro Excel de la exportación. */
class LibroExportado implements WithMultipleSheets
{
    /** @param HojaExportada[] $hojas */
    public function __construct(private readonly array $hojas)
    {
    }

    public function sheets(): array
    {
        return $this->hojas;
    }
}
