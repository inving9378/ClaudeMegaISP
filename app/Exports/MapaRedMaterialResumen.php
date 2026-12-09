<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;

/**
 * #2719 — hoja «Resumen» del Excel de Material del site: las tarjetas, conectores por tipo, costo por
 * rack/comunes y el aviso de extremos sin tipo de conector, como en la pestaña Material
 * (MaterialSite.vue). Solo presentación: los números salen de MaterialSiteService::calcular().
 */
class MapaRedMaterialResumen implements FromArray, ShouldAutoSize, WithEvents, WithTitle, WithStrictNullComparison
{
    private const DINERO = '#,##0.00';
    private const DECIMAL = '#,##0.00';
    private const ENTERO = '#,##0';

    /** Filas (1-based) de encabezado de sección y formato por celda, se llenan en array(). */
    private array $encabezados = [];
    private array $formatos = [];
    private ?int $filaAviso = null;

    public function __construct(private readonly array $material)
    {
    }

    public function title(): string
    {
        return 'Resumen';
    }

    public function array(): array
    {
        $m = $this->material;
        $k = $m['kpis'] ?? [];
        $filas = [];
        $agrega = function (array $fila, array $formatos = []) use (&$filas) {
            $filas[] = $fila;
            foreach ($formatos as $col => $fmt) {
                $this->formatos[$col . count($filas)] = $fmt;
            }
        };
        $encabezado = function (array $fila) use (&$filas) {
            $filas[] = $fila;
            $this->encabezados[] = count($filas);
        };

        $encabezado(['Indicador', 'Valor']);
        $agrega(['Conexiones', (int) ($k['conexiones'] ?? 0)], ['B' => self::ENTERO]);
        $agrega(['Metros de cable', round((float) ($k['metros'] ?? 0), 2)], ['B' => self::DECIMAL]);
        $agrega(['Conectores', (int) ($k['conectores'] ?? 0)], ['B' => self::ENTERO]);
        $agrega(['Total con IVA (MXN)', round((float) ($k['total_con_iva'] ?? 0), 2)], ['B' => self::DINERO]);

        $filas[] = [""]; // separador (un [] vacío se descarta y corre las filas)
        $encabezado(['Conectores por tipo', 'Cantidad']);
        foreach ($m['conectores_por_tipo'] ?? [] as $tipo => $n) {
            $agrega([$tipo, (int) $n], ['B' => self::ENTERO]);
        }

        $filas[] = [""]; // separador (un [] vacío se descarta y corre las filas)
        $encabezado(['Costo por rack y comunes', 'Conexiones', 'Costo (MXN)']);
        foreach ($m['por_rack'] ?? [] as $r) {
            $agrega([$r['nombre'], (int) ($r['conexiones'] ?? 0), round((float) ($r['costo'] ?? 0), 2)], ['B' => self::ENTERO, 'C' => self::DINERO]);
        }

        $sinTipo = (int) ($m['avisos']['puertos_sin_tipo_conector'] ?? 0);
        if ($sinTipo > 0) {
            $filas[] = [""]; // separador (un [] vacío se descarta y corre las filas)
            // Mismo texto que el aviso de la pestaña (MaterialSite.vue → avisos).
            $filas[] = ["{$sinTipo} extremo(s) con puerto sin tipo de conector."];
            $this->filaAviso = count($filas);
        }

        return $filas;
    }

    public function registerEvents(): array
    {
        return [AfterSheet::class => function (AfterSheet $e) {
            $s = $e->sheet->getDelegate();
            foreach ($this->encabezados as $r) {
                $s->getStyle("A{$r}:C{$r}")->applyFromArray([
                    'font' => ['bold' => true],
                    'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'E3F0FC']],
                ]);
            }
            foreach ($this->formatos as $celda => $fmt) {
                $s->getStyle($celda)->getNumberFormat()->setFormatCode($fmt);
            }
            if ($this->filaAviso) {
                // Combinada A:C para que el autoajuste no ensanche la columna de rótulos.
                $s->mergeCells("A{$this->filaAviso}:C{$this->filaAviso}");
                $s->getStyle("A{$this->filaAviso}")->getFont()->setBold(true)->getColor()->setRGB('C2410C');
            }
        }];
    }
}
