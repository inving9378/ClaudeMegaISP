<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Models\MapaRedProyect;
use Illuminate\Support\Facades\DB;

/**
 * #1930 (Nomenclatura automática 3/6) — paso de capas y carpetas entre Proyectos y Red.
 *
 * - Valida el valor (solo `project` o `network`).
 * - Guarda con Eloquent: los eventos de MapaRedLayer escriben `mapared_historial` e invalidan la caché de nodos.
 * - Al pasar a Red, las filas de `nomenclatures` ligadas a la caja quedan asignables solas (Nomenclature::asignables
 *   consulta la clasificación de la caja; no hay que copiar nada).
 * - Una caja de segundo nivel con clientes asignados NO regresa a Proyectos; en carpetas, si cualquier caja del
 *   subárbol los tiene. El bloqueo es de todo o nada (no se cambia nada si alguna caja lo impide).
 */
class ClasificacionCapaService
{
    public const VALORES = ['project', 'network'];

    /** @return array{cambiadas:int} */
    public function cambiar(MapaRedLayer|MapaRedProyect $objeto, string $valor): array
    {
        if (! in_array($valor, self::VALORES, true)) {
            throw new ClasificacionInvalidaException('La clasificación debe ser «project» o «network».');
        }

        return DB::transaction(function () use ($objeto, $valor) {
            $ids = $this->idsDeCapas($objeto);
            $capas = MapaRedLayer::query()->whereIn('id', $ids)->lockForUpdate()->get();

            if ($valor === 'project') {
                $this->exigirSinClientes($capas->where('classification', 'network'));
            }

            $cambiadas = 0;
            foreach ($capas as $capa) {
                if ($capa->classification === $valor) {
                    continue;
                }
                $capa->classification = $valor;
                $capa->save();
                $cambiadas++;
            }

            return ['cambiadas' => $cambiadas];
        });
    }

    /** ¿El cambio a Red incluye al menos una caja de segundo nivel? (la confirmación de quien instala aplica solo ahí). */
    public function incluyeCajasDeServicio(MapaRedLayer|MapaRedProyect $objeto): bool
    {
        return MapaRedLayer::query()->whereIn('id', $this->idsDeCapas($objeto))->where('dialog', 'service_box')->exists();
    }

    /** @return int[] */
    private function idsDeCapas(MapaRedLayer|MapaRedProyect $objeto): array
    {
        if ($objeto instanceof MapaRedLayer) {
            return [$objeto->id];
        }

        return array_map(fn ($r) => (int) $r->id, DB::select(
            'with recursive subtree as (select id from mapared_proyects where id=? union all select p.id from mapared_proyects p join subtree s on p.parent_id=s.id) select id from mapared_layers where project_id in (select id from subtree)',
            [$objeto->id]
        ));
    }

    private function exigirSinClientes($capas): void
    {
        $cajas = $capas->where('dialog', 'service_box')->pluck('id');
        if ($cajas->isEmpty()) {
            return;
        }
        $clientes = DB::table('nomenclatures')->whereIn('mapared_layer_id', $cajas)->whereNotNull('client_id')->count();
        if ($clientes > 0) {
            throw new ClasificacionInvalidaException($clientes === 1
                ? 'Esta caja tiene 1 cliente asignado; reasígnalo antes de pasarla a Proyectos.'
                : "Esta caja tiene {$clientes} clientes asignados; reasígnalos antes de pasarla a Proyectos.");
        }
    }
}
