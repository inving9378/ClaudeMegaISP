<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Models\Task;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Models\MapaRedOrdenElemento;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * #3095 — flujo Proyectos→Red F2: órdenes de Talento que salen de elementos de Proyectos.
 * La orden la crea el alta de Talento; aquí solo se valida, se liga (mapared_orden_elementos) y se
 * marca el estado de obra. Los clientes no entran: ni se ligan ni se listan.
 */
class OrdenDesdeMapaService
{
    public const PERMISO = 'mapared_generar_orden';

    private const YA_HECHOS = ['ejecutado', 'validado'];

    /** Los elementos pedidos que se pueden mandar a una orden, o el motivo por el que no. */
    public function validar(array $ids): Collection|string
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $layers = MapaRedLayer::without('service_box')->whereIn('id', $ids)->lockForUpdate()->get();

        if ($layers->count() !== count($ids)) {
            return 'Alguno de los elementos ya no existe en el mapa.';
        }
        foreach ($layers as $l) {
            if ($l->dialog === 'client' || $l->classification !== 'project') {
                return "«{$this->nombre($l)}» no es un elemento de Proyectos.";
            }
            if (in_array($l->estado_obra, self::YA_HECHOS, true)) {
                return "«{$this->nombre($l)}» ya está ejecutado.";
            }
        }
        foreach ($this->vigentes($layers->modelKeys()) as $v) {
            if ($this->ordenViva($v)) {
                return "«{$this->nombre($layers->firstWhere('id', $v->elemento_id))}» ya está en la orden #{$v->orden_id}.";
            }
        }

        return $layers;
    }

    /** Dentro de la transacción del alta, con lo que devolvió validar(). */
    public function vincular(int $tareaId, Collection $layers): void
    {
        // Liga de una orden eliminada: se conserva la fila y se libera el elemento.
        $this->vigentes($layers->modelKeys())->each->update(['estado' => 'revertido']);

        foreach ($layers as $l) {
            MapaRedOrdenElemento::create([
                'orden_tipo' => 'task', 'orden_id' => $tareaId,
                'elemento_tipo' => 'layer', 'elemento_id' => $l->id,
            ]);
            $l->estado_obra = 'en_ejecucion';
            $l->save(); // por el modelo: deja historial
        }
    }

    /** Punto «lat,lng» del primer elemento con ubicación, para tasks.geo_data. */
    public function punto(Collection $layers): ?string
    {
        foreach ($layers as $l) {
            $c = $l->coords;
            $p = isset($c['lat']) ? $c : (is_array($c) ? reset($c) : null);
            if (isset($p['lat'], $p['lng'])) {
                return "{$p['lat']},{$p['lng']}";
            }
        }

        return null;
    }

    /** Órdenes ligadas a un elemento. Solo número, tipo y estado: sin datos de personas. */
    public function ordenesDe(int $layerId): array
    {
        return DB::table('mapared_orden_elementos as v')
            ->leftJoin('tasks as t', 't.id', '=', 'v.orden_id')
            ->leftJoin('talento_work_order_types as tt', 'tt.id', '=', 't.talento_type_id')
            ->where('v.orden_tipo', 'task')->where('v.elemento_tipo', 'layer')->where('v.elemento_id', $layerId)
            ->orderByDesc('v.id')
            ->get(['v.orden_id', 'v.estado as liga', 't.status', 't.deleted_at', 't.id as tarea', 'tt.name as tipo'])
            ->map(fn ($r) => [
                'id' => (int) $r->orden_id,
                'tipo' => $r->tipo,
                'estado' => $r->status,
                'liga' => $r->liga,
                'eliminada' => ! $r->tarea || $r->deleted_at !== null,
            ])->all();
    }

    /** Elementos de la misma carpeta que todavía se pueden sumar a una orden. */
    public function disponiblesJunto(MapaRedLayer $layer): array
    {
        return MapaRedLayer::without('service_box')
            ->where('project_id', $layer->project_id)->where('classification', 'project')
            ->where('dialog', '!=', 'client')
            ->where(fn ($q) => $q->whereNull('estado_obra')->orWhereNotIn('estado_obra', self::YA_HECHOS))
            ->whereNotIn('id', function ($q) {
                $q->from('mapared_orden_elementos as v')->join('tasks as t', 't.id', '=', 'v.orden_id')
                    ->where('v.orden_tipo', 'task')->where('v.elemento_tipo', 'layer')->where('v.estado', '!=', 'revertido')
                    ->whereNull('t.deleted_at')->select('v.elemento_id');
            })
            ->orderBy('id')->limit(500)
            ->get(['id', 'dialog', 'label', 'text', 'data'])
            ->map(fn ($l) => ['id' => $l->id, 'nombre' => $this->nombre($l)])->all();
    }

    public function nombre(MapaRedLayer $l): string
    {
        return (string) ($l->dialog === 'client' ? "Elemento #{$l->id}" : ($l->text_node ?: "Elemento #{$l->id}"));
    }

    private function vigentes(array $ids): Collection
    {
        return MapaRedOrdenElemento::vigentes()->where('elemento_tipo', 'layer')->whereIn('elemento_id', $ids)->get();
    }

    private function ordenViva(MapaRedOrdenElemento $v): bool
    {
        // Las órdenes del sistema anterior (talento_work_order) no se liberan solas.
        return $v->orden_tipo !== 'task' || Task::whereKey($v->orden_id)->exists();
    }
}
