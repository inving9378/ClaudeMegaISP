<?php

namespace App\Modules\Addons\Roadmap\Services\Control;

use App\Modules\Addons\Roadmap\Models\DevctlComponent;
use App\Modules\Addons\Roadmap\Models\DevctlComponentHistory;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * #2200 — cambios que hace una persona sobre el inventario. Cada uno deja renglón en el historial.
 * No escribe en roadmap_items: el vínculo vive en devctl_component_items.
 */
class RevisionComponentes
{
    /** Clasificar marca el componente como revisado: el descubrimiento deja de tocar nombre y tipo. */
    public function clasificar(DevctlComponent $componente, string $clasificacion, string $motivo, int $userId): DevctlComponent
    {
        return DB::transaction(function () use ($componente, $clasificacion, $motivo, $userId) {
            $c = DevctlComponent::query()->lockForUpdate()->findOrFail($componente->id);
            $antes = $c->clasificacion;
            if ($antes === $clasificacion) {
                throw ValidationException::withMessages(['clasificacion' => 'El componente ya tiene esa clasificación.']);
            }

            $c->clasificacion = $clasificacion;
            $c->revisado_at = now();
            $c->revisado_por_id = $userId;
            $c->save();

            $this->historial($c->id, 'clasificado', [
                'clasificacion' => [$antes, $clasificacion],
                'motivo'        => $motivo,
            ], $userId);

            return $c;
        });
    }

    /**
     * Confirma o rechaza el vínculo con un item. Desvincular es «rechazado», nunca borrar la fila:
     * así el descubrimiento no vuelve a sugerirlo.
     *
     * @return bool false = ya estaba así, no se escribió nada
     */
    public function vincular(DevctlComponent $componente, int $itemId, string $estado, int $userId): bool
    {
        return DB::transaction(function () use ($componente, $itemId, $estado, $userId) {
            // El candado del componente serializa dos altas simultáneas del mismo vínculo.
            DevctlComponent::query()->lockForUpdate()->findOrFail($componente->id);
            $fila = DB::table('devctl_component_items')
                ->where('component_id', $componente->id)->where('roadmap_item_id', $itemId)
                ->first(['id', 'estado']);

            if (! $fila && $estado === 'rechazado') {
                throw ValidationException::withMessages(['estado' => 'Ese item no está vinculado a este componente.']);
            }
            if ($fila && $fila->estado === $estado) {
                return false;
            }

            $revision = ['estado' => $estado, 'revisado_por_id' => $userId, 'revisado_at' => now(), 'updated_at' => now()];
            if ($fila) {
                DB::table('devctl_component_items')->where('id', $fila->id)->update($revision);
            } else {
                DB::table('devctl_component_items')->insert($revision + [
                    'component_id' => $componente->id, 'roadmap_item_id' => $itemId, 'created_at' => now(),
                ]);
            }

            $this->historial($componente->id, 'vinculo', [
                'roadmap_item_id' => $itemId,
                'vinculo'         => [$fila->estado ?? null, $estado],
            ], $userId);

            return true;
        });
    }

    private function historial(int $componentId, string $evento, array $cambios, int $userId): void
    {
        DevctlComponentHistory::create([
            'component_id' => $componentId,
            'evento'       => $evento,
            'cambios'      => $cambios,
            'origen'       => 'persona',
            'user_id'      => $userId,
        ]);
    }
}
