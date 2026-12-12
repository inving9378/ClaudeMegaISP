<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Models\MapaRedCable;
use App\Modules\Addons\MapaRed\Models\MapaRedRaqueta;
use App\Modules\Addons\MapaRed\Models\MapaRedRaquetaHistorial;
use App\Modules\Addons\MapaRed\Services\ReservaFibraService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** #2796 (F2a de #2784) — CRUD API de las raquetas de UN cable. Valida con ReservaFibraService. */
class RaquetasController extends Controller
{
    public function index(int $cable, ReservaFibraService $svc): JsonResponse
    {
        $c = MapaRedCable::findOrFail($cable);
        $raquetas = $c->raquetas()->orderBy('posicion_m')->orderBy('id')->get();
        $lista = $raquetas->map(fn ($r) => ['posicion' => (float) $r->posicion_m, 'largo' => (float) $r->largo_m])->all();

        return response()->json([
            'cable_id' => $c->id,
            'largo_geometrico_m' => (float) $c->longitud_metros,
            'suma_reserva_m' => $svc->sumaReserva($lista),
            'raquetas' => $raquetas,
        ]);
    }

    public function store(Request $request, int $cable, ReservaFibraService $svc): JsonResponse
    {
        $c = MapaRedCable::findOrFail($cable);
        $v = $this->datos($request);

        return $this->guardar($c, null, $v, $svc, $request);
    }

    public function update(Request $request, int $cable, int $raqueta, ReservaFibraService $svc): JsonResponse
    {
        $c = MapaRedCable::findOrFail($cable);
        $r = MapaRedRaqueta::where('cable_id', $c->id)->findOrFail($raqueta);
        $v = $this->datos($request);

        return $this->guardar($c, $r, $v, $svc, $request);
    }

    public function destroy(Request $request, int $cable, int $raqueta): JsonResponse
    {
        $c = MapaRedCable::findOrFail($cable);
        $r = MapaRedRaqueta::where('cable_id', $c->id)->findOrFail($raqueta);
        DB::transaction(function () use ($r, $c, $request) {
            MapaRedRaquetaHistorial::create([
                'raqueta_id' => $r->id, 'cable_id' => $c->id, 'accion' => 'eliminar',
                'posicion_m_anterior' => $r->posicion_m, 'largo_m_anterior' => $r->largo_m,
                'nota' => $r->nota, 'usuario_id' => $request->user()?->id,
            ]);
            $r->delete();
        });

        return response()->json(['ok' => true]);
    }

    private function datos(Request $request): array
    {
        return $request->validate([
            'posicion_m' => ['required', 'numeric', 'min:0'],
            'largo_m' => ['required', 'numeric', 'gt:0'],
            'nota' => ['nullable', 'string', 'max:500'],
        ]);
    }

    private function guardar(MapaRedCable $c, ?MapaRedRaqueta $r, array $v, ReservaFibraService $svc, Request $request): JsonResponse
    {
        $otras = $c->raquetas()->when($r, fn ($q) => $q->where('id', '!=', $r->id))->get()
            ->map(fn ($o) => ['posicion' => (float) $o->posicion_m, 'largo' => (float) $o->largo_m])->all();
        $otras[] = ['posicion' => (float) $v['posicion_m'], 'largo' => (float) $v['largo_m']];
        try {
            $svc->validar((float) $c->longitud_metros, $otras);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $uid = $request->user()?->id;
        $res = DB::transaction(function () use ($c, $r, $v, $uid) {
            $ant = $r ? ['posicion_m_anterior' => $r->posicion_m, 'largo_m_anterior' => $r->largo_m] : [];
            $r = $r ?? new MapaRedRaqueta(['cable_id' => $c->id]);
            $r->fill(['posicion_m' => $v['posicion_m'], 'largo_m' => $v['largo_m'], 'nota' => $v['nota'] ?? null, 'editado_por' => $uid])->save();
            MapaRedRaquetaHistorial::create($ant + [
                'raqueta_id' => $r->id, 'cable_id' => $c->id,
                'accion' => $r->wasRecentlyCreated ? 'crear' : 'editar',
                'posicion_m_nueva' => $r->posicion_m, 'largo_m_nueva' => $r->largo_m,
                'nota' => $r->nota, 'usuario_id' => $uid,
            ]);

            return $r;
        });

        return response()->json($res, $res->wasRecentlyCreated ? 201 : 200);
    }
}
