<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Models\MapaRedCable;
use App\Modules\Addons\MapaRed\Models\MapaRedRaqueta;
use App\Modules\Addons\MapaRed\Models\MapaRedRaquetaHistorial;
use App\Modules\Addons\MapaRed\Services\ReservaFibraService;
use App\Modules\Addons\MapaRed\Support\CableDeRuta;
use App\Modules\Addons\MapaRed\Support\TroncalesCercanas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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


    /**
     * #2781 — raquetas de varias troncales dibujadas (ids de mapared_layers) para pintarlas en el mapa.
     * Solo lee; las troncales sin cable no aparecen. Devuelve ruta_id => {cable_id, largo, raquetas[]}.
     */
    public function porRutas(Request $request): JsonResponse
    {
        $ids = collect(explode(',', (string) $request->query('ids')))->map(fn ($i) => (int) $i)->filter()->unique()->take(500)->values()->all();
        if (! $ids || ! Schema::hasTable('mapared_raquetas')) {
            return response()->json([]);
        }
        $nombres = [];
        foreach (DB::table('mapared_layers')->where('dialog', 'route')->whereIn('id', $ids)->get(['id', 'data', 'text']) as $r) {
            $nombres[(int) $r->id] = mb_substr(TroncalesCercanas::nombre($r), 0, 255);
        }
        $cables = CableDeRuta::existentes($nombres);
        if (! $cables) {
            return response()->json([]);
        }
        $filas = MapaRedRaqueta::whereIn('cable_id', collect($cables)->pluck('id')->all())->orderBy('posicion_m')->orderBy('id')->get()->groupBy('cable_id');
        $editores = DB::table('users')->whereIn('id', $filas->flatten(1)->pluck('editado_por')->filter()->unique()->all())->pluck('name', 'id');
        $salida = [];
        foreach ($cables as $rutaId => $cable) {
            $largo = (float) DB::table('mapared_cables')->where('id', $cable->id)->value('longitud_metros');
            $salida[$rutaId] = [
                'cable_id' => (int) $cable->id,
                'largo_geometrico_m' => $largo,
                'raquetas' => ($filas[$cable->id] ?? collect())->map(fn ($x) => [
                    'id' => $x->id, 'posicion_m' => (float) $x->posicion_m, 'largo_m' => (float) $x->largo_m, 'nota' => $x->nota,
                    'editor' => $editores[$x->editado_por] ?? null, 'editada' => optional($x->updated_at)->toIso8601String(),
                ])->values(),
            ];
        }

        return response()->json($salida);
    }

    /** #2781 — cable de una troncal dibujada; si aún no tenía, lo crea (idempotente, aditivo). */
    public function cableDeRuta(int $ruta): JsonResponse
    {
        $id = CableDeRuta::asegurar($ruta);

        return response()->json(['cable_id' => $id, 'largo_geometrico_m' => (float) DB::table('mapared_cables')->where('id', $id)->value('longitud_metros')]);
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
