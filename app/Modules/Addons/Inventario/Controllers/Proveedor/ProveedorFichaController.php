<?php

namespace App\Modules\Addons\Inventario\Controllers\Proveedor;

use App\Http\Controllers\Controller;
use App\Models\Supplier;
use App\Modules\Addons\Inventario\Services\FichaArticuloService;
use App\Modules\Addons\Inventario\Services\ProveedorFichaService as Svc;
use Illuminate\Http\Request;

/** #2539 (E5 de #2516) — Ficha de proveedor y «Registrar ingreso». Detrás de inventario.proveedor_ficha_habilitado: apagada da 404. */
class ProveedorFichaController extends Controller
{
    public function ficha(Request $r, $id, Svc $svc)
    {
        abort_unless(Svc::habilitado(), 404);
        $p = Supplier::findOrFail($id);

        return view('addon-inventario::proveedor-ficha', [
            'proveedor' => $svc->datos($p),
            'puedeIngresar' => (bool) auth()->user()->can('inventory_supplier_invoice_edit_supplier_invoice'),
            'seguimiento' => Svc::seguimiento(),
            'puedeUbicar' => Svc::seguimiento() && (bool) auth()->user()->can('inventory_supplier_edit_supplier'),
            'tabInicial' => $r->query('tab') === 'por_recoger' ? 'por_recoger' : 'datos',
        ]);
    }

    public function seccion(Request $r, $id, string $seccion, Svc $svc)
    {
        abort_unless(Svc::habilitado(), 404);
        $p = Supplier::findOrFail($id);
        $pagina = max(1, $r->integer('page') ?: 1);

        return response()->json(match ($seccion) {
            'por_recoger' => $svc->porRecoger($p->id, $pagina),
            'historial' => $svc->historial($p->id, $pagina),
            'catalogo' => $svc->catalogo($p->id, $pagina),
            'contactos' => ['filas' => $svc->contactos($p->id)],
            default => abort(404),
        });
    }

    public function ingreso(Request $r, Svc $svc)
    {
        abort_unless(Svc::habilitado(), 404);
        $precarga = $r->integer('renglon') ? $svc->precarga($r->integer('renglon')) : null;

        return view('addon-inventario::proveedor-ingreso', [
            'precarga' => $precarga,
            'proveedorId' => $precarga['proveedor_id'] ?? ($r->integer('proveedor') ?: null),
        ]);
    }

    public function opciones(Request $r, Svc $svc)
    {
        abort_unless(Svc::habilitado(), 404);

        return response()->json($svc->opcionesIngreso($r->user()));
    }

    public function articulos(Request $r, Svc $svc)
    {
        abort_unless(Svc::habilitado(), 404);

        return response()->json($svc->buscarArticulos(trim((string) $r->query('q', ''))));
    }

    public function registrar(Request $r, Svc $svc)
    {
        abort_unless(Svc::habilitado(), 404);
        // #2619: con archivo el formulario llega como multipart y los renglones como JSON (igual que la ficha de artículo, #2605).
        if (is_string($r->input('renglones'))) {
            $r->merge(['renglones' => json_decode($r->input('renglones'), true) ?: []]);
        }
        $d = $r->validate([
            'archivo' => 'nullable|file|max:' . FichaArticuloService::ADJUNTO_MAX_KB,
            'almacen_id' => 'required|integer',
            'proveedor_id' => 'required|integer|exists:suppliers,id',
            'fecha' => 'required|date_format:Y-m-d',
            'nota' => 'nullable|string|max:150',
            'renglones' => 'required|array|min:1|max:100',
            'renglones.*.articulo_id' => 'required|integer|exists:inventory_items,id',
            'renglones.*.zona_id' => 'nullable|integer',
            'renglones.*.cantidad' => 'required|numeric|min:0.01|max:1000000',
            'renglones.*.compra_renglon_id' => 'nullable|integer',
        ], [
            // #2619: mismos mensajes que la ficha de artículo (#2605); el tipo REAL (finfo) lo revisa guardarAdjunto().
            'archivo.max' => 'El archivo pasa de 10 MB.',
            'archivo.file' => 'No se pudo leer el archivo.',
            'archivo.uploaded' => 'El archivo no se pudo subir (¿pasa de 10 MB?).',
        ], [
            'almacen_id' => 'almacén', 'proveedor_id' => 'proveedor', 'renglones' => 'artículos',
            'renglones.*.articulo_id' => 'artículo', 'renglones.*.cantidad' => 'cantidad',
        ]);

        $ids = $svc->registrarIngreso($r->user(), $d, $r->file('archivo'));

        return response()->json(['success' => true, 'message' => 'Ingreso registrado: ' . count($ids) . ' movimiento(s) de entrada.', 'movimientos' => $ids]);
    }

    /** #2541: marcar «pagado» (solo informativo, no toca dinero). Clave inventario.compras_seguimiento_habilitado. */
    public function pagado(Request $r, $renglon, Svc $svc)
    {
        abort_unless(Svc::seguimiento(), 404);
        $d = $r->validate(['pagado' => 'required|boolean', 'fecha' => 'nullable|date_format:Y-m-d']);

        return response()->json(['success' => true, 'renglon' => $svc->marcarPagado((int) $renglon, (bool) $d['pagado'], $d['fecha'] ?? null)]);
    }

    /** #2541: marcar cuánto se recogió y cuándo. */
    public function recogido(Request $r, $renglon, Svc $svc)
    {
        abort_unless(Svc::seguimiento(), 404);
        $d = $r->validate(['cantidad' => 'nullable|numeric|min:0|max:1000000', 'fecha' => 'nullable|date_format:Y-m-d']);
        $cant = isset($d['cantidad']) ? (float) $d['cantidad'] : null;

        return response()->json(['success' => true, 'renglon' => $svc->marcarRecogido((int) $renglon, $cant, $d['fecha'] ?? null)]);
    }

    /** #2541: ubicación del proveedor elegida a mano sobre el mapa (sin GPS). Vacía la quita. */
    public function ubicacion(Request $r, $id, Svc $svc)
    {
        abort_unless(Svc::seguimiento(), 404);
        $p = Supplier::findOrFail($id);
        $d = $r->validate([
            'latitud' => 'nullable|numeric|between:-90,90|required_with:longitud',
            'longitud' => 'nullable|numeric|between:-180,180|required_with:latitud',
        ]);
        $lat = isset($d['latitud']) ? (float) $d['latitud'] : null;
        $lng = isset($d['longitud']) ? (float) $d['longitud'] : null;

        return response()->json(['success' => true] + $svc->guardarUbicacion($p, $lat, $lng));
    }
}
