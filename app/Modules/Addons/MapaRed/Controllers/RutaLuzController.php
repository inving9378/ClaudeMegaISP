<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Services\LigaClienteRedService;
use App\Modules\Addons\MapaRed\Services\PotenciaRutaService;
use App\Modules\Addons\MapaRed\Services\RutaDropService;
use App\Modules\Addons\MapaRed\Services\RutaLuzService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Item #1624 (luz F1) — ruta iluminada desde el puerto PON, solo lectura. */
class RutaLuzController extends Controller
{
    private const TTL = 60;

    public function __construct(private RutaLuzService $ruta, private PotenciaRutaService $potencia, private LigaClienteRedService $liga, private RutaDropService $drop)
    {
    }

    public function puerto(int $portId, Request $request)
    {
        $conPotencia = $request->boolean('potencia');

        return response()->json($this->conCache('puerto:'.$portId.($conPotencia ? ':potencia' : ''), $request, function () use ($portId, $conPotencia) {
            $arbol = $this->ruta->desdePuertoPon($portId);
            if ($conPotencia) {
                // Aditivo: el árbol de F1 queda idéntico; la potencia esperada va aparte, en `potencia`.
                $arbol['potencia'] = $this->potencia->calcular($arbol);
            }

            return $arbol;
        }));
    }

    public function caja(int $layerId, Request $request)
    {
        $conPotencia = $request->boolean('potencia');

        return response()->json($this->conCache('caja:'.$layerId.($conPotencia ? ':potencia' : ''), $request, function () use ($layerId, $conPotencia) {
            $r = $this->ruta->haciaCaja($layerId);
            if ($conPotencia) {
                // Potencia esperada de los nodos del camino de cada PON hacia la caja (aditivo, `potencia` por PON).
                foreach ($r['puertos_pon'] as $i => $pon) {
                    $ids = array_flip(array_column($pon['camino'], 'id'));
                    $calc = $this->potencia->desdePuertoPon($pon['puerto_id']);
                    $r['puertos_pon'][$i]['potencia'] = array_values(array_filter($calc['nodos'], fn ($n) => isset($ids[$n['id']])));
                }
            }

            return $r;
        }));
    }

    /**
     * Item #1653 — rama de luz de un cliente: solo los ancestros (por `padre`) desde el PON hasta su puerto,
     * con la misma forma de nodos que /ruta-luz/caja. Una entrada por puerto del cliente. Sin nombres.
     */
    public function cliente(int $clientId, Request $request)
    {
        $conPotencia = $request->boolean('potencia');

        return response()->json($this->conCache('cliente:'.$clientId.($conPotencia ? ':potencia' : ''), $request, function () use ($clientId, $conPotencia) {
            $r = ['cliente' => 'Cliente #'.$clientId, 'client_id' => $clientId, 'liga' => null, 'motivo' => null, 'puertos' => [], 'aviso' => RutaLuzService::AVISO];
            $puertos = DB::table('mapared_devices_ports')->where('client_id', $clientId)->orderBy('id')->limit(20)->pluck('id')->map(fn ($i) => (int) $i)->all();
            if (! $puertos) {
                $r['motivo'] = 'El cliente no tiene puerto asignado en el mapa.';

                return $r;
            }
            $motivo = 'Hay puerto del cliente, pero no se encontró camino hasta una NAP o la OLT.';
            $arboles = $potencias = $finales = [];
            foreach ($puertos as $pid) {
                $liga = $this->liga->desdePuerto($pid);
                if (! $liga) {
                    continue;
                }
                $ponId = $liga['pon_puerto_id'] ?? null;
                if (! $ponId) {
                    $motivo = 'El puerto del cliente llega a una NAP pero sin camino hasta la OLT.';
                    $r['liga'] ??= $liga;
                    continue;
                }
                // #3351 — un solo recorrido por PON aunque el cliente tenga varios puertos en él.
                $arbol = $arboles[$ponId] ??= $this->ruta->sinPrecargaCompleta()->desdePuertoPon((int) $ponId);
                $porId = array_column($arbol['nodos'], null, 'id');
                $rama = [];
                foreach ($arbol['nodos'] as $nd) {
                    if ($nd['tipo'] === 'puerto_cliente' && ($nd['puerto_id'] ?? null) === $pid) {
                        for ($x = $nd['id']; $x !== null && ! isset($rama[$x]); $x = $porId[$x]['padre'] ?? null) {
                            $rama[$x] = true;
                        }
                    }
                }
                if (! $rama) {
                    continue;
                }
                $item = ['puerto_cliente_id' => $pid, 'pon_puerto_id' => (int) $ponId, 'origen' => $arbol['origen'],
                    'camino' => array_values(array_filter($arbol['nodos'], fn ($nd) => isset($rama[$nd['id']])))];
                if ($conPotencia) {
                    $calc = $potencias[$ponId] ??= $this->potencia->calcular($arbol); // sobre el mismo árbol
                    $item['potencia'] = array_values(array_filter($calc['nodos'], fn ($n) => isset($rama[$n['id']])));
                }
                // #3352 — tramo de la caja de servicio al domicilio (aditivo, `tramo_final` por puerto).
                $cajaId = $liga['caja_layer_id'] ?? collect($item['camino'])->firstWhere('tipo', 'puerto_cliente')['caja_id'] ?? null;
                $item['tramo_final'] = $finales[(int) $cajaId] ??= $this->drop->tramoFinal($cajaId, $clientId);
                $r['puertos'][] = $item;
                $r['liga'] = $liga;
            }
            if (! $r['puertos']) {
                $r['motivo'] = $motivo;
            }

            return $r;
        }));
    }

    private function conCache(string $clave, Request $request, callable $f): array
    {
        if ($request->boolean('fresco')) {
            return $f();
        }

        return Cache::remember('mapared:ruta-luz:'.$clave, self::TTL, $f);
    }
}
