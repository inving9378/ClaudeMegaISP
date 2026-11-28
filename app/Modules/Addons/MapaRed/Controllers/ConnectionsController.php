<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Models\MapaRedCutFiber;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePortConnection;
use App\Modules\Addons\MapaRed\Models\MapaRedFiber;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Repositories\MapaRedConnectionRepository;
use App\Modules\Addons\MapaRed\Support\LayerConfig;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Espejo de App\Modules\Addons\Mapas\Controllers\Geo\ConnectionsController, apuntando a
 * los modelos mapared_* (MR-06a-2, item #9990334). Ver docs/mapared-mr06-checklist-paridad-item-942.md
 * sección 1.
 */
class ConnectionsController extends Controller
{
    use LayerConfig;

    protected $repository;

    public function __construct()
    {
        $this->repository = new MapaRedConnectionRepository();
    }

    /** Cortes tocados por la petición en curso (los devuelven store/destroy/connectionsMultiple). */
    protected array $cortesTocados = [];

    public function updateCut($layerId, $fiberId, $input, $sate = 'close')
    {
        $object = MapaRedCutFiber::where('layer_id', $layerId)->where('fiber_id', $fiberId)->where('current_input', $input)->first();
        if ($object) {
            $object->state = $sate;
            $object->save();
            $this->cortesTocados[] = $object;
        }
    }

    /**
     * #1461 — Respuesta mínima de las escrituras de conexiones: solo lo que cambió, sin la capa
     * completa (equipos, rutas, todas las conexiones). `delta: true` le dice al frontend
     * (aplicarCambioConexiones en useMapConnections) que parche su estado en vez de reemplazarlo.
     */
    protected function respuestaDelta(array $conexiones = [], array $quitadas = [], array $puertos = [])
    {
        $conexiones = collect($conexiones);
        if ($conexiones->isNotEmpty()) {
            // Igual que layerConfig(): los puertos de la conexión calculan element_id/device_type con su equipo.
            $coleccion = new \Illuminate\Database\Eloquent\Collection($conexiones->all());
            $coleccion->loadMorph('from', [MapaRedDevicePort::class => ['device']]);
            $coleccion->loadMorph('to', [MapaRedDevicePort::class => ['device']]);
            $conexiones = $coleccion;
        }
        return response()->json([
            'delta' => true,
            'connections' => $conexiones->values(),
            'removed' => array_values($quitadas),
            'cuts' => array_map(fn ($c) => $c->toArray(), $this->cortesTocados),
            'ports' => $puertos,
        ]);
    }

    public function store(Request $request)
    {
        $object = $this->repository->create($request->all());
        if ($object->from_type === MapaRedFiber::class) {
            $this->updateCut($object->layer_id, $object->from_id, $object->from_input);
        } else if ($object->to_type === MapaRedFiber::class) {
            $this->updateCut($object->layer_id, $object->to_id, $object->to_input);
        }
        // La zona solo llega cuando se conecta un puerto PON (salida) de la OLT: la pantalla
        // la pide en ese caso. Al conectar un puerto de entrada/uplink no viene, y leer
        // data['zone'] sobre null tronaba con 500 después de haber guardado la conexión.
        $zona = data_get($object->data, 'zone');
        $puertos = [];
        if ($zona !== null) {
            if (isset($object->from->device) && $object->from->device->type === 'olt') {
                $object->from->zone = $zona;
                $object->from->save();
                $puertos[] = ['id' => $object->from->id, 'zone' => $zona];
            } else if (isset($object->to->device) && $object->to->device->type === 'olt') {
                $object->to->zone = $zona;
                $object->to->save();
                $puertos[] = ['id' => $object->to->id, 'zone' => $zona];
            }
        }
        return $this->respuestaDelta([$object], [], $puertos);
    }

    public function update(Request $request, $id)
    {
        $object = $this->repository->find($id);
        $object = $this->repository->update($object, $request->all());
        $object->load('from', 'to'); // la respuesta conserva los extremos (antes venían por $with)
        return response()->json($object);
    }

    public function destroy($id)
    {
        $object = MapaRedDevicePortConnection::findOrFail($id); // #1370: 404 si ya no existe
        $layer = $object->layer;

        if ($object->from_type === MapaRedFiber::class) {
            $this->updateCut($layer->id, $object->from_id, $object->from_input, 'open');
        }
        if ($object->to_type === MapaRedFiber::class) {
            $this->updateCut($layer->id, $object->to_id, $object->to_input, 'open');
        }
        // #1473 — copia de la fila para el «Deshacer»: se guarda unos minutos y restaurar() la
        // vuelve a insertar con el mismo id y los mismos datos.
        Cache::put(self::claveDeshacer($object->id), [
            'fila' => DB::table($object->getTable())->where('id', $object->id)->first(),
            'cortes' => $this->cortesDe($object),
        ], now()->addMinutes(5));
        $object->delete();

        return $this->respuestaDelta([], [$object->id]);
    }

    private static function claveDeshacer($id): string
    {
        return 'mapared:conexion-eliminada:' . (int) $id;
    }

    /** Extremos de fibra de la conexión (para volver a cerrar su corte al restaurar). */
    private function cortesDe($object): array
    {
        $cortes = [];
        if ($object->from_type === MapaRedFiber::class) {
            $cortes[] = [$object->layer_id, $object->from_id, $object->from_input];
        }
        if ($object->to_type === MapaRedFiber::class) {
            $cortes[] = [$object->layer_id, $object->to_id, $object->to_input];
        }
        return $cortes;
    }

    /**
     * #1473 — Deshacer de la eliminación: reinserta la conexión con el mismo id y datos.
     * 404 si ya venció la ventana, 409 si el id o alguno de sus puertos ya se ocupó.
     */
    public function restaurar($id)
    {
        $guardado = Cache::get(self::claveDeshacer($id));
        if (!$guardado) {
            return response()->json(['message' => 'Ya no se puede deshacer esta eliminación.'], 404);
        }
        $fila = (array) $guardado['fila'];
        if (DB::table('mapared_devices_ports_connections')->where('id', $fila['id'])->exists()) {
            return response()->json(['message' => 'La conexión ya existe.'], 409);
        }
        $layer = MapaRedLayer::find($fila['layer_id']);
        if (!$layer) {
            return response()->json(['message' => 'El elemento de la conexión ya no existe.'], 404);
        }
        DB::transaction(function () use ($fila, $guardado) {
            DB::table('mapared_devices_ports_connections')->insert($fila);
            foreach ($guardado['cortes'] as [$layerId, $fiberId, $input]) {
                $this->updateCut($layerId, $fiberId, $input, 'close');
            }
        });
        Cache::forget(self::claveDeshacer($id));

        return $this->layerConfig($layer);
    }

    /**
     * #1474 — «Quitar todas las conexiones de este puerto/equipo». Mismo mecanismo de Deshacer que
     * destroy() (copia por id en caché 5 min), así restaurarVarias() reutiliza la restauración.
     * Solo conexiones de puertos del propio site, sin permisos nuevos; queda registrada en el log.
     */
    public function quitarVarias(Request $request, $siteId)
    {
        $ids = array_values(array_unique(array_map('intval', (array) $request->input('ids', []))));
        $layer = MapaRedLayer::findOrFail($siteId);
        $objetos = $ids ? MapaRedDevicePortConnection::where('layer_id', $layer->id)->whereIn('id', $ids)->get() : collect();
        if ($objetos->isEmpty()) {
            return response()->json(['message' => 'No hay conexiones que quitar.'], 422);
        }
        DB::transaction(function () use ($objetos, $layer) {
            foreach ($objetos as $object) {
                foreach ($this->cortesDe($object) as [$l, $f, $i]) {
                    $this->updateCut($l, $f, $i, 'open');
                }
                Cache::put(self::claveDeshacer($object->id), [
                    'fila' => DB::table($object->getTable())->where('id', $object->id)->first(),
                    'cortes' => $this->cortesDe($object),
                ], now()->addMinutes(5));
                $object->delete();
            }
        });
        \Log::info('MapaRed: conexiones quitadas en bloque', [
            'user_id' => auth()->id(), 'site_id' => $layer->id, 'cantidad' => $objetos->count(), 'ids' => $objetos->pluck('id')->all(),
        ]);

        return $this->layerConfig($layer);
    }

    /** #1474 — Deshacer de «quitar varias»: reinserta las que sigan en la ventana de caché. */
    public function restaurarVarias(Request $request, $siteId)
    {
        $layer = MapaRedLayer::findOrFail($siteId);
        $ids = array_values(array_unique(array_map('intval', (array) $request->input('ids', []))));
        $restauradas = 0;
        DB::transaction(function () use ($ids, $layer, &$restauradas) {
            foreach ($ids as $id) {
                $guardado = Cache::get(self::claveDeshacer($id));
                if (!$guardado) {
                    continue;
                }
                $fila = (array) $guardado['fila'];
                if ((int) $fila['layer_id'] !== (int) $layer->id || DB::table('mapared_devices_ports_connections')->where('id', $fila['id'])->exists()) {
                    continue;
                }
                DB::table('mapared_devices_ports_connections')->insert($fila);
                foreach ($guardado['cortes'] as [$l, $f, $i]) {
                    $this->updateCut($l, $f, $i, 'close');
                }
                Cache::forget(self::claveDeshacer($id));
                $restauradas++;
            }
        });
        if (!$restauradas) {
            return response()->json(['message' => 'Ya no se puede deshacer esta eliminación.'], 404);
        }

        return $this->layerConfig($layer);
    }

    public function connectionsMultiple(Request $request, $id)
    {
        $date = now();
        $connections = [];
        $ids = [];
        $creadas = collect();
        foreach ($request->connections as $c) {
            $c['created_at'] = $date;
            $c['updated_at'] = $date;
            $connections[] = $c;
            if ($c['from_type'] === MapaRedFiber::class) {
                $ids[] = [
                    'id' => $c['from_id'],
                    'input' => $c['from_input']
                ];
            }
            if ($c['to_type'] === MapaRedFiber::class) {
                $ids[] = [
                    'id' => $c['to_id'],
                    'input' => $c['to_input']
                ];
            }
        }
        if (count($connections)) {
            // create() una por una (no insert masivo) para devolver las filas con su id.
            foreach ($connections as $c) {
                $creadas->push(MapaRedDevicePortConnection::forceCreate($c));
            }
            if (count($ids) > 0) {
                foreach ($ids as $fiber) {
                    $this->updateCut($id, $fiber['id'], $fiber['input']);
                }
            }
        }
        return $this->respuestaDelta($creadas->all());
    }

    public function zones()
    {
        $result = DB::select("with zones AS (SELECT distinct REGEXP_SUBSTR(NAME, 'Z([0-9]+)', 1, 1) AS zone FROM nomenclatures) SELECT * FROM zones WHERE zone IS NOT NULL ORDER BY CAST(SUBSTRING_INDEX(zone, 'Z', -1) AS unsigned)");
        return response()->json($result);
    }

    public function cutConnections(Request $request, $id)
    {
        $date = now();
        $cuts = $request->cuts;
        foreach ($cuts as &$c) {
            $c['created_at'] = $date;
            $c['updated_at'] = $date;
        }
        if (count($cuts) > 0) {
            MapaRedCutFiber::insert($cuts);
        }
        $removed = $request->removed;
        if (count($removed) > 0) {
            MapaRedDevicePortConnection::whereIn('id', $removed)->delete();
        }
        $updated = $request->updated;
        if (count($updated) > 0) {
            MapaRedCutFiber::whereIn('id', $updated)->update([
                'state' => 'open'
            ]);
        }
        $layer = MapaRedLayer::find($id);
        return $this->layerConfig($layer);
    }
}
