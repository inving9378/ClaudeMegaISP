<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Nomenclatura\NumeroCaja;
use Illuminate\Support\Facades\DB;

/**
 * #1650 (cajas F-A2) — propuesta de nombre de caja por zona. SOLO LECTURA: no escribe ni consume el correlativo
 * de NomenclaturaService; calcula el máximo existente por (distrito, zona) con NumeroCaja y suma 1.
 * La zona de una caja sin patrón se infiere del puerto PON que la alimenta (zona del puerto, #1615); si los
 * puertos PON que la alimentan no coinciden en una sola zona (o no hay camino) queda «sin determinar».
 * Inferir la zona recorre la ruta de luz (~0.8 s y ~145 consultas por caja en dev), así que la lista NO la
 * calcula: las cajas sin patrón traen `propuesta_bajo_pedido` y su propuesta se pide una por una con propuesta().
 */
class CajasZonaPropuestaService
{
    public function __construct(private RutaLuzService $ruta, private ?NumeroCaja $numero = null)
    {
        $this->numero ??= new NumeroCaja();
    }

    /** @return array{nombres:array<int,?string>, maximos:array<string,int>} nombres por id y máximo de caja por «DISTRITO|zona». */
    private function indice(): array
    {
        $nombres = [];
        $max = [];
        $q = DB::table('mapared_layers')->whereIn('dialog', ['service_box', 'junction_box'])->where('type', 'marker')->select('id', 'nombre_gen');
        foreach ($q->orderBy('id')->lazyById(2000) as $c) {
            $nombres[(int) $c->id] = $c->nombre_gen;
            if ($p = $this->numero->reconocer($c->nombre_gen)) {
                $k = $p['distrito'].'|'.$p['zona'];
                $max[$k] = max($max[$k] ?? 0, $p['caja']);
            }
        }

        return ['nombres' => $nombres, 'maximos' => $max];
    }

    /** @return array{distrito:string, zona:int}|null  zona única que alimenta la caja, o null si no se puede inferir. */
    private function zonaDeCaja(int $layerId): ?array
    {
        $zonas = [];
        foreach ($this->ruta->haciaCaja($layerId, 5)['puertos_pon'] as $pon) {
            $puerto = DB::table('mapared_devices_ports as p')->join('mapared_devices as d', 'd.id', '=', 'p.device_id')
                ->where('p.id', $pon['puerto_id'])->first(['p.zone', 'd.layer_id']);
            if (! $puerto || ! $puerto->zone || ! preg_match('/(\d+)$/', (string) $puerto->zone, $m)) {
                return null;
            }
            $site = DB::table('mapared_layers')->where('id', $puerto->layer_id)->value('data');
            $codigo = strtoupper((string) (json_decode((string) $site, true)['zonas']['codigo'] ?? ''));
            $zonas[$codigo.'|'.(int) $m[1]] = ['distrito' => $codigo, 'zona' => (int) $m[1]];
        }

        return count($zonas) === 1 ? array_values($zonas)[0] : null;
    }

    private function armar(array $z, int $caja): string
    {
        return $z['distrito'].'Z'.$z['zona'].'C'.$caja;
    }

    /**
     * Cajas a revisar (sin patrón o repetidas; de cada grupo repetido la de menor id conserva el nombre), paginadas.
     * @return array{total:int, pagina:int, por_pagina:int, items:array<int,array<string,mixed>>}
     */
    public function pendientes(int $pagina = 1, int $porPagina = 50): array
    {
        $ix = $this->indice();
        $pend = [];
        foreach ($ix['nombres'] as $id => $nombre) {
            if ($this->numero->reconocer($nombre) === null) {
                $pend[$id] = 'sin_patron';
            }
        }
        foreach ($this->numero->repetidos(array_filter($ix['nombres'], fn ($n) => $this->numero->reconocer($n) !== null)) as $ids) {
            sort($ids);
            foreach (array_slice($ids, 1) as $id) {
                $pend[$id] = 'repetido';
            }
        }
        ksort($pend);
        $total = count($pend);
        $trozo = array_slice($pend, max(0, ($pagina - 1) * $porPagina), $porPagina, true);
        $maximos = $ix['maximos'];
        $items = [];
        foreach ($trozo as $id => $motivo) {
            // Repetida: su zona sale de su propio nombre (barato). Sin patrón: la zona se infiere solo bajo pedido.
            $zona = $motivo === 'repetido' ? ($this->numero->reconocer($ix['nombres'][$id]) ?: null) : null;
            $propuesta = null;
            if ($zona) {
                $k = $zona['distrito'].'|'.$zona['zona'];
                $maximos[$k] = ($maximos[$k] ?? 0) + 1; // reserva en memoria para no repetir dentro de la página
                $propuesta = $this->armar($zona, $maximos[$k]);
            }
            $items[] = [
                'caja_id' => $id, 'nombre_actual' => $ix['nombres'][$id], 'motivo' => $motivo,
                'zona' => $zona ? $zona['distrito'].'Z'.$zona['zona'] : null,
                'propuesta' => $propuesta,
                'propuesta_bajo_pedido' => $motivo === 'sin_patron',
                'zona_sin_determinar' => $motivo === 'sin_patron' ? null : $zona === null,
            ];
        }

        return ['total' => $total, 'pagina' => $pagina, 'por_pagina' => $porPagina, 'items' => $items];
    }

    /**
     * Propuesta de UNA caja (solo lectura): zona inferida del puerto PON que la alimenta (o de su nombre si ya
     * tiene patrón) y el siguiente número libre de esa zona. No consume el correlativo.
     * @return array{caja_id:int, zona:?string, propuesta:?string, zona_sin_determinar:bool}
     */
    public function propuesta(int $layerId): array
    {
        $ix = $this->indice();
        $zona = $this->numero->reconocer($ix['nombres'][$layerId] ?? null) ?: $this->zonaDeCaja($layerId);
        $propuesta = null;
        if ($zona) {
            $propuesta = $this->armar($zona, ($ix['maximos'][$zona['distrito'].'|'.$zona['zona']] ?? 0) + 1);
        }

        return [
            'caja_id' => $layerId,
            'zona' => $zona ? $zona['distrito'].'Z'.$zona['zona'] : null,
            'propuesta' => $propuesta,
            'zona_sin_determinar' => $zona === null,
        ];
    }

    /** Si el nombre ya lo usa OTRA caja en la misma zona (mismo distrito, zona y número): id de la que choca. */
    public function choque(int $layerId, string $nombre): ?int
    {
        $p = $this->numero->reconocer($nombre);
        if (! $p) {
            return null;
        }
        $q = DB::table('mapared_layers')->whereIn('dialog', ['service_box', 'junction_box'])->where('type', 'marker')
            ->where('id', '<>', $layerId)->whereNotNull('nombre_gen')->where('nombre_gen', 'like', '%C'.$p['caja'])->select('id', 'nombre_gen');
        foreach ($q->orderBy('id')->lazyById(2000) as $c) {
            $o = $this->numero->reconocer($c->nombre_gen);
            if ($o && $o['distrito'] === $p['distrito'] && $o['zona'] === $p['zona'] && $o['caja'] === $p['caja']) {
                return (int) $c->id;
            }
        }

        return null;
    }
}
