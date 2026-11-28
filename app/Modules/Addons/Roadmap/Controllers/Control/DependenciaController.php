<?php

namespace App\Modules\Addons\Roadmap\Controllers\Control;

use App\Modules\Addons\Roadmap\Models\DevctlDependency;
use App\Modules\Addons\Roadmap\Services\Control\DependenciasComponentes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** #2205 — dependencias entre componentes. Leer: roadmap.control.view; escribir: .inventario. */
class DependenciaController extends ControlController
{
    private const PERMISO = 'roadmap.control.inventario';

    public function __construct(private DependenciasComponentes $dependencias)
    {
    }

    // GET /api/roadmap/control/dependencias?por_confirmar=1
    public function index(Request $request): JsonResponse
    {
        $this->exigir('roadmap.control.view');
        $request->validate(['por_confirmar' => ['nullable', 'boolean']]);

        return response()->json(['ok' => true]
            + $this->dependencias->panorama($request->boolean('por_confirmar'))
            + ['puede' => ['revisar' => $request->user()->can(self::PERMISO)]]);
    }

    // POST /api/roadmap/control/inventario/dependencias
    public function registrar(Request $request): JsonResponse
    {
        $this->exigir(self::PERMISO);

        $d = $request->validate([
            'component_id'  => ['required', 'integer', 'exists:devctl_components,id'],
            'depende_de_id' => ['required', 'integer', 'exists:devctl_components,id'],
            'tipo'          => ['required', Rule::in(DevctlDependency::TIPOS)],
            'evidencia'     => ['required', 'string', 'min:3', 'max:2000'],
        ] + $this->reglasDeEstado('required'));

        $fila = $this->dependencias->registrar($d, $request->user()->id);

        return response()->json(['ok' => true, 'id' => $fila->id], 201);
    }

    // POST /api/roadmap/control/inventario/dependencias/{id}
    public function revisar(Request $request, int $id): JsonResponse
    {
        $this->exigir(self::PERMISO);

        $d = $request->validate([
            'motivo'    => ['required', 'string', 'min:3', 'max:500'],
            'evidencia' => ['sometimes', 'required', 'string', 'min:3', 'max:2000'],
        ] + $this->reglasDeEstado('sometimes'));
        $motivo = $d['motivo'];
        unset($d['motivo']);

        $cambio = $this->dependencias->revisar(
            DevctlDependency::query()->findOrFail($id), $d, $motivo, $request->user()->id
        );

        return response()->json(['ok' => true, 'cambio' => $cambio]);
    }

    private function reglasDeEstado(string $presencia): array
    {
        return [
            'exigencia' => [$presencia, Rule::in(DevctlDependency::EXIGENCIAS)],
            'estado'    => [$presencia, Rule::in(DevctlDependency::ESTADOS)],
            'situacion' => [$presencia, Rule::in(DevctlDependency::SITUACIONES)],
            'confianza' => [$presencia, Rule::in(DevctlDependency::CONFIANZAS)],
        ];
    }
}
