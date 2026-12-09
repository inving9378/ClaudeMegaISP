<?php

namespace App\Modules\Addons\Inventario\Services;

use App\Models\InventoryStore;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * #2517 (E1 de #2516) — Tablero general de inventario. Solo LECTURA y con consultas agregadas:
 * un número fijo de consultas sin importar cuántos almacenes haya (sin N+1).
 */
class TableroInventarioService
{
    public static function habilitado(): bool
    {
        return (bool) config('inventario.tablero_habilitado');
    }

    /** Almacenes que la persona puede ver, con la misma regla que la lista de almacenes (#2374 + scope #865). */
    public function almacenesVisibles(User $user)
    {
        $q = InventoryStore::query()->orderBy('inventory_stores.name');
        if (! InventoryStore::puedeVerTodos($user)) {
            $q->accesiblesPara($user);
        }

        return $q->get(['inventory_stores.id', 'inventory_stores.name', 'inventory_stores.user_id']);
    }

    public function datos(User $user, ?int $almacenId = null, int $limiteMovimientos = 15): array
    {
        $visibles = $this->almacenesVisibles($user);
        $filtro = $almacenId ? $visibles->where('id', $almacenId)->values() : $visibles;
        $ids = $filtro->pluck('id')->all();
        $tipoAlmacen = InventoryStore::class;

        $responsables = DB::table('users')->whereIn('id', $filtro->pluck('user_id')->filter()->unique()->all())
            ->get(['id', 'name', 'father_last_name'])->keyBy('id');

        // Artículos y unidades por almacén (una consulta).
        $existencias = $ids ? DB::table('inventory_item_stocks')
            ->whereNull('deleted_at')->where('modelable_type', $tipoAlmacen)->whereIn('modelable_id', $ids)
            ->where('current_stock', '>', 0)
            ->groupBy('modelable_id')
            ->selectRaw('modelable_id as almacen, COUNT(DISTINCT inventory_item_id) as articulos, SUM(current_stock) as unidades')
            ->get()->keyBy('almacen') : collect();

        // Zonas por almacén (una consulta).
        $zonas = $ids ? DB::table('store_zones')->whereIn('store_id', $ids)->groupBy('store_id')
            ->selectRaw('store_id as almacen, COUNT(*) as zonas')->pluck('zonas', 'almacen') : collect();

        // Bajo mínimo por almacén (una consulta): existencia (sin registro = 0) menor al mínimo, o agotado.
        $bajos = $ids ? DB::table('inventory_stock_levels as l')
            ->join('inventory_items as i', 'i.id', '=', 'l.inventory_item_id')
            ->leftJoinSub(
                DB::table('inventory_item_stocks')->whereNull('deleted_at')->where('modelable_type', $tipoAlmacen)
                    ->whereIn('modelable_id', $ids)
                    ->groupBy('inventory_item_id', 'modelable_id')
                    ->selectRaw('inventory_item_id, modelable_id, SUM(current_stock) as ex'),
                'e',
                fn ($j) => $j->on('e.inventory_item_id', '=', 'l.inventory_item_id')->on('e.modelable_id', '=', 'l.inventory_store_id')
            )
            ->whereNull('i.deleted_at')->whereIn('l.inventory_store_id', $ids)
            ->whereRaw('(COALESCE(e.ex, 0) <= 0 OR COALESCE(e.ex, 0) < l.minimo)')
            ->groupBy('l.inventory_store_id')
            ->selectRaw('l.inventory_store_id as almacen, COUNT(*) as bajos')
            ->pluck('bajos', 'almacen') : collect();

        $tarjetas = $filtro->map(function ($s) use ($existencias, $zonas, $bajos, $responsables) {
            $e = $existencias->get($s->id);
            $r = $responsables->get($s->user_id);

            return [
                'id' => (int) $s->id,
                'nombre' => $s->name,
                'responsable' => $r ? trim($r->name . ' ' . ($r->father_last_name ?? '')) : null,
                'articulos' => (int) ($e->articulos ?? 0),
                'unidades' => round((float) ($e->unidades ?? 0), 2),
                'zonas' => (int) ($zonas[$s->id] ?? 0),
                'bajo_minimo' => (int) ($bajos[$s->id] ?? 0),
            ];
        })->values();

        $articulos = $ids ? (int) DB::table('inventory_item_stocks')
            ->whereNull('deleted_at')->where('modelable_type', $tipoAlmacen)->whereIn('modelable_id', $ids)
            ->where('current_stock', '>', 0)->distinct()->count('inventory_item_id') : 0;

        return [
            'resumen' => [
                'almacenes' => count($ids),
                'articulos' => $articulos,
                'bajo_minimo' => (int) $tarjetas->sum('bajo_minimo'),
                // Compras a proveedor sin recoger (Q4 de #2516): facturas pending/dispatched.
                'por_recoger' => (int) DB::table('supplier_invoices')->whereIn('status', ['pending', 'dispatched'])->count(),
            ],
            'almacenes' => $tarjetas,
            'filtro' => $visibles->map(fn ($s) => ['id' => (int) $s->id, 'nombre' => $s->name])->values(),
            'movimientos' => $ids ? $this->ultimosMovimientos($ids, $limiteMovimientos) : [],
        ];
    }

    /** Últimos movimientos que entran o salen de los almacenes dados (una consulta). */
    public function ultimosMovimientos(array $ids, int $limite): array
    {
        $t = InventoryStore::class;

        return DB::table('inventory_movements as m')
            ->join('inventory_items as i', 'i.id', '=', 'm.inventory_item_id')
            ->leftJoin('inventory_stores as sd', fn ($j) => $j->on('sd.id', '=', 'm.movementable_to_id')->where('m.movementable_to_type', $t))
            ->leftJoin('inventory_stores as so', fn ($j) => $j->on('so.id', '=', 'm.movementable_from_id')->where('m.movementable_from_type', $t))
            ->leftJoin('store_zones as z', 'z.id', '=', 'm.store_zone_id')
            ->whereNull('m.deleted_at')
            ->where(function ($q) use ($t, $ids) {
                $q->where(fn ($w) => $w->where('m.movementable_to_type', $t)->whereIn('m.movementable_to_id', $ids))
                    ->orWhere(fn ($w) => $w->where('m.movementable_from_type', $t)->whereIn('m.movementable_from_id', $ids));
            })
            ->orderByDesc('m.created_at')->orderByDesc('m.id')->limit($limite)
            ->get(['m.id', 'm.created_at', 'm.quantity', 'm.movementable_to_type', 'm.movementable_from_type',
                'i.name as articulo', 'i.unidad', 'sd.name as almacen_destino', 'so.name as almacen_origen', 'z.name as zona'])
            ->map(function ($m) use ($t) {
                $entra = $m->movementable_to_type === $t;
                $sale = $m->movementable_from_type === $t;
                $tipo = $entra && $sale ? 'traspaso' : ($entra ? 'entrada' : 'entrega');

                return [
                    'id' => (int) $m->id,
                    'fecha' => $m->created_at,
                    'articulo' => $m->articulo,
                    'unidad' => $m->unidad,
                    'almacen' => $entra ? $m->almacen_destino : $m->almacen_origen,
                    'zona' => $m->zona,
                    'tipo' => $tipo,
                    'cantidad' => round((float) $m->quantity, 2),
                ];
            })->all();
    }
}
