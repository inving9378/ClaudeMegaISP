<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Models\ClientMainInformation;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Models\MapaRedProyect;
use App\Modules\Addons\MapaRed\Repositories\MapaRedProyectRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Espejo de App\Modules\Addons\Mapas\Controllers\Geo\ProyectsController, apuntando a
 * los modelos mapared_* (MR-06a-5, item #9990337). Ver docs/mapared-mr06-checklist-paridad-item-942.md
 * sección 1.
 */
class ProyectsController extends Controller
{
    protected $repository;

    public function __construct()
    {
        $this->repository = new MapaRedProyectRepository();
    }

    public function index()
    {
        $data = $this->repository->getNodes();
        return response()->json($data);
    }

    /** #2225: árbol completo sin coordenadas ni datos. Solo lectura. */
    public function esqueleto()
    {
        return response()->json($this->repository->getEsqueleto());
    }

    /**
     * #2225: coordenadas y datos a pedido, por claves (?keys=layer-1,client-2; tope por petición) o por rama
     * (?rama=project-12&page=1; paginado). Solo lectura.
     */
    public function detalle(Request $request)
    {
        $tope = (int) config('mapared.arbol.detalle_max');
        $d = $request->validate([
            'keys' => 'required_without:rama|prohibits:rama|string',
            'rama' => 'required_without:keys|string|max:191',
            'page' => 'integer|min:1',
        ]);
        if (isset($d['keys'])) {
            $keys = array_values(array_unique(array_filter(array_map('trim', explode(',', $d['keys'])))));
            if (count($keys) > $tope) {
                return response()->json(['message' => "Se pueden pedir hasta {$tope} elementos por petición."], 422);
            }
            return response()->json(['nodes' => $this->repository->getDetalle($keys)]);
        }
        $claves = $this->repository->getClavesDeRama($d['rama']);
        $pagina = (int) ($d['page'] ?? 1);
        $lote = array_slice($claves, ($pagina - 1) * $tope, $tope);
        return response()->json([
            'nodes' => $this->repository->getDetalle($lote),
            'page' => $pagina,
            'per_page' => $tope,
            'total' => count($claves),
            'last_page' => max(1, (int) ceil(count($claves) / $tope)),
        ]);
    }

    /** #1543: marcadores de una zona (puntos o conteos por cuadrícula). Solo lectura. */
    public function zona(Request $request)
    {
        $max = (float) config('mapared.zona.max_span_grados');
        $d = $request->validate([
            'south' => 'required|numeric|between:-90,90',
            'north' => 'required|numeric|between:-90,90|gte:south',
            'west' => 'required|numeric|between:-180,180',
            'east' => 'required|numeric|between:-180,180|gte:west',
            'zoom' => 'required|integer|between:0,22',
        ]);
        // El tope de tamaño aplica solo a los puntos: la cuadrícula (zoom bajo) ya viene agregada por celda y
        // es justo lo que se pide al ver el país completo (#1546: con zoom 5-6 la caja pasa de 20°).
        $esPuntos = (int) $d['zoom'] >= (int) config('mapared.zona.zoom_umbral_puntos');
        if ($esPuntos && (($d['north'] - $d['south']) > $max || ($d['east'] - $d['west']) > $max)) {
            return response()->json(['message' => 'La zona pedida es demasiado grande.'], 422);
        }
        [$s, $w, $n, $e, $z] = [(float) $d['south'], (float) $d['west'], (float) $d['north'], (float) $d['east'], (int) $d['zoom']];
        return response()->json(\App\Modules\Addons\MapaRed\Services\MapaRedZonaCache::rememberZona(
            $s, $w, $n, $e, $z, fn () => $this->repository->getNodesByBbox($s, $w, $n, $e, $z)
        ));
    }

    /** #1544: hijos directos de un nodo (?parent_key=project-12). Solo lectura. */
    public function children(Request $request)
    {
        $parentKey = (string)$request->query('parent_key', 'root-node');
        return response()->json($this->repository->getChildren($parentKey));
    }

    public function store(Request $request)
    {
        $object = $this->repository->create($request->all());
        return response()->json($this->repository->getDataFromObject($object));
    }

    public function update(Request $request, $id)
    {
        $object = $this->repository->find($id);
        abort_if(! $object, 404); // #1370: 404 si ya no existe
        $this->repository->update($object, $request->all());
        return response()->json($this->repository->getDataFromObject($object));
    }

    public function destroy($id)
    {
        $object = $this->repository->find($id);
        $this->repository->delete($object);
        return response()->json([
            'object' => $object,
            'nodes' => $this->repository->getNodes()
        ]);
    }

    public function clients(Request $request)
    {
        $data = ClientMainInformation::query();
        $current = null;
        if ($request->filter) {
            $data = $data->whereRaw("CONCAT(name, ' ', father_last_name, ' ', mother_last_name) LIKE ?", ["%{$request->filter}%"]);
        }
        if ($request->current) {
            $current = ClientMainInformation::find($request->current);
        }
        $data = $data->paginate($request->pageSize, ['*'], 'page', $request->page);
        return response()->json([
            'options' => $data->items(),
            'current' => $current,
            'pagination' => [
                'total' => $data->total(),
                'per_page' => $data->perPage(),
                'current_page' => $data->currentPage(),
                'last_page' => $data->lastPage(),
                'from' => $data->firstItem(),
                'to' => $data->lastItem()
            ]
        ]);
    }

    public function clientsWithoutProject()
    {
        $data = DB::select("SELECT cmi.id, CONCAT(cmi.name, ' ', cmi.father_last_name, ' ', cmi.mother_last_name) text_node, SUBSTRING_INDEX(cmi.geodata, ',', 1) + 0 as lat, SUBSTRING_INDEX(geodata, ',', -1) + 0 as lng  FROM client_main_information cmi  LEFT JOIN mapared_layers l ON cmi.id!=l.layerable_id AND l.layerable_type='App\Models\ClientMainInformation' WHERE cmi.geodata IS NOT null");
        return response()->json($data);
    }

    public function moveFolder(Request $request, $node, $to = null)
    {
        // #2793: nunca mover una carpeta dentro de sí misma ni de un descendiente (ciclo).
        for ($p = $to, $n = 0; $p && $n < 100; $n++) {
            if ((int) $p === (int) $node) {
                return response()->json(['message' => 'No se puede mover una carpeta dentro de sí misma o de una subcarpeta.'], 422);
            }
            $p = MapaRedProyect::where('id', $p)->value('parent_id');
        }
        $object = MapaRedProyect::find($node)->update(['parent_id' => $to]);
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
        return response()->json($this->repository->getNodes());
    }
}
