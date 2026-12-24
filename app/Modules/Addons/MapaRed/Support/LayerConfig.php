<?php

namespace App\Modules\Addons\MapaRed\Support;

use App\Models\ClientInternetService;
use App\Models\ClientMainInformation;
use App\Modules\Addons\MapaRed\Models\MapaRedCutFiber;
use App\Modules\Addons\MapaRed\Models\MapaRedDevice;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePortConnection;
use App\Modules\Addons\MapaRed\Models\MapaRedFiber;
use App\Modules\Addons\MapaRed\Models\MapaRedLayerRoute;
use App\Modules\Addons\MapaRed\Services\PotenciaCajaService;
use App\Support\Red\VelocidadCliente;
use Illuminate\Support\Collection;


/**
 * Espejo de App\Http\Traits\Maps\LayerConfig + LayerRoutes, apuntando a los modelos
 * MapaRed* (MR-06a-2, item #9990334). Combina ambos traits legacy en uno solo porque
 * routesByLayer() no se usa fuera de layerConfig() en el módulo viejo.
 */
trait LayerConfig
{
    /**
     * Columnas de la carga ligera del site (#1338): lo que la pantalla necesita para pintar el color
     * de cada puerto y saber si está libre, sin los dos extremos completos de cada conexión (eran el
     * 37 % del site más cargado). Los extremos se arman en la pantalla con los puertos e hilos que ya
     * trae la carga; la conexión completa —con la misma forma de siempre— llega al encender el ojo
     * (conexionesDe).
     */
    public const CAMPOS_CONEXION_LIGERA = [
        'id', 'from_type', 'from_id', 'from_input', 'to_type', 'to_id', 'to_input', 'from_element', 'to_element',
        'from_route_id', 'to_route_id', 'connection_type', 'type', 'color', 'width', 'animate',
    ];

    /**
     * @param bool $ligero #1338 — solo el site: sin las conexiones completas; trae en su lugar
     *                     `conexiones_ligeras` y `conteo_conexiones`. Las demás pantallas (caja, mufa,
     *                     rack, gabinete) siguen recibiendo todo, igual que antes.
     * @param bool $estructura #2050 — solo con `ligero`: equipos, troncales y conexiones empaquetados (EstructuraSite),
     *                     sin la copia anidada `devices[].devices` ni las columnas que el lienzo no dibuja.
     */
    public function layerConfig($layer, bool $ligero = false, bool $estructura = false)
    {
        $estructura = $estructura && $ligero;
        $devices = MapaRedDevice::with($estructura ? ['ports'] : ['devices', 'devices.ports', 'ports'])->where('layer_id', $layer->id)->get();
        $devices->each(fn ($device) => $this->ligarPuertosConEquipo($device));
        // #2058 — en la caja de servicio cada puerto con cliente lleva su ficha mínima (tarjetas y tira de drops).
        // #2641 — la ficha de Banderas también necesita la última potencia guardada: caja de servicio y de empalme
        // comparten la misma fuente (plan + `potencia` por puerto, en lote), igual que el encabezado de la caja.
        if (in_array($layer->dialog, ['service_box', 'junction_box'], true)) {
            $this->ponerClientesEnPuertos($devices);
            $this->ponerPlanYPotenciaEnPuertos($devices);
        }
        $routes = $this->routesByLayer($layer);
        // #3275 — en una caja, las entradas son de la caja: 1..N aunque no tengan cable.
        $inputs = in_array($layer->dialog, NumeroEntradas::CAJAS, true)
            ? NumeroEntradas::deCaja($layer, collect($routes)->pluck('current_input'))
            : $layer->inputs;
        $conexiones = [];
        if ($ligero) {
            $ligeras = MapaRedDevicePortConnection::where('layer_id', $layer->id)->toBase()->get([...self::CAMPOS_CONEXION_LIGERA, 'data'])
                // #3152 — de `data` solo viaja el par dual (marcas A/B del ODF); el resto de filas va como siempre.
                ->each(function ($c) {
                    $dual = json_decode($c->data ?? '', true)['dual'] ?? null;
                    unset($c->data);
                    if ($dual) {
                        $c->data = ['dual' => $dual];
                    }
                });
            $conexiones = ['conexiones_ligeras' => $ligeras, 'conteo_conexiones' => $this->conteoConexiones($devices, $ligeras)];
        } else {
            $connections = MapaRedDevicePortConnection::where('layer_id', $layer->id)->get();
            // Los puertos de cada conexión calculan element_id/device_type con su equipo:
            // precargarlo aquí evita una consulta por puerto (un site trae cientos).
            // #2058 — primero los extremos por lote (sin esto cada extremo era una consulta: N+1).
            $connections->load('from', 'to');
            $connections->loadMorph('from', [MapaRedDevicePort::class => ['device']]);
            $connections->loadMorph('to', [MapaRedDevicePort::class => ['device']]);
            $conexiones = ['connections' => $connections];
        }
        if ($estructura) {
            $conexiones['conexiones_ligeras'] = EstructuraSite::tabla($conexiones['conexiones_ligeras']->all());
            $devices = EstructuraSite::equipos($devices);
            $routes = EstructuraSite::rutas($routes);
        }
        return response()->json([
            'inputs' => $inputs,
            // #2177 — solo viaja si la caja tiene una capacidad definida.
            ...($layer->capacidad_entradas ? ['capacidad_entradas' => (int) $layer->capacidad_entradas] : []),
            'devices' => $devices,
            'routes' => $routes,
            ...$conexiones,
            // #1331 — capacidad, alturas por defecto y franja del canal, iguales a las del servidor.
            'disposicion' => DisposicionRack::paraPantalla(),
            // #1332 — cuarto del site (tamaño, escala, holgura); null si nadie lo ha creado.
            'cuarto' => \App\Modules\Addons\MapaRed\Models\MapaRedCuarto::where('layer_id', $layer->id)->first(),
        ]);
    }

