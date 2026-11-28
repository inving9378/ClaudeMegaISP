<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Contracts\FuenteDatosOlt;
use Illuminate\Support\Facades\DB;

/**
 * #1633 (paso 4 de #1626) — cruce OPCIONAL entre el puerto PON topológico de una liga cliente→…→puerto PON y
 * el slot/puerto PON donde la OLT dice que está la ONU de ese cliente (contrato FuenteDatosOlt, #1608).
 *
 * Solo lectura y SOLO conteos/ids: nunca nombres ni datos del cliente. Sin migraciones ni rutas. Si el
 * equipo OLT no está ligado a una OLT (olt_id) el cruce no aplica y lo dice con `estado`.
 *
 * Convención de rotulado del puerto topológico (mismo criterio que OltLigaController): `card` es la posición
 * 1-based de la tarjeta de servicio; slot = card - 1 + primera_tarjeta (data.primera_tarjeta del equipo,
 * por omisión 1); puerto = el `name` del puerto (0-based, «00», «01»…).
 */
class CruceOnuPonService
{
    private const LOTE = 500;

    public function __construct(private FuenteDatosOlt $fuente, private RedGraphService $grafo)
    {
    }

    /** Cruce de todos los clientes del abanico de un puerto PON (usa RedGraphService sin modificarlo). */
    public function cruzarPuerto(int $puertoPonId): array
    {
        $abanico = $this->grafo->abanicoDesdePuertoPon($puertoPonId);
        $ligas = [];
        foreach ($abanico['clientes'] ?? [] as $c) {
            if (! empty($c['cliente_id'])) {
                $ligas[(int) $c['cliente_id']] = $puertoPonId;
            }
        }

        return $this->cruzar($ligas);
    }

    /**
     * @param  array<int,int>  $ligas  cliente_id => id del puerto PON topológico (mapared_devices_ports)
     * @return array{estado:string, evaluados:int, coinciden:int, difieren:int, sin_onu:int, sin_olt:int, diferencias:array<int,array{cliente_id:int,puerto_id:int,topologico:string,olt:string}>}
     */
    public function cruzar(array $ligas): array
    {
        $r = ['estado' => 'ok', 'evaluados' => 0, 'coinciden' => 0, 'difieren' => 0, 'sin_onu' => 0, 'sin_olt' => 0, 'diferencias' => []];
        if (! $ligas) {
            return $r;
        }

        $puertos = $this->puertos(array_values(array_unique($ligas)));
        $onusPorOlt = [];
        foreach ($ligas as $clienteId => $puertoId) {
            $r['evaluados']++;
            $p = $puertos[$puertoId] ?? null;
            if (! $p || ! $p['olt_id'] || ! $this->fuente->olt($p['olt_id'])) {
                $r['sin_olt']++;
                continue;
            }
            if (! isset($onusPorOlt[$p['olt_id']])) {
                $mapa = [];
                foreach ($this->fuente->onus($p['olt_id']) as $o) {
                    if (! empty($o['cliente_id'])) {
                        $mapa[(int) $o['cliente_id']] = (int) $o['slot'].'/'.(int) $o['puerto'];
                    }
                }
                $onusPorOlt[$p['olt_id']] = $mapa;
            }
            $real = $onusPorOlt[$p['olt_id']][(int) $clienteId] ?? null;
            if ($real === null) {
                $r['sin_onu']++;
            } elseif ($real === $p['slot'].'/'.$p['puerto']) {
                $r['coinciden']++;
            } else {
                $r['difieren']++;
                $r['diferencias'][] = ['cliente_id' => (int) $clienteId, 'puerto_id' => (int) $puertoId, 'topologico' => $p['slot'].'/'.$p['puerto'], 'olt' => $real];
            }
        }
        if ($r['evaluados'] > 0 && $r['sin_olt'] === $r['evaluados']) {
            $r['estado'] = 'sin_olt_ligada';
        }

        return $r;
    }

    /** @return array<int,array{olt_id:?int,slot:int,puerto:int}> */
    private function puertos(array $ids): array
    {
        $out = [];
        foreach (array_chunk($ids, self::LOTE) as $lote) {
            $filas = DB::table('mapared_devices_ports as p')->join('mapared_devices as d', 'd.id', '=', 'p.device_id')
                ->whereIn('p.id', $lote)->limit(self::LOTE)->get(['p.id', 'p.name', 'p.card', 'd.olt_id', 'd.data']);
            foreach ($filas as $f) {
                $data = json_decode((string) $f->data, true);
                $primera = is_array($data) ? (int) ($data['primera_tarjeta'] ?? 1) : 1;
                $out[(int) $f->id] = [
                    'olt_id' => $f->olt_id ? (int) $f->olt_id : null,
                    'slot' => max(0, (int) $f->card - 1) + $primera,
                    'puerto' => (int) $f->name,
                ];
            }
        }

        return $out;
    }
}
