<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Models\MapaRedModeloCaja;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** #3229 — administración del catálogo de modelos de caja. No hay borrado: solo se desactiva. */
class ModelosCajaController extends Controller
{
    /** `?usos=1` agrega cuántas cajas usa cada modelo (una sola consulta agrupada). */
    public function index(Request $request): JsonResponse
    {
        $modelos = MapaRedModeloCaja::orderBy('orden')->orderBy('id')->get(['id', 'nombre', 'marca', 'icono', 'activo', 'orden', 'entradas']);
        if ($request->boolean('usos')) {
            $usos = MapaRedLayer::query()->whereNotNull('modelo_caja_id')->groupBy('modelo_caja_id')
                ->selectRaw('modelo_caja_id, COUNT(*) AS total')->pluck('total', 'modelo_caja_id');
            $modelos->each(fn ($m) => $m->setAttribute('usos', (int) ($usos[$m->id] ?? 0)));
        }

        return response()->json(['modelos' => $modelos, 'iconos' => MapaRedModeloCaja::ICONOS]);
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate($this->reglas());
        $datos['orden'] = (int) MapaRedModeloCaja::max('orden') + 1;
        $datos['activo'] = true;

        return response()->json(MapaRedModeloCaja::create($datos), 201);
    }

    public function update(Request $request, int $modelo): JsonResponse
    {
        $registro = MapaRedModeloCaja::findOrFail($modelo);
        $registro->update($request->validate($this->reglas(true)));

        return response()->json($registro);
    }

    public function ordenar(Request $request): JsonResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer', 'distinct']])['ids'];
        DB::transaction(function () use ($ids) {
            foreach (array_values($ids) as $posicion => $id) {
                MapaRedModeloCaja::whereKey($id)->update(['orden' => $posicion + 1]);
            }
        });

        return $this->index($request);
    }

    private function reglas(bool $parcial = false): array
    {
        $requerido = $parcial ? 'sometimes' : 'required';

        return [
            'nombre' => [$requerido, 'required', 'string', 'max:100'],
            'marca' => ['sometimes', 'nullable', 'string', 'max:100'],
            'icono' => [$requerido, 'required', Rule::in(MapaRedModeloCaja::ICONOS)],
            'activo' => ['sometimes', 'boolean'],
            'entradas' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:99'],
        ];
    }
}
