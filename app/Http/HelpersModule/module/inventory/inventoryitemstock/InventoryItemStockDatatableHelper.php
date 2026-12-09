<?php


namespace App\Http\HelpersModule\module\inventory\inventoryitemstock;


use App\Http\HelpersModule\module\base\HelperModuleDatatable;
use App\Models\Client;
use App\Models\InventoryItemStock;
use App\Models\InventoryItemStoreZone;
use App\Models\InventoryReservation;
use App\Models\InventoryStore;
use App\Models\StoreZone;
use App\Models\User;
use Illuminate\Support\Arr;

class InventoryItemStockDatatableHelper extends HelperModuleDatatable
{
    public function __construct()
    {
        parent::__construct(InventoryItemStock::class, 'InventoryItemStock');
    }

    public function count($filters = null)
    {
        if (!empty($filters)) {
            return $this->conAlcance($this->model::filters($this->columns, null, $filters))->count();
        }

        return $this->conAlcance($this->model::select('*'))->count();
    }

    /**
     * Qué existencias ve quien consulta. 2-dic-2026 (Irving: «Mostrador tiene acceso a inventarios pero tampoco
     * pueden verlos»): quien puede ver los almacenes (Mostrador, su supervisor, administración) ve todas; los demás,
     * lo que tienen a su nombre y el almacén del que son responsables. Antes ese filtro solo estaba en el conteo y no
     * en las filas: con el conteo en 0 la tabla salía vacía.
     */
    public function conAlcance($query)
    {
        $user = auth()->user();
        if (! $user || $user->isAdmin() || $user->isSuperAdmin() || $user->can('inventory_store_view_inventory_store')) {
            return $query;
        }

        return $query->where(function ($q) use ($user) {
            // Lo que pertenece al usuario
            $q->where('modelable_type', User::class)
                ->where('modelable_id', $user->id);

            // El almacén del que es responsable
            $almacen = $this->authUserEsResponsableDeAlmacenDevuelveAlmacen();
            if ($almacen) {
                $q->orWhere(function ($q2) use ($almacen) {
                    $q2->where('modelable_type', InventoryStore::class)
                        ->where('modelable_id', $almacen->id);
                });
            }
        });
    }


    public function ordering_query($start, $limit, $order, $dir, $filters = null)
    {
        // 1. Base query (con o sin filtros)
        $query = $this->conAlcance($filters
            ? $this->model::filters($this->columns, null, $filters)
            : $this->model::query());

        $query->offset($start)
            ->limit($limit)
            ->orderBy($order, $dir);
        return $query->get();
    }

    public function searching_query($start, $limit, $order, $dir, $search, $filters = null)
    {
        $query = $this->conAlcance($this->model::filters($this->columns, $search, $filters))
            ->select('*')
            ->offset($start)
            ->limit($limit)
            ->orderBy($order, $dir);

        return $query->get();
    }

    public function filtering_query($search)
    {
        return $this->conAlcance($this->model::filters($this->columns, $search))->count();
    }


    public function transform($request)
    {
        $data = array();

        $type_modal_edit = $this->includeButtonEditTypeModalIfIsRequested($request)
            ? '_type_modal' : '';

        if (!empty($request['array'])) {
            $this->precargarPagina($request['array']);
            $puedeEditar = auth()->user() && (auth()->user()->can('inventory_item_edit_inventory_item') || auth()->user()->isAdmin());
            foreach ($request['array'] as $key => $value) {
                $id = $value->id;
                $zone = $this->getZoneName($value);
                foreach ($this->columns as $val) {
                    if ($val == 'inventory_item_name') {
                        $value->inventory_item_name = $value->inventory_item->name ?? '';
                    }
                    if ($val == 'inventory_item_description') {
                        $value->inventory_item_description = $value->inventory_item->description ?? '';
                    }

                    if ($val == 'location') {
                        $value->location = $this->getNameModelable($value->modelable) ?? '';
                    }
                    if ($val == 'type') {
                        $value->type = $value->inventory_item->inventory_item_type->name ?? '';
                    }

                    if ($val == 'status_item') {
                        $value->status_item = $value->inventory_item->status_item ?? '';
                    }
                    if ($val == 'serial_number') {
                        $value->serial_number = $value->inventory_item->serial_number ?? '';
                    }
                    if ($val == 'zone') {
                        $value->zone = $zone['zone_name'] ?? '';
                    }
                    if ($val == 'reserved_stock') {
                        $value->reserved_stock = $value->reserved_stock ?? 0;
                    }
                    $nestedData[$val] = $value->$val;
                    if ($val == 'current_stock') {
                        $nestedData[$val] = \App\Models\InventoryItem::formatearCantidad($value->current_stock, $value->inventory_item->unidad ?? null);
                    }
                }

                $info = [
                    'id' => $id,
                    'module' => $this->moduleName,
                    'group' => 'inventory_item',
                    'submodule' => 'inventory_item',
                    'current_stock' => $value->current_stock,
                    'id_item' => $value->inventory_item->id,
                    'url_image' => $value->first_image_url,
                    'is_custom' => $value->inventory_item->inventory_item_custom_model_id,
                    'puede_editar' => $puedeEditar,
                ];

                if ($type_modal_edit) $info = Arr::add($info, 'modal', $request['request']->modal['modal']);
                if (!empty($type_modal_edit)) {
                    $nestedData['action'] = view('meganet.shared.table.module.inventory.inventory_item.actions' . $type_modal_edit, $info)->toHtml();
                }
                $nestedData['media'] = view('meganet.shared.table.module.inventory.inventory_item.media', $info)->toHtml();
                if ($value->modelable instanceof InventoryStore) {
                    $nestedData['zone'] = view('meganet.shared.table.module.inventory.inventory_item.zone', array_merge($info, ['store_id' => $value->modelable->id, 'zone_name' => $zone['zone_name'], 'zone_id' => $zone['zone_id']]))->toHtml();
                }

                $nestedData['created_at'] = view('meganet.shared.table.column_timestamp', [
                    'value' => $value,
                    'column' => 'created_at',
                ])->toHtml();

                $nestedData['updated_at'] = view('meganet.shared.table.column_timestamp', [
                    'value' => $value,
                    'column' => 'updated_at',
                ])->toHtml();

                $tdClass = $this->getTdClass($value);
                $nestedData['class_table_row'] = [
                    'td' => $tdClass
                ];


                $data[] = $nestedData;
            }
        }

        return [
            "draw" => intval($request['request']->input('draw')),
            "recordsTotal" => intval($request['totalData']),
            "recordsFiltered" => intval($request['totalFiltered']),
            "data" => $data
        ];
    }


