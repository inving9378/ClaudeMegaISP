<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Models\MapaRedPotenciaHilo;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * #3298 (F2 de #3262) — potencia de llegada por hilo en caja de empalme. La llave es (caja, mapared_fibers.id).
 * No calcula pérdidas y no tiene relación con el historial de potencia de la caja de servicio.
 *
 * #3337 — `entrada_id` (mapared_layers_routes.id) dice en qué extremo se midió: un mismo hilo puede entrar y salir
 * de la caja. Sin ese dato (lecturas viejas) queda nulo; el estimado del otro extremo se calcula en la pantalla.
 *
 * #3313 — retención: se conservan todas las lecturas por hilo (sin poda) hasta ver el volumen real.
 * Cualquier borrado programado requiere aprobación de Irving.
 */
class PotenciaHiloService
{
    public const DBM_MIN = -40;

    public const DBM_MAX = 20;

    /** Última lectura de cada hilo y entrada de la caja, en una sola consulta. */
    public function ultimas(int $cajaId): array
    {
        return $this->consulta($cajaId)
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('mapared_fiber_power_readings as n')
                ->whereColumn('n.layer_id', 'r.layer_id')->whereColumn('n.fiber_id', 'r.fiber_id')
                ->whereRaw('n.entrada_id <=> r.entrada_id')
                ->where(fn ($w) => $w->whereColumn('n.medido_at', '>', 'r.medido_at')
                    ->orWhere(fn ($e) => $e->whereColumn('n.medido_at', 'r.medido_at')->whereColumn('n.id', '>', 'r.id'))))
            ->orderBy('f.buffer')->orderBy('f.number')->orderBy('r.fiber_id')
            ->get()->map(fn ($r) => $this->fila($r))->all();
    }

    /** Todas las lecturas de un hilo en la caja, de la más nueva a la más vieja. */
    public function historial(int $cajaId, int $fiberId): array
    {
        return $this->consulta($cajaId)->where('r.fiber_id', $fiberId)
            ->orderByDesc('r.medido_at')->orderByDesc('r.id')
            ->get()->map(fn ($r) => $this->fila($r))->all();
    }

    /**
     * Guarda una lectura nueva por hilo, todas o ninguna, con la misma fecha y el mismo medidor. Los hilos sin
     * valor se omiten.
     *
     * @param  array<int,array{fiber_id:int,dbm:mixed}>  $hilos
     * @return int lecturas guardadas
     */
    public function guardar(int $cajaId, array $hilos, array $comunes): int
    {
        $conValor = array_values(array_filter($hilos, fn ($h) => ($h['dbm'] ?? null) !== null && $h['dbm'] !== ''));
        if (! $conValor) {
            throw ValidationException::withMessages(['hilos' => 'Captura al menos una potencia.']);
        }

        $pedidos = array_values(array_unique(array_map(fn ($h) => (int) $h['fiber_id'], $conValor)));
        if (count($pedidos) !== count($conValor)) {
            throw ValidationException::withMessages(['hilos' => 'Hay un hilo repetido en la captura.']);
        }
        $entrada = isset($comunes['entrada_id']) ? (int) $comunes['entrada_id'] : null;
        if ($this->hilosDeLaCaja($cajaId, $pedidos, $entrada) !== count($pedidos)) {
            throw ValidationException::withMessages(['hilos' => 'Hay un hilo que no pertenece a un cable de esta caja.']);
        }

        DB::transaction(function () use ($cajaId, $conValor, $comunes) {
            foreach ($conValor as $h) {
                MapaRedPotenciaHilo::create([
                    'layer_id' => $cajaId,
                    'fiber_id' => (int) $h['fiber_id'],
                    'dbm' => $h['dbm'],
                ] + $comunes);
            }
        });

        return count($conValor);
    }

    /** Cuántos de estos hilos son de un cable (ruta) conectado a la caja: los mismos que muestra la pantalla. */
    private function hilosDeLaCaja(int $cajaId, array $fiberIds, ?int $entrada): int
    {
        return DB::table('mapared_fibers')->whereIn('id', $fiberIds)
            ->whereIn('fiber_id', DB::table('mapared_layers_routes')->where('layer_id', $cajaId)
                ->when($entrada !== null, fn ($q) => $q->where('id', $entrada))->select('route_id'))
            ->count();
    }

    private function consulta(int $cajaId)
    {
        return DB::table('mapared_fiber_power_readings as r')
            ->join('mapared_fibers as f', 'f.id', '=', 'r.fiber_id')
            ->leftJoin('users as u', 'u.id', '=', 'r.medido_por')
            ->where('r.layer_id', $cajaId)
            ->select('r.id', 'r.fiber_id', 'r.entrada_id', 'r.dbm', 'r.medido_at', 'r.medido_por', 'u.name as medido_por_nombre',
                'r.user_id', 'r.nota', 'r.orden_id', 'f.buffer', 'f.number', 'f.color');
    }

    private function fila(object $r): array
    {
        return [
            'id' => (int) $r->id,
            'fiber_id' => (int) $r->fiber_id,
            'entrada_id' => $r->entrada_id === null ? null : (int) $r->entrada_id,
            'buffer' => (int) $r->buffer,
            'numero' => (int) $r->number,
            'color' => $r->color,
            'dbm' => (float) $r->dbm,
            'medido_at' => $r->medido_at,
            'medido_por' => (int) $r->medido_por,
            'medido_por_nombre' => $r->medido_por_nombre,
            'user_id' => (int) $r->user_id,
            'nota' => $r->nota,
            'orden_id' => $r->orden_id === null ? null : (int) $r->orden_id,
        ];
    }
}
