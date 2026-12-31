<?php

namespace App\Modules\Addons\Roadmap\Controllers\Control;

use App\Modules\Addons\Roadmap\Control\DevctlAuditRun;
use App\Modules\Addons\Roadmap\Models\DevctlComponent;
use App\Modules\Addons\Roadmap\Services\Control\AuditoriaControl;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** #3459 — auditorías de Control (5.a): lanzar, listar y ver una corrida. Todo bajo roadmap.control.auditar. */
class AuditoriaController extends ControlController
{
    private const PERMISO = 'roadmap.control.auditar';

    // POST /api/roadmap/control/auditorias {component_id}
    public function lanzar(Request $request, AuditoriaControl $auditoria): JsonResponse
    {
        $this->exigir(self::PERMISO);
        $d = $request->validate(['component_id' => ['required', 'integer', 'exists:devctl_components,id']]);
        $u = $request->user();
        $run = $auditoria->lanzar(DevctlComponent::query()->findOrFail($d['component_id']), $u->id, $u->login_user ?? null);

        return response()->json(['ok' => $run->estado === 'completada', 'corrida' => $run], 201);
    }

    // GET /api/roadmap/control/auditorias
    public function index(): JsonResponse
    {
        $this->exigir(self::PERMISO);

        return response()->json(['ok' => true, 'corridas' => DevctlAuditRun::query()->orderByDesc('id')->limit(50)->get()]);
    }

    // GET /api/roadmap/control/auditorias/{id}
    public function show(int $id): JsonResponse
    {
        $this->exigir(self::PERMISO);

        return response()->json(['ok' => true, 'corrida' => DevctlAuditRun::query()->findOrFail($id)]);
    }
}