    /**
     * #2058 — `port.client` con SOLO lo que pinta la caja (número, nombre, estado → color y dirección), en una consulta.
     * Nunca la fila completa: la ficha trae contraseñas y datos que el mapa no necesita.
     */
    public function ponerClientesEnPuertos(Collection $devices): void
    {
        $puertos = $devices->flatMap(fn ($d) => $d->ports->concat($d->relationLoaded('devices') ? $d->devices->flatMap->ports : []))
            ->filter(fn ($p) => $p->client_id);
        if ($puertos->isEmpty()) {
            return;
        }
        $clientes = ClientMainInformation::whereIn('id', $puertos->pluck('client_id')->unique()->values())
            ->get(['id', 'client_id', 'name', 'father_last_name', 'mother_last_name', 'estado', 'address'])
            ->mapWithKeys(fn ($c) => [$c->id => collect([
                'id' => $c->id,
                'client_id' => $c->client_id,
                'client_name_with_fathers_names' => trim(preg_replace('/\s+/', ' ', $c->client_name_with_fathers_names)),
                'estado' => $c->estado,
                'css_state' => $c->css_state,
                'address' => $c->address,
            ])]);
        $puertos->each(fn ($p) => $p->setRelation('client', $clientes->get($p->client_id)));
    }

    /**
     * #2320 — a cada puerto con ficha le agrega `plan` (servicios de Internet del cliente) y `potencia` (última lectura
     * guardada, sin consultar la OLT ni escribir). Consultas fijas, sin importar cuántos puertos sean.
     */
    public function ponerPlanYPotenciaEnPuertos(Collection $devices): void
    {
        $puertos = $devices->flatMap(fn ($d) => $d->ports->concat($d->relationLoaded('devices') ? $d->devices->flatMap->ports : []))
            ->filter(fn ($p) => $p->client_id && $p->relationLoaded('client') && $p->client);
        if ($puertos->isEmpty()) {
            return;
        }
        $planes = ClientInternetService::query()
            ->join('internets', 'internets.id', '=', 'client_internet_services.internet_id')
            ->whereIn('client_internet_services.client_id', $puertos->map(fn ($p) => $p->client->get('client_id'))->filter()->unique()->values())
            ->orderBy('client_internet_services.id')
            ->toBase()->get(['client_internet_services.client_id', 'internets.title', 'internets.download_speed', 'internets.upload_speed'])
            ->groupBy('client_id');
        // 16-dic-2026 (pedido de Irving): la velocidad del plan en Mbps (bajada/subida), de la misma consulta.
        $velocidades = $planes->map(fn ($s) => $s->map(fn ($r) => VelocidadCliente::mbps($r->download_speed) !== null
            ? VelocidadCliente::mbps($r->download_speed) . '/' . (VelocidadCliente::mbps($r->upload_speed) ?? '?') . ' Mbps' : null)
            ->filter()->unique()->implode(', ') ?: null);
        $planes = $planes->map(fn ($s) => $s->pluck('title')->unique()->implode(', '));
        $lecturas = app(PotenciaCajaService::class)->lecturasGuardadas($puertos);
        $puertos->each(function ($p) use ($planes, $velocidades, $lecturas) {
            // Copia por puerto: dos puertos del mismo cliente comparten la ficha.
            $p->setRelation('client', collect($p->client)->put('plan', $planes->get($p->client->get('client_id')))
                ->put('velocidad', $velocidades->get($p->client->get('client_id'))));
            $p->setRelation('potencia', collect($lecturas[$p->id] ?? []));
        });
    }

