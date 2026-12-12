<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Models\MapaRedFiber;
use App\Modules\Addons\MapaRed\Support\SegmentosHilo;
use App\Modules\Addons\MapaRed\Support\TrazoCable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * #2056 — diagnóstico SOLO LECTURA de los extremos de unión sobre hilo que la ruta de luz deja «sin dato»
 * (`SegmentosHilo`, #2051): por qué, y cuántos se resolverían con un corte que ya se deduce de datos guardados.
 * Las reglas de completado se SIMULAN en memoria; aquí no se escribe nada.
 */
class UnionesSinDatoService
{
    /** causa → [descripción, regla de completado (null = lo completa operación)] */
    public const CAUSAS = [
        'corte_origen_no_copiado' => ['El corte está en el mapa de origen (map_fibers_cut) y no en el espejo.', 'R1'],
        'continuidad_guardada_como_union' => ['La unión liga el hilo consigo mismo entre dos entradas de la caja (paso directo) sin corte.', 'R2'],
        'fusion_en_dos_entradas' => ['El hilo tiene uniones por dos entradas de la caja y ningún corte registrado.', 'R2'],
        'fusion_en_una_entrada' => ['El hilo tiene unión por una sola entrada de la caja y ningún corte registrado.', 'R3'],
        'entrada_con_varias_uniones' => ['La misma entrada del hilo tiene dos uniones distintas en la caja (contradicción).', null],
        'union_sin_entrada' => ['El cable pasa por la caja y la unión no dice por qué entrada.', null],
        'entradas_repetidas' => ['El cable tiene la misma entrada registrada dos veces en la caja (paso falso).', null],
        'entrada_no_registrada' => ['La unión indica una entrada que el cable no tiene en la caja.', null],
        'cable_sin_entrada_en_caja' => ['El hilo está cortado en otra caja y el cable no tiene entrada registrada en esta.', null],
        'orden_desconocido' => ['No se puede ordenar el tramo (falta trazo o posición de alguna caja).', null],
        'caja_a_medio_tramo' => ['Unión a medio tramo, en una caja sin corte de este hilo.', null],
    ];

    /** Reglas acumulativas que se simulan. */
    public const REGLAS = [
        'R1' => 'Copiar del mapa de origen los cortes que no pasaron al espejo.',
        'R2' => 'Crear el corte cuando el hilo tiene unión por dos entradas distintas de la caja (una por entrada).',
        'R3' => 'Crear el corte cuando el hilo tiene una sola unión en una caja de paso (la pantalla vieja ya no dibuja su continuidad).',
    ];

    private array $fibras = [];     // fibra → cable
    private array $hilos = [];      // fibra → fila
    private array $capas = [];
    private array $entradas = [];   // cable → caja → int[]
    private array $cortes = [];     // fibra → int[] cajas
    private array $extremos = [];   // [union, fibra, caja, entrada, parejaFibra, firma, creada]
    private array $trazos = [];
    private array $posiciones = [];

    /**
     * @return array{total:int,ok:int,sin_dato:int,causas:array<string,int>,simulacion:array<string,int>,
     *   pares:array<string,int>,cajas:array<string,int>,filas:array<int,array>}
     */
    public function diagnosticar(): array
    {
        $this->cargar();
        $origen = $this->cortesDeOrigenNoCopiados();

        // Uniones DISTINTAS del mismo hilo en la misma caja, por entrada (una fila repetida cuenta una vez).
        $porPar = [];
        foreach ($this->extremos as $e) {
            $porPar[$e['fibra'].'|'.$e['caja']][$e['entrada']][$e['firma']] = true;
        }

        $segmentos = $this->segmentos($this->cortes);
        $cajasConCorte = [];
        foreach ($this->cortes as $cajas) {
            $cajasConCorte += array_fill_keys($cajas, true);
        }

        $filas = [];
        $causas = array_fill_keys(array_keys(self::CAUSAS), 0);
        $pares = $cajas = [];
        foreach ($this->extremos as $e) {
            $motivo = $segmentos($e['fibra'])->extremo($e['caja'], $e['entrada'])['motivo'];
            if ($motivo === null) {
                continue;
            }
            $es = $this->entradas[$this->fibras[$e['fibra']] ?? 0][$e['caja']] ?? [];
            $par = $e['fibra'].'|'.$e['caja'];
            $causa = $this->causa($motivo, $e, $es, $porPar[$par], isset($origen[$par]));
            $causas[$causa]++;
            $sinRegistros = ! isset($cajasConCorte[$e['caja']]);
            $pares[$par] = self::CAUSAS[$causa][1] ?? 'manual';
            $cajas[$e['caja']] = $sinRegistros;
            $h = $this->hilos[$e['fibra']] ?? null;
            $cable = $this->fibras[$e['fibra']] ?? null;
            $filas[] = [
                'caja_id' => $e['caja'] ?: null,
                'caja' => $this->capas[$e['caja']]->nombre_gen ?? null,
                'caja_sin_ningun_corte' => $sinRegistros ? 'si' : 'no',
                'cable_id' => $cable,
                'cable' => $this->capas[$cable]->nombre_gen ?? null,
                'hilo_id' => $e['fibra'],
                'buffer' => $h->buffer ?? null,
                'hilo' => $h->number ?? null,
                'union_id' => $e['union'],
                'union_creada' => $e['creada'],
                'entrada' => $e['entrada'] ?: null,
                'entradas_del_cable' => implode(' ', $es),
                'causa' => $causa,
                'detalle' => self::CAUSAS[$causa][0],
                'regla' => self::CAUSAS[$causa][1] ?? 'manual',
            ];
        }
        usort($filas, fn ($a, $b) => [$a['caja_id'], $a['cable_id'], $a['hilo_id'], $a['entrada']] <=> [$b['caja_id'], $b['cable_id'], $b['hilo_id'], $b['entrada']]);

        // Simulación: extremos que seguirían sin dato al agregar (solo en memoria) los cortes de cada regla.
        $simulados = $this->cortes;
        $simulacion = [];
        foreach (array_keys(self::REGLAS) as $regla) {
            foreach ($pares as $par => $r) {
                if ($r === $regla) {
                    [$fibra, $caja] = array_map('intval', explode('|', $par));
                    $simulados[$fibra][] = $caja;
                }
            }
            $seg = $this->segmentos($simulados);
            $simulacion[$regla] = count(array_filter($this->extremos,
                fn ($e) => $seg($e['fibra'])->extremo($e['caja'], $e['entrada'])['motivo'] !== null));
        }

        return [
            'total' => count($this->extremos),
            'ok' => count($this->extremos) - count($filas),
            'sin_dato' => count($filas),
            'causas' => array_filter($causas),
            'simulacion' => $simulacion,
            'pares' => array_count_values($pares),
            'cajas' => ['con_sin_dato' => count($cajas), 'sin_ningun_corte' => count(array_filter($cajas))],
            'filas' => $filas,
        ];
    }

    /**
     * #2089 — filas de corte que crearía SOLO la regla R3 (una por entrada: «close» la que tiene unión, «open» la
     * otra) y su efecto simulado sin R2. No escribe. Misma forma que un corte de la pantalla: `route_id` es la fila
     * de `mapared_layers_routes` de esa entrada y la posición es la de la caja.
     *
     * @return array{filas:array<int,array>,pares:int,omitidos:array<int,string>,antes:int,despues:int,resueltos:int,rotos:int}
     */
    public function planR3(): array
    {
        $r = $this->diagnosticar();
        $rutas = [];
        foreach (DB::table('mapared_layers_routes')->whereNotNull('input')->orderBy('id')->get(['id', 'route_id', 'layer_id', 'input']) as $e) {
            $rutas[$e->route_id][$e->layer_id][(int) $e->input] ??= (int) $e->id;
        }

        $filas = $omitidos = $pares = [];
        $simulados = $this->cortes;
        foreach ($r['filas'] as $f) {
            $par = $f['hilo_id'].'|'.$f['caja_id'];
            if ($f['regla'] !== 'R3' || isset($pares[$par]) || isset($omitidos[$par])) {
                continue;
            }
            $es = $rutas[$f['cable_id']][$f['caja_id']] ?? [];
            if (count($es) !== 2 || ! isset($es[$f['entrada']])) {
                $omitidos[$par] = 'el cable no tiene exactamente dos entradas en la caja';

                continue;
            }
            $pares[$par] = true;
            $simulados[$f['hilo_id']][] = (int) $f['caja_id'];
            $caja = $this->capas[$f['caja_id']] ?? null;
            ksort($es);
            foreach ($es as $entrada => $ruta) {
                $filas[] = [
                    'fiber_id' => (int) $f['hilo_id'], 'layer_id' => (int) $f['caja_id'],
                    'state' => $entrada === (int) $f['entrada'] ? 'close' : 'open',
                    'current_input' => $entrada, 'route_id' => $ruta,
                    'lat' => $caja->lat ?? null, 'lng' => $caja->lng ?? null,
                ];
            }
        }

        $antes = $this->segmentos($this->cortes);
        $despues = $this->segmentos($simulados);
        $n = ['antes' => 0, 'despues' => 0, 'resueltos' => 0, 'rotos' => 0];
        foreach ($this->extremos as $e) {
            $a = $antes($e['fibra'])->extremo($e['caja'], $e['entrada'])['motivo'] !== null;
            $d = $despues($e['fibra'])->extremo($e['caja'], $e['entrada'])['motivo'] !== null;
            $n['antes'] += (int) $a;
            $n['despues'] += (int) $d;
            $n['resueltos'] += (int) ($a && ! $d);
            $n['rotos'] += (int) (! $a && $d);
        }

        return ['filas' => $filas, 'pares' => count($pares), 'omitidos' => $omitidos] + $n;
    }

    /** @param  int[]  $es  entradas del cable en la caja
     *  @param  array<int,array>  $uniones  entrada → uniones del hilo en la caja */
    private function causa(string $motivo, array $e, array $es, array $uniones, bool $enOrigen): string
    {
        if ($motivo === SegmentosHilo::SIN_ORDEN) {
            return 'orden_desconocido';
        }
        if ($motivo === SegmentosHilo::SIN_CAJA_CORTE) {
            return 'caja_a_medio_tramo';
        }
        if ($motivo === SegmentosHilo::SIN_ENTRADA) {
            return $es === [] ? 'cable_sin_entrada_en_caja' : ($e['entrada'] > 0 ? 'entrada_no_registrada' : 'union_sin_entrada');
        }
        // SIN_CORTE: el cable pasa por la caja y el hilo no tiene corte ahí.
        if (count(array_unique($es)) < 2) {
            return 'entradas_repetidas';
        }
        if ($e['entrada'] <= 0) {
            return 'union_sin_entrada';
        }
        if ($enOrigen) {
            return 'corte_origen_no_copiado';
        }
        $validas = array_intersect_key($uniones, array_flip($es));
        foreach ($validas as $u) {
            if (count($u) > 1) {
                return 'entrada_con_varias_uniones';
            }
        }
        if (count($validas) < 2) {
            return 'fusion_en_una_entrada';
        }

        return $e['pareja'] === $e['fibra'] ? 'continuidad_guardada_como_union' : 'fusion_en_dos_entradas';
    }

    /** @return \Closure(int):SegmentosHilo con memoria, para un juego de cortes */
    private function segmentos(array $cortes): \Closure
    {
        $memo = [];

        return function (int $fibra) use (&$memo, $cortes) {
            return $memo[$fibra] ??= (function () use ($fibra, $cortes) {
                $cable = $this->fibras[$fibra] ?? 0;

                return new SegmentosHilo($this->entradas[$cable] ?? [], $cortes[$fibra] ?? [], fn (int $caja) => $this->posicionEn($cable, $caja));
            })();
        };
    }

    private function posicionEn(int $cable, int $caja): ?float
    {
        $k = $cable.'|'.$caja;
        if (! array_key_exists($k, $this->posiciones)) {
            $c = $this->capas[$caja] ?? null;
            if (! $c || $c->lat === null || $c->lng === null) {
                return $this->posiciones[$k] = null;
            }
            $this->trazos[$cable] ??= TrazoCable::puntos(DB::table('mapared_layers')->where('id', $cable)->value('coords'));
            $this->posiciones[$k] = TrazoCable::posicion($this->trazos[$cable], (float) $c->lat, (float) $c->lng);
        }

        return $this->posiciones[$k];
    }

    private function cargar(): void
    {
        $this->fibras = $this->hilos = $this->capas = $this->entradas = $this->cortes = $this->extremos = $this->trazos = $this->posiciones = [];
        foreach (DB::table('mapared_fibers')->get(['id', 'fiber_id', 'buffer', 'number', 'origen_legacy_id']) as $f) {
            $this->fibras[$f->id] = (int) $f->fiber_id;
            $this->hilos[$f->id] = $f;
        }
        foreach (DB::table('mapared_layers')->get(['id', 'nombre_gen', 'lat', 'lng', 'origen_legacy_id']) as $l) {
            $this->capas[$l->id] = $l;
        }
        foreach (DB::table('mapared_layers_routes')->whereNotNull('input')->orderBy('id')->get(['route_id', 'layer_id', 'input']) as $r) {
            $this->entradas[$r->route_id][$r->layer_id][] = (int) $r->input;
        }
        foreach (DB::table('mapared_fibers_cut')->orderBy('id')->get(['fiber_id', 'layer_id']) as $c) {
            $this->cortes[$c->fiber_id][] = (int) $c->layer_id;
        }
        $F = MapaRedFiber::class;
        $uniones = DB::table('mapared_devices_ports_connections')->where('from_type', $F)->orWhere('to_type', $F)->orderBy('id')
            ->get(['id', 'from_type', 'from_id', 'from_input', 'to_type', 'to_id', 'to_input', 'layer_id', 'created_at']);
        foreach ($uniones as $u) {
            $puntas = [$u->from_type.'#'.$u->from_id.'#'.(int) $u->from_input, $u->to_type.'#'.$u->to_id.'#'.(int) $u->to_input];
            sort($puntas, SORT_STRING);
            $firma = implode('~', $puntas);
            foreach ([['from', 'to'], ['to', 'from']] as [$a, $b]) {
                // Una unión a un hilo que ya no existe no se evalúa: no hay cable del que hablar.
                if ($u->{$a.'_type'} !== $F || ! isset($this->fibras[$u->{$a.'_id'}])) {
                    continue;
                }
                $this->extremos[] = ['union' => (int) $u->id, 'fibra' => (int) $u->{$a.'_id'}, 'caja' => (int) $u->layer_id,
                    'entrada' => (int) $u->{$a.'_input'}, 'pareja' => $u->{$b.'_type'} === $F ? (int) $u->{$b.'_id'} : null, 'firma' => $firma,
                    'creada' => $u->created_at ? substr((string) $u->created_at, 0, 10) : null];
            }
        }
    }

    /**
     * Pares «hilo|caja» (ids del espejo) con corte en el mapa de origen y sin corte en el espejo. Se ligan por
     * `origen_legacy_id`: tras la importación los ids propios del espejo ya no equivalen a los de origen.
     *
     * @return array<string,true>
     */
    private function cortesDeOrigenNoCopiados(): array
    {
        if (! Schema::hasTable('map_fibers_cut')) {
            return [];
        }
        $fibra = $capa = [];
        foreach ($this->hilos as $id => $f) {
            if ($f->origen_legacy_id) {
                $fibra[$f->origen_legacy_id] = $id;
            }
        }
        foreach ($this->capas as $id => $l) {
            if ($l->origen_legacy_id) {
                $capa[$l->origen_legacy_id] = $id;
            }
        }
        $r = [];
        foreach (DB::table('map_fibers_cut')->get(['fiber_id', 'layer_id']) as $c) {
            $f = $fibra[$c->fiber_id] ?? null;
            $l = $capa[$c->layer_id] ?? null;
            if ($f && $l && ! in_array($l, $this->cortes[$f] ?? [], true)) {
                $r[$f.'|'.$l] = true;
            }
        }

        return $r;
    }
}
