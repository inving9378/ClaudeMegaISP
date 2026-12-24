<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Optica\CajaServicioCalculo;
use Illuminate\Support\Facades\DB;

/**
 * #2015 — enlace entre la captura de la caja (#2013, tablas mapared_caja_*) y el cálculo puro (#2012,
 * Optica\CajaServicioCalculo). CajaEmpalmesService::completa() lo busca por nombre; sin este adaptador `calculos` iba siempre null
 * y el dibujo no podía mostrar potencia por puerto ni la dirección de las hormigas.
 * Solo lectura. #2087 — la potencia de entrada sale de PresupuestoCajaService::entrada() (OLT y ruta); sin dato, todas
 * las potencias van null (no se estima).
 */
class CajaCalculoService
{
    private const LADO = ['izq' => 'izquierda', 'der' => 'derecha'];
    private const TIPO = ['fusion' => 'fusion', 'mecanico' => 'mecanico', 'conector' => 'conectorizado'];

    public function calcular(int $layerId): array
    {
        $entrada = app(PresupuestoCajaService::class)->entrada($layerId);
        $in = $this->entrada($layerId, $entrada['entrada_dbm']);
        $cortados = [];
        foreach (DB::table('mapared_caja_hilos as h')->join('mapared_fibers as f', 'f.id', '=', 'h.fiber_id')
            ->where('h.layer_id', $layerId)->where('h.estado', 'corte')->get(['f.buffer', 'f.number']) as $h) {
            $cortados[$h->buffer.':'.$h->number] = ['buffer' => (int) $h->buffer, 'hilo' => (int) $h->number];
        }
        $r = (new CajaServicioCalculo())->calcular($in, array_values($cortados));
        if ($entrada['entrada_dbm'] === null) {
            // El grafo de luz sí vale; las potencias calculadas sobre una entrada supuesta no.
            array_walk_recursive($r, function (&$v, $k) {
                if (str_starts_with((string) $k, 'potencia_')) {
                    $v = null;
                }
            });
        }
        $r['potencia_entrada_dbm'] = $entrada['entrada_dbm'];
        $r['potencia_entrada'] = $entrada;

        return $r;
    }

    /** Arma la entrada de CajaServicioCalculo desde las tablas de la caja. */
    private function entrada(int $layerId, ?float $entradaDbm): array
    {
        $hilos = DB::table('mapared_caja_hilos as h')->join('mapared_caja_entradas as e', 'e.id', '=', 'h.entrada_id')
            ->join('mapared_fibers as f', 'f.id', '=', 'h.fiber_id')->where('h.layer_id', $layerId)
            ->get(['h.id', 'e.lado', 'f.buffer', 'f.number'])->keyBy('id');
        $buffers = [];
        foreach ($hilos as $h) {
            $buffers[(int) $h->buffer] = max($buffers[(int) $h->buffer] ?? 0, (int) $h->number);
        }
        ksort($buffers);
        $splitters = [];
        $nombre = [];
        foreach (DB::table('mapared_caja_splitters')->where('layer_id', $layerId)->orderBy('id')->get() as $s) {
            $nombre[$s->splitter_id] = 'S'.$s->id;
            $splitters[] = ['id' => 'S'.$s->id, 'razon' => (int) explode(':', $s->ratio)[1],
                'perdida_puertos_db' => $s->estimado ? [] : array_fill(1, (int) explode(':', $s->ratio)[1], (float) $s->perdida_insercion_db)];
        }
        $emp = [];
        $empalmes = DB::table('mapared_caja_empalmes')->where('layer_id', $layerId)->orderBy('id')->get();
        // #3178 — todos los extremos en una consulta (antes una por empalme)
        $extremos = DB::table('mapared_caja_empalme_extremos')->whereIn('empalme_id', $empalmes->pluck('id'))->orderBy('orden')->get()->groupBy('empalme_id');
        foreach ($empalmes as $e) {
            $ext = collect($extremos->get($e->id, []))
                ->map(function ($x) use ($hilos, $nombre) {
                    if ($x->caja_hilo_id) {
                        $h = $hilos[$x->caja_hilo_id] ?? null;

                        return $h ? ['tipo' => 'hilo', 'lado' => self::LADO[$h->lado] ?? 'izquierda', 'buffer' => (int) $h->buffer, 'hilo' => (int) $h->number] : null;
                    }
                    $s = $nombre[$x->splitter_id] ?? null;
                    if ($s === null) {
                        return null;
                    }

                    return (int) $x->splitter_puerto === 0 ? ['tipo' => 'splitter_entrada', 'splitter' => $s]
                        : ['tipo' => 'splitter_puerto', 'splitter' => $s, 'puerto' => (int) $x->splitter_puerto];
                })->all();
            if (count($ext) === 2 && $ext[0] && $ext[1]) {
                $emp[] = ['id' => 'E'.$e->id, 'tipo' => self::TIPO[$e->tipo] ?? 'fusion', 'perdida_db' => $e->estimado ? null : (float) $e->perdida_db, 'a' => $ext[0], 'b' => $ext[1]];
            }
        }

        return ['potencia_entrada_dbm' => $entradaDbm, 'catalogo' => config('mapared.optica', []), 'lado_entrada' => 'izquierda',
            'buffers' => array_values($buffers), 'splitters' => $splitters, 'empalmes' => $emp, 'clientes' => []];
    }
}
