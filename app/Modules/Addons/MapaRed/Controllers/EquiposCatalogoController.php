<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Models\MapaRedDevice;
use App\Modules\Addons\MapaRed\Models\MapaRedEquipoMarca;
use App\Modules\Addons\MapaRed\Models\MapaRedEquipoModelo;
use App\Modules\Addons\MapaRed\Services\EquipoCatalogoService;
use App\Modules\Addons\MapaRed\Support\DisposicionRack;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/** Item #1399 (M-S3) — catálogo de equipos (marcas, modelos, plantilla de puertos) y alta desde catálogo. */
class EquiposCatalogoController extends Controller
{
    public function __construct(private EquipoCatalogoService $servicio)
    {
    }

    /** Catálogo completo en una sola petición (marcas + modelos activos con su resumen de puertos). */
    public function index(Request $request)
    {
        $this->authorize('mapa_red_catalogo_view');
        $todos = $request->boolean('todos') && $request->user()->can('mapa_red_equipos_catalogo_manage');

        $modelos = MapaRedEquipoModelo::with('plantillas')
            ->when(! $todos, fn ($q) => $q->where('activo', true))
            ->orderBy('tipo')->orderBy('nombre')->get()
            ->map(fn ($m) => $this->resumen($m));

        return response()->json([
            'tipos' => MapaRedEquipoModelo::TIPOS,
            'conectores' => collect(MapaRedEquipoModelo::COLOR_CONECTOR)->map(fn ($c, $k) => ['clave' => $k, 'color' => $c])->values(),
            'marcas' => MapaRedEquipoMarca::when(! $todos, fn ($q) => $q->where('activa', true))->orderBy('nombre')->get(),
            'modelos' => $modelos,
        ]);
    }

    public function showModelo($id)
    {
        $this->authorize('mapa_red_catalogo_view');

        return response()->json(MapaRedEquipoModelo::with('plantillas', 'marca')->findOrFail($id));
    }

    public function storeMarca(Request $request)
    {
        $this->authorize('mapa_red_equipos_catalogo_manage');
        $data = $request->validate(['nombre' => 'required|string|max:255', 'logo' => 'nullable|string|max:255', 'activa' => 'boolean']);

        return response()->json(MapaRedEquipoMarca::create($data), 201);
    }

    public function updateMarca(Request $request, $id)
    {
        $this->authorize('mapa_red_equipos_catalogo_manage');
        $data = $request->validate(['nombre' => 'sometimes|required|string|max:255', 'logo' => 'nullable|string|max:255', 'activa' => 'boolean']);
        $marca = MapaRedEquipoMarca::findOrFail($id);
        $marca->update($data);

        return response()->json($marca);
    }

    public function storeModelo(Request $request)
    {
        $this->authorize('mapa_red_equipos_catalogo_manage');
        $data = $this->validarModelo($request);
        $modelo = MapaRedEquipoModelo::create(collect($data)->except('plantillas')->all());
        foreach ($data['plantillas'] ?? [] as $p) {
            $modelo->plantillas()->create($p);
        }

        return response()->json($modelo->load('plantillas'), 201);
    }

    public function updateModelo(Request $request, $id)
    {
        $this->authorize('mapa_red_equipos_catalogo_manage');
        $modelo = MapaRedEquipoModelo::findOrFail($id);
        $data = $this->validarModelo($request, true);
        $modelo->update(collect($data)->except('plantillas')->all());
        // La plantilla solo afecta a los equipos que se agreguen desde ahora; los instalados no cambian.
        if (array_key_exists('plantillas', $data)) {
            $modelo->plantillas()->delete();
            foreach ($data['plantillas'] as $p) {
                $modelo->plantillas()->create($p);
            }
        }

        return response()->json($modelo->load('plantillas'));
    }

