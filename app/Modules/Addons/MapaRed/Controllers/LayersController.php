<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use Illuminate\Support\Facades\Cache;
use Illuminate\Contracts\Cache\LockTimeoutException;
use App\Http\Controllers\Controller;
use App\Models\ClientMainInformation;
use App\Modules\Addons\MapaRed\Models\MapaRedDevice;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePortConnection;
use App\Modules\Addons\MapaRed\Models\MapaRedFiber;
use App\Modules\Addons\MapaRed\Models\MapaRedHistorial;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Models\MapaRedLayerRoute;
use App\Modules\Addons\MapaRed\Support\NumeroEntradas;
use App\Modules\Addons\MapaRed\Models\MapaRedProyect;
use App\Modules\Addons\MapaRed\Repositories\MapaRedLayerRepository;
use App\Modules\Addons\MapaRed\Repositories\MapaRedProyectRepository;
use App\Modules\Addons\MapaRed\Services\ClasificacionCapaService;
use App\Modules\Addons\MapaRed\Services\ClasificacionInvalidaException;
use App\Modules\Addons\MapaRed\Services\ProyectoActivoService;
use App\Modules\Addons\MapaRed\Support\FormaCoordenadas;
use App\Modules\Addons\MapaRed\Support\LayerConfig;
use App\Modules\Addons\MapaRed\Support\PermisoEscritura;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Espejo de App\Modules\Addons\Mapas\Controllers\Geo\LayersController, portado al módulo
 * MapaRed (MR-06a-4, item #9990336), apuntando a los modelos mapared_* en vez de los legacy
 * Map*. Ver docs/mapared-mr06-checklist-paridad-item-942.md sección 1 para el checklist de
 * paridad y las 2 exclusiones ya confirmadas muertas/rotas (devicesFromRack, savePort).
 *
 * `devicesFromRack` NO se porta a propósito: el método no existe en el controller original
 * (ruta rota sin caller, confirmado en MR-01c) — no hay comportamiento que igualar.
 */
class LayersController extends Controller
{
    use LayerConfig;

    protected $repository;
    protected $projectsRepository;

    public function __construct()
    {
        $this->repository = new MapaRedLayerRepository();
        $this->projectsRepository = new MapaRedProyectRepository();
    }

    public function configuration(Request $request, $id)
    {
        $layer = MapaRedLayer::find($id);
        // #1338 — el site pide la carga ligera (sin las conexiones completas); las demás pantallas no.
        // #2050: `estructura` = la misma carga ligera, empaquetada.
        return $this->layerConfig($layer, $request->boolean('ligero') && $layer?->dialog === 'site', $request->boolean('estructura'));
    }

    /**
     * #1338 — conexiones completas de uno o varios equipos/entradas del elemento, al encender su ojo
     * (o todas de una vez con «Mostrar todos»). Solo consulta.
     */
    public function conexiones(Request $request, int $id)
    {
        $datos = $request->validate([
            'equipos' => ['sometimes', 'array', 'max:1000'],
            'equipos.*' => ['integer'],
            'entradas' => ['sometimes', 'array', 'max:1000'],
            'entradas.*' => ['integer'],
            'solo_version' => ['sometimes', 'boolean'],
        ]);
        $layer = MapaRedLayer::findOrFail($id);
        // #2065 — la marca se toma ANTES de leer: si algo cambia en medio, la siguiente comparación lo nota.
        $version = $this->versionConexiones($layer);
        if ($request->boolean('solo_version')) {
            return response()->json(['version' => $version]);
        }

        return response()->json([
            'version' => $version,
            'connections' => $this->conexionesDe($layer, array_map('intval', $datos['equipos'] ?? []), array_map('intval', $datos['entradas'] ?? [])),
        ]);
    }

    /**
     * Resumen de puertos/empalmes/clientes colgados para la ficha lateral del árbol
     * (MR-23 fase 3, item #9990428). Reusa el mismo esquema legacy mapared_devices*
     * que ya alimenta ServiceBox/JunctionBox/RackConfiguration — el esquema de dominio
     * nuevo (mapared_puertos/mapared_empalmes/mapared_enlaces_servicio) sigue sin
     * backfill de datos reales, así que no aplica todavía como fuente aquí.
     */
    public function resumen($id)
    {
        $devices = MapaRedDevice::where('layer_id', $id)->get(['id', 'type']);
        $splitterIds = $devices->where('type', 'splitter')->pluck('id');
        $ports = MapaRedDevicePort::whereIn('device_id', $devices->pluck('id'))->get(['id', 'device_id', 'type', 'client_id']);
        $conexiones = MapaRedDevicePortConnection::where('layer_id', $id)->get(['from_id', 'to_id', 'from_type', 'to_type']);

        // #2880 — «ocupado» = salida de splitter unida por una conexión a otro puerto (misma regla que la charola).
        $tipoPuerto = MapaRedDevicePort::class;
        $unidos = [];
        foreach ($conexiones as $c) {
            if ($c->from_type === $tipoPuerto) {
                $unidos[(int) $c->from_id][] = $c->to_type === $tipoPuerto ? (int) $c->to_id : null;
            }
            if ($c->to_type === $tipoPuerto) {
                $unidos[(int) $c->to_id][] = $c->from_type === $tipoPuerto ? (int) $c->from_id : null;
            }
        }
        $salidas = $ports->filter(fn ($p) => $splitterIds->contains($p->device_id) && $p->type === 'out');
        $puertosTotal = $salidas->count();
        $puertosOcupados = $salidas->filter(fn ($p) => isset($unidos[$p->id]))->count();

        $clienteIds = $ports->pluck('client_id')->filter()->unique()->values();
        $clientesActivos = $clienteIds->isEmpty()
            ? 0
            : ClientMainInformation::whereIn('id', $clienteIds)->where('estado', 'Activo')->count();

        // Clientes cuyo puerto no está unido a ninguna salida de splitter.
        $idsSalidas = $salidas->pluck('id')->flip();
        $conSalida = [];
        foreach ($salidas as $s) {
            foreach ($unidos[$s->id] ?? [] as $otro) {
                if ($otro !== null) {
                    $conSalida[$otro] = true;
                }
            }
        }
        // Un cliente tiene salida si alguno de sus puertos está unido a una salida de splitter (el drop no cuenta).
        $idsConSalida = $ports->filter(fn ($p) => $p->client_id && (isset($conSalida[$p->id]) || $idsSalidas->has($p->id)))->pluck('client_id')->unique();
        $sinPuertoIds = $clienteIds->diff($idsConSalida)->values();
        $sinPuerto = $sinPuertoIds->count();
        // #2910 — códigos de esos clientes (solo para señalar cuál corregir en campo).
        $sinPuertoClientes = $sinPuertoIds->isEmpty()
            ? []
            : ClientMainInformation::whereIn('id', $sinPuertoIds)->orderBy('client_id')->pluck('client_id')->values()->all();

        // Empalmes = fusiones: toda conexión de la caja que NO sale de una salida de splitter hacia un puerto.
        $empalmes = $conexiones->filter(fn ($c) => !($c->from_type === $tipoPuerto && $idsSalidas->has((int) $c->from_id))
            && !($c->to_type === $tipoPuerto && $idsSalidas->has((int) $c->to_id)))->count();

        // #3094 — estado de obra del elemento y cuántas fusiones de caja hay en cada estado, en UNA consulta
        // (la ficha tiene tope de consultas en RendimientoApiTest).
        $estadosObra = DB::table('mapared_layers')->where('id', $id)->selectRaw("'elemento' AS tipo, estado_obra, 1 AS total, modelo_caja_id")
            ->unionAll(DB::table('mapared_caja_empalmes')->where('layer_id', $id)->whereNotNull('estado_obra')
                ->selectRaw("'fusion' AS tipo, estado_obra, COUNT(*) AS total, NULL AS modelo_caja_id")->groupBy('estado_obra'))
            ->get();
        $fusionesPorEstado = $estadosObra->where('tipo', 'fusion')->pluck('total', 'estado_obra');

        return response()->json([
            // #3228 — modelo elegido de la caja (la ficha lo lee aquí; las consultas del mapa no cambian).
            'modelo_caja_id' => $estadosObra->firstWhere('tipo', 'elemento')?->modelo_caja_id,
            'estado_obra' => $estadosObra->firstWhere('tipo', 'elemento')?->estado_obra,
            'fusiones_por_estado' => (object) $fusionesPorEstado->all(),
            'puertos' => [
                'total' => $puertosTotal,
                'ocupados' => $puertosOcupados,
                'libres' => $puertosTotal - $puertosOcupados,
            ],
            'empalmes' => [
                'total' => $empalmes,
            ],
            'clientes' => [
                'total' => $clienteIds->count(),
                'activos' => $clientesActivos,
                'sin_puerto' => $sinPuerto,
                'sin_puerto_clientes' => $sinPuertoClientes,
            ],
        ]);
    }

    /**
     * MR-23 fase 4d (item roadmap #9990456) — historial de cambios del elemento (nodo/enlace),
     * paginado, para la sección "Historial" de ElementSidePanel.vue. Permiso granular propio
     * (q4 del item, defensa en profundidad además del gate de ruta /mapa-red/** existente).
     */
    public function historial(Request $request, $id)
    {
        if (!auth()->user()->can('mapa_red_historial_ver')) {
            abort(403);
        }

        $registros = MapaRedHistorial::where('entidad_tipo', MapaRedLayer::class)
            ->where('entidad_id', $id)
            ->with('usuario:id,name,father_last_name,mother_last_name')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($request->input('per_page', 20));

        return response()->json($registros);
    }

    public function index(Request $request)
    {
        $layers = DB::select('SELECT id, type, coords, data, text, label, dialog FROM mapared_layers');
        // #2895 — un solo SELECT para todos los clientes del mapa (antes: un find() por capa cliente).
        $clienteIds = [];
        foreach ($layers as $item) {
            if ($item->dialog == 'client') {
                $clienteIds[] = json_decode($item->data)->client_id ?? null;
            }
        }
        $clientes = $clienteIds === []
            ? collect()
            : ClientMainInformation::whereIn('id', array_filter(array_unique($clienteIds)))->get()->keyBy('id');
        $processedResults = array_map(function ($item) use ($clientes) {
            $data = json_decode($item->data);
            $properties = &$data;
            if ($item->dialog == 'client') {
                $properties->name = $clientes[$data->client_id]->client_name_with_fathers_names;
            }
            return [
                'id' => $item->id,
                'type' => $item->type,
                'text' => $item->text,
                'coords' => json_decode($item->coords),
                'properties' => $properties,
            ];
        }, $layers);
        return response()->json($processedResults);
    }

    /**
     * Item #1336 — la ruta solo exige algún permiso de edición; aquí se revisa el del tipo del
     * elemento (maps_{dialog}_{accion}), el mismo que la pantalla revisa para mostrar el botón.
     */
    private function elementoConPermiso($id, string $accion): MapaRedLayer
    {
        $layer = MapaRedLayer::findOrFail($id);
        PermisoEscritura::exigirElemento($layer->dialog, $accion);

        return $layer;
    }

    /** #2239 — 422 si las coordenadas no tienen la forma del tipo. Se llama ANTES de escribir. */
    private function exigirForma(?string $type, ?string $dialog, mixed $coords): void
    {
        $error = FormaCoordenadas::error($type, $dialog, $coords);
        abort_if($error !== null, 422, (string) $error);
    }

    /** #2239 — las coordenadas que van a una ruta se revisan contra la forma de esa capa. */
    private function exigirFormaDeRuta($rutaId, mixed $coords): MapaRedLayer
    {
        $ruta = is_numeric($rutaId) ? MapaRedLayer::find($rutaId) : null;
        abort_if($ruta === null, 422, 'El cable indicado no existe.');
        $this->exigirForma($ruta->type, $ruta->dialog, $coords);

        return $ruta;
    }

    public function store(Request $request)
    {
        PermisoEscritura::exigirElemento($request->input('dialog'), 'add');

        // #3211 — alta idempotente: el reintento de una misma captura devuelve lo ya creado.
        $clave = $request->input('clave_alta');
        if (! is_string($clave) || ! preg_match('/^[a-z0-9-]{8,64}$/', $clave)) {
            return response()->json($this->projectsRepository->getDataFromObject($this->crearElemento($request)));
        }
        $llave = 'mapared-alta:'.auth()->id().':'.$clave;
        try {
            $object = Cache::lock($llave.':candado', 120)->block(10, function () use ($request, $llave) {
                $previo = MapaRedLayer::find(Cache::get($llave));
                if ($previo) {
                    return $previo;
                }
                $nuevo = $this->crearElemento($request);
                Cache::put($llave, $nuevo->id, now()->addDay());

                return $nuevo;
            });
        } catch (LockTimeoutException $e) {
            return response()->json(['message' => 'El guardado anterior sigue en curso. Reintenta en unos segundos.'], 409);
        }

        return response()->json($this->projectsRepository->getDataFromObject($object));
    }

    /** Alta completa o nada: una falla a medias no deja un elemento que el reintento repetiría. */
    private function crearElemento(Request $request): MapaRedLayer
    {
        $data = $request->all();
        $data['classification'] = 'project';
        $this->exigirForma($request->input('type'), $request->input('dialog'), $request->input('coords'));
        foreach ($request->input('selected_routes') ?? [] as $r) {
            $this->exigirFormaDeRuta($r['route'] ?? null, $r['coords'] ?? null);
        }
        // #2534 — la carpeta (de cualquiera de los dos árboles) se valida; vacía = proyecto activo del usuario.
        $data['project_id'] = app(ProyectoActivoService::class)->destinoParaAlta(auth()->id(), $request->input('project_id'));
        $object = DB::transaction(fn () => $this->guardarAlta($request, $data));
        // Lo que se haya leído antes de confirmar la transacción no se queda en caché.
        MapaRedProyectRepository::invalidateNodesCache();

        return $object;
    }

    private function guardarAlta(Request $request, array $data): MapaRedLayer
    {
        $object = $this->repository->create($data);
        // #3090 — lo trazado nace «planeado» (dueño: quien traza, en el historial). La columna llega con #3094.
        if (in_array($object->dialog, ['route', 'pole', 'service_box', 'junction_box'], true)
            && Schema::hasColumn('mapared_layers', 'estado_obra')) {
            DB::table('mapared_layers')->where('id', $object->id)->update(['estado_obra' => 'planeado']);
        }
        $object->refresh();
        if (isset($request->selected_routes)) {
            // #3275 — dentro de la transacción del alta: un número repetido la deshace completa.
            NumeroEntradas::exigirLibres($object, array_column((array) $request->selected_routes, 'input'));
            foreach ($request->selected_routes as $r) {
                MapaRedLayerRoute::create([
                    'route_id' => $r['route'],
                    'layer_id' => $object->id,
                    'input' => $r['input'],
                    'calculate_distance' => $r['calculate_distance'],
                    'real_distance' => $r['real_distance']
                ]);
                $layer = MapaRedLayer::find($r['route']);
                $layer->coords = $r['coords'];
                $layer->distance = $r['total_distance'];
                $layer->save();
            }
        }

        return $object;
    }

    public function update(Request $request, $id)
    {
        $object = $this->elementoConPermiso($id, 'edit');
        if ($request->filled('dialog') && $request->input('dialog') !== $object->dialog) {
            PermisoEscritura::exigirElemento($request->input('dialog'), 'edit');
        }
        if ($request->has('coords')) {
            $this->exigirForma(
                $request->input('type') ?: $object->type,
                $request->input('dialog') ?: $object->dialog,
                $request->input('coords')
            );
        }
        $request->validate(['modelo_caja_id' => ['sometimes', 'nullable', 'integer', 'exists:mapared_modelos_caja,id']]);
        $datos = $request->all();
        // #1615: editar el elemento reemplaza su «data» completo; la configuración de zonas del site
        // (data.zonas: código y prefijo) se conserva si la petición no la trae.
        if (array_key_exists('data', $datos) && is_array($object->data) && isset($object->data['zonas'])) {
            $nueva = is_array($datos['data']) ? $datos['data'] : (json_decode((string) $datos['data'], true) ?: []);
            if (! array_key_exists('zonas', $nueva)) {
                $nueva['zonas'] = $object->data['zonas'];
                $datos['data'] = $nueva;
            }
        }
        $this->repository->update($object, $datos);
        return response()->json($this->projectsRepository->getDataFromObject($object));
    }

    public function destroy($id)
    {
        $object = $this->elementoConPermiso($id, 'remove');
        $object->delete();
        return response()->json($object);
    }

    public function destroyMultiple(Request $request)
    {
        $layers = $request->input('layers');
        // Se revisa todo antes de borrar nada, para no dejar la selección a medias.
        foreach (MapaRedLayer::whereIn('id', (array) $layers)->pluck('dialog') as $dialog) {
            PermisoEscritura::exigirElemento($dialog, 'remove');
        }
        $deleted = [];
        foreach ($layers as $id) {
            $object = MapaRedLayer::find($id);
            $deleted[] = $object;
            $object->delete();
        }
        return response()->json($deleted);
    }

    public function coords(Request $request, $id)
    {
        $object = $this->elementoConPermiso($id, 'edit');
        if ($request->has('coords')) {
            $this->exigirForma($object->type, $object->dialog, $request->input('coords'));
        }
        // #2239: se revisan todas las rutas antes de escribir, para no dejar el movimiento a medias.
        $rutas = [];
        foreach ($request->input('updatesRoutes') ?? [] as $i => $r) {
            $rutas[$i] = $this->exigirFormaDeRuta($r['id'] ?? null, $r['coords'] ?? null);
        }
        // Sin `coords` en la petición no se borran las guardadas.
        if ($request->has('coords')) {
            $object->coords = $request->input('coords');
        }
        $object->distance = $request->input('distance');
        $object->save();
        if (isset($request->updatesRoutes)) {
            foreach ($request->updatesRoutes as $i => $r) {
                $rutas[$i]->update([
                    'coords' => $r['coords'],
                    'distance' => $r['distance'],
                ]);
            }
        }
        return response()->json($this->projectsRepository->getDataFromObject($object));
    }

    public function changeClassification(Request $request, ClasificacionCapaService $clasificacion)
    {
        $map = [
            'MapLayer' => MapaRedLayer::class,
            'MapProyect' => MapaRedProyect::class,
        ];
        $class = $map[$request->type] ?? null;
        $object = $class ? $class::find($request->id) : null;
        if (! $object) {
            return response()->json(['message' => 'El elemento no existe.'], 404);
        }
        // Pasar cajas de segundo nivel a Red lo confirma quien instala (permiso aparte, aditivo).
        if ($request->classification === 'network' && $clasificacion->incluyeCajasDeServicio($object)) {
            abort_unless(PermisoEscritura::puede(auth()->user(), [PermisoEscritura::PERMISO_PASO_RED]), 403, 'No tienes permiso para confirmar el paso de una caja a Red.');
        }
        try {
            $clasificacion->cambiar($object, (string) $request->classification);
        } catch (ClasificacionInvalidaException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        return response()->json($this->projectsRepository->getNodes());
    }

    public function addClientToServiceBox($client, $box)
    {
        $layer = MapaRedLayer::find($client);
        $layer->service_box_id = $box;
        $layer->save();
        $layer->load('service_box');
        return response()->json($layer->getLineServiceBox());
    }

    public function moveMarker(Request $request, $node, $to = null)
    {
        $object = MapaRedLayer::find($node);
        $object->project_id = $to;
        $object->save();
        $positions = $request->positions;
        if (count($positions['folders']) > 0) {
            foreach ($positions['folders'] as $data) {
                MapaRedProyect::where('id', $data['id'])->update([
                    'level' => $data['level'],
                ]);
            }
        }
        if (count($positions['layers']) > 0) {
            foreach ($positions['layers'] as $data) {
                MapaRedLayer::where('id', $data['id'])->update([
                    'level' => $data['level'],
                ]);
            }
        }
        return response()->json($this->projectsRepository->getNodes());
    }

    public function convertLayersFromProject(Request $request, $id)
    {
        $projects = DB::select('with recursive subtree as (select id from mapared_proyects where id=? union all select p.id from mapared_proyects p join subtree s on p.parent_id=s.id) select id from mapared_layers where project_id in (select id from subtree) and type = ?', [$id, 'marker']);
        $to = $request->to;
        unset($to['element']);
        $projectIds = array_map(function ($item) {
            return $item->id;
        }, $projects);
        MapaRedLayer::whereIn('id', $projectIds)->update($to);
        if ($to['dialog'] === 'service_box') {
            $objects = MapaRedLayer::whereIn('id', $projectIds)->get();
            foreach ($objects as $object) {
                if ($object->dialog === 'service_box' && count($object->devices) === 0) {
                    $object->createCharolas();
                }
            }
        }
        return $this->projectsRepository->getLayersFromIds($projectIds);
    }

    public function convertLayerFromLayer(Request $request, $id)
    {
        $to = $request->to;
        unset($to['element']);
        MapaRedLayer::where('id', $id)->update($to);
        if ($to['dialog'] === 'service_box') {
            $object = MapaRedLayer::find($id);
            if (count($object->devices) === 0) {
                $object->createCharolas();
            }
        }
        return $this->projectsRepository->getLayersFromIds([$id]);
    }

    public function convertLayersFromTickeds(Request $request)
    {
        $to = $request->to;
        unset($to['element']);
        MapaRedLayer::whereIn('id', $request->ids)->update($to);
        if ($to['dialog'] === 'service_box') {
            $objects = MapaRedLayer::whereIn('id', $request->ids)->get();
            foreach ($objects as $object) {
                if ($object->dialog === 'service_box' && count($object->devices) === 0) {
                    $object->createCharolas();
                }
            }
        }
        return $this->projectsRepository->getLayersFromIds($request->ids);
    }

    public function avaiablesRoutes(Request $request, $id = null)
    {
        set_time_limit(0);
        ini_set('memory_limit', '8912M');
        $selected = $id ? MapaRedLayerRoute::where('layer_id', $id)->get()->pluck('route_id') : [];
        $avaiables = DB::select("SELECT id as value, JSON_UNQUOTE(JSON_EXTRACT(DATA, CONCAT('$.', label))) as label FROM mapared_layers where dialog='route'");
        return response()->json([
            'avaiables' => $avaiables,
            'selected' => $selected
        ]);
    }

    public function assignRoutes(Request $request, $id)
    {
        $object = MapaRedLayer::find($id);
        $current_routes = $object->routes->pluck('route_id');
        $routes = collect($request->routes);
        foreach ($routes as $r) {
            if (!$current_routes->contains($r)) {
                MapaRedLayerRoute::create([
                    'route_id' => $r,
                    'layer_id' => $object->id
                ]);
            }
        }
        foreach ($current_routes as $r) {
            if (!$routes->contains($r)) {
                $this->updateConnections($id, $r);
            }
        }
        return $this->layerConfig($object);
    }

    public function unassignRoute($id)
    {
        $object = MapaRedLayerRoute::find($id);
        $layer = $object->layer;
        $route = $object->route;
        $connections = MapaRedDevicePortConnection::where('from_route_id', $id)->orWhere('to_route_id', $id)->get();
        MapaRedDevicePortConnection::whereIn('id', $connections->pluck('id'))->delete();
        $object->delete();
        return $this->layerConfig($layer);
    }

    public function updateConnections($layer, $route)
    {
        $connections = MapaRedDevicePortConnection::where('layer_id', $layer)->whereHasMorph('from', [MapaRedFiber::class], function ($query) use ($route) {
            $query->whereHas('layer', fn($q) => $q->where('id', $route));
        })->orWhereHasMorph('to', [MapaRedFiber::class], function ($query) use ($route) {
            $query->whereHas('layer', fn($q) => $q->where('id', $route));
        })->with('from', 'to')->get()->unique('id');
        MapaRedDevicePortConnection::whereIn('id', $connections->pluck('id'))->delete();
        MapaRedLayerRoute::where('layer_id', $layer)->where('route_id', $route)->first()->delete();
    }

    public function changeRoutePosition(Request $request, $id)
    {
        $object = MapaRedLayerRoute::find($id)->update($request->all());
        return response()->json($object);
    }

    public function createInput(Request $request, $id)
    {
        $object = MapaRedLayer::find($id);
        $data = $request->except(['route', 'update_layer', 'coords']);
        $data['route_id'] = $request->route;
        $data['layer_id'] = $id;
        $data['input'] = $request->inputs;
        // #2177 — con lado elegido, el cable nuevo queda al final de esa columna.
        unset($data['lado'], $data['orden']);
        if ($request->filled('lado')) {
            $data['lado'] = $request->validate(['lado' => 'in:izq,der'])['lado'];
            $data['orden'] = 1 + (int) MapaRedLayerRoute::where('layer_id', $object->id)->get()
                ->filter(fn ($e) => ($e->lado ?: ((int) $e->input % 2 === 0 ? 'der' : 'izq')) === $data['lado'])
                ->max(fn ($e) => $e->orden ?: (int) $e->input);
        }
        // #2239: `coords` es el trazo del CABLE (el elemento conserva su ubicación). Se revisa antes de escribir.
        $traeTrazo = $request->filled('coords');
        $layer = $traeTrazo
            ? $this->exigirFormaDeRuta($request->route, $request->input('coords'))
            : MapaRedLayer::find($request->route);
        // #3275 — el número no se repite en la caja; comprobar y crear van juntos para que no se crucen dos altas.
        DB::transaction(function () use ($object, $data) {
            NumeroEntradas::exigirLibres($object, [$data['input']]);
            MapaRedLayerRoute::create($data);
        });
        $object->distance = $request->total_distance;
        if ($request->update_layer) {
            $object->inputs = $request->inputs;
            $object->save();
        }
        if ($traeTrazo) {
            $layer->coords = $request->coords;
        }
        $layer->distance = $request->total_distance;
        $layer->save();
        return $this->layerConfig($object);
    }

    public function updateInput(Request $request, $id)
    {
        $object = MapaRedLayerRoute::find($id);
        $object->real_distance = $request->real_distance;
        $object->save();
        $other = MapaRedLayerRoute::where('layer_id', $object->layer->id)->where('route_id', $object->route->id)->where('id', '!=', $object->id)->first();
        if ($other) {
            $other->real_distance = $request->real_distance;
            $other->save();
        }
        return $this->layerConfig($object->layer);
    }

    public function updateMarkersDistanceFromRoute(Request $request, $id)
    {
        foreach ($request->markers as $m) {
            MapaRedLayerRoute::where('layer_id', $m['marker'])->where('route_id', $id)->update([
                'calculate_distance' => $m['distance']
            ]);
        }
        return response()->json(['success' => true]);
    }
}
