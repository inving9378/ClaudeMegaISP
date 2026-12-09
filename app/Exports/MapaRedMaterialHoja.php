<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * #1402 (M-S6) — hoja de material del site (estimación con los precios capturados).
 * #2718 — rótulos de pantalla, formato MXN, fórmulas en subtotales/IVA/total, anchos, filtro y
 * encabezado fijo. Solo presentación: los números salen de MaterialSiteService::calcular().
 * #2719 — es la hoja «Material» del libro MapaRedMaterialExport (la otra es «Resumen»).
 */
class MapaRedMaterialHoja implements FromArray, WithHeadings, ShouldAutoSize, WithStyles, WithEvents, WithTitle
{
    /** Mismo rótulo que la pestaña Material (MaterialSite.vue → categorias). */
    public const CATEGORIAS = [
        'pigtails_empalmes' => 'Pigtails y empalmes',
        'latiguillos' => 'Latiguillos y cable',
        'conectores_transceivers' => 'Conectores y transceivers',
        'rack_canalizacion' => 'Rack y canalización',
    ];

    private const DINERO = '#,##0.00';
    private const ENTERO = '#,##0';
    private const DECIMAL = '#,##0.00';

    public function __construct(private readonly array $material)
    {
    }

    public function title(): string
    {
        return 'Material';
    }

    public function headings(): array
    {
        return ['Categoría', 'Concepto', 'Unidad', 'Cantidad', 'Precio unitario (MXN)', 'Subtotal (MXN)', 'Nota'];
    }

    private function n(): int
    {
        return count($this->material['lineas']);
    }

    /** Fila (1-based) del renglón de totales: subtotal, tasa, IVA, total. */
    private function filaTotales(): array
    {
        $sub = $this->n() + 2;

        return ['sub' => $sub, 'tasa' => $sub + 1, 'iva' => $sub + 2, 'total' => $sub + 3];
    }

    public function array(): array
    {
        $m = $this->material;
        $filas = [];
        foreach (array_values($m['lineas']) as $i => $l) {
            $r = $i + 2;
            $filas[] = [
                self::CATEGORIAS[$l['categoria']] ?? $l['categoria'],
                $l['concepto'],
                $l['unidad'],
                $l['cantidad'] ?? 0,
                $l['sin_precio'] ? null : $l['precio_unitario'],
                // Misma regla que el servicio: importe = round(cantidad × precio, 2); sin precio → 0.
                $l['sin_precio'] ? 0 : "=ROUND(D{$r}*E{$r},2)",
                $l['sin_precio'] ? 'sin precio' : '',
            ];
        }
        $t = $this->filaTotales();
        $ultima = $this->n() + 1;
        $filas[] = ['', '', '', '', 'Subtotal (MXN)', $this->n() > 0 ? "=SUM(F2:F{$ultima})" : 0];
        $filas[] = ['', '', '', '', 'Tasa IVA (%)', (float) $m['ajustes']['iva_pct']];
        $filas[] = ['', '', '', '', 'IVA (MXN)', "=ROUND(F{$t['sub']}*F{$t['tasa']}/100,2)"];
        $filas[] = ['', '', '', '', 'Total (MXN)', "=F{$t['sub']}+F{$t['iva']}"];
        $filas[] = ['Estimación con los precios capturados'];
        $sinTipo = (int) ($m['avisos']['puertos_sin_tipo_conector'] ?? 0);
        if ($sinTipo > 0) {
            $filas[] = ["Estimado incompleto: {$sinTipo} extremo(s) sin tipo de conector, faltan conectores en el total"];
        }

        return $filas;
    }

    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true], 'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'E3F0FC']]]];
    }

    public function registerEvents(): array
    {
        return [AfterSheet::class => function (AfterSheet $e) {
            $s = $e->sheet->getDelegate();
            $ultima = $this->n() + 1;
            foreach (array_values($this->material['lineas']) as $i => $l) {
                $r = $i + 2;
                $s->getStyle("D{$r}")->getNumberFormat()->setFormatCode($l['unidad'] === 'metro' ? self::DECIMAL : self::ENTERO);
            }
            if ($this->n() > 0) {
                $s->getStyle("E2:F{$ultima}")->getNumberFormat()->setFormatCode(self::DINERO);
            }
            $t = $this->filaTotales();
            foreach (['sub', 'iva', 'total'] as $k) {
                $s->getStyle("F{$t[$k]}")->getNumberFormat()->setFormatCode(self::DINERO);
            }
            $s->getStyle("E{$t['sub']}:F{$t['total']}")->getFont()->setBold(true);
            $s->freezePane('A2');
            $s->setAutoFilter("A1:G{$ultima}");
            // Notas combinadas A:G para que el autoajuste no ensanche la columna Categoría.
            $s->mergeCells('A' . ($t['total'] + 1) . ':G' . ($t['total'] + 1));
            if (($this->material['avisos']['puertos_sin_tipo_conector'] ?? 0) > 0) {
                $s->mergeCells('A' . ($t['total'] + 2) . ':G' . ($t['total'] + 2));
                $s->getStyle('A' . ($t['total'] + 2))->getFont()->setBold(true)->getColor()->setRGB('C2410C');
            }
        }];
    }
}