    /** Sube la imagen frontal/trasera de un modelo (png/jpg/webp, 4 MB) y devuelve su ruta pública. */
    public function subirImagen(Request $request, $id)
    {
        $this->authorize('mapa_red_equipos_catalogo_manage');
        $data = $request->validate([
            'lado' => ['required', Rule::in(['frontal', 'trasera'])],
            'imagen' => 'required|file|mimes:png,jpg,jpeg,webp|max:4096',
        ]);
        $modelo = MapaRedEquipoModelo::findOrFail($id);
        $ruta = $request->file('imagen')->store('mapared/equipos', 'public');
        $modelo->update(['imagen_' . $data['lado'] => '/storage/' . $ruta]);

        return response()->json($modelo->load('plantillas'));
    }

    /** Dónde cabe un equipo de ?alto U en el rack; si no cabe, otros racks con espacio. */
    public function hueco(Request $request, $id)
    {
        $this->authorize('mapa_red_catalogo_view');
        $rack = MapaRedDevice::where('type', 'rack')->findOrFail($id);
        $alto = max(1, (int) $request->query('alto', 1));
        $u = $this->servicio->proponerU($rack, $alto);

        return response()->json([
            'rack_u' => $u,
            'capacidad_u' => DisposicionRack::capacidad($rack),
            'sugeridos' => $u === null ? $this->servicio->racksConEspacio($rack, $alto) : [],
        ]);
    }

    public function agregarEquipo(Request $request, $id)
    {
        $data = $request->validate([
            'modelo_id' => 'required|integer|exists:mapared_equipo_modelos,id',
            'nombre' => 'nullable|string|max:255',
            'rack_u' => 'nullable|integer|min:1',
            'alto_u' => 'nullable|integer|min:1|max:42',
            'conector' => ['nullable', Rule::in(MapaRedEquipoModelo::CONECTORES)],
            'puertos_usados' => 'nullable|integer|min:0',
            'transceiver' => 'nullable|string|max:255',
        ]);
        $rack = MapaRedDevice::where('type', 'rack')->findOrFail($id);
        $modelo = MapaRedEquipoModelo::with('plantillas')->where('activo', true)->findOrFail($data['modelo_id']);

        try {
            $equipo = $this->servicio->crear($modelo, $rack, $data);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'sugeridos' => $this->servicio->racksConEspacio($rack, (int) ($data['alto_u'] ?? $modelo->alto_u)),
            ], 422);
        }

        return response()->json($equipo, 201);
    }

    private function resumen(MapaRedEquipoModelo $m): array
    {
        return [
            'id' => $m->id, 'marca_id' => $m->marca_id, 'tipo' => $m->tipo, 'nombre' => $m->nombre,
            'alto_u' => $m->alto_u, 'activo' => $m->activo,
            'imagen_frontal' => $m->imagen_frontal, 'imagen_trasera' => $m->imagen_trasera,
            'total_puertos' => (int) $m->plantillas->sum('cantidad'),
            'plantillas' => $m->plantillas->values(),
        ];
    }

    private function validarModelo(Request $request, bool $parcial = false): array
    {
        $req = $parcial ? 'sometimes|required' : 'required';

        return $request->validate([
            'marca_id' => 'nullable|integer|exists:mapared_equipo_marcas,id',
            'tipo' => [$req, Rule::in(MapaRedEquipoModelo::TIPOS)],
            'nombre' => $req . '|string|max:255',
            'alto_u' => $req . '|integer|min:1|max:42',
            'imagen_frontal' => 'nullable|string|max:255',
            'imagen_trasera' => 'nullable|string|max:255',
            'activo' => 'boolean',
            'plantillas' => 'array',
            'plantillas.*.grupo' => 'required|string|max:30',
            'plantillas.*.cantidad' => 'required|integer|min:1|max:200',
            'plantillas.*.fila' => 'integer|min:1',
            'plantillas.*.vista' => ['nullable', Rule::in(['frente', 'atras'])],
            'plantillas.*.pos_x' => 'numeric',
            'plantillas.*.pos_y' => 'numeric',
            'plantillas.*.separacion' => 'numeric',
            'plantillas.*.numeracion_inicio' => 'integer|min:0',
            'plantillas.*.conector_defecto' => ['required', Rule::in(MapaRedEquipoModelo::CONECTORES)],
        ]);
    }
}
