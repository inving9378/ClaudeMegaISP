<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Models\MapaRedFiber;
use App\Modules\Addons\MapaRed\Models\MapaRedHistorial;
use App\Modules\Addons\MapaRed\Support\NumeroEntradas;
use Illuminate\Support\Facades\DB;

/**
 * #3276 (F2 de #3250) — renumera las entradas de cada caja: 1 = por donde llega la luz del site, 2 = el otro extremo
 * de esa troncal, 3 en adelante en su orden actual. Contrato de lo que se mueve: docs/mapared/entradas-fijas-caja.md.
 * `plan()` no escribe; una caja sin traza clara no se toca y sale con `motivo`.
 */
class RenumerarEntradasService
{
    /** Fuera del rango de cualquier caja: paso intermedio para que un intercambio 1↔2 no mezcle hilos. */
    private const TEMPORAL = 10000;

    private const CONEXIONES = 'mapared_devices_ports_connections';

    /**
     * Columnas que apuntan al ID de la fila de entrada de una CAJA. Las `entrada_id` de otras tablas son de site o del
     * prototipo caja-servicio (otra numeración de ids): no se tocan.
     */
    private const POR_FILA = [['mapared_fibers_cut', 'route_id'], [self::CONEXIONES, 'from_route_id'], [self::CONEXIONES, 'to_route_id']];

    private ?array $llegadas = null;

    public function __construct(private RutaLuzService $ruta)
    {
    }

    /** @return int[] cajas de servicio o empalme con alguna entrada con cable */
    public function cajas(): array
    {
        return DB::table('mapared_layers_routes as r')->join('mapared_layers as l', 'l.id', '=', 'r.layer_id')
            ->whereIn('l.dialog', NumeroEntradas::CAJAS)->distinct()->orderBy('r.layer_id')->pluck('r.layer_id')->map(fn ($i) => (int) $i)->all();
    }

    /**
     * @return array{caja:int, estado:string, motivo:?string, cambios:array<int,array{cable:int,antes:int,despues:int}>, unidas:array<int,int>}
     *         estado = sin_cambios | cambia | revisar; `cambios` por id de fila; `unidas` = fila que sobra → fila que queda
     */
    public function plan(int $caja): array
    {
        $r = ['caja' => $caja, 'estado' => 'sin_cambios', 'motivo' => null, 'cambios' => [], 'unidas' => []];
        $revisar = fn (string $m) => ['estado' => 'revisar', 'motivo' => $m, 'cambios' => [], 'unidas' => []] + $r;
        $filas = DB::table('mapared_layers_routes')->where('layer_id', $caja)->orderBy('input')->orderBy('id')->get(['id', 'route_id', 'input']);

        // Capturada dos veces (mismo cable y mismo número): es la misma entrada, se queda la fila de menor id.
        $unicas = [];
        foreach ($filas as $f) {
            if ($f->input === null || (int) $f->input <= 0 || (int) $f->input >= self::TEMPORAL) {
                return $revisar('entrada sin número válido');
            }
            $clave = $f->route_id.':'.$f->input;
            if (isset($unicas[$clave])) {
                $r['unidas'][(int) $f->id] = (int) $unicas[$clave]->id;
            } else {
                $unicas[$clave] = $f;
            }
        }
        $unicas = array_values($unicas);
        if (! $unicas) {
            return $r;
        }

        if (count($unicas) === 1 && (int) $unicas[0]->input === 1) {
            $orden = $unicas;
        } else {
            $this->llegadas ??= $this->ruta->llegadasPorCaja();
            $llegada = $this->llegadas[$caja] ?? ['cable_id' => null, 'entrada' => null, 'motivo' => 'sin luz desde el site'];
            if ($llegada['motivo'] !== null) {
                return $revisar($llegada['motivo']);
            }
            $primera = collect($unicas)->first(fn ($f) => (int) $f->route_id === $llegada['cable_id'] && (int) $f->input === $llegada['entrada']);
            if (! $primera) {
                return $revisar('la entrada por la que llega la luz no está en la caja');
            }
            $resto = array_values(array_filter($unicas, fn ($f) => $f->id !== $primera->id));
            [$segunda, $motivo] = $this->continuidad($caja, $primera, $resto);
            if ($motivo !== null) {
                return $revisar($motivo);
            }
            $orden = $segunda
                ? array_merge([$primera, $segunda], array_values(array_filter($resto, fn ($f) => $f->id !== $segunda->id)))
                : array_merge([$primera], $resto);
        }

        $nuevo = [];
        foreach ($orden as $i => $f) {
            $nuevo[(int) $f->id] = $i + 1;
        }
        // Un cable que pasa por la caja: su número menor es el lado del inicio del trazo (SegmentosHilo). No se invierte.
        foreach (collect($unicas)->groupBy('route_id') as $delCable) {
            $antes = $delCable->sortBy(fn ($f) => (int) $f->input)->pluck('id')->all();
            $despues = $delCable->sortBy(fn ($f) => $nuevo[(int) $f->id])->pluck('id')->all();
            if ($antes !== $despues) {
                return $revisar('la luz llega por el lado final del cable que pasa: renumerar invertiría sus segmentos');
            }
        }
        foreach ($unicas as $f) {
            if ((int) $f->input !== $nuevo[(int) $f->id]) {
                $r['cambios'][(int) $f->id] = ['cable' => (int) $f->route_id, 'antes' => (int) $f->input, 'despues' => $nuevo[(int) $f->id]];
            }
        }
        if ($r['cambios'] || $r['unidas']) {
            $r['estado'] = 'cambia';
            if ($motivo = $this->referenciasSinDueno($caja, $filas)) {
                return $revisar($motivo);
            }
        }

        return $r;
    }

