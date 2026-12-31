<?php

namespace App\Services\Inventario;

use App\Http\HelpersModule\module\inventory\inventoryitemstock\InventoryItemStockDatatableHelper;
use App\Models\InventoryItem;
use App\Models\InventoryItemStock;
use App\Models\InventoryStore;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Catálogo de artículos en tarjetas (#2489, Paso 7 de #2373). Solo lectura: una fila por artículo con su
 * existencia total dentro del alcance de quien consulta (el mismo de la tabla de artículos). Sin costos.
 */
class CatalogoArticulosService
{
    public const POR_PAGINA = 24;

    /** Mínimo = middle_limit y máximo = high_limit del artículo (las alertas del Paso 4 aún no tienen otras columnas). */
    public function listar(User $user, array $f): array
    {
        $alcance = (new InventoryItemStockDatatableHelper())->conAlcance(InventoryItemStock::query());

        $soloAlmacen = ! empty($f['almacen_id']);
        if ($soloAlmacen) {
            $alcance->where('modelable_type', InventoryStore::class)->where('modelable_id', (int) $f['almacen_id']);
        }
        if (! empty($f['user_id'])) {
            $alcance->where('modelable_type', User::class)->where('modelable_id', (int) $f['user_id']);
        }
        $restringido = $soloAlmacen || ! empty($f['user_id']) || ! $this->veTodo($user);

        $totales = $alcance->selectRaw('inventory_item_id, SUM(current_stock) as total')->groupBy('inventory_item_id');

        $q = InventoryItem::query()
            ->join('inventory_item_types as t', 't.id', '=', 'inventory_items.inventory_item_type_id')
            ->{$restringido ? 'joinSub' : 'leftJoinSub'}($totales, 's', 's.inventory_item_id', '=', 'inventory_items.id')
            ->select('inventory_items.*', 't.name as tipo_nombre', 't.type as tipo_clase', DB::raw('COALESCE(s.total, 0) as total'))
            ->selectSub(
                DB::table('inventory_item_media as m')->select('m.url')->whereColumn('m.inventory_item_id', 'inventory_items.id')->orderBy('m.order')->limit(1),
                'foto'
            );

        if (! empty($f['tipo_id'])) {
            $q->where('inventory_items.inventory_item_type_id', (int) $f['tipo_id']);
        }
        if (($f['chip'] ?? '') === 'material') {
            $q->where('t.type', 'material');
        } elseif (($f['chip'] ?? '') === 'herramienta') {
            $q->where('t.type', 'tool');
        } elseif (($f['chip'] ?? '') === 'bajo_minimo') {
            $q->whereRaw('CAST(inventory_items.middle_limit AS DECIMAL(14,2)) > 0')
                ->whereRaw('COALESCE(s.total, 0) <= CAST(inventory_items.middle_limit AS DECIMAL(14,2))');
        }
        if (($b = trim((string) ($f['q'] ?? ''))) !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $b) . '%';
            $q->where(function ($w) use ($like, $b) {
                $w->where('inventory_items.name', 'like', $like)
                    ->orWhere('t.name', 'like', $like);
                if (mb_strlen($b) >= 3) { // #3750: serie parcial, mínimo 3 caracteres
                    $w->orWhere('inventory_items.serial_number', 'like', $like);
                }
                if (ctype_digit($b)) {
                    $w->orWhere('inventory_items.id', (int) $b);
                }
                if (preg_match('/^ART[\s-]?(\d+)$/i', $b, $m)) { // código que muestra la ficha: ART-N
                    $w->orWhere('inventory_items.id', (int) $m[1]);
                }
            });
        }

        $p = $q->orderBy('inventory_items.name')->paginate(self::POR_PAGINA, ['*'], 'page', max(1, (int) ($f['page'] ?? 1)));

        return [
            'data' => $p->getCollection()->map(fn ($i) => $this->tarjeta($i))->values(),
            'pagina' => $p->currentPage(),
            'ultima' => $p->lastPage(),
            'total' => $p->total(),
        ] + (($f['page'] ?? 1) > 1 ? [] : [
            'tipos' => \App\Models\InventoryItemType::orderBy('name')->get(['id', 'name']),
            'usuarios' => User::whereIn('id', InventoryItemStock::where('modelable_type', User::class)->where('current_stock', '>', 0)->select('modelable_id'))
                ->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** Ficha: lo de la tarjeta + desglose por almacén y custodia de técnicos, dentro del alcance de quien consulta. */
    public function ficha(User $user, int $id): ?array
    {
        $item = InventoryItem::with('inventory_item_type')->find($id);
        if (! $item) {
            return null;
        }
        $stocks = (new InventoryItemStockDatatableHelper())->conAlcance(InventoryItemStock::query())
            ->where('inventory_item_id', $id)->get();

        $almacenes = InventoryStore::whereIn('id', $stocks->where('modelable_type', InventoryStore::class)->pluck('modelable_id'))->pluck('name', 'id');
        $usuarios = User::whereIn('id', $stocks->where('modelable_type', User::class)->pluck('modelable_id'))->pluck('name', 'id');

        $item->total = $stocks->sum('current_stock');
        $item->tipo_nombre = $item->inventory_item_type->name ?? '';
        $item->tipo_clase = $item->inventory_item_type->type ?? '';
        $item->foto = \App\Models\InventoryItemMedia::where('inventory_item_id', $id)->orderBy('order')->value('url');

        return $this->tarjeta($item) + [
            'maximo' => $this->numero($item->high_limit),
            'almacenes' => $stocks->where('modelable_type', InventoryStore::class)
                ->map(fn ($s) => ['nombre' => $almacenes[$s->modelable_id] ?? '—', 'existencia' => (float) $s->current_stock])->values(),
            'custodia' => $stocks->where('modelable_type', User::class)
                ->map(fn ($s) => ['nombre' => $usuarios[$s->modelable_id] ?? '—', 'existencia' => (float) $s->current_stock])->values(),
            'puede_editar' => (bool) ($user->isAdmin() || $user->can('inventory_item_edit_inventory_item')),
        ];
    }

    public function tarjeta($i): array
    {
        $total = (float) $i->total;
        $min = $this->numero($i->middle_limit);

        return [
            'id' => $i->id,
            'nombre' => $i->name,
            'codigo' => $i->serial_number ?: 'ART-' . $i->id,
            'descripcion' => $i->description,
            'tipo' => $i->tipo_nombre,
            'clase' => $i->tipo_clase === 'tool' ? 'herramienta' : 'material',
            'unidad' => $i->unidad === 'metro' ? 'metro' : 'pieza',
            'existencia' => $total,
            'existencia_texto' => InventoryItem::formatearCantidad($total, $i->unidad),
            'minimo' => $min,
            'estado' => $total <= 0 ? 'agotado' : (($min ?? 0) > 0 && $total <= $min ? 'bajo' : 'disponible'),
            'foto' => $i->foto ? asset('storage/' . ltrim($i->foto, '/')) : null,
        ];
    }

    private function numero($v): ?float
    {
        return is_numeric($v) ? (float) $v : null;
    }

    private function veTodo(User $user): bool
    {
        return $user->isAdmin() || $user->isSuperAdmin() || $user->can('inventory_store_view_inventory_store');
    }
}
