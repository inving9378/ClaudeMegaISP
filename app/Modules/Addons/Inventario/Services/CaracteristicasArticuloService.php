<?php

namespace App\Modules\Addons\Inventario\Services;

use App\Modules\Addons\Inventario\Models\InventoryItemCaracteristica as Car;
use Illuminate\Support\Facades\DB;

/**
 * #2540 (E4 de #2516) — características del artículo (pares clave/valor) en la pestaña de la ficha.
 * Detrás de `inventario.caracteristicas_articulo` (apagada por defecto) además de la ficha de #2518.
 * Quitar una característica borra solo ese par; el artículo no se toca.
 */
class CaracteristicasArticuloService
{
    public static function habilitada(): bool
    {
        return FichaArticuloService::habilitada() && (bool) config('inventario.caracteristicas_articulo', false);
    }

    /** Todas las del artículo en una sola consulta, ya ordenadas. */
    public function listar(int $itemId): array
    {
        return Car::where('inventory_item_id', $itemId)->orderBy('orden')->orderBy('id')
            ->get(['id', 'clave', 'valor', 'orden'])->toArray();
    }

    public function agregar(int $itemId, array $d): array
    {
        $orden = (int) Car::where('inventory_item_id', $itemId)->max('orden') + 1;
        Car::create(['inventory_item_id' => $itemId, 'clave' => trim($d['clave']), 'valor' => $this->valor($d), 'orden' => $orden]);

        return $this->listar($itemId);
    }

    public function editar(int $itemId, int $id, array $d): ?array
    {
        $c = Car::where('inventory_item_id', $itemId)->find($id);
        if (! $c) {
            return null;
        }
        $c->update(['clave' => trim($d['clave']), 'valor' => $this->valor($d)]);

        return $this->listar($itemId);
    }

    public function quitar(int $itemId, int $id): ?array
    {
        $n = Car::where('inventory_item_id', $itemId)->whereKey($id)->delete();

        return $n ? $this->listar($itemId) : null;
    }

    /** Recibe los ids en el orden nuevo; ignora los que no son de este artículo. */
    public function ordenar(int $itemId, array $ids): array
    {
        $propias = Car::where('inventory_item_id', $itemId)->pluck('id')->all();
        $ids = array_values(array_intersect(array_map('intval', $ids), $propias));
        DB::transaction(function () use ($ids, $itemId) {
            foreach ($ids as $i => $id) {
                Car::where('inventory_item_id', $itemId)->whereKey($id)->update(['orden' => $i + 1]);
            }
        });

        return $this->listar($itemId);
    }

    private function valor(array $d): ?string
    {
        $v = trim((string) ($d['valor'] ?? ''));

        return $v === '' ? null : $v;
    }
}
