<?php

namespace App\Modules\Addons\Inventario\Controllers\Proveedor;

use App\Http\Controllers\Controller;
use App\Modules\Addons\Inventario\Services\CompraSaldoService as Svc;
use App\Modules\Addons\Inventario\Services\ProveedorFichaService;
use Illuminate\Http\Request;

/**
 * #2612 — Compras: lista, detalle, recepciones, abonos y saldos por proveedor.
 * Detrás de inventario.compras_saldos_habilitado (apagada = 404). Permisos por ruta en config/route_permission.php.
 */
class CompraSaldoController extends Controller
{
    private function exigirClave(): void
    {
        abort_unless(Svc::habilitado(), 404);
    }

    public function lista()
    {
        $this->exigirClave();
        $u = auth()->user();

        return view('addon-inventario::compras', [
            'puedeCrear' => (bool) $u->can('inventory_supplier_invoice_add_supplier_invoice'),
        ]);
    }

    public function datos(Request $r, Svc $svc)
    {
        $this->exigirClave();
        if ($r->query('vista') === 'proveedores') {
            return response()->json(['filas' => $svc->saldosPorProveedor()]);
        }

        return response()->json($svc->lista($r->only(['q', 'proveedor_id', 'con_saldo', 'con_pendiente', 'page'])));
    }

    public function detalle($id)
    {
        $this->exigirClave();
        $u = auth()->user();

        return view('addon-inventario::compra-detalle', [
            'compraId' => (int) $id,
            'puedeEditar' => (bool) $u->can('inventory_supplier_invoice_edit_supplier_invoice'),
            'puedeCancelar' => (bool) $u->can('inventory_supplier_invoice_cancelar_movimiento'),
            'puedeUbicar' => ProveedorFichaService::seguimiento(),
        ]);
    }

    public function detalleDatos($id, Svc $svc, ProveedorFichaService $ficha)
    {
        $this->exigirClave();
        $d = $svc->detalle((int) $id);
        $d['opciones'] = ['almacenes' => $ficha->opcionesIngreso(auth()->user())['almacenes'], 'formas' => Svc::FORMAS];

        return response()->json($d);
    }

    public function recepcion(Request $r, $id, Svc $svc)
    {
        $this->exigirClave();
        $d = $r->validate([
            'fecha' => 'required|date_format:Y-m-d',
            'almacen_id' => 'required|integer',
            'zona_id' => 'nullable|integer',
            'nota' => 'nullable|string|max:250',
            'renglones' => 'required|array|min:1|max:200',
            'renglones.*.renglon_id' => 'required|integer',
            'renglones.*.cantidad' => 'required|numeric|min:0|max:1000000',
            'renglones.*.precio_unitario' => 'nullable|numeric|min:0|max:100000000',
        ], [], ['almacen_id' => 'almacén', 'renglones.*.cantidad' => 'cantidad', 'renglones.*.precio_unitario' => 'precio unitario']);
        $rid = $svc->registrarRecepcion($r->user(), (int) $id, $d);

        return response()->json(['success' => true, 'message' => 'Recepción registrada.', 'recepcion_id' => $rid]);
    }

    public function cancelarRecepcion(Request $r, $id, $recepcion, Svc $svc)
    {
        $this->exigirClave();
        $d = $r->validate(['motivo' => 'required|string|min:3|max:250']);
        $svc->cancelarRecepcion($r->user(), (int) $id, (int) $recepcion, trim($d['motivo']));

        return response()->json(['success' => true, 'message' => 'Recepción cancelada; el material se descontó del almacén.']);
    }

    public function abono(Request $r, $id, Svc $svc)
    {
        $this->exigirClave();
        $d = $r->validate([
            'fecha' => 'required|date_format:Y-m-d',
            'forma' => 'required|in:' . implode(',', array_keys(Svc::FORMAS)),
            'monto' => ['required', 'numeric', 'min:0.01', 'max:100000000', 'regex:/^\d+(\.\d{1,2})?$/'],
            'nota' => 'nullable|string|max:250',
        ], ['monto.regex' => 'El monto admite como máximo dos decimales.']);
        $aid = $svc->registrarAbono($r->user(), (int) $id, $d);

        return response()->json(['success' => true, 'message' => 'Abono registrado.', 'abono_id' => $aid]);
    }

    public function cancelarAbono(Request $r, $id, $abono, Svc $svc)
    {
        $this->exigirClave();
        $d = $r->validate(['motivo' => 'required|string|min:3|max:250']);
        $svc->cancelarAbono($r->user(), (int) $id, (int) $abono, trim($d['motivo']));

        return response()->json(['success' => true, 'message' => 'Abono cancelado.']);
    }

    public function cerrarPendiente(Request $r, $id, $renglon, Svc $svc)
    {
        $this->exigirClave();
        $d = $r->validate(['motivo' => 'required|string|min:3|max:250']);
        $svc->cerrarPendiente($r->user(), (int) $id, (int) $renglon, trim($d['motivo']));

        return response()->json(['success' => true, 'message' => 'Pendiente cerrado.']);
    }
}
