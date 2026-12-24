<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Contracts\FuenteDatosOlt;
use Illuminate\Support\Facades\DB;

/**
 * #1647 (luz F5) — potencia ESPERADA (topología + catálogo, bajada 1490 nm) contra la potencia REPORTADA
 * por la ONU del cliente (rx_dbm de la última sincronización de SmartOLT; NO es lectura en vivo). Solo lectura.
 *
 * Reutiliza LigaClienteRedService (#1631), RutaLuzService (F1) + PotenciaRutaService (F4) y el contrato
 * FuenteDatosOlt (#1608). El árbol de un PON se calcula UNA vez por corrida y se reusa para todos sus
 * clientes. Devuelve solo ids y números: nunca nombres, direcciones ni teléfonos.
 */
class LuzEsperadaVsRealService
{
    public const UMBRAL_DB = 3.0;

    public function __construct(
        private LigaClienteRedService $liga,
        private RutaLuzService $ruta,
        private PotenciaRutaService $potencia,
        private FuenteDatosOlt $fuente,
    ) {
    }

    /**
     * Comparación pura. Esperada y real en dBm (null = sin dato). Devuelve [diferencia|null, estado].
     *
     * @return array{0:?float,1:string}
     */
    public static function comparar(?float $esperada, ?float $real, float $umbral = self::UMBRAL_DB): array
    {
        if ($esperada === null || $real === null) {
            return [null, 'sin_dato'];
        }
        $dif = round($real - $esperada, 2);

        return [$dif, abs($dif) <= $umbral + 1e-9 ? 'ok' : 'desvio'];
    }

    /**
     * @param  array<int,int>  $clienteIds  client_main_information.id (el que guardan los puertos del mapa)
     * @return array<int,array{cliente_id:int,estado:string,motivo:?string,esperada_dbm:?float,real_dbm:?float,diferencia_db:?float,onu_sn:?string,pon_puerto_id:?int}>
     */
    public function evaluar(array $clienteIds, ?int $oltId = null): array
    {
        $arboles = [];   // pon_puerto_id => ['esperada' => [puerto_cliente_id => dBm|null], 'olt_id' => ?int]
        $onusPorOlt = []; // olt_id => [cliente_id => ['sn','rx_dbm']]
        $out = [];
        // #3296: olt_onus.client_id es clients.id, no la ficha.
        $clienteDeFicha = DB::table('client_main_information')->whereIn('id', $clienteIds)->whereNull('deleted_at')->pluck('client_id', 'id');
        foreach ($clienteIds as $cid) {
            $cid = (int) $cid;
            $l = $this->liga->paraCliente($cid);
            $pon = $l['liga']['pon_puerto_id'] ?? null;
            $pc = $l['liga']['puerto_cliente_id'] ?? null;
            if (! $pon || ! $pc) {
                $out[$cid] = $this->fila($cid, 'sin_dato', 'sin_liga');
                continue;
            }
            $arboles[$pon] ??= $this->esperadasDelPon((int) $pon);
            $a = $arboles[$pon];
            if ($oltId !== null && $a['olt_id'] !== $oltId) {
                continue;
            }
            if (! array_key_exists($pc, $a['esperada'])) {
                $out[$cid] = $this->fila($cid, 'sin_dato', 'puerto_fuera_del_arbol', (int) $pon);
                continue;
            }
            $esperada = $a['esperada'][$pc];
            if ($esperada === null) {
                $out[$cid] = $this->fila($cid, 'sin_dato', 'esperada_no_exacta', (int) $pon);
                continue;
            }
            if (! $a['olt_id'] || ! $this->fuente->olt($a['olt_id'])) {
                $out[$cid] = $this->fila($cid, 'sin_dato', 'sin_olt_ligada', (int) $pon, $esperada);
                continue;
            }
            $onusPorOlt[$a['olt_id']] ??= $this->onusPorCliente($a['olt_id']);
            $onu = $onusPorOlt[$a['olt_id']][(int) ($clienteDeFicha[$cid] ?? 0)] ?? null;
            if (! $onu) {
                $out[$cid] = $this->fila($cid, 'sin_dato', 'sin_onu', (int) $pon, $esperada);
                continue;
            }
            if ($onu['rx_dbm'] === null) {
                $out[$cid] = $this->fila($cid, 'sin_dato', 'sin_lectura', (int) $pon, $esperada, null, $onu['sn']);
                continue;
            }
            [$dif, $estado] = self::comparar($esperada, $onu['rx_dbm']);
            $out[$cid] = $this->fila($cid, $estado, null, (int) $pon, $esperada, $onu['rx_dbm'], $onu['sn'], $dif);
        }

        return $out;
    }

    public const MOTIVOS = [
        'sin_liga' => 'El cliente no está ligado a un puerto del mapa.',
        'puerto_fuera_del_arbol' => 'El puerto del cliente no aparece en el árbol de luz del PON.',
        'esperada_no_exacta' => 'No hay potencia esperada exacta (faltan distancias o datos en la ruta).',
        'sin_olt_ligada' => 'La OLT del mapa aún no está ligada al módulo OLTs.',
        'sin_onu' => 'El módulo OLTs no tiene una ONU registrada para este cliente.',
        'sin_lectura' => 'La ONU no tiene lectura de potencia sincronizada.',
    ];

