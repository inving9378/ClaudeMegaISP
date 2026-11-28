<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use App\Modules\Addons\MapaRed\Models\MapaRedFiber;
use Illuminate\Support\Facades\DB;

/**
 * #1631 (paso 2 de #1626) — liga cliente → caja / puerto de NAP / splitter / puerto PON, SOLO LECTURA.
 *
 * Modelo VIEJO (mapared_devices_ports.client_id + mapared_devices_ports_connections). Camina AGUAS
 * ARRIBA desde el puerto del cliente por las conexiones (en ambos sentidos); al llegar a un puerto
 * `out` de un splitter salta a su puerto `in` (nunca baja a sus otras salidas) y sigue hasta un puerto
 * `out` de una OLT. El primer splitter encontrado es el de la NAP (su capa = caja); el último, antes
 * de la OLT, es el de primer nivel. Devuelve SOLO ids y conteos; 'sin determinar' si no hay liga.
 *
 * No altera RedGraphService ni escribe nada. Consultas por lotes por nivel, acotadas con LIMIT.
 */
class LigaClienteRedService
{
    public const SIN_DETERMINAR = 'sin determinar';

    private const PORT = MapaRedDevicePort::class;
    private const FIBER = MapaRedFiber::class;

    public function __construct(private int $maxNodos = 5000, private int $limiteLote = 2000)
    {
    }

    /** @return array{client_id:int,estado:string,puertos_cliente:int,liga:?array} */
    public function paraCliente(int $clienteId): array
    {
        $puertos = DB::table('mapared_devices_ports')->where('client_id', $clienteId)->orderBy('id')->limit(20)->pluck('id')->map(fn ($i) => (int) $i)->all();
        $res = ['client_id' => $clienteId, 'estado' => self::SIN_DETERMINAR, 'puertos_cliente' => count($puertos), 'liga' => null];
        foreach ($puertos as $pid) {
            $liga = $this->desdePuerto($pid);
            if ($liga) {
                $res['estado'] = 'ligado';
                $res['liga'] = $liga;

                return $res;
            }
        }

        return $res;
    }

    /** @return ?array{puerto_cliente_id:int,caja_layer_id:?int,nap_puerto_id:?int,nap_puerto_nombre:?string,splitter_device_id:?int,splitter_razon:?string,splitters_en_ruta:int,pon_puerto_id:?int,pon_puerto_nombre:?string,olt_device_id:?int,saltos:int} */
    public function desdePuerto(int $puertoId): ?array
    {
        $visitados = [self::PORT.':'.$puertoId => true];
        $frontera = [[self::PORT, $puertoId]];
        $splitters = []; // en orden de descubrimiento: [device_id, layer_id, out_port_id, out_nombre, razon]
        $pon = null;
        $saltos = 0;

        while ($frontera && $saltos < 200 && count($visitados) < $this->maxNodos && ! $pon) {
            $saltos++;
            $siguiente = [];
            foreach ($this->vecinos($frontera) as [$t, $id]) {
                $k = $t.':'.$id;
                if (isset($visitados[$k])) {
                    continue;
                }
                $visitados[$k] = true;
                if ($t !== self::PORT) {
                    $siguiente[] = [$t, $id];
                    continue;
                }
                $info = DB::table('mapared_devices_ports as p')->join('mapared_devices as d', 'd.id', '=', 'p.device_id')
                    ->where('p.id', $id)->first(['p.id', 'p.name', 'p.type as ptype', 'p.device_id', 'd.type as dtype', 'd.layer_id', 'd.data']);
                if (! $info) {
                    continue;
                }
                if ($info->dtype === 'olt' && $info->ptype === 'out') {
                    $pon = ['id' => (int) $info->id, 'nombre' => $info->name, 'device_id' => (int) $info->device_id];
                    break;
                }
                if ($info->dtype === 'splitter' && $info->ptype === 'out') {
                    $data = is_string($info->data) ? json_decode($info->data, true) : $info->data;
                    $splitters[] = [(int) $info->device_id, $info->layer_id ? (int) $info->layer_id : null, (int) $info->id, $info->name, isset($data['ports']) ? '1:'.(int) $data['ports'] : null];
                    $entrada = DB::table('mapared_devices_ports')->where('device_id', $info->device_id)->where('type', 'in')->orderBy('id')->value('id');
                    if ($entrada && ! isset($visitados[self::PORT.':'.$entrada])) {
                        $visitados[self::PORT.':'.$entrada] = true;
                        $siguiente[] = [self::PORT, (int) $entrada];
                    }
                    continue;
                }
                if ($info->dtype === 'splitter') {
                    continue; // llegó por la entrada de otro splitter desde abajo: no bajar a sus salidas
                }
                $siguiente[] = [self::PORT, $id];
                if ($info->dtype === 'organizer') {
                    // Organizador (distribuidor): atraviesa al puerto de nombre igual y sentido opuesto.
                    $par = DB::table('mapared_devices_ports')->where('device_id', $info->device_id)->where('name', $info->name)->where('id', '!=', $id)->limit(4)->pluck('id');
                    foreach ($par as $pp) {
                        if (! isset($visitados[self::PORT.':'.$pp])) {
                            $visitados[self::PORT.':'.$pp] = true;
                            $siguiente[] = [self::PORT, (int) $pp];
                        }
                    }
                }
            }
            $frontera = $siguiente;
        }

        if (! $splitters && ! $pon) {
            return null;
        }
        $nap = $splitters[0] ?? null;

        return [
            'puerto_cliente_id' => $puertoId,
            'caja_layer_id' => $nap[1] ?? null,
            'nap_puerto_id' => $nap[2] ?? null,
            'nap_puerto_nombre' => $nap[3] ?? null,
            'splitter_device_id' => $nap[0] ?? null,
            'splitter_razon' => $nap[4] ?? null,
            'splitters_en_ruta' => count($splitters),
            'pon_puerto_id' => $pon['id'] ?? null,
            'pon_puerto_nombre' => $pon['nombre'] ?? null,
            'olt_device_id' => $pon['device_id'] ?? null,
            'saltos' => $saltos,
        ];
    }

    /** Extremos conectados (ambos sentidos) a los nodos de la frontera, en lotes acotados. */
    private function vecinos(array $frontera): array
    {
        $out = [];
        foreach (collect($frontera)->groupBy(0) as $tipo => $nodos) {
            foreach (array_chunk($nodos->pluck(1)->all(), 500) as $ids) {
                $a = DB::table('mapared_devices_ports_connections')->where('from_type', $tipo)->whereIn('from_id', $ids)->limit($this->limiteLote)->get(['to_type', 'to_id']);
                foreach ($a as $c) {
                    $out[] = [$c->to_type, (int) $c->to_id];
                }
                $b = DB::table('mapared_devices_ports_connections')->where('to_type', $tipo)->whereIn('to_id', $ids)->limit($this->limiteLote)->get(['from_type', 'from_id']);
                foreach ($b as $c) {
                    $out[] = [$c->from_type, (int) $c->from_id];
                }
            }
        }

        return $out;
    }
}