    /**
     * Cada puerto necesita su equipo para element_id/device_type y para `port.device`
     * (isOlt() del frontend). Se liga una copia sin relaciones: con la relación completa
     * el JSON entraría en ciclo (equipo → puertos → equipo …) y sin ligar nada se haría
     * una consulta por puerto.
     */
    public function ligarPuertosConEquipo(MapaRedDevice $device): void
    {
        if ($device->relationLoaded('ports')) {
            $equipo = $device->withoutRelations();
            $device->ports->each(fn ($port) => $port->setRelation('device', $equipo));
        }
        if ($device->relationLoaded('devices')) {
            $device->devices->each(fn ($hijo) => $this->ligarPuertosConEquipo($hijo));
        }
    }

    public function routesByLayer($layer)
    {
        // #1338 — `project` y `routes` los piden los atributos calculados de cada troncal al
        // serializarla (parent_key, selected_routes, layers): precargados aquí, en el mismo orden
        // en que se cargaban solos, la respuesta queda idéntica sin una consulta por troncal.
        $routes = MapaRedLayerRoute::with('route', 'route.fibers', 'route.project', 'route.routes')->where('layer_id', $layer->id)->get();
        // #1338 — el corte de cada hilo en este site, en UNA consulta (antes era una por hilo: 432 en
        // el site más cargado). Si un hilo tiene dos cortes para la misma entrada, gana el de id menor,
        // que es el que devolvía la consulta de uno en uno.
        $fibras = $routes->flatMap(fn ($item) => $item->route?->fibers?->pluck('id') ?? [])->unique()->values();
        $cortes = $fibras->isEmpty() ? collect() : MapaRedCutFiber::where('layer_id', $layer->id)
            ->whereIn('fiber_id', $fibras)->orderBy('id')->get()
            ->groupBy(fn ($c) => $c->fiber_id . '|' . $c->current_input)->map->first();
        $reservas = app(\App\Modules\Addons\MapaRed\Services\ReservaRutaService::class)->raquetasPorRuta($routes->pluck('route'));
        $routes = $routes->map(function ($item) use ($cortes, $reservas) {
            $route = $item->route;
            // #2797 — raquetas al LEER (nada se escribe): suman a Total y a «Calculada»; «Real» es medida de campo y no se toca.
            $refleja = app(\App\Modules\Addons\MapaRed\Services\ReservaRutaService::class)
                ->reflejar($reservas[$route->id] ?? [], (float) $route->distance, (float) $item->calculate_distance);
            foreach ($route->fibers as &$f) {
                $current_cut = $cortes->get($f->id . '|' . $item->input);
                $f['element_id'] = sprintf('polyline-port-%d-%d', $f->id, $item->id);
                $f['current_cut'] = $current_cut;
                $f['current_input'] = $item->input;
            }
            return [
                'route_id' => $item->id,
                'position_x' => $item->position_x,
                'position_y' => $item->position_y,
                'current_input' => $item->input,
                'direction' => $item->direction,
                'calculate_distance' => $item->calculate_distance,
                'real_distance' => $item->real_distance,
                ...($refleja ? ['reserva_raquetas_m' => $refleja['reserva'], 'calculate_distance' => $refleja['calculada']] : []),
                // #2177 — sin colocación guardada no viajan: la pantalla reparte por el número de entrada.
                ...($item->lado ? ['lado' => $item->lado] : []),
                ...($item->orden ? ['orden' => (int) $item->orden] : []),
                ...$route->toArray(),
                ...($refleja ? ['distance' => $refleja['total']] : []),
            ];
        });
        return $routes;
    }

    /**
     * #1338 — cuántas conexiones toca cada equipo (por sus puertos) y cada entrada (por sus hilos),
     * para el número junto al ojo y la pestaña Información, sin traer las conexiones.
     *
     * @return array{equipos: array<int,int>, entradas: array<int,int>}
     */
    public function conteoConexiones(Collection $devices, Collection $ligeras): array
    {
        $tipoPuerto = (new MapaRedDevicePort())->getMorphClass();
        $tipoFibra = (new MapaRedFiber())->getMorphClass();
        $equipoDe = [];
        $recorrer = function ($lista) use (&$recorrer, &$equipoDe) {
            foreach ($lista as $d) {
                foreach ($d->relationLoaded('ports') ? $d->ports : [] as $p) {
                    $equipoDe[$p->id] = (int) $d->id;
                }
                if ($d->relationLoaded('devices')) {
                    $recorrer($d->devices);
                }
            }
        };
        $recorrer($devices);

        $equipos = [];
        $entradas = [];
        foreach ($ligeras as $c) {
            $tocados = [];
            $rutas = [];
            foreach (['from', 'to'] as $lado) {
                $tipo = $c->{"{$lado}_type"};
                if ($tipo === $tipoPuerto && isset($equipoDe[$c->{"{$lado}_id"}])) {
                    $tocados[$equipoDe[$c->{"{$lado}_id"}]] = true;
                } elseif ($tipo === $tipoFibra && $c->{"{$lado}_route_id"}) {
                    $rutas[(int) $c->{"{$lado}_route_id"}] = true;
                }
            }
            foreach (array_keys($tocados) as $id) {
                $equipos[$id] = ($equipos[$id] ?? 0) + 1;
            }
            foreach (array_keys($rutas) as $id) {
                $entradas[$id] = ($entradas[$id] ?? 0) + 1;
            }
        }

        return ['equipos' => (object) $equipos, 'entradas' => (object) $entradas];
    }