    /**
     * El otro extremo de la troncal que trae la luz: la otra entrada del mismo cable; si el cable termina aquí, la
     * entrada con más fusiones hilo a hilo con él. Empate = derivación dudosa. Sin fusiones no hay continuidad.
     *
     * @return array{0:?object, 1:?string}
     */
    private function continuidad(int $caja, object $primera, array $resto): array
    {
        $mismo = array_values(array_filter($resto, fn ($f) => $f->route_id === $primera->route_id));
        if ($mismo) {
            return count($mismo) === 1 ? [$mismo[0], null] : [null, 'el cable de la luz tiene más de dos entradas'];
        }
        $hilos = DB::table('mapared_fibers')->whereIn('fiber_id', array_merge([$primera->route_id], array_column($resto, 'route_id')))->pluck('fiber_id', 'id');
        $conteo = [];
        foreach (DB::table(self::CONEXIONES)->where('layer_id', $caja)->where('from_type', MapaRedFiber::class)->where('to_type', MapaRedFiber::class)->get(['from_id', 'to_id']) as $u) {
            $a = (int) ($hilos[$u->from_id] ?? 0);
            $b = (int) ($hilos[$u->to_id] ?? 0);
            foreach ([[$a, $b], [$b, $a]] as [$x, $y]) {
                if ($x === (int) $primera->route_id && $y !== $x && $y > 0) {
                    $conteo[$y] = ($conteo[$y] ?? 0) + 1;
                }
            }
        }
        if (! $conteo) {
            return [null, null];
        }
        $max = max($conteo);
        $cables = array_keys($conteo, $max, true);
        $filas = count($cables) === 1 ? array_values(array_filter($resto, fn ($f) => (int) $f->route_id === $cables[0])) : [];

        return count($filas) === 1 ? [$filas[0], null] : [null, 'no está claro cuál es la continuidad de la troncal'];
    }

    /** Todo número guardado en la caja (cortes y uniones) debe saberse a qué fila pertenece; si no, no se mueve. */
    private function referenciasSinDueno(int $caja, $filas): ?string
    {
        $hay = [];
        foreach ($filas as $f) {
            $hay[$f->route_id.':'.$f->input] = true;
        }
        foreach ($this->referencias($caja) as $ref) {
            if (! isset($hay[$ref['cable'].':'.$ref['numero']])) {
                return 'hay un corte o una fusión con un número de entrada que no corresponde a su cable';
            }
        }

        return null;
    }

    /** @return array<int,array{tabla:string,id:int,columna:string,cable:int,numero:int}> referencias por NÚMERO en la caja */
    private function referencias(int $caja): array
    {
        $refs = [];
        $cortes = DB::table('mapared_fibers_cut')->where('layer_id', $caja)->where('current_input', '>', 0)->get(['id', 'fiber_id', 'current_input']);
        $uniones = DB::table(self::CONEXIONES)->where('layer_id', $caja)->get(['id', 'from_type', 'from_id', 'from_input', 'to_type', 'to_id', 'to_input']);
        $hilos = $cortes->pluck('fiber_id')
            ->merge($uniones->where('from_type', MapaRedFiber::class)->pluck('from_id'))
            ->merge($uniones->where('to_type', MapaRedFiber::class)->pluck('to_id'))->unique()->values();
        $cable = DB::table('mapared_fibers')->whereIn('id', $hilos)->pluck('fiber_id', 'id');
        foreach ($cortes as $c) {
            $refs[] = ['tabla' => 'mapared_fibers_cut', 'id' => (int) $c->id, 'columna' => 'current_input', 'cable' => (int) ($cable[$c->fiber_id] ?? 0), 'numero' => (int) $c->current_input];
        }
        foreach ($uniones as $u) {
            foreach (['from', 'to'] as $lado) {
                if ($u->{"{$lado}_type"} === MapaRedFiber::class && (int) $u->{"{$lado}_input"} > 0) {
                    $refs[] = ['tabla' => self::CONEXIONES, 'id' => (int) $u->id, 'columna' => "{$lado}_input",
                        'cable' => (int) ($cable[$u->{"{$lado}_id"}] ?? 0), 'numero' => (int) $u->{"{$lado}_input"}];
                }
            }
        }

        return $refs;
    }

