<?php


namespace App\Http\HelpersModule\module\inventory\inventorymovement;


use App\Http\HelpersModule\module\base\HelperModuleDatatable;
use App\Models\InventoryMovement;
use App\Services\FormatDateService;
use Illuminate\Support\Arr;

class InventoryMovementDatatableHelper extends HelperModuleDatatable
{
    public function __construct()
    {
        parent::__construct(InventoryMovement::class, 'InventoryMovement');
        // #2615: una columna por nombre y sin las que salen de la lista (el catálogo conserva sus filas).
        $this->columns = array_values(array_diff(array_unique($this->columns),
            \App\Models\Module::COLUMNAS_FUERA_DE_LISTA['InventoryMovement']));
    }

    public function transform($request)
    {
        $data = array();

        $type_modal_edit = $this->includeButtonEditTypeModalIfIsRequested($request)
            ? '_type_modal' : '';

        if (!empty($request['array'])) {
            // #2528: el artículo, quién lo registró, de dónde y hacia dónde, una vez por página y no por fila.
            $request['array']->load(['inventory_item', 'user']);
            $this->precargarMorfica($request['array'], 'movementableFrom', 'movementable_from');
            $this->precargarMorfica($request['array'], 'movementableTo', 'movementable_to');
            // #2615: etiqueta, origen/destino con tipo y documento, con las entregas y compras de la página precargadas.
            $pres = (new \App\Modules\Addons\Inventario\Services\MovimientoPresentacion())->preparar($request['array']);
            // #2615 (c): «Corregir» con la clave encendida y el permiso de administrar movimientos; el nivel en el almacén lo revisa el servidor.
            $permisoCorregir = \App\Modules\Addons\Inventario\Services\MovimientoPresentacion::correccionActiva()
                && (bool) auth()->user()?->can('inventory_movement_edit_inventory_movement');
            foreach ($request['array'] as $key => $value) {
                $id = $value->id;
                $p = $pres->de($value);
                $nestedData = [];
                foreach ($this->columns as $val) {
                    $nestedData[$val] = match ($val) {
                        'from' => \App\Modules\Addons\Inventario\Services\MovimientoPresentacion::htmlParte($p['origen']),
                        'to' => \App\Modules\Addons\Inventario\Services\MovimientoPresentacion::htmlParte($p['destino']),
                        'type' => \App\Modules\Addons\Inventario\Services\MovimientoPresentacion::htmlEtiqueta($p),
                        'description' => \App\Modules\Addons\Inventario\Services\MovimientoPresentacion::htmlDocumento($p, (string) $value->description),
                        'created_by' => e($value->user->name ?? ''),
                        'status' => e($value->status_name ?? ''),
                        'inventory_item_id' => e($value->inventory_item->name ?? ''),
                        'quantity' => \App\Models\InventoryItem::formatearCantidad($value->quantity, $value->inventory_item->unidad ?? null),
                        'created_at', 'updated_at' => $value->$val ? \Carbon\Carbon::parse($value->$val)->format('d-m-Y H:i') : '',
                        'action' => '',
                        default => $value->$val,
                    };
                }

                $nestedData['action'] = \App\Modules\Addons\Inventario\Services\MovimientoPresentacion::htmlAcciones(
                    (int) $id, $permisoCorregir && \App\Modules\Addons\Inventario\Services\MovimientoPresentacion::corregible($value, $p));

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
     * #2528: precarga a mano las relaciones de origen y destino. `->load()` no sirve aquí: el morphTo se declara
     * como 'movementable_to' dentro del método movementableTo y Laravel guarda lo precargado bajo un nombre y lo
     * busca bajo otro (las filas quedaban vacías). Cada tipo se consulta una vez con su modelo, con los mismos
     * filtros globales que la carga fila por fila. Las órdenes (Task) no se cargan: hacia() solo usa su id.
     */
    private function precargarMorfica($filas, string $relacion, string $prefijo): void
    {
        $porTipo = $filas->filter(fn ($m) => $m->{$prefijo . '_type'} && $m->{$prefijo . '_type'} !== \App\Models\Task::class)
            ->groupBy($prefijo . '_type');

        foreach ($porTipo as $tipo => $grupo) {
            if (! class_exists($tipo)) {
                continue;
            }
            $consulta = $tipo::query()->whereIn((new $tipo)->getKeyName(), $grupo->pluck($prefijo . '_id')->unique()->values());
            if ($tipo === \App\Models\Client::class) {
                $consulta->with('client_main_information');
            }
            $encontrados = $consulta->get()->keyBy(fn ($r) => $r->getKey());
            foreach ($grupo as $fila) {
                $fila->setRelation($relacion, $encontrados->get($fila->{$prefijo . '_id'}));
            }
        }
    }
}