    /**
     * #2528: antes cada fila hacía ~37 consultas (zona una vez por columna, lo reservado, el artículo, el tipo, el
     * dueño, la foto). Aquí se cargan una vez para toda la página; el resultado es el mismo.
     */
    private function precargarPagina($filas): void
    {
        $filas->load([
            'inventory_item.inventory_item_type',
            'modelable',
            'medias' => fn ($q) => $q->orderBy('order', 'asc'),
        ]);
        $filas->loadMorph('modelable', [Client::class => ['client_main_information']]);

        $itemIds = $filas->pluck('inventory_item_id')->unique()->values();

        // Lo reservado: una suma agrupada en lugar de una por fila.
        $reservas = InventoryReservation::whereIn('inventory_item_id', $itemIds)
            ->groupBy('inventory_item_id', 'modelable_id', 'modelable_type')
            ->selectRaw('inventory_item_id, modelable_id, modelable_type, SUM(quantity) as total')
            ->get()
            ->keyBy(fn ($r) => $r->inventory_item_id . '|' . $r->modelable_id . '|' . $r->modelable_type);

        // Las zonas de los artículos que están en almacén.
        $enAlmacen = $filas->where('modelable_type', InventoryStore::class);
        $asignaciones = $enAlmacen->isEmpty() ? collect() : InventoryItemStoreZone::whereIn('inventory_item_id', $enAlmacen->pluck('inventory_item_id')->unique()->values())
            ->whereIn('inventory_store_id', $enAlmacen->pluck('modelable_id')->unique()->values())
            ->orderBy('id')
            ->get()
            ->groupBy(fn ($z) => $z->inventory_item_id . '|' . $z->inventory_store_id)
            ->map->first();
        $zonas = StoreZone::whereIn('id', $asignaciones->pluck('store_zone_id')->filter()->unique()->values())->get()->keyBy('id');

        foreach ($filas as $fila) {
            $total = $reservas->get($fila->inventory_item_id . '|' . $fila->modelable_id . '|' . $fila->modelable_type)?->total;
            $fila->reservadoPrecargado = $total ?: 0;

            if ($fila->modelable_type == InventoryStore::class) {
                $asignada = $asignaciones->get($fila->inventory_item_id . '|' . $fila->modelable_id);
                $storeZoneId = $asignada ? $asignada->store_zone_id : null;
                $fila->zonaPrecargada = [
                    'zone_name' => $storeZoneId ? ($zonas->get($storeZoneId)->name ?? '') : '',
                    'zone_id' => $storeZoneId,
                ];
            }
        }
    }

    private function getZoneName($inventoryItemStock)
    {
        if ($inventoryItemStock->zonaPrecargada !== null) {
            return $inventoryItemStock->zonaPrecargada;
        }
        $arrayReturn = [];
        $zoneName = '';
        $storeZoneId = null;
        if ($inventoryItemStock->modelable_type == 'App\Models\InventoryStore') {
            $storeId = $inventoryItemStock->modelable_id;
            $inventoryItemId = $inventoryItemStock->inventory_item_id;
            $inventoryItemStoreZone = InventoryItemStoreZone::where('inventory_item_id', $inventoryItemId)->where('inventory_store_id', $storeId)->first();
            $storeZoneId = $inventoryItemStoreZone ? $inventoryItemStoreZone->store_zone_id : null;
            if ($storeZoneId) {
                $storeZone = StoreZone::find($storeZoneId);
                $zoneName = $storeZone ? $storeZone->name : '';
            }
        }
        return [
            'zone_name' => $zoneName,
            'zone_id' => $storeZoneId
        ];
    }


    public function authUserEsResponsableDeAlmacenDevuelveAlmacen()
    {
        $inventory_store = InventoryStore::where('user_id', auth()->user()->id)->first();
        return $inventory_store ? $inventory_store : false;
    }


    public function getTdClass($value)
    {
        $currentStock = $value->current_stock;
        $middleLimit = $value->inventory_item->middle_limit;
        $highLimit = $value->inventory_item->high_limit;

        return match (true) {
            $currentStock < $middleLimit => 'td_inventory_item_limit_low',
            $currentStock < $highLimit => 'td_inventory_item_limit_middle',
            default => 'td_inventory_item_limit_hight'
        };
    }

    public function getNameModelable($modelable)
    {
        if ($modelable instanceof User) {
            return $modelable->name;
        }

        if ($modelable instanceof Client) {
            return $modelable->client_main_information->name;
        }

        if ($modelable instanceof InventoryStore) {
            return $modelable->name;
        }
    }
}