    /**
     * Escribe el plan de una caja en una transacción y devuelve su respaldo para `revertir()`: filas completas de
     * entradas antes del cambio y, por cada referencia movida, el valor anterior y el nuevo.
     */
    public function aplicar(array $plan): array
    {
        $caja = $plan['caja'];

        return DB::transaction(function () use ($caja, $plan) {
            DB::table('mapared_layers')->where('id', $caja)->lockForUpdate()->value('id');
            $filas = DB::table('mapared_layers_routes')->where('layer_id', $caja)->lockForUpdate()->get();
            $respaldo = ['caja' => $caja, 'entradas' => $filas->map(fn ($f) => (array) $f)->all(), 'referencias' => []];
            foreach ($plan['cambios'] as $id => $c) {
                if ((int) $filas->firstWhere('id', $id)?->input !== $c['antes']) {
                    throw new \RuntimeException('la caja cambió desde que se calculó el plan');
                }
            }
            $mover = function (string $tabla, int $id, string $columna, $antes, $despues) use (&$respaldo) {
                DB::table($tabla)->where('id', $id)->update([$columna => $despues]);
                $respaldo['referencias'][] = compact('tabla', 'id', 'columna', 'antes', 'despues');
            };

            // 1) Duplicadas: lo que apuntaba a la fila que sobra pasa a la que queda.
            foreach ($plan['unidas'] as $sobra => $queda) {
                foreach (self::POR_FILA as [$t, $col]) {
                    foreach (DB::table($t)->where('layer_id', $caja)->where($col, $sobra)->pluck('id') as $id) {
                        $mover($t, (int) $id, $col, $sobra, $queda);
                    }
                }
                foreach (['from_element', 'to_element'] as $col) {
                    foreach (DB::table(self::CONEXIONES)->where('layer_id', $caja)->where($col, 'like', "polyline-port-%-{$sobra}")->get(['id', $col]) as $u) {
                        $mover(self::CONEXIONES, (int) $u->id, $col, $u->{$col}, preg_replace('/-\d+$/', "-{$queda}", $u->{$col}));
                    }
                }
                DB::table('mapared_layers_routes')->where('id', $sobra)->delete();
            }

            // 2) Números: se calculan todos antes de escribir, así un intercambio no se pisa.
            $destino = [];
            foreach ($plan['cambios'] as $c) {
                $destino[$c['cable'].':'.$c['antes']] = $c['despues'];
            }
            foreach ($this->referencias($caja) as $ref) {
                $n = $destino[$ref['cable'].':'.$ref['numero']] ?? null;
                if ($n !== null) {
                    $mover($ref['tabla'], $ref['id'], $ref['columna'], $ref['numero'], $n);
                }
            }
            // El número viejo (el de la etiqueta en campo) se conserva; si ya hay uno, manda el primero.
            foreach ($plan['cambios'] as $id => $c) {
                DB::table('mapared_layers_routes')->where('id', $id)->whereNull('input_anterior')->update(['input_anterior' => $c['antes']]);
            }
            foreach ($plan['cambios'] as $id => $c) {
                DB::table('mapared_layers_routes')->where('id', $id)->update(['input' => self::TEMPORAL + $c['despues']]);
            }
            foreach ($plan['cambios'] as $id => $c) {
                DB::table('mapared_layers_routes')->where('id', $id)->update(['input' => $c['despues']]);
            }
            // Nones a la izquierda y pares a la derecha: se quita la colocación manual, manda el número.
            DB::table('mapared_layers_routes')->where('layer_id', $caja)->update(['lado' => null, 'orden' => null]);
            MapaRedHistorial::registrarEdicion('caja', $caja, 'entradas_renumeradas',
                collect($plan['cambios'])->pluck('antes')->implode(','), collect($plan['cambios'])->pluck('despues')->implode(','));

            return $respaldo;
        });
    }

    /**
     * Devuelve una caja a como estaba. Una referencia que alguien cambió después de aplicar no se pisa.
     *
     * @return int referencias o filas que no se pudieron devolver
     */
    public function revertir(array $respaldo): int
    {
        return DB::transaction(function () use ($respaldo) {
            $omitidas = 0;
            foreach ($respaldo['entradas'] as $f) {
                if (! DB::table('mapared_layers_routes')->where('id', $f['id'])->exists()) {
                    DB::table('mapared_layers_routes')->insert($f);
                } else {
                    DB::table('mapared_layers_routes')->where('id', $f['id'])
                        ->update(['input' => $f['input'], 'input_anterior' => $f['input_anterior'] ?? null,
                            'lado' => $f['lado'], 'orden' => $f['orden']]);
                }
            }
            foreach (array_reverse($respaldo['referencias']) as $r) {
                $hecho = DB::table($r['tabla'])->where('id', $r['id'])->where($r['columna'], $r['despues'])->update([$r['columna'] => $r['antes']]);
                $omitidas += $hecho ? 0 : 1;
            }
            MapaRedHistorial::registrarEdicion('caja', $respaldo['caja'], 'entradas_renumeradas', 'aplicado', 'deshecho');

            return $omitidas;
        });
    }
}
