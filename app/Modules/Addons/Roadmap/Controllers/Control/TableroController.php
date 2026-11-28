<?php

namespace App\Modules\Addons\Roadmap\Controllers\Control;

use App\Modules\Addons\Roadmap\Models\DevctlComponent;
use App\Modules\Addons\Roadmap\Services\Control\ExportacionTablero;
use App\Modules\Addons\Roadmap\Services\Control\HojaExportada;
use App\Modules\Addons\Roadmap\Services\Control\LibroExportado;
use App\Modules\Addons\Roadmap\Services\Control\TableroControl;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Excel as Formato;
use Maatwebsite\Excel\Facades\Excel;

/** #2203 — resumen ejecutivo, matriz de madurez y exportación (solo lectura). */
class TableroController extends ControlController
{
    private const VER = 'roadmap.control.view';

    private const EXPORTAR = 'roadmap.control.exportar';

    // GET /api/roadmap/control/tablero/resumen
    public function resumen(Request $request, TableroControl $tablero): JsonResponse
    {
        $this->exigir(self::VER);

        return response()->json(['ok' => true] + $tablero->resumen() + [
            'puede' => ['exportar' => $request->user()->can(self::EXPORTAR)],
        ]);
    }

    // GET /api/roadmap/control/tablero/matriz
    public function matriz(Request $request, TableroControl $tablero): JsonResponse
    {
        $this->exigir(self::VER);

        $f = $request->validate($this->reglas() + [
            'page'       => ['nullable', 'integer', 'min:1'],
            'por_pagina' => ['nullable', 'integer', 'between:10,100'],
        ]);
        $datos = $tablero->datos();
        $filas = $tablero->filtrar($datos['filas'], $f);
        $porPagina = (int) ($f['por_pagina'] ?? 25);
        $paginas = max(1, (int) ceil(count($filas) / $porPagina));
        $pagina = (int) ($f['page'] ?? 1);

        return response()->json([
            'ok'               => true,
            'metodologia'      => $datos['metodologia'],
            'inventario_vacio' => $datos['filas'] === [],
            'filas'            => array_slice($filas, ($pagina - 1) * $porPagina, $porPagina),
            'paginacion'       => [
                'pagina' => $pagina, 'por_pagina' => $porPagina, 'total' => count($filas), 'paginas' => $paginas,
            ],
            'puede'            => ['exportar' => $request->user()->can(self::EXPORTAR)],
        ]);
    }

    // GET /api/roadmap/control/tablero/matriz/{id}/{dimension}
    public function celda(int $id, string $dimension, TableroControl $tablero): JsonResponse
    {
        $this->exigir(self::VER);

        $c = DevctlComponent::query()->findOrFail($id);
        $celda = $tablero->celda($c, $dimension);
        abort_if($celda === null, 404, 'Esa dimensión no está en la metodología activa.');

        return response()->json(['ok' => true, 'componente' => ['id' => $c->id, 'nombre' => $c->nombre]] + $celda);
    }

    // GET /api/roadmap/control/exportar?formato=xlsx|csv  (+ los filtros de la matriz)
    public function exportar(Request $request, TableroControl $tablero, ExportacionTablero $exportacion)
    {
        $this->exigir(self::VER);
        $this->authorize(self::EXPORTAR);

        $f = $request->validate($this->reglas() + ['formato' => ['required', Rule::in(['xlsx', 'csv'])]]);
        $datos = $tablero->datosConDetalle($f);
        $matriz = new HojaExportada('Matriz', $exportacion->matriz($datos));
        $nombre = 'control-desarrollo-' . now()->format('Ymd-Hi') . '.' . $f['formato'];

        // CSV admite una sola hoja: la matriz. El detalle por criterio va en el Excel.
        return $f['formato'] === 'csv'
            ? Excel::download($matriz, $nombre, Formato::CSV, ['Content-Type' => 'text/csv; charset=UTF-8'])
            : Excel::download(new LibroExportado([
                $matriz, new HojaExportada('Criterios', $exportacion->criterios($datos)),
            ]), $nombre, Formato::XLSX);
    }

    private function reglas(): array
    {
        return [
            'q'                 => ['nullable', 'string', 'max:120'],
            'ambito'            => ['nullable', Rule::in(['vigentes'])],
            'tipo'              => ['nullable', Rule::in(DevctlComponent::TIPOS)],
            'clasificacion'     => ['nullable', Rule::in(DevctlComponent::CLASIFICACIONES)],
            'estado_desarrollo' => ['nullable', Rule::in(DevctlComponent::ESTADOS_DESARROLLO)],
            'estado_operativo'  => ['nullable', Rule::in(DevctlComponent::ESTADOS_OPERATIVOS)],
            'estado_auditoria'  => ['nullable', Rule::in(DevctlComponent::ESTADOS_AUDITORIA)],
            'criticidad'        => ['nullable', Rule::in(DevctlComponent::CRITICIDADES)],
            'madurez'           => ['nullable', Rule::in(TableroControl::CON_DATO)],
            'avance'            => ['nullable', Rule::in(TableroControl::CON_DATO)],
            'produccion'        => ['nullable', Rule::in(TableroControl::PREPARACION)],
            'comercializacion'  => ['nullable', Rule::in(TableroControl::PREPARACION)],
            'certificacion'     => ['nullable', Rule::in(TableroControl::CERTIFICACIONES)],
            'riesgo'            => ['nullable', Rule::in(TableroControl::RIESGOS)],
            'dimension'         => ['nullable', 'string', 'max:60', 'required_with:dimension_estado'],
            'dimension_estado'  => ['nullable', Rule::in(TableroControl::ESTADOS_DIMENSION)],
        ];
    }
}