    /**
     * #1651 — esperada vs medida por cada puerto de cliente de UNA caja. Reutiliza evaluar(); solo ids y números.
     *
     * @return array{caja_id:int,existe:bool,resumen:array{ok:int,desvio:int,sin_dato:int},filas:array<int,array>}
     */
    public function porCaja(int $layerId): array
    {
        $existe = DB::table('mapared_layers')->where('id', $layerId)->where('type', 'marker')->exists();
        $r = ['caja_id' => $layerId, 'existe' => $existe, 'resumen' => ['ok' => 0, 'desvio' => 0, 'sin_dato' => 0], 'filas' => []];
        if (! $existe) {
            return $r;
        }
        $puertos = DB::table('mapared_devices_ports as p')->join('mapared_devices as d', 'd.id', '=', 'p.device_id')
            ->where('d.layer_id', $layerId)->whereNotNull('p.client_id')->where('p.client_id', '>', 0)
            ->orderBy('p.id')->get(['p.id', 'p.name', 'p.client_id']);
        $eval = $this->evaluar($puertos->pluck('client_id')->map(fn ($c) => (int) $c)->unique()->values()->all());
        // #1656: última medición del técnico por puerto (aditivo).
        // #1660: una medición marcada como dudosa por el supervisor no cuenta como la última del técnico.
        $medidas = DB::table('mapared_mediciones_potencia')->where('layer_id', $layerId)->whereNotNull('puerto_id')->where('dudosa', false)
            ->orderBy('medido_at')->orderBy('id')->get(['puerto_id', 'dbm', 'medido_at'])->keyBy('puerto_id');
        foreach ($puertos as $p) {
            $e = $eval[(int) $p->client_id] ?? $this->fila((int) $p->client_id, 'sin_dato', 'sin_liga');
            $r['resumen'][$e['estado']]++;
            $r['filas'][] = ['puerto_id' => (int) $p->id, 'puerto' => $p->name, 'cliente' => 'Cliente #'.$p->client_id,
                'cliente_id' => (int) $p->client_id, 'estado' => $e['estado'], 'motivo' => $e['motivo'],
                'motivo_texto' => $e['motivo'] ? (self::MOTIVOS[$e['motivo']] ?? $e['motivo']) : null,
                'esperada_dbm' => $e['esperada_dbm'], 'real_dbm' => $e['real_dbm'], 'diferencia_db' => $e['diferencia_db'],
                'medida_tecnico_dbm' => isset($medidas[$p->id]) ? (float) $medidas[$p->id]->dbm : null,
                'medida_tecnico_at' => $medidas[$p->id]->medido_at ?? null];
        }

        return $r;
    }

    private function fila(int $cid, string $estado, ?string $motivo, ?int $pon = null, ?float $esp = null, ?float $real = null, ?string $sn = null, ?float $dif = null): array
    {
        return ['cliente_id' => $cid, 'estado' => $estado, 'motivo' => $motivo, 'esperada_dbm' => $esp, 'real_dbm' => $real,
            'diferencia_db' => $dif, 'onu_sn' => $sn, 'pon_puerto_id' => $pon];
    }

    /** @return array{esperada:array<int,?float>,olt_id:?int} puerto_cliente_id => potencia esperada de bajada (null = no exacta). */
    private function esperadasDelPon(int $ponPuertoId): array
    {
        $arbol = $this->ruta->desdePuertoPon($ponPuertoId);
        $pot = $this->potencia->calcular($arbol);
        $porNodo = [];
        foreach ($pot['nodos'] as $n) {
            $porNodo[$n['id']] = $n['bajada']['potencia_dbm'] ?? null;
        }
        $esperada = [];
        foreach ($arbol['nodos'] as $n) {
            if ($n['tipo'] === 'puerto_cliente' && ! empty($n['puerto_id']) && array_key_exists($n['id'], $porNodo)) {
                $esperada[(int) $n['puerto_id']] = $porNodo[$n['id']] !== null ? (float) $porNodo[$n['id']] : null;
            }
        }
        $oltId = DB::table('mapared_devices_ports as p')->join('mapared_devices as d', 'd.id', '=', 'p.device_id')->where('p.id', $ponPuertoId)->value('d.olt_id');

        return ['esperada' => $esperada, 'olt_id' => $oltId ? (int) $oltId : null];
    }

    /** @return array<int,array{sn:?string,rx_dbm:?float}> indexado por clients.id */
    private function onusPorCliente(int $oltId): array
    {
        $m = [];
        foreach ($this->fuente->onus($oltId) as $o) {
            if (! empty($o['cliente_id']) && ! isset($m[(int) $o['cliente_id']])) {
                $m[(int) $o['cliente_id']] = ['sn' => $o['sn'] ?? null, 'rx_dbm' => isset($o['rx_dbm']) ? (float) $o['rx_dbm'] : null];
            }
        }

        return $m;
    }
}
