<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\GestionRed\Models\OltOnu;

/**
 * Item #1445 (M4 F1a) — resumen de un puerto PON de la OLT: cuántas cajas y clientes cuelgan de
 * él, potencia mínima/promedio y clientes en alarma. Solo lectura, sin ruta todavía.
 *
 * ORQUESTA (no modifica) `RedGraphService::abanicoDesdePuertoPon` (modelo del diagrama, el que
 * tiene datos reales; el espejo `mapared_enlaces` está vacío) y las lecturas de `olt_onus`
 * (`signal_1490` = potencia que recibe el cliente, `status`/`signal` ya categorizados por el
 * driver MultiOLT, igual que MapaRedNapHealthService). Las ONUs se piden en UNA consulta por
 * lote de clientes, nunca una por cliente.
 *
 * Semáforo por caja con las mismas reglas D17 de MapaRedNapHealthService: rojo = offline o
 * señal crítica; amarillo = señal en aviso; verde = hay lecturas y todo bien; gris = sin lecturas.
 */
class PuertoPonResumenService
{
    private const ESTADOS_OFFLINE = ['Offline', 'Power fail', 'LOS'];

    private const LOTE = 1000;

    public function __construct(private RedGraphService $grafo)
    {
    }

    /**
     * @return array{puerto:?array, olt:?string, tarjeta:mixed, resumen:array, cajas:array}
     */
    public function resumir(int $puertoId): array
    {
        $abanico = $this->grafo->abanicoDesdePuertoPon($puertoId);
        $origen = $abanico['origen'];

        $onus = $this->onusPorCliente(array_column($abanico['clientes'], 'cliente_id'));

        $porCaja = [];
        $rx = [];
        $alarma = 0;
        foreach ($abanico['clientes'] as $c) {
            $onu = $c['cliente_id'] ? ($onus[$c['cliente_id']] ?? null) : null;
            $enAlarma = $onu && ($this->esOffline($onu) || in_array($onu->signal, ['Warning', 'Critical'], true));
            $alarma += $enAlarma ? 1 : 0;
            if ($onu && $onu->signal_1490 !== null) {
                $rx[] = (float) $onu->signal_1490;
            }
            if ($c['caja_id']) {
                $porCaja[$c['caja_id']][] = $onu;
            }
        }

        $cajas = [];
        foreach ($abanico['cajas'] as $caja) {
            if ($caja['tipo'] !== 'caja_servicio') {
                continue;
            }
            $cajas[] = [
                'id' => $caja['id'],
                'nombre' => $caja['etiqueta'],
                'semaforo' => $this->semaforo(array_filter($porCaja[$caja['id']] ?? [])),
                'num_clientes' => $caja['clientes'],
                // #1551: la ficha centra el mapa con esto, sin depender de que la caja esté en el árbol cargado.
                'posicion' => $caja['posicion'] ?? null,
            ];
        }

        return [
            'puerto' => $origen ? ['id' => $puertoId, 'nombre' => $origen['puerto']] : null,
            'olt' => $origen['olt'] ?? null,
            'tarjeta' => $origen['tarjeta'] ?? null,
            'resumen' => [
                'num_cajas' => count($cajas),
                'num_clientes' => $abanico['total_clientes'],
                'potencia_min' => $rx ? round(min($rx), 2) : null,
                'potencia_prom' => $rx ? round(array_sum($rx) / count($rx), 2) : null,
                'clientes_alarma' => $alarma,
            ],
            'cajas' => $cajas,
        ];
    }

    /** @return array<int, OltOnu> client_id → ONU (una consulta por lote). */
    private function onusPorCliente(array $clienteIds): array
    {
        $ids = array_values(array_unique(array_filter($clienteIds)));
        $out = [];
        foreach (array_chunk($ids, self::LOTE) as $lote) {
            $filas = OltOnu::query()->whereIn('client_id', $lote)
                ->get(['id', 'client_id', 'status', 'signal', 'signal_1490']);
            foreach ($filas as $f) {
                $out[(int) $f->client_id] ??= $f;
            }
        }

        return $out;
    }

    private function esOffline(OltOnu $onu): bool
    {
        return in_array($onu->status, self::ESTADOS_OFFLINE, true);
    }

    private function semaforo(array $onus): string
    {
        if ($onus === []) {
            return MapaRedNapHealthService::GRIS;
        }
        $rojo = false;
        $amarillo = false;
        foreach ($onus as $o) {
            $rojo = $rojo || $this->esOffline($o) || $o->signal === 'Critical';
            $amarillo = $amarillo || $o->signal === 'Warning';
        }

        return $rojo ? MapaRedNapHealthService::ROJO : ($amarillo ? MapaRedNapHealthService::AMARILLO : MapaRedNapHealthService::VERDE);
    }
}
