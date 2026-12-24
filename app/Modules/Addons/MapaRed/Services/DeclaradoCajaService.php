<?php

namespace App\Modules\Addons\MapaRed\Services;

use Illuminate\Support\Facades\DB;

/**
 * #3338 — lo DECLARADO por los técnicos hasta la caja de servicio, con el desglose de la suma:
 * medición capturada en la caja de empalme (la más cercana a la caja) − fusiones − derivaciones − conectores
 * declarados DESPUÉS de ese punto. Solo lectura e informativo: no alimenta alarmas, diagnósticos ni dinero,
 * y no toca el cálculo de la columna «Técnicos» ni el de la esperada.
 *
 * Regla «sin dato»: solo cuenta lo capturado (empalmes y splitters con `estimado = 0`); lo que falta se muestra
 * y NO suma. Sin medición no hay total. La fibra por distancia queda fuera (segunda fase de #3331).
 */
class DeclaradoCajaService
{
    /**
     * @param  array<int,array>  $pasos  pasos de PresupuestoCajaService::presupuesto (ruta PON → caja)
     * @return array{renglones:array,total_dbm:?float,sin_dato:int}
     */
    public function desglose(array $pasos, int $layerId): array
    {
        // Hasta el primer elemento de la caja de servicio, inclusive.
        $corte = null;
        foreach ($pasos as $i => $p) {
            if (($p['caja_id'] ?? null) === $layerId) {
                $corte = $i;
                break;
            }
        }
        $ruta = $corte === null ? $pasos : array_slice($pasos, 0, $corte + 1);

        [$desde, $medicion] = $this->medicion($ruta, $layerId);
        $despues = $medicion ? array_slice($ruta, $desde) : $ruta;
        $fibras = array_values(array_unique(array_filter(array_column($medicion ? $ruta : $pasos, 'fibra_id'))));

        $cajas = [$layerId];
        foreach ($despues as $p) {
            if (! empty($p['caja_id'])) {
                $cajas[] = (int) $p['caja_id'];
            }
        }
        $empalmes = $this->empalmes(array_values(array_unique($cajas)), $fibras);

        $filas = [$medicion
            ? $this->fila('medicion', 'Medición declarada en la caja de empalme', $medicion->dbm, 'dBm', 'Técnico · '.$this->fecha($medicion->medido_at))
            : $this->fila('medicion', 'Medición declarada en la caja de empalme', null, 'dBm', null)];

        $conFusion = [];
        foreach ($empalmes->where('tipo', '!=', 'conector') as $e) {
            $conFusion[(int) $e->layer_id] = true;
            $donde = (int) $e->layer_id === $layerId ? 'caja de servicio' : 'caja de empalme';
            $filas[] = $this->fila('fusion', 'Fusión en la '.$donde, $e->perdida_db, 'dB', 'Técnico'.($e->medido_en ? ' · '.$this->fecha($e->medido_en) : ''));
        }
        // Fusiones que la ruta sí tiene y nadie capturó. La caja «de paso» no tiene fusión (el hilo sigue entero).
        foreach ($despues as $p) {
            $caja = (int) ($p['caja_id'] ?? 0);
            if (! in_array($p['concepto'] ?? '', ['empalme_caja', 'empalme_intermedio'], true)
                || ($p['detalle']['caja_de_empalme'] ?? null) === 'paso' || isset($conFusion[$caja])) {
                continue;
            }
            $filas[] = $this->fila('fusion', 'Fusión en la '.($caja === $layerId ? 'caja de servicio' : 'caja de empalme'), null, 'dB', null);
        }

        $splitters = array_values(array_filter($despues, fn ($p) => ($p['concepto'] ?? '') === 'splitter' && (int) ($p['caja_id'] ?? 0) !== $layerId));
        foreach ($splitters as $p) {
            $filas[] = $this->derivacion('Derivación antes de la caja de servicio', (int) ($p['caja_id'] ?? 0), $p['puerto_id'] ?? null);
        }
        $propio = collect($pasos)->first(fn ($p) => ($p['concepto'] ?? '') === 'splitter' && (int) ($p['caja_id'] ?? 0) === $layerId);
        $filas[] = $this->derivacion('Derivación en la caja de servicio', $layerId, $propio['puerto_id'] ?? null);

        $conectores = $empalmes->where('tipo', 'conector');
        foreach ($conectores as $e) {
            $filas[] = $this->fila('conector', 'Conector', $e->perdida_db, 'dB', 'Técnico'.($e->medido_en ? ' · '.$this->fecha($e->medido_en) : ''));
        }
        if ($conectores->isEmpty()) {
            $filas[] = $this->fila('conector', 'Conectores', null, 'dB', null);
        }

        $total = null;
        if ($medicion) {
            $total = (float) $medicion->dbm;
            foreach (array_slice($filas, 1) as $f) {
                $total -= (float) ($f['valor'] ?? 0);
            }
            $total = round($total, 2);
        }

        return ['renglones' => $filas, 'total_dbm' => $total, 'sin_dato' => count(array_filter($filas, fn ($f) => $f['valor'] === null))];
    }

