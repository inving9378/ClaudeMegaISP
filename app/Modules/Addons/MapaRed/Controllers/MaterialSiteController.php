<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Exports\MapaRedMaterialExport;
use App\Exports\MapaRedMaterialHoja;
use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Services\MaterialSiteService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

/**
 * #1402 (M-S6) — pestaña «Material» del site. Lectura por mapa_red_view (URL); escritura de precios
 * y ajustes con `mapa_red.escribe:contenido-site` en la ruta.
 */
class MaterialSiteController extends Controller
{
    public function show(int $site, MaterialSiteService $servicio): JsonResponse
    {
        $this->site($site);

        return response()->json($servicio->calcular($site));
    }

    /** Guarda precios (lote) y/o ajustes; devuelve el cálculo nuevo para repintar sin recargar. */
    public function update(Request $request, int $site, MaterialSiteService $servicio): JsonResponse
    {
        $this->site($site);
        $datos = $request->validate([
            'precios' => ['sometimes', 'array', 'max:200'],
            'precios.*.clave' => ['required', 'string', 'max:40'],
            'precios.*.precio_unitario' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'precios.*.vigente' => ['sometimes', 'boolean'],
            'precios.*.notas' => ['nullable', 'string', 'max:255'],
            'ajustes.iva_pct' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'ajustes.merma_pct' => ['sometimes', 'numeric', 'min:0', 'max:100'],
        ]);

        DB::transaction(function () use ($datos) {
            foreach ($datos['precios'] ?? [] as $p) {
                $cambios = ['updated_at' => now()];
                foreach (['precio_unitario', 'vigente', 'notas'] as $campo) {
                    if (array_key_exists($campo, $p)) {
                        $cambios[$campo] = $p[$campo];
                    }
                }
                DB::table('mapared_material_precios')->where('clave', $p['clave'])->update($cambios);
            }
            if (! empty($datos['ajustes'])) {
                DB::table('mapared_material_ajustes')->orderBy('id')->limit(1)->update($datos['ajustes'] + ['updated_at' => now()]);
            }
        });

        return response()->json($servicio->calcular($site));
    }

    public function excel(int $site, MaterialSiteService $servicio)
    {
        $layer = $this->site($site);
        // #2718: «Material {site} {fecha}.xlsx», solo [A-Za-z0-9 ._-] (sin acentos ni símbolos).
        $nombre = trim(preg_replace('/\s+/', ' ', preg_replace('/[^A-Za-z0-9 ._-]/', '', Str::ascii('Material ' . ($layer->text ?: "site {$site}") . ' ' . now()->format('Y-m-d')))));

        return Excel::download(new MapaRedMaterialExport($servicio->calcular($site)), "{$nombre}.xlsx");
    }

    public function pdf(int $site, MaterialSiteService $servicio)
    {
        $layer = $this->site($site);
        $m = $servicio->calcular($site);
        $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $mxn = fn ($v) => 'MXN ' . number_format((float) $v, 2);
        $fila = fn (array $l) => '<tr><td>' . $e($l['concepto']) . '</td><td>' . $e($l['unidad']) . '</td><td style="text-align:right">' . $e($l['cantidad'])
            . '</td><td style="text-align:right">' . ($l['sin_precio'] ? 'sin precio' : number_format($l['precio_unitario'], 2))
            . '</td><td style="text-align:right">' . ($l['sin_precio'] ? '—' : number_format($l['subtotal'], 2)) . '</td></tr>';

        // #2720: encabezados por categoría, con el mismo rótulo que la pestaña y el Excel.
        $grupos = [];
        foreach ($m['lineas'] as $l) {
            $grupos[$l['categoria']][] = $l;
        }
        $filas = '';
        foreach ($grupos as $cat => $lineas) {
            $filas .= '<tr><td colspan="5" class="grupo">' . $e(MapaRedMaterialHoja::CATEGORIAS[$cat] ?? $cat)
                . ' — ' . $mxn($m['por_categoria'][$cat] ?? 0) . '</td></tr>';
            foreach ($lineas as $l) {
                $filas .= $fila($l);
            }
        }

        $racks = '';
        foreach ($m['por_rack'] ?? [] as $r) {
            $racks .= '<tr><td>' . $e($r['nombre']) . '</td><td style="text-align:right">' . $e($r['conexiones'])
                . '</td><td style="text-align:right">' . number_format($r['costo'], 2) . '</td></tr>';
        }
        $racks = $racks === '' ? '' : '<h3>Costo por rack</h3><table><tr><th>Rack</th><th>Conexiones</th><th>Costo (MXN)</th></tr>' . $racks . '</table>';

        $sinTipo = (int) ($m['avisos']['puertos_sin_tipo_conector'] ?? 0);
        $aviso = $sinTipo > 0
            ? '<p style="color:#c2410c"><b>Estimado incompleto</b> — ' . $sinTipo . ' extremo(s) con puerto sin tipo de conector.</p>'
            : '';

        $html = '<html><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:11px}table{width:100%;border-collapse:collapse}'
            . 'th,td{border:1px solid #ccc;padding:4px}th{background:#E3F0FC;color:#000}td.grupo{background:#f3f4f6;font-weight:bold}</style></head><body>'
            . '<h2>Material del site ' . $e($layer->text ?? $site) . '</h2>'
            . '<p>Fecha de emisión: ' . now()->format('d/m/Y') . '</p>'
            . '<p>Conexiones: ' . $e($m['kpis']['conexiones']) . ' · Metros: ' . $e($m['kpis']['metros']) . ' · Conectores: ' . $e($m['kpis']['conectores']) . '</p>'
            . $aviso
            . '<table><tr><th>Concepto</th><th>Unidad</th><th>Cantidad</th><th>Precio (MXN)</th><th>Subtotal (MXN)</th></tr>' . $filas . '</table>'
            . '<p>Subtotal: ' . $mxn($m['subtotal']) . ' · IVA ' . $e($m['ajustes']['iva_pct']) . ' %: ' . $mxn($m['iva'])
            . ' · <b>Total: ' . $mxn($m['total']) . '</b></p>'
            . $racks
            . '<p><i>Estimación con los precios capturados</i></p></body></html>';

        $nombre = trim(preg_replace('/\s+/', ' ', preg_replace('/[^A-Za-z0-9 ._-]/', '', Str::ascii('Material ' . ($layer->text ?: "site {$site}") . ' ' . now()->format('Y-m-d')))));

        return Pdf::loadHTML($html)->download("{$nombre}.pdf");
    }

    private function site(int $id): MapaRedLayer
    {
        $layer = MapaRedLayer::findOrFail($id);
        abort_unless($layer->dialog === 'site', 404, 'El elemento no es un site.');

        return $layer;
    }
}
