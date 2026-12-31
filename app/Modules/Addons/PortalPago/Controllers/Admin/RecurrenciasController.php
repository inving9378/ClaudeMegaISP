<?php

namespace App\Modules\Addons\PortalPago\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Addons\PortalPago\Models\PortalPagoRecurrence;
use Illuminate\Http\Request;

/**
 * Recurrencias del Portal de Pago — SOLO LECTURA (item #4396).
 * Sin CLABE ni datos de tarjeta; sin acciones de pausar/cancelar/editar.
 * Permiso: el existente pagos.view o pagos.links.manage (no se crean permisos).
 */
class RecurrenciasController extends Controller
{
    private function autorizar(): void
    {
        $u = auth()->user();
        abort_unless($u && ($u->can('pagos.view') || $u->can('pagos.links.manage')), 403);
    }

    public function index()
    {
        $this->autorizar();

        return view('addon-portal-pago::admin.recurrencias');
    }

    public function list(Request $request)
    {
        $this->autorizar();

        $base = PortalPagoRecurrence::query();
        $kpis = [
            'total'    => (clone $base)->count(),
            'activas'  => (clone $base)->where('activa', true)->count(),
            'inactivas' => (clone $base)->where('activa', false)->count(),
            'monto_activas' => (float) (clone $base)->where('activa', true)->sum('monto'),
        ];

        $query = PortalPagoRecurrence::query()
            ->with('client.client_main_information')
            ->orderByDesc('id');

        $estado = $request->input('estado');
        if ($estado === 'activa') {
            $query->where('activa', true);
        } elseif ($estado === 'inactiva') {
            $query->where('activa', false);
        }

        $page = $query->paginate((int) $request->input('per_page', 15));
        $page->getCollection()->transform(function ($r) {
            $cmi = $r->client?->client_main_information;
            $nombre = $cmi
                ? trim(implode(' ', array_filter([$cmi->name ?? null, $cmi->father_last_name ?? null, $cmi->mother_last_name ?? null])))
                : null;

            return [
                'id'         => $r->id,
                'cliente'    => $nombre ?: ('Cliente #' . $r->client_id),
                'dia_corte'  => $r->dia_corte,
                'monto'      => (float) $r->monto,
                'estado'     => $r->activa ? 'activa' : 'inactiva',
                'ultimo_link' => optional($r->ultimo_link_enviado_at)->format('d/m/Y H:i'),
            ];
        });

        return response()->json(['kpis' => $kpis, 'data' => $page]);
    }
}
