<?php

namespace App\Modules\Addons\Inventario\Controllers\Merma;

use App\Http\Controllers\Controller;
use App\Modules\Addons\Inventario\Services\MiInventarioService as Svc;
use Illuminate\Http\Request;

/**
 * #2538 — «Mi inventario» del colaborador (pestaña de su ficha de Talento). Self-scoped: siempre el usuario de la sesión.
 * Detrás de config('inventario.entregas_colaborador.activo') (apagada → 404). Confirmar y rechazar entregas
 * usan los endpoints de #2537 (/inventory/entregas_colaborador/{id}/aceptar|rechazar).
 */
class MiInventarioController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($req, $next) {
            abort_unless(Svc::activo(), 404, 'Mi inventario no está habilitado.');

            return $next($req);
        });
    }

    public function datos(Request $r, Svc $s)
    {
        return response()->json($s->datos((int) auth()->id(), (string) $r->input('pestana', 'herramientas'), (int) $r->input('pagina', 1)));
    }

    public function devolver($lineaId, Request $r, Svc $s)
    {
        $v = $r->validate(['nota' => 'nullable|string|max:500']);
        $id = $s->solicitarDevolucion((int) $lineaId, auth()->user(), $v['nota'] ?? null);

        return response()->json(['success' => true, 'id' => $id]);
    }

    public function cambio($itemId, Request $r, Svc $s)
    {
        $v = $r->validate(['motivo' => 'required|string|max:500']);
        $id = $s->solicitarCambio((int) $itemId, auth()->user(), $v['motivo']);

        return response()->json(['success' => true, 'id' => $id]);
    }
}
