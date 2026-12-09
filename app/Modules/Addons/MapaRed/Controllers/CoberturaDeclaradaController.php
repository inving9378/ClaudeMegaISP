<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Models\MapaRedCoverageArea;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * MR-22 Fase 2c-2 (item roadmap #9990540) — CRUD de cobertura DECLARADA/manual (zonas
 * editoriales tipo "aquí sí damos servicio"). NO confundir con MR-26/CoberturaController
 * (cobertura VENDIBLE calculada automáticamente) — conceptos y tablas distintas.
 *
 * Lectura gateada por el permiso de ruta `mapa_red_view` (patrón `/mapa-red/**`, igual que
 * el resto del módulo). Escritura exige ADEMÁS el permiso granular
 * `mapared.cobertura_declarada.manage`, verificado inline (mismo patrón de defensa en
 * profundidad que `OLTsOnuController`, item #287). Sin UI de edición aquí (Fase 2d).
 */
class CoberturaDeclaradaController extends Controller
{
    /**
     * #2529 (Z1): quien ve el mapa recibe solo las zonas publicadas; quien administra
     * (`mapared.cobertura_declarada.manage`) también los borradores, y `puede_administrar`.
     */
    public function index()
    {
        $puede = $this->puedeAdministrar();
        $areas = MapaRedCoverageArea::query()->activas()
            ->when(! $puede, fn ($q) => $q->publicadas())
            ->orderBy('nombre')->orderBy('id')
            ->get();

        return response()->json([
            'type' => 'FeatureCollection',
            'features' => $areas->map(fn ($a) => $a->toGeoJsonFeature())->values(),
            'puede_administrar' => $puede,
        ]);
    }

    public function show(int $id)
    {
        return response()->json(MapaRedCoverageArea::findOrFail($id));
    }

    public function store(Request $request)
    {
        $this->authorizeManage();

        $data = $this->validated($request);
        $data['tipo_tecnologia'] ??= 'ftth';
        $area = MapaRedCoverageArea::create($data);

        return response()->json($area, 201);
    }

    public function update(Request $request, int $id)
    {
        $this->authorizeManage();

        $area = MapaRedCoverageArea::findOrFail($id);
        $data = $this->validated($request, sometimes: true);
        $area->update($data);

        return response()->json($area);
    }

    public function destroy(int $id)
    {
        $this->authorizeManage();

        MapaRedCoverageArea::findOrFail($id)->delete();

        return response()->json(['ok' => true]);
    }

    /**
     * #2529 (Z1): une varias zonas en una. El contorno unido lo calcula el mapa (turf.union) y
     * llega en `polygon`; la primera zona de `ids` lo recibe y las demás se borran en suave
     * (softDeletes: se pueden recuperar y siguen marcando su región de origen como ya copiada).
     */
    public function unir(Request $request)
    {
        $this->authorizeManage();

        $data = $request->validate([
            'ids' => 'required|array|min:2',
            'ids.*' => 'integer|distinct',
            'nombre' => 'sometimes|string|max:255',
            'polygon' => ['required', 'array', 'min:1', $this->reglaPoligono()],
        ]);

        $zonas = MapaRedCoverageArea::query()->whereIn('id', $data['ids'])->get()->keyBy('id');
        abort_if($zonas->count() !== count($data['ids']), 404, 'Alguna zona ya no existe.');

        $destino = $zonas->get($data['ids'][0]);
        DB::transaction(function () use ($zonas, $destino, $data) {
            $destino->polygon = $data['polygon'];
            if (! empty($data['nombre'])) {
                $destino->nombre = $data['nombre'];
            }
            $destino->save();
            $zonas->except($destino->id)->each->delete();
        });

        return response()->json($destino->fresh());
    }

    private function puedeAdministrar(): bool
    {
        return (bool) auth()->user()?->can('mapared.cobertura_declarada.manage');
    }

    private function authorizeManage(): void
    {
        abort_unless($this->puedeAdministrar(), 403);
    }

    /** #2529: un anillo [[lat,lng],...] (≥3 puntos) o varias partes [[[lat,lng],...], ...]. */
    private function reglaPoligono(): \Closure
    {
        return function (string $attribute, $value, \Closure $fail) {
            foreach (MapaRedCoverageArea::partes($value) as $parte) {
                if (! is_array($parte) || count($parte) < 3) {
                    $fail('El polígono debe tener al menos 3 puntos.');

                    return;
                }
                foreach ($parte as $p) {
                    if (! is_array($p) || count($p) !== 2 || ! is_numeric($p[0] ?? null) || ! is_numeric($p[1] ?? null)) {
                        $fail('Cada punto del polígono debe ser [lat, lng].');

                        return;
                    }
                }
            }
        };
    }

    private function validated(Request $request, bool $sometimes = false): array
    {
        $req = fn (string $rule) => $sometimes ? "sometimes|{$rule}" : $rule;

        return $request->validate([
            'nombre' => $req('required|string|max:255'),
            'tipo_tecnologia' => ['sometimes', Rule::in(['ftth', 'inalambrico'])],
            'polygon' => [$sometimes ? 'sometimes' : 'required', 'array', 'min:1', $this->reglaPoligono()],
            'activo' => 'boolean',
            // #2529 (Z1): datos de la zona comercial.
            'color' => ['sometimes', 'nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'estado' => ['sometimes', Rule::in(MapaRedCoverageArea::ESTADOS)],
            'publicada' => 'sometimes|boolean',
        ], [
            'color.regex' => 'El color debe ser hexadecimal, por ejemplo #1E88E5.',
        ]);
    }
}
