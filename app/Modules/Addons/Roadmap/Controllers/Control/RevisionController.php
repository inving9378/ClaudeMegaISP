<?php

namespace App\Modules\Addons\Roadmap\Controllers\Control;

use App\Modules\Addons\Roadmap\Models\DevctlComponent;
use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Services\Control\RevisionComponentes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** #2200 — escrituras del inventario. Todas exigen roadmap.control.inventario. */
class RevisionController extends ControlController
{
    private const PERMISO = 'roadmap.control.inventario';

    public function __construct(private RevisionComponentes $revision)
    {
    }

    // POST /api/roadmap/control/inventario/componentes/{id}/clasificacion
    public function clasificar(Request $request, int $id): JsonResponse
    {
        $this->exigir(self::PERMISO);

        $d = $request->validate([
            'clasificacion' => ['required', Rule::in(DevctlComponent::CLASIFICACIONES)],
            'motivo'        => ['required', 'string', 'min:3', 'max:500'],
        ]);
        $c = $this->revision->clasificar(
            DevctlComponent::query()->findOrFail($id), $d['clasificacion'], $d['motivo'], $request->user()->id
        );

        return response()->json(['ok' => true, 'clasificacion' => $c->clasificacion]);
    }

    // POST /api/roadmap/control/inventario/componentes/{id}/items
    public function vincular(Request $request, int $id): JsonResponse
    {
        $this->exigir(self::PERMISO);

        $d = $request->validate([
            'item_id' => ['required', 'integer', 'exists:roadmap_items,id'],
            'estado'  => ['required', Rule::in(['confirmado', 'rechazado'])],
        ]);
        $cambio = $this->revision->vincular(
            DevctlComponent::query()->findOrFail($id), (int) $d['item_id'], $d['estado'], $request->user()->id
        );

        return response()->json(['ok' => true, 'cambio' => $cambio]);
    }

    // GET /api/roadmap/control/inventario/items-buscar?q=
    public function buscarItems(Request $request): JsonResponse
    {
        $this->exigir(self::PERMISO);

        $q = trim($request->validate(['q' => ['required', 'string', 'max:120']])['q']);
        $consulta = RoadmapItem::query()->toBase()->select('id', 'title', 'status', 'estado_aprobacion');
        if (preg_match('/^#?(\d+)$/', $q, $m)) {
            $consulta->where('id', (int) $m[1]);
        } elseif (mb_strlen($q) >= 3) {
            $consulta->where('title', 'like', '%' . addcslashes($q, '%_\\') . '%')->orderByDesc('id');
        } else {
            return response()->json(['ok' => true, 'items' => []]);
        }

        return response()->json(['ok' => true, 'items' => $consulta->limit(20)->get()]);
    }
}