    /** La medición declarada más cercana a la caja: lectura de llegada del hilo de la ruta en una caja de empalme. */
    private function medicion(array $ruta, int $layerId): array
    {
        $puntos = []; // [índice del paso, caja, hilo que llega]
        $hilo = null;
        foreach ($ruta as $i => $p) {
            if (! empty($p['fibra_id'])) {
                $hilo = (int) $p['fibra_id'];
            }
            $caja = (int) ($p['caja_id'] ?? 0);
            if ($hilo && $caja && $caja !== $layerId) {
                $puntos[] = [$i, $caja, $hilo];
            }
        }
        if (! $puntos) {
            return [0, null];
        }
        $lecturas = DB::table('mapared_fiber_power_readings')
            ->whereIn('layer_id', array_column($puntos, 1))->whereIn('fiber_id', array_column($puntos, 2))
            ->orderByDesc('medido_at')->orderByDesc('id')->get(['layer_id', 'fiber_id', 'dbm', 'medido_at']);
        foreach (array_reverse($puntos) as [$i, $caja, $hilo]) {
            $l = $lecturas->first(fn ($r) => (int) $r->layer_id === $caja && (int) $r->fiber_id === $hilo);
            if ($l) {
                // Desde el primer paso de esa caja: la lectura es de llegada, su fusión todavía no está descontada.
                $desde = collect($puntos)->first(fn ($x) => $x[1] === $caja)[0];

                return [$desde, $l];
            }
        }

        return [0, null];
    }

    /** Empalmes con pérdida capturada de esas cajas, sobre los hilos de la ruta. */
    private function empalmes(array $cajas, array $fibras): \Illuminate\Support\Collection
    {
        if (! $fibras) {
            return collect();
        }

        return DB::table('mapared_caja_empalmes as e')
            ->whereIn('e.layer_id', $cajas)->where('e.estimado', 0)
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('mapared_caja_empalme_extremos as x')
                ->join('mapared_caja_hilos as h', 'h.id', '=', 'x.caja_hilo_id')
                ->whereColumn('x.empalme_id', 'e.id')->whereIn('h.fiber_id', $fibras))
            ->orderBy('e.id')->get(['e.id', 'e.layer_id', 'e.tipo', 'e.perdida_db', 'e.medido_en']);
    }

    private function derivacion(string $concepto, int $caja, mixed $puertoId): array
    {
        $q = DB::table('mapared_caja_splitters')->where('layer_id', $caja);
        $equipo = $puertoId ? DB::table('mapared_devices_ports')->where('id', $puertoId)->value('device_id') : null;
        if ($equipo) {
            $s = (clone $q)->where('splitter_id', $equipo)->first();
        } else {
            $todos = (clone $q)->limit(2)->get();
            $s = $todos->count() === 1 ? $todos->first() : null; // con varios no se adivina cuál es
        }
        $db = $s && ! $s->estimado && $s->perdida_insercion_db !== null ? $s->perdida_insercion_db : null;

        return $this->fila('derivacion', $concepto, $db, 'dB', $db === null ? null : 'Técnico · splitter '.$s->ratio);
    }

    private function fila(string $clave, string $concepto, mixed $valor, string $unidad, ?string $fuente): array
    {
        return ['clave' => $clave, 'concepto' => $concepto, 'valor' => $valor === null ? null : round((float) $valor, 2),
            'unidad' => $unidad, 'fuente' => $fuente];
    }

    private function fecha(string $f): string
    {
        return date('d/m/Y', strtotime($f));
    }
}
