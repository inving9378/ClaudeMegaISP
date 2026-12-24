<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Addons\MapaRed\Services\PotenciaHiloService as S;
use App\Modules\Addons\MapaRed\Support\PermisoEscritura;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** #3298 (F2 de #3262) — potencia de llegada por hilo en una caja de empalme. */
class PotenciaHiloController extends Controller
{
    public function index(Request $request, int $caja, S $svc): JsonResponse
    {
        $this->caja($caja);
        // #3299 — la lista de «quién midió» viaja en la misma petición y solo a quien puede registrar.
        $registra = PermisoEscritura::puede($request->user(), PermisoEscritura::permisosDelGrupo('caja-info'));

        return response()->json(['caja_id' => $caja, 'lecturas' => $svc->ultimas($caja),
            'puede_registrar' => $registra, 'medidores' => $registra ? $this->medidores($request->user()) : []]);
    }

    public function historial(int $caja, int $hilo, S $svc): JsonResponse
    {
        $this->caja($caja);

        return response()->json(['caja_id' => $caja, 'fiber_id' => $hilo, 'lecturas' => $svc->historial($caja, $hilo)]);
    }

    public function store(Request $request, int $caja, S $svc): JsonResponse
    {
        $this->caja($caja);
        $rango = 'La potencia debe estar entre '.S::DBM_MIN.' y +'.S::DBM_MAX.' dBm, con máximo 2 decimales.';
        $v = $request->validate([
            'hilos' => ['required', 'array', 'max:576'],
            'hilos.*.fiber_id' => ['required', 'integer'],
            'hilos.*.dbm' => ['nullable', 'numeric', 'decimal:0,2', 'between:'.S::DBM_MIN.','.S::DBM_MAX],
            'entrada_id' => ['nullable', 'integer'],
            'medido_at' => ['nullable', 'date', 'before_or_equal:now'],
            'medido_por' => ['nullable', 'integer', 'exists:users,id'],
            'nota' => ['nullable', 'string', 'max:255'],
            'orden_id' => ['nullable', 'integer', 'min:1'],
        ], [
            'hilos.*.dbm.numeric' => $rango,
            'hilos.*.dbm.decimal' => $rango,
            'hilos.*.dbm.between' => $rango,
            'medido_at.before_or_equal' => 'La fecha de medición no puede ser futura.',
        ]);

        $guardadas = $svc->guardar($caja, $v['hilos'], [
            'medido_at' => isset($v['medido_at']) ? \Illuminate\Support\Carbon::parse($v['medido_at'])->setTimezone(config('app.timezone')) : now(),
            'medido_por' => (int) ($v['medido_por'] ?? $request->user()->id),
            'user_id' => (int) $request->user()->id,
            'entrada_id' => $v['entrada_id'] ?? null,
            'nota' => $v['nota'] ?? null,
            'orden_id' => $v['orden_id'] ?? null,
        ]);

        return response()->json(['caja_id' => $caja, 'guardadas' => $guardadas, 'lecturas' => $svc->ultimas($caja)], 201);
    }

    /** Personal activo con algún rol que no sea de cliente, más el usuario actual. */
    private function medidores(User $actual): array
    {
        return User::query()->where(fn ($q) => $q->where(fn ($p) => $p->activo()
            ->whereHas('roles', fn ($r) => $r->where('name', '!=', 'client')))->orWhere('id', $actual->id))
            ->orderBy('name')->orderBy('father_last_name')->get(['id', 'name', 'father_last_name'])
            ->map(fn ($u) => ['id' => (int) $u->id, 'nombre' => trim($u->name.' '.$u->father_last_name)])->all();
    }

    private function caja(int $id): void
    {
        abort_unless(DB::table('mapared_layers')->where('id', $id)->where('dialog', 'junction_box')->exists(),
            404, 'Ese elemento no es una caja de empalme.');
    }
}
