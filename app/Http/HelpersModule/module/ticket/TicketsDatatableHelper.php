<?php


namespace App\Http\HelpersModule\module\ticket;

use App\Http\HelpersModule\module\HelperDatatable;
use App\Models\Module;
use App\Models\Ticket;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class TicketsDatatableHelper extends HelperDatatable
{
    private $model;
    private $columns;
    public function __construct()
    {
        $this->model = Ticket::query();
        $moduleName = 'Ticket';
        $this->columns = Module::where('name', $moduleName)->first()->columnsDatatable->pluck('name')->toArray();
    }

    public function count($filters = null)
    {
        if (count($filters)) {
            $this->queryCustomFilter($this->model, $filters)->count();
        }
        return $this->model->count();
    }

    public function ordering_query($start, $limit, $order, $dir, $filters)
    {
        if (count($filters)) {
            return $this->queryCustomFilter($this->model, $filters)
                ->select('*')
                ->offset($start)
                ->limit($limit)
                ->orderBy($order, $dir)
                ->get();
        }

        return $this->model->select('*')
            ->offset($start)
            ->limit($limit)
            ->orderBy($order, $dir)
            ->get();
    }

    public function searching_query($start, $limit, $order, $dir, $search, $filters)
    {
        if (count($filters)) {
            return $this->queryCustomFilter($this->model, $filters)
                ->filters($this->columns, $search)
                ->select('*')
                ->offset($start)
                ->limit($limit)
                ->orderBy($order, $dir)
                ->get();
        }

        return $this->model->filters($this->columns, $search)
            ->select('*')
            ->offset($start)
            ->limit($limit)
            ->orderBy($order, $dir)
            ->get();
    }

    public function filtering_query($search, $filters)
    {
        if (count($filters)) {
            return $this->queryCustomFilter($this->model, $filters)
                ->filters($this->columns, $search)
                ->count();
        }
        return $this->model->filters($this->columns, $search)
            ->count();
    }

    public function queryCustomFilter($model, $filters)
    {
        foreach ($filters as $key => $val) {
            // #4070: filtro persistente `campo => [valores]` (selects de prioridad y tipo del listado).
            if (is_string($key) && in_array($key, ['priority', 'type'], true)) {
                $vals = array_values(array_filter((array) $val, fn ($v) => $v !== null && $v !== ''));
                if ($vals) {
                    $model = $model->whereIn($key, $vals);
                }
                continue;
            }
            $value = collect($val)->values();
            $field = collect($val)->keys();

            if ($this->hasFieldStatusAndValueNuevo($field[0], $value[0])) {
                $model = $this->queryStatus($model, [
                    'Nuevo',
                    'Trabajo en curso',
                    'Esperando al cliente',
                    'Esperando al agente'
                ]);
            } elseif ($this->hasFieldStatusAndValueCerrado($field[0], $value[0])) {
                $model = $this->queryStatus($model, [
                    'Cerrado',
                    'Resuelto'
                ]);
            } else {
                $model = $model->where($field[0], $value[0]);
            }
        }
        return $model;
    }

    public function hasFieldStatusAndValueNuevo($field, $value)
    {
        return $field == 'estado' && $value == 'Nuevo';
    }

    public function hasFieldStatusAndValueCerrado($field, $value)
    {
        return $field == 'estado' && $value == 'Cerrado';
    }

    public function queryStatus($model, $values)
    {
        return $model->whereIn('estado', $values);
    }

    public function transform($request)
    {
        $data = array();
        $buttons = $this->objectToArray(json_decode($request['request']->buttons));

        // #4067: columna solo lectura «Plazo»; con la bandera apagada no cambia nada.
        $conPlazo = (bool) config('unificacion.interruptores.tickets_plazos_g3c');
        $servicioPlazo = $conPlazo ? app(\App\Modules\Addons\Tickets\Services\TicketPlazoService::class) : null;

        if (!empty($request['array'])) {
            foreach ($request['array'] as $key => $value) {
                $id = $value->id;
                foreach ($this->columns as $val) {
                    $nestedData[$val] = view('meganet.shared.table.column_ticket', [
                        'value' => $value,
                        'column' => $val,
                    ])->toHtml();
                }

                if ($servicioPlazo) {
                    $estadoPlazo = $servicioPlazo->estado($value)['estado'] ?? null;
                    $nestedData['plazo'] = $estadoPlazo ? e(str_replace('_', ' ', $estadoPlazo)) : '';
                }

                $nestedData['action'] = view('meganet.shared.table.actions_without_permissions', [
                    'id' => $id,
                    'buttons' => $buttons,
                    'href' => '/tickets/ver/' . $id
                ])->toHtml();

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
    public function objectToArray($object)
    {
        return collect($object)->map(function ($item, $key) {
            $result = [];
            foreach ($item as $type => $values) {
                $result[$type] = [];
                foreach ($values as $key => $val) {
                    $result[$type][$key] = $val;
                }
            }
            return $result;
        })->toArray();
    }

    public function transformFilter($object)
    {
        return collect($object)->map(function ($item, $key) {
            $result = [];
            foreach ($item as $type => $values) {
                $result[$type] = $values;
            }
            return $result;
        })->toArray();
    }
}
