<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Repositories\MapaRedProyectRepository;
use App\Modules\Addons\MapaRed\Services\LigarNomenclaturaCajasService;
use App\Modules\Addons\MapaRed\Services\NomenclaturaCajaServicioService;
use App\Modules\Addons\MapaRed\Support\NomenclaturaCaja;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * #2332 — distrito, zona y número de una caja de clientes en su ficha. GET: lo guardado, la propuesta (nombre y
 * carpeta) y los puertos de la caja. PUT: guarda y genera/liga los puertos (en conflicto guarda y avisa).
 */
class NomenclaturaCajaController extends Controller
{
    public function __construct(private NomenclaturaCajaServicioService $servicio, private LigarNomenclaturaCajasService $ligas)
    {
    }

    public function show(int $layerId): JsonResponse
    {
        $caja = $this->caja($layerId);

        return response()->json($this->payload($caja) + ['avisos' => $this->servicio->avisos($caja)]);
    }

    public function update(Request $request, int $layerId): JsonResponse
    {
        $caja = $this->caja($layerId);
        $d = $request->validate([
            'distrito' => ['required', 'integer', 'between:1,999'],
            'zona' => ['required', 'integer', 'between:1,999'],
            'caja' => ['nullable', 'integer', 'between:1,9999'],
        ]);

        $resultado = DB::transaction(function () use ($caja, $d) {
            $data = (array) ($caja->data ?? []);
            $data['distrito'] = (int) $d['distrito'];
            $data['zona'] = (int) $d['zona'];
            if (isset($d['caja'])) {
                $data['caja'] = (int) $d['caja'];
            } else {
                unset($data['caja']);
            }
            DB::table('mapared_layers')->where('id', $caja->id)->update(['data' => json_encode($data, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
            MapaRedProyectRepository::invalidateNodesCache();

            return $this->servicio->sincronizar($caja->refresh());
        });
        $caja->refresh();
        $avisos = $resultado['estado'] === 'conflicto' ? $resultado['avisos'] : $this->servicio->avisos($caja);

        return response()->json($this->payload($caja) + ['resultado' => $resultado, 'avisos' => array_values(array_unique([...$resultado['avisos'], ...$avisos]))]);
    }

    private function caja(int $id): MapaRedLayer
    {
        $caja = MapaRedLayer::findOrFail($id);
        abort_unless($caja->dialog === 'service_box', 422, 'Solo las cajas de clientes llevan nomenclatura de puertos.');

        return $caja;
    }

    private function payload(MapaRedLayer $caja): array
    {
        $data = (array) ($caja->data ?? []);
        $guardado = [];
        foreach (['distrito', 'zona', 'caja'] as $k) {
            $guardado[$k] = isset($data[$k]) ? (int) $data[$k] : null;
        }
        $filas = DB::table('nomenclatures')->where('mapared_layer_id', $caja->id)->get(['client_id']);

        return [
            'guardado' => $guardado,
            'propuesta' => $this->propuesta($caja, $data),
            'codigo' => $guardado['distrito'] && $guardado['zona'] && $guardado['caja']
                ? NomenclaturaCaja::codigo($guardado['distrito'], $guardado['zona'], $guardado['caja']) : null,
            'puertos' => ['total' => $filas->count(), 'ocupados' => $filas->whereNotNull('client_id')->count()],
            'salidas' => $this->servicio->salidas($caja->id)[0],
        ];
    }

    /** Distrito, zona y número que sugieren el nombre de la caja y su carpeta «DISTRITO <n>». */
    private function propuesta(MapaRedLayer $caja, array $data): array
    {
        $distrito = $zona = $numero = null;
        foreach ([$caja->nombre_gen, $data['name'] ?? null, $caja->text] as $nombre) {
            [$d, $clave] = NomenclaturaCaja::leer($nombre);
            if ($clave !== null && preg_match('/^Z(\d+)C(\d+)$/', $clave, $m)) {
                [$distrito, $zona, $numero] = [$d !== null ? (int) $d : null, (int) $m[1], (int) $m[2]];
                break;
            }
        }
        $distrito ??= $this->ligas->distritoDeCarpeta($caja->project_id,
            DB::table('mapared_proyects')->get(['id', 'parent_id', 'name'])->keyBy('id'));

        return ['distrito' => $distrito !== null ? (int) $distrito : null, 'zona' => $zona, 'caja' => $numero];
    }
}