    /**
     * #1338 — las conexiones completas (misma forma que en layerConfig) que tocan los puertos de
     * `$equipos` o los hilos de las entradas `$entradas` (ids de mapared_layers_routes, el route_id de
     * la pantalla). Un solo envío sirve para un ojo o para «Mostrar todos». Consultas fijas: las
     * conexiones, los puertos con su equipo y los hilos, sin importar cuántas sean.
     */
    public function conexionesDe($layer, array $equipos, array $entradas): Collection
    {
        if ($equipos === [] && $entradas === []) {
            return collect();
        }
        $tipoPuerto = (new MapaRedDevicePort())->getMorphClass();
        $tipoFibra = (new MapaRedFiber())->getMorphClass();
        $puertos = MapaRedDevicePort::select('id')->whereIn('device_id',
            MapaRedDevice::select('id')->where('layer_id', $layer->id)->whereIn('id', $equipos));

        // El modelo carga `from`/`to` solo ($with): aquí se arman abajo, con su equipo, en menos consultas.
        $connections = MapaRedDevicePortConnection::without(['from', 'to'])->where('layer_id', $layer->id)
            ->where(function ($w) use ($equipos, $entradas, $puertos, $tipoPuerto) {
                if ($equipos !== []) {
                    $w->orWhere(fn ($x) => $x->where('from_type', $tipoPuerto)->whereIn('from_id', $puertos))
                        ->orWhere(fn ($x) => $x->where('to_type', $tipoPuerto)->whereIn('to_id', $puertos));
                }
                if ($entradas !== []) {
                    $w->orWhereIn('from_route_id', $entradas)->orWhereIn('to_route_id', $entradas);
                }
            })
            ->orderBy('id')->get();

        // Los dos extremos de todas las conexiones en una consulta por tipo (no una por lado).
        $ids = fn (string $tipo) => $connections->flatMap(fn ($c) => array_filter([
            $c->from_type === $tipo ? $c->from_id : null,
            $c->to_type === $tipo ? $c->to_id : null,
        ]))->unique()->values();
        $idsPuerto = $ids($tipoPuerto);
        $idsFibra = $ids($tipoFibra);
        $puertosCargados = $idsPuerto->isEmpty() ? collect() : MapaRedDevicePort::with('device')->whereIn('id', $idsPuerto)->get()->keyBy('id');
        $fibrasCargadas = $idsFibra->isEmpty() ? collect() : MapaRedFiber::whereIn('id', $idsFibra)->get()->keyBy('id');
        $extremo = fn ($tipo, $id) => match ($tipo) {
            $tipoPuerto => $puertosCargados->get($id),
            $tipoFibra => $fibrasCargadas->get($id),
            default => null,
        };
        foreach ($connections as $c) {
            $c->setRelation('from', $extremo($c->from_type, $c->from_id));
            $c->setRelation('to', $extremo($c->to_type, $c->to_id));
        }

        return $connections;
    }

    /**
     * #2065 — marca de versión de lo que dibujan las líneas de un elemento (cuántos, id mayor y último cambio de
     * sus conexiones, equipos, puertos e hilos conectados). La pantalla la compara con la de su caché sin bajar todo.
     */
    public function versionConexiones($layer): string
    {
        $conexiones = fn () => MapaRedDevicePortConnection::where('layer_id', $layer->id)->toBase();
        $equipos = MapaRedDevice::select('id')->where('layer_id', $layer->id);
        $tipoFibra = (new MapaRedFiber())->getMorphClass();
        $hilos = MapaRedFiber::where(fn ($w) => $w
            ->whereIn('id', $conexiones()->select('from_id')->where('from_type', $tipoFibra))
            ->orWhereIn('id', $conexiones()->select('to_id')->where('to_type', $tipoFibra)));
        $marca = fn ($consulta) => implode(',', (array) $consulta
            ->selectRaw('COUNT(*) AS n, MAX(id) AS id, MAX(updated_at) AS cambio')->first());

        return md5(implode('|', [
            $marca($conexiones()),
            $marca(MapaRedDevice::where('layer_id', $layer->id)->toBase()),
            $marca(MapaRedDevicePort::whereIn('device_id', $equipos)->toBase()),
            $marca($hilos->toBase()),
        ]));
    }
}
