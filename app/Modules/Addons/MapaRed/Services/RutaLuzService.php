<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use App\Modules\Addons\MapaRed\Models\MapaRedFiber;
use App\Modules\Addons\MapaRed\Support\SegmentosHilo;
use App\Modules\Addons\MapaRed\Support\TrazoCable;
use App\Modules\Addons\MapaRed\Support\UnionesLienzo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Item #1624 (luz F1) — ruta iluminada desde un puerto PON hacia abajo, como ÁRBOL ordenado.
 *
 * Solo lectura sobre el modelo VIEJO (mapared_layers + mapared_devices/_ports +
 * mapared_devices_ports_connections + mapared_fibers). No modifica RedGraphService: reutiliza las
 * mismas reglas de recorrido (splitter in→out, organizador por par, entrar a una salida de
 * splitter = subir hacia la OLT) pero devuelve nodos con padre, tipo de salto y nivel de splitter.
 *
 * Tipos de nodo: olt_pon, odf, organizador, equipo, splitter (nivel N1/N2…), empalme, tramo, puerto_cliente.
 * La distancia solo se informa si la ruta (mapared_layers.distance) la tiene; si no, `sin_distancia`.
 *
 * #2051 — un hilo NO es un solo nodo: se parte en segmentos en cada caja donde está cortado (`SegmentosHilo`).
 * La luz entra a un segmento por una unión y solo sale por las uniones del otro extremo de ese segmento; nunca
 * regresa por donde entró ni cruza el corte:
 *
 *   PON ─ ODF ═══ hilo A, seg. 0 ═══┤corte E1├─ empalme ─ hilo B, seg. 0 ═══┤corte E1├─ splitter
 *                                    E2┤═══ hilo A, seg. 1 (otra luz)          E2┤═══ hilo B, seg. 1 (otra luz)
 *
 * Unión sin corte registrado o con entrada desconocida: no se adivina; el nodo queda `sin_dato` con `motivo` y
 * la rama se corta ahí.
 */
class RutaLuzService
{
    public const AVISO = 'Calculada desde la topología guardada; no es estado en vivo de la OLT.';

    /** #3209 — tope de la CTE: sin él, una consulta abandonada sigue corriendo y ocupa un proceso web. */
    private const CTE_MAX_MS = 8000;

    private array $puertos = [];
    private array $dispositivos = [];
    private array $fibras = [];
    private array $capas = [];
    private array $unionesDe = ['P' => [], 'F' => []];
    private array $porDispositivo = [];
    private array $entradasDe = [];  // cable_id => [caja => [números de entrada]]
    private array $cortesDe = [];    // fibra_id => [cajas con corte]
    private array $segmentos = [];   // fibra_id => SegmentosHilo
    private array $raquetas = [];   // cable_id => raquetas (#2798)
    private array $trazos = [];      // cable_id => puntos
    private bool $lienzo = false;
    private ?array $unionesLienzo = null;
    private ?int $observada = null;  // #2176 — caja de la que se anotan los pasos de luz
    private bool $seguirSinCorte = false; // #2685 — ruta encendida: seguir fusiones en cajas sin corte registrado
    private array $pasos = [];
    private bool $sinRepetidas = false; // #3276 — el mismo número capturado dos veces es una sola entrada
    private bool $conservar = false; // #3178 — haciaCaja reutiliza lo precargado al subir cuando baja desde cada PON

    /** #2047 — copia que además sigue las conexiones del lienzo nuevo (asignaciones hilo → puerto). */
    public function conLienzo(): self
    {
        $c = clone $this;
        $c->lienzo = true;

        return $c;
    }

    /**
     * #2685 — copia que, en una caja donde el hilo pasa SIN corte registrado, sigue igual sus fusiones hacia otros hilos
     * o puertos (cajas de segundo nivel por cable derivado). Sin corte el hilo es continuo, así que la luz que llega
     * también sale por esa fusión; lo que cuelga de ahí queda marcado `inferido` (falta el corte para confirmarlo).
     * Solo para la ruta encendida: el árbol normal y la vista «Banderas» siguen sin adivinar.
     */
    public function conSinCorte(): self
    {
        $c = clone $this;
        $c->seguirSinCorte = true;

        return $c;
    }

    private bool $porNivel = false; // #3351

    /**
     * #3351 — copia que lee solo por nivel, sin la precarga del componente conectado (#2946). Ese componente puede
     * ser casi toda la red (miles de puertos) para un árbol de pocas decenas de nodos: misma respuesta, ~10 veces
     * más rápido, a cambio de consultas que crecen con la profundidad. Para pedir UN árbol suelto.
     */
    public function sinPrecargaCompleta(): self
    {
        $c = clone $this;
        $c->porNivel = true;

        return $c;
    }

    private function reiniciar(): void
    {
        $this->puertos = $this->dispositivos = $this->fibras = $this->capas = $this->porDispositivo = [];
        $this->entradasDe = $this->cortesDe = $this->segmentos = $this->trazos = [];
        $this->unionesDe = ['P' => [], 'F' => []];
        $this->unionesLienzo = null;
        $this->pasos = [];
    }

    /** Árbol hacia abajo desde un puerto PON de OLT. */
    public function desdePuertoPon(int $puertoId, int $maxNodos = 20000): array
    {
        if (! $this->conservar) {
            $this->reiniciar();
        }
        $this->pasos = [];
        $r = ['puerto_id' => $puertoId, 'origen' => null, 'nodos' => [], 'total_clientes' => 0, 'truncado' => false, 'motivo' => null, 'sin_dato' => 0, 'aviso' => self::AVISO];

        $ini = $this->puertos[$puertoId] ?? DB::table('mapared_devices_ports')->find($puertoId);
        $dev = $ini ? ($this->dispositivos[$ini->device_id] ?? DB::table('mapared_devices')->find($ini->device_id)) : null;
        if (! $ini || ! $dev || $dev->type !== 'olt' || $ini->type !== 'out') {
            $r['motivo'] = 'El puerto no existe o no es un puerto PON (salida) de una OLT.';

            return $r;
        }
        $this->puertos[$puertoId] = $ini;
        $this->dispositivos[(int) $dev->id] = $dev;
        $r['origen'] = ['olt' => $dev->name, 'puerto' => $ini->name, 'tarjeta' => $ini->card];

        $P = MapaRedDevicePort::class;
        $F = MapaRedFiber::class;
        $nodos = [];   // id => nodo
        $visitados = ['P'.$puertoId.':inicio' => true];
        $nodos['n1'] = $this->nodo('n1', 'olt_pon', null, $dev->layer_id ? (int) $dev->layer_id : null, ['puerto_id' => $puertoId, 'etiqueta' => $dev->name.' · PON '.$ini->name]);
        // entrada: [t, id, modo, padre(id de nodo), nivelSplitter, viaCaja, llegada al hilo [caja, entrada]|null, puerto de paso|null]
        $cola = [['P', $puertoId, 'inicio', 'n1', 0, null, null]];
        $n = 1;
        $procesados = 0;
        $this->precargarComponente([['P', $puertoId]], $maxNodos);

        while ($cola !== []) {
            $nivel = $cola;
            $cola = [];
            $this->precargar($nivel);
            foreach ($nivel as $item) {
                [$t, $id, $modo, $padre, $nivelSp, $via, $llegada] = $item;
                // #2053 — par/salida por la que se salió del equipo anterior (no genera nodo propio)
                $paso = $item[7] ?? null;
                if (++$procesados > $maxNodos) {
                    $r['truncado'] = true;
                    $r['motivo'] = 'La ruta es demasiado extensa (límite de '.$maxNodos.' nodos).';
                    break 2;
                }
                $nuevoPadre = $padre;
                $nuevoNivel = $nivelSp;
                $expandirUniones = true;

                $entrada = null;
                if ($t === 'F') {
                    $f = $this->fibras[$id] ?? null;
                    $l = $f ? ($this->capas[(int) $f->fiber_id] ?? null) : null;
                    $entrada = $this->extremo($id, $llegada[0], $llegada[1]);
                    // un segmento se recorre una sola vez
                    $clave = 'S'.$id.':'.($entrada['seg'] ?? '?'.$llegada[0].'.'.$llegada[1]);
                    if (isset($visitados[$clave])) {
                        continue;
                    }
                    $visitados[$clave] = true;
                    $nid = 'n'.(++$n);
                    $nodos[$nid] = $this->nodo($nid, 'tramo', $padre, null, [
                        'fibra_id' => $id,
                        'cable_id' => $l ? (int) $l->id : null,
                        'etiqueta' => $l ? ($l->text ?: null) : null,
                        'hilo' => $f ? ['tubo' => $f->buffer, 'numero' => $f->number !== null ? (int) $f->number : null, 'color' => $f->color] : null,
                    ]);
                    $nodos[$nid]['via_caja'] = $via;
                    self::conPaso($nodos[$nid], $paso);
                    $nuevoPadre = $nid;
                    if ($entrada['motivo'] !== null) {
                        $nodos[$nid]['sin_dato'] = true;
                        $nodos[$nid]['motivo'] = $entrada['motivo'];
                        $r['sin_dato']++;

                        continue;
                    }
                    $nodos[$nid]['segmento'] = $entrada['seg'];
                } else {
                    $p = $this->puertos[$id] ?? null;
                    $d = $p ? ($this->dispositivos[$p->device_id] ?? null) : null;
                    if (! $p || ! $d) {
                        continue;
                    }
                    $caja = $d->layer_id ? (int) $d->layer_id : null;
                    if ($d->type === 'client') {
                        $nid = 'n'.(++$n);
                        $nodos[$nid] = $this->nodo($nid, 'puerto_cliente', $padre, $caja, ['puerto_id' => $id, 'cliente_id' => $p->client_id ? (int) $p->client_id : null,
                            // Sin nombre del cliente en la respuesta (el equipo del cliente suele llevar su nombre).
                            'etiqueta' => $p->client_id ? 'Cliente #'.(int) $p->client_id : 'Puerto de cliente '.$p->name]);
                        self::conPaso($nodos[$nid], $paso);
                        $r['total_clientes']++;

                        continue;
                    }
                    if ($modo === 'conn' && $d->type === 'splitter' && $p->type === 'out') {
                        continue; // entrar por una salida = hacia la OLT
                    }
                    if ($modo === 'conn' || $modo === 'inicio') {
                        if ($modo === 'conn') {
                            $tipo = match ($d->type) {
                                'splitter' => 'splitter', 'odf' => 'odf', 'organizer' => 'organizador', default => 'equipo',
                            };
                            $nid = 'n'.(++$n);
                            $extra = ['puerto_id' => $id, 'etiqueta' => $d->name];
                            if ($tipo === 'splitter') {
                                $nuevoNivel = $nivelSp + 1;
                                $salidas = count(array_filter($this->porDispositivo[$d->id] ?? [], fn ($h) => $h->type === 'out'));
                                $extra['nivel'] = 'N'.$nuevoNivel;
                                $extra['relacion'] = $salidas > 0 ? '1:'.$salidas : null;
                            }
                            $nodos[$nid] = $this->nodo($nid, $tipo, $padre, $caja, $extra);
                            self::conPaso($nodos[$nid], $paso);
                            $nuevoPadre = $nid;
                        }
                        if ($d->type === 'splitter' && $p->type === 'in') {
                            foreach ($this->porDispositivo[$d->id] ?? [] as $o) {
                                if ($o->type === 'out') {
                                    $this->encolar($cola, $visitados, 'P', (int) $o->id, 'salto', $nuevoPadre, $nuevoNivel, $via);
                                }
                            }
                        } elseif ($d->type === 'organizer') {
                            $par = collect($this->porDispositivo[$d->id] ?? [])->first(fn ($h) => $h->name === $p->name && $h->type === ($p->type === 'in' ? 'out' : 'in'));
                            if ($par) {
                                $this->encolar($cola, $visitados, 'P', (int) $par->id, 'salto', $nuevoPadre, $nuevoNivel, $via);
                            }
                        }
                        if ($d->type === 'splitter' && $modo === 'conn') {
                            $expandirUniones = false; // entrada ya expandida arriba
                        }
                    }
                }

                if (! $expandirUniones) {
                    continue;
                }
                $tc = $t === 'P' ? $P : $F;
                foreach ($this->unionesDe[$t][$id] ?? [] as $u) {
                    [$ot, $oid, $miEntrada, $otraEntrada] = $this->otroLado($u, $tc, $id);
                    $capaUnion = $u->layer_id ? (int) $u->layer_id : null;
                    $padreUnion = $nuevoPadre;
                    $inferido = false;
                    if ($t === 'F') {
                        $sale = $this->extremo($id, (int) $capaUnion, $miEntrada);
                        if ($sale['motivo'] !== null && $this->seguirSinCorte && $sale['motivo'] === SegmentosHilo::SIN_CORTE
                            && $ot === $F && $oid !== $id && $this->caeEnSegmento($id, (int) $capaUnion, $entrada['seg'])) {
                            $inferido = true; // #2685/#2867 — solo hilo→OTRO hilo (continuo por la caja) se infiere; hilo→puerto sigue como hueco con aviso
                            // #2508/#2811 — se sigue como inferida, pero el aviso de falta de corte se conserva
                            $claveAviso = 'D'.$id.':'.$capaUnion.':'.$miEntrada;
                            if (! isset($visitados[$claveAviso]) && $this->puedeCaerEn($id, (int) $capaUnion, $entrada['seg'])) {
                                $visitados[$claveAviso] = true;
                                $nidAviso = 'n'.(++$n);
                                $nodos[$nidAviso] = $this->nodo($nidAviso, 'empalme', $nuevoPadre, null, ['sin_dato' => true, 'motivo' => $sale['motivo'], 'caja_aviso_id' => $capaUnion]);
                                $r['sin_dato']++;
                            }
                        } elseif ($sale['motivo'] !== null) {
                            if ($sale['motivo'] === SegmentosHilo::SIN_CORTE && $ot === $F && $oid === $id) {
                                // #2811: fusión del hilo consigo mismo sin corte = el cable pasa por la caja; no es dato faltante
                                if ($capaUnion === $this->observada) {
                                    $this->anotarPasoSinCorte($id, $capaUnion, $llegada, $miEntrada, $otraEntrada); // #2508
                                }

                                continue;
                            }
                            // unión que quizá cuelga de este segmento: se avisa y no se sigue
                            $clave = 'D'.$id.':'.$capaUnion.':'.$miEntrada;
                            if (! isset($visitados[$clave]) && $this->puedeCaerEn($id, (int) $capaUnion, $entrada['seg'])) {
                                $visitados[$clave] = true;
                                $nid = 'n'.(++$n);
                                $nodos[$nid] = $this->nodo($nid, 'empalme', $nuevoPadre, null, ['sin_dato' => true, 'motivo' => $sale['motivo'], 'caja_aviso_id' => $capaUnion]);
                                $r['sin_dato']++;
                            }

                            continue;
                        }
                        if (! $inferido && ! $this->otroExtremo($entrada, $sale)) {
                            continue;
                        }
                    }
                    if ($t === 'F' && $ot === $F) {
                        // fusión hilo↔hilo: nodo «empalme»; sin caja conocida = sin dato
                        // la misma unión vista desde el otro hilo no se recorre de regreso
                        $lados = [$id.'.'.$miEntrada, $oid.'.'.$otraEntrada];
                        sort($lados, SORT_STRING);
                        $clave = 'F'.implode('-', $lados).':'.$capaUnion;
                        if (isset($visitados[$clave])) {
                            continue;
                        }
                        $visitados[$clave] = true;
                        $nid = 'n'.(++$n);
                        $cajaOk = $capaUnion && ($this->capas[$capaUnion] ?? null);
                        $nodos[$nid] = $this->nodo($nid, 'empalme', $nuevoPadre, $cajaOk ? $capaUnion : null, ['sin_dato' => ! $cajaOk] + ($inferido ? ['inferido' => true] : []));
                        $padreUnion = $nid;
                    } elseif ($inferido) {
                        // #2685 — hilo → puerto en caja sin corte: nodo propio para marcar lo que cuelga como inferido
                        $nid = 'n'.(++$n);
                        $cajaOk = $capaUnion && ($this->capas[$capaUnion] ?? null);
                        $nodos[$nid] = $this->nodo($nid, 'empalme', $nuevoPadre, $cajaOk ? $capaUnion : null, ['sin_dato' => ! $cajaOk, 'inferido' => true]);
                        $padreUnion = $nid;
                    }
                    if ($capaUnion !== null && $capaUnion === $this->observada) {
                        $this->anotarPaso(self::punta($t === 'P' ? 'P' : 'F', $id, $miEntrada), self::punta($ot === $P ? 'P' : 'F', $oid, $otraEntrada));
                    }
                    $porPuerto = $this->lienzo && $t === 'P' && $modo === 'salto' ? $id : null;
                    if ($ot === $P) {
                        $this->encolar($cola, $visitados, 'P', $oid, 'conn', $padreUnion, $nuevoNivel, $capaUnion, null, $porPuerto);
                    } elseif ($ot === $F) {
                        $this->encolar($cola, $visitados, 'F', $oid, 'conn', $padreUnion, $nuevoNivel, $capaUnion, [(int) $capaUnion, $otraEntrada], $porPuerto);
                    }
                }
            }
        }

        $r['nodos'] = $this->completar($nodos);

        return $r;
    }

    /**
     * #2176 — por dónde pasa la luz DENTRO de una caja: de qué punta a cuál, según el mismo árbol que el trazo (se
     * recorre desde cada PON que la alimenta). Punta = «F<hilo>@<entrada>» o «P<puerto>». Sin OLT, lista vacía.
     */
    public function pasosEnCaja(int $layerId, int $maxPon = 20, int $maxNodos = 20000, ?array $soloPons = null): array
    {
        // #2475 — con rutas encendidas solo ilumina lo que sale de ESAS PON, no de todas las que alimentan la caja.
        // #2508 — se recorren directo: la subida desde la caja se corta en un hilo que pasa sin corte registrado y no
        // las encontraba; una PON que no llega a la caja no anota ningún paso.
        $pons = $soloPons !== null ? array_values(array_unique(array_map('intval', $soloPons))) : $this->ponsQueAlimentan($layerId, $maxNodos);
        $truncado = count($pons) > $maxPon;
        $pasos = [];
        $this->observada = $layerId;
        try {
            foreach (array_slice($pons, 0, $maxPon) as $pon) {
                $truncado = $this->desdePuertoPon($pon, $maxNodos)['truncado'] || $truncado;
                $pasos += $this->pasos;
            }
        } finally {
            $this->observada = null;
        }

        return ['pasos' => array_values($pasos), 'truncado' => $truncado];
    }

    private static function punta(string $tipo, int $id, int $entrada): string
    {
        return $tipo === 'F' ? 'F'.$id.'@'.$entrada : 'P'.$id;
    }

    /** Una unión cuenta en un solo sentido: el primero por el que la recorre el árbol (el que viene de la OLT). */
    private function anotarPaso(string $de, string $a): void
    {
        $k = $de < $a ? $de.'|'.$a : $a.'|'.$de;
        $this->pasos[$k] ??= ['de' => $de, 'a' => $a];
    }

    /**
     * #2508 — caja de paso: el hilo se fusiona consigo mismo (E1→E2) y no tiene corte ahí, así que sigue continuo y la
     * luz lo atraviesa. El árbol no sigue por esa unión (sin dato), pero la vista de la caja sí debe ver la luz: sentido
     * según dónde entró la luz al hilo respecto a la caja sobre el trazo (la entrada menor mira al inicio del trazo).
     * Sin posición conocida no se adivina: la línea queda fija.
     */
    private function anotarPasoSinCorte(int $fibra, int $caja, ?array $llegada, int $e1, int $e2): void
    {
        if ($e1 === $e2 || ! $llegada || (int) $llegada[0] === $caja) {
            return;
        }
        $cable = (int) ($this->fibras[$fibra]->fiber_id ?? 0);
        $desde = $this->posicionEn($cable, (int) $llegada[0]);
        $aqui = $this->posicionEn($cable, $caja);
        if ($desde === null || $aqui === null || $desde == $aqui) {
            return;
        }
        [$entra, $sale] = $desde < $aqui ? [min($e1, $e2), max($e1, $e2)] : [max($e1, $e2), min($e1, $e2)];
        $this->anotarPaso(self::punta('F', $fibra, $entra), self::punta('F', $fibra, $sale));
    }

    private static function conPaso(array &$nodo, ?int $paso): void
    {
        if ($paso !== null) {
            $nodo['puerto_paso'] = $paso;
        }
    }

    /** Qué puertos PON alimentan una caja (capa marker) y su camino hasta ella. */
    public function haciaCaja(int $layerId, int $maxPon = 20, int $maxNodos = 20000): array
    {
        $r = ['caja_id' => $layerId, 'puertos_pon' => [], 'truncado' => false, 'motivo' => null, 'aviso' => self::AVISO];
        $capa = DB::table('mapared_layers')->where('id', $layerId)->first(['id', 'type']);
        if (! $capa || $capa->type !== 'marker') {
            $r['motivo'] = 'La caja no existe en el mapa.';

            return $r;
        }
        $pons = $this->ponsQueAlimentan($layerId, $maxNodos);
        if (count($pons) > $maxPon) {
            $r['truncado'] = true;
            $r['motivo'] = 'Más de '.$maxPon.' puertos PON alimentan esta caja; se muestran los primeros.';
            $pons = array_slice($pons, 0, $maxPon);
        }
        $this->conservar = true; // misma petición: puertos, equipos, hilos y uniones ya leídos no se vuelven a consultar
        foreach ($pons as $pid) {
            $arbol = $this->desdePuertoPon($pid, $maxNodos);
            $porId = array_column($arbol['nodos'], null, 'id');
            $camino = [];
            foreach ($arbol['nodos'] as $nd) {
                if ($nd['caja_id'] === $layerId) {
                    for ($x = $nd['id']; $x !== null && ! isset($camino[$x]); $x = $porId[$x]['padre'] ?? null) {
                        $camino[$x] = true;
                    }
                }
            }
            $r['puertos_pon'][] = [
                'puerto_id' => $pid,
                'origen' => $arbol['origen'],
                'camino' => array_values(array_filter($arbol['nodos'], fn ($nd) => isset($camino[$nd['id']]))),
            ];
        }
        $this->conservar = false;

        return $r;
    }

    /**
     * #3276 — por qué cable y entrada LLEGA la luz del site a cada caja, según el mismo árbol del trazo: se baja una
     * sola vez desde cada PON y en cada caja cuenta el último tramo antes de su primer nodo. No adivina: si llegan
     * cables o entradas distintas o no se sabe cuál de las dos entradas del cable es, la caja trae `motivo`.
     * Una caja que no aparece no tiene luz trazable. Solo lectura.
     *
     * @return array<int,array{cable_id:?int, entrada:?int, motivo:?string}> por caja
     */
    public function llegadasPorCaja(int $maxNodos = 20000): array
    {
        $this->reiniciar();
        $pons = DB::table('mapared_devices_ports as p')->join('mapared_devices as d', 'd.id', '=', 'p.device_id')
            ->where('d.type', 'olt')->where('p.type', 'out')->orderBy('p.id')->pluck('p.id');
        $llegadas = $dudas = [];
        $this->conservar = $this->sinRepetidas = true;
        try {
            foreach ($pons as $pon) {
                $arbol = $this->desdePuertoPon((int) $pon, $maxNodos);
                $porId = array_column($arbol['nodos'], null, 'id');
                $vistas = [];
                foreach ($arbol['nodos'] as $nd) {
                    $caja = $nd['caja_id'];
                    if ($caja === null || isset($vistas[$caja])) {
                        continue;
                    }
                    if ($arbol['truncado']) {
                        $dudas[$caja] = 'traza truncada';
                    }
                    for ($x = $nd['padre']; $x !== null && $porId[$x]['tipo'] !== 'tramo'; $x = $porId[$x]['padre']) {
                    }
                    if ($x === null) {
                        continue;
                    }
                    $vistas[$caja] = true; // solo el primer nodo de la caja: el más cercano a la OLT en este árbol
                    $t = $porId[$x];
                    $cable = (int) $t['cable_id'];
                    $es = $this->entradasDe[$cable][$caja] ?? [];
                    if (count($es) > 1) { // el cable pasa: la entrada es la del segmento que venía recorriendo la luz
                        $es = array_values(array_filter($es, fn ($e) => $this->extremo((int) $t['fibra_id'], $caja, $e)['seg'] === ($t['segmento'] ?? -1)));
                    }
                    if (count($es) !== 1) {
                        $dudas[$caja] = 'no se sabe por cuál entrada del cable llega la luz';

                        continue;
                    }
                    $llegadas[$caja][$cable.':'.$es[0]] = ['cable_id' => $cable, 'entrada' => $es[0], 'motivo' => null];
                }
            }
        } finally {
            $this->conservar = $this->sinRepetidas = false;
        }

        $r = [];
        foreach ($llegadas as $caja => $l) {
            $r[$caja] = count($l) === 1 ? array_values($l)[0] : ['cable_id' => null, 'entrada' => null, 'motivo' => 'la luz llega por entradas distintas'];
        }
        foreach ($dudas as $caja => $motivo) {
            $r[$caja] = ['cable_id' => null, 'entrada' => null, 'motivo' => $motivo];
        }

        return $r;
    }

    /** Sube desde los puertos/hilos de la caja hasta los PON de OLT (mismas reglas que el trazo). */
    private function ponsQueAlimentan(int $layerId, int $maxNodos): array
    {
        $P = MapaRedDevicePort::class;
        $F = MapaRedFiber::class;
        $this->reiniciar();
        $visitados = [];
        $cola = [];
        $inicios = DB::table('mapared_devices_ports as p')->join('mapared_devices as d', 'd.id', '=', 'p.device_id')
            ->where('d.layer_id', $layerId)->where('d.type', '!=', 'olt')->orderBy('p.id')->limit(500)->pluck('p.id');
        foreach ($inicios as $pid) {
            $cola[] = ['P', (int) $pid, 'inicio', null];
            $visitados['P'.$pid.':inicio'] = true;
        }
        $viaUnion = DB::table('mapared_devices_ports_connections')->where('layer_id', $layerId)->limit(500)->get(['from_type', 'from_id', 'from_input', 'to_type', 'to_id', 'to_input']);
        foreach ($viaUnion as $u) {
            foreach ([[$u->from_type, $u->from_id, $u->from_input], [$u->to_type, $u->to_id, $u->to_input]] as [$tt, $ii, $in]) {
                $t = $tt === $F ? 'F' : 'P';
                $this->encolarSubida($cola, $visitados, $t, (int) $ii, 'conn', $t === 'F' ? [$layerId, (int) $in] : null);
            }
        }

        return $this->subirAPons($cola, $visitados, $maxNodos);
    }

    /** #1947 — qué PON de OLT alimentan a un puerto cualquiera (sube con las mismas reglas que la caja). */
    public function ponsDesdePuerto(int $puertoId, int $maxNodos = 20000): array
    {
        $this->reiniciar();

        return $this->subirAPons([['P', $puertoId, 'inicio', null]], ['P'.$puertoId.':inicio' => true], $maxNodos);
    }

    /** #2047 — qué PON de OLT alimentan a uno o varios hilos (`mapared_fibers`). */
    public function ponsDesdeHilos(array $ids, int $maxNodos = 20000): array
    {
        $this->reiniciar();

        $cola = $visitados = [];
        foreach ($ids as $id) {
            $this->encolarSubida($cola, $visitados, 'F', (int) $id, 'origen');
        }

        return $this->subirAPons($cola, $visitados, $maxNodos);
    }

    private function subirAPons(array $cola, array $visitados, int $maxNodos): array
    {
        $P = MapaRedDevicePort::class;
        $F = MapaRedFiber::class;
        $pons = [];
        $procesados = 0;
        $this->precargarComponente(array_map(fn ($e) => [$e[0], $e[1]], $cola), $maxNodos);
        while ($cola !== [] && $procesados < $maxNodos) {
            $nivel = $cola;
            $cola = [];
            $this->precargar(array_map(fn ($e) => [$e[0], $e[1]], $nivel));
            $this->precargarVecinos($nivel);
            foreach ($nivel as [$t, $id, $modo, $llegada]) {
                $procesados++;
                $entrada = $segs = null;
                if ($t === 'F') {
                    if ($llegada !== null) {
                        $entrada = $this->extremo($id, $llegada[0], $llegada[1]);
                        $clave = 'S'.$id.':'.$entrada['seg'];
                        if ($entrada['motivo'] !== null || isset($visitados[$clave])) {
                            continue;
                        }
                        $visitados[$clave] = true;
                    } else {
                        $segs = $this->segmentosDeOrigen($id);
                    }
                }
                if ($t === 'P') {
                    $p = $this->puertos[$id] ?? null;
                    $d = $p ? ($this->dispositivos[$p->device_id] ?? null) : null;
                    if (! $p || ! $d) {
                        continue;
                    }
                    if ($d->type === 'olt' && $p->type === 'out') {
                        $pons[$id] = true;

                        continue;
                    }
                    if ($modo === 'conn' && ($d->type === 'client' || ($d->type === 'splitter' && $p->type === 'in'))) {
                        continue; // aguas abajo
                    }
                    if ($d->type === 'splitter' && $p->type === 'out') {
                        $in = collect($this->porDispositivo[$d->id] ?? [])->first(fn ($h) => $h->type === 'in');
                        if ($in) {
                            $this->encolarSubida($cola, $visitados, 'P', (int) $in->id, 'salto');
                        }
                    } elseif ($d->type === 'organizer') {
                        $par = collect($this->porDispositivo[$d->id] ?? [])->first(fn ($h) => $h->name === $p->name && $h->type === ($p->type === 'in' ? 'out' : 'in'));
                        if ($par) {
                            $this->encolarSubida($cola, $visitados, 'P', (int) $par->id, 'salto');
                        }
                    }
                }
                $tc = $t === 'P' ? $P : $F;
                foreach ($this->unionesDe[$t][$id] ?? [] as $u) {
                    [$ot, $oid, $miEntrada, $otraEntrada] = $this->otroLado($u, $tc, $id);
                    if ($t === 'F') {
                        $sale = $this->extremo($id, (int) $u->layer_id, $miEntrada);
                        if ($sale['motivo'] !== null || ($entrada !== null ? ! $this->otroExtremo($entrada, $sale) : ! isset($segs[$sale['seg']]))) {
                            continue;
                        }
                    }
                    if ($ot === $P) {
                        $po = $this->puertos[$oid] ?? DB::table('mapared_devices_ports')->find($oid);
                        $do = $po ? ($this->dispositivos[$po->device_id] ?? DB::table('mapared_devices')->find($po->device_id)) : null;
                        if ($do && ($do->type === 'client' || ($do->type === 'splitter' && $po->type === 'in'))) {
                            continue;
                        }
                        $this->encolarSubida($cola, $visitados, 'P', $oid, 'conn');
                    } elseif ($ot === $F) {
                        $this->encolarSubida($cola, $visitados, 'F', $oid, 'conn', [(int) $u->layer_id, $otraEntrada]);
                    }
                }
            }
        }
        $ids = array_map('intval', array_keys($pons));
        sort($ids);

        return $ids;
    }

    /** #3178 — puertos y equipos del otro extremo de las uniones del nivel, en una consulta por tipo (antes una por unión). */
    private function precargarVecinos(array $nivel): void
    {
        $P = MapaRedDevicePort::class;
        $F = MapaRedFiber::class;
        $ids = [];
        foreach ($nivel as [$t, $id]) {
            foreach ($this->unionesDe[$t][$id] ?? [] as $u) {
                [$ot, $oid] = $this->otroLado($u, $t === 'P' ? $P : $F, $id);
                if ($ot === $P && ! array_key_exists($oid, $this->puertos)) {
                    $ids[$oid] = true;
                }
            }
        }
        if (! $ids) {
            return;
        }
        $filas = DB::table('mapared_devices_ports')->whereIn('id', array_keys($ids))->get()->keyBy('id');
        $devs = [];
        foreach ($filas as $p) {
            if (! array_key_exists($p->device_id, $this->dispositivos)) {
                $devs[$p->device_id] = true;
            }
        }
        if ($devs) {
            foreach (DB::table('mapared_devices')->whereIn('id', array_keys($devs))->get() as $d) {
                $this->dispositivos[$d->id] = $d;
            }
        }
        // solo los encontrados: precargar() debe seguir viendo como pendientes los que no existen
        foreach ($filas as $p) {
            $this->puertos[$p->id] = $p;
        }
    }

    private function encolarSubida(array &$cola, array &$visitados, string $t, int $id, string $modo, ?array $llegada = null): void
    {
        $k = $t.$id.($t === 'P' ? ':'.$modo : ':'.implode('.', $llegada ?? []));
        if (! isset($visitados[$k])) {
            $visitados[$k] = true;
            $cola[] = [$t, $id, $modo, $llegada];
        }
    }

    private function encolar(array &$cola, array &$visitados, string $t, int $id, string $modo, string $padre, int $nivelSp, ?int $via, ?array $llegada = null, ?int $paso = null): void
    {
        $k = $t.$id.($t === 'P' ? ':'.$modo : ':'.implode('.', $llegada ?? []));
        if (! isset($visitados[$k])) {
            $visitados[$k] = true;
            $cola[] = [$t, $id, $modo, $padre, $nivelSp, $via, $llegada, $paso];
        }
    }

    /** @return array{0:string,1:int,2:int,3:int} tipo e id del otro extremo, entrada de este lado y entrada del otro */
    private function otroLado(object $u, string $tc, int $id): array
    {
        return ($u->from_type === $tc && (int) $u->from_id === $id)
            ? [$u->to_type, (int) $u->to_id, (int) ($u->from_input ?? 0), (int) ($u->to_input ?? 0)]
            : [$u->from_type, (int) $u->from_id, (int) ($u->to_input ?? 0), (int) ($u->from_input ?? 0)];
    }

    /** Dos uniones del mismo segmento se alcanzan solo si están en extremos distintos. */
    private function otroExtremo(array $entra, array $sale): bool
    {
        return $sale['seg'] === $entra['seg'] && ($entra['lado'] === null || $sale['lado'] !== $entra['lado']);
    }

    private function extremo(int $fibra, int $caja, int $entrada): array
    {
        return $this->segmentosDe($fibra)->extremo($caja, $entrada);
    }

    private function segmentosDe(int $fibra): SegmentosHilo
    {
        return $this->segmentos[$fibra] ??= (function () use ($fibra) {
            $cable = (int) ($this->fibras[$fibra]->fiber_id ?? 0);
            $cortes = $this->cortesDe[$fibra] ?? [];
            $this->cargarCapas($cortes);

            return new SegmentosHilo($this->entradasDe[$cable] ?? [], $cortes, fn (int $caja) => $this->posicionEn($cable, $caja));
        })();
    }

    private function posicionEn(int $cable, int $caja): ?float
    {
        $this->cargarCapas([$cable, $caja]);
        $c = $this->capas[$caja] ?? null;
        if (! $c || $c->lat === null || $c->lng === null) {
            return null;
        }
        $this->trazos[$cable] ??= TrazoCable::puntos($this->capas[$cable]->coords ?? null);

        return TrazoCable::posicion($this->trazos[$cable], (float) $c->lat, (float) $c->lng);
    }

    /** Una unión sin dato en `$caja` solo se avisa en el segmento por cuyo recorrido cae (o si no se puede saber). */
    private function puedeCaerEn(int $fibra, int $caja, int $seg): bool
    {
        $s = $this->segmentosDe($fibra);
        if (! $s->cortado()) {
            return true;
        }
        $suyo = $s->segmentoDe($caja);

        return $suyo === null || $suyo === $seg;
    }

    /** #2685 — la caja (sin corte de este hilo) cae dentro del segmento por el que va la luz; sin cortes, siempre. */
    private function caeEnSegmento(int $fibra, int $caja, ?int $seg): bool
    {
        $s = $this->segmentosDe($fibra);

        return ! $s->cortado() || ($seg !== null && $s->segmentoDe($caja) === $seg);
    }

    /**
     * Segmentos que se encienden al partir de un hilo (sin unión de llegada): si alguno sale de un site, solo esos
     * («su segmento»); si no, todos los que tengan uniones.
     *
     * @return array<int,true>
     */
    private function segmentosDeOrigen(int $fibra): array
    {
        $todos = $enSite = [];
        $F = MapaRedFiber::class;
        $uniones = $this->unionesDe['F'][$fibra] ?? [];
        $this->cargarCapas(array_map(fn ($u) => $u->layer_id, $uniones));
        foreach ($uniones as $u) {
            $e = $this->extremo($fibra, (int) $u->layer_id, $this->otroLado($u, $F, $fibra)[2]);
            if ($e['motivo'] !== null) {
                continue;
            }
            $todos[$e['seg']] = true;
            if (($this->capas[(int) $u->layer_id]->dialog ?? null) === 'site') {
                $enSite[$e['seg']] = true;
            }
        }

        return $enSite ?: $todos;
    }

    private function nodo(string $id, string $tipo, ?string $padre, ?int $caja, array $extra = []): array
    {
        return array_merge([
            'id' => $id, 'tipo' => $tipo, 'padre' => $padre, 'caja_id' => $caja, 'caja' => null,
            'etiqueta' => null, 'nivel' => null, 'hilo' => null, 'distancia' => null, 'sin_distancia' => null, 'recorte' => null,
        ], $extra);
    }

    /**
     * #2946 — Trae de una vez, con una CTE recursiva, el componente conectado desde la frontera inicial
     * (uniones en ambos sentidos + hermanos de splitter/organizer) y lo pasa por precargar() en una sola
     * pasada: las lecturas por nivel de la BFS encuentran todo en memoria y las consultas dejan de crecer
     * con la profundidad. Solo agrega a las memorias; si falla o se pasa del tope, la BFS lee por nivel como antes.
     */
    private function precargarComponente(array $semillas, int $maxNodos): void
    {
        if (! $semillas || $this->porNivel) {
            return;
        }
        try {
            $ini = [];
            $bind = [];
            foreach ($semillas as [$t, $id]) {
                $ini[] = 'SELECT ? AS t, ? AS id';
                array_push($bind, $t, (int) $id);
            }
            $tope = max(1, $maxNodos);
            $P = MapaRedDevicePort::class;
            $F = MapaRedFiber::class;
            $sql = 'WITH RECURSIVE comp (t, id) AS ('
                .implode(' UNION ', $ini)
                .' UNION SELECT IF(c.to_type = ?, \'P\', \'F\'), c.to_id FROM comp JOIN mapared_devices_ports_connections c'
                .' ON c.from_id = comp.id AND c.from_type = IF(comp.t = \'P\', ?, ?) AND c.to_type IN (?, ?)'
                .' UNION SELECT IF(c.from_type = ?, \'P\', \'F\'), c.from_id FROM comp JOIN mapared_devices_ports_connections c'
                .' ON c.to_id = comp.id AND c.to_type = IF(comp.t = \'P\', ?, ?) AND c.from_type IN (?, ?)'
                .' UNION SELECT \'P\', q.id FROM comp JOIN mapared_devices_ports p ON comp.t = \'P\' AND p.id = comp.id'
                .' JOIN mapared_devices d ON d.id = p.device_id AND d.type IN (\'splitter\', \'organizer\')'
                .' JOIN mapared_devices_ports q ON q.device_id = p.device_id'
                .') SELECT /*+ MAX_EXECUTION_TIME('.self::CTE_MAX_MS.') */ t, id FROM comp LIMIT '.($tope + 1);
            array_push($bind, $P, $P, $F, $P, $F, $P, $P, $F, $P, $F);
            DB::statement('SET SESSION cte_max_recursion_depth = 100000');
            $filas = DB::select($sql, $bind);
            if (count($filas) > $tope) {
                return;
            }
            $this->precargar(array_map(fn ($f) => [$f->t, (int) $f->id], $filas));
        } catch (\Throwable $e) {
            // sin CTE (motor sin soporte) o error: la BFS precarga por nivel como siempre
        }
    }

    /** Lecturas por nivel (whereIn) con memoria: puertos, dispositivos, hilos, uniones, hermanos y capas. */
    private function precargar(array $frontera): void
    {
        $P = MapaRedDevicePort::class;
        $F = MapaRedFiber::class;
        $idsP = $idsF = $capasPorLeer = [];
        foreach ($frontera as $e) {
            $e[0] === 'P' ? $idsP[$e[1]] = true : $idsF[$e[1]] = true;
        }
        $faltaP = array_values(array_filter(array_keys($idsP), fn ($x) => ! array_key_exists($x, $this->puertos)));
        if ($faltaP) {
            $filas = DB::table('mapared_devices_ports')->whereIn('id', $faltaP)->get()->keyBy('id');
            foreach ($faltaP as $x) {
                $this->puertos[$x] = $filas[$x] ?? null;
            }
        }
        $faltaF = array_values(array_filter(array_keys($idsF), fn ($x) => ! array_key_exists($x, $this->fibras)));
        if ($faltaF) {
            $filas = DB::table('mapared_fibers')->whereIn('id', $faltaF)->get()->keyBy('id');
            foreach ($faltaF as $x) {
                $this->fibras[$x] = $filas[$x] ?? null;
                $capasPorLeer[] = $this->fibras[$x]?->fiber_id;
            }
        }
        if ($faltaF) {
            foreach (DB::table('mapared_fibers_cut')->whereIn('fiber_id', $faltaF)->get(['fiber_id', 'layer_id']) as $c) {
                $this->cortesDe[$c->fiber_id][] = (int) $c->layer_id;
                $capasPorLeer[] = $c->layer_id;
            }
            $cables = array_values(array_unique(array_filter(array_map(fn ($x) => (int) ($this->fibras[$x]->fiber_id ?? 0), $faltaF),
                fn ($c) => $c > 0 && ! array_key_exists($c, $this->entradasDe))));
            if ($cables) {
                foreach ($cables as $c) {
                    $this->entradasDe[$c] = [];
                }
                foreach (DB::table('mapared_layers_routes')->whereIn('route_id', $cables)->whereNotNull('input')->get(['route_id', 'layer_id', 'input']) as $e) {
                    $this->entradasDe[$e->route_id][$e->layer_id][] = (int) $e->input;
                }
                if ($this->sinRepetidas) {
                    foreach ($cables as $c) {
                        $this->entradasDe[$c] = array_map(fn ($es) => array_values(array_unique($es)), $this->entradasDe[$c]);
                    }
                }
            }
        }
        $devs = [];
        foreach (array_keys($idsP) as $x) {
            if ($this->puertos[$x] && ! array_key_exists($this->puertos[$x]->device_id, $this->dispositivos)) {
                $devs[$this->puertos[$x]->device_id] = true;
            }
        }
        if ($devs) {
            $filas = DB::table('mapared_devices')->whereIn('id', array_keys($devs))->get()->keyBy('id');
            foreach (array_keys($devs) as $x) {
                $this->dispositivos[$x] = $filas[$x] ?? null;
            }
        }
        $herm = [];
        foreach (array_keys($idsP) as $x) {
            $d = $this->puertos[$x] ? ($this->dispositivos[$this->puertos[$x]->device_id] ?? null) : null;
            if ($d) {
                $capasPorLeer[] = $d->layer_id;
                if (in_array($d->type, ['splitter', 'organizer'], true) && ! isset($this->porDispositivo[$d->id])) {
                    $herm[$d->id] = true;
                }
            }
        }
        if ($herm) {
            foreach (array_keys($herm) as $x) {
                $this->porDispositivo[$x] = [];
            }
            foreach (DB::table('mapared_devices_ports')->whereIn('device_id', array_keys($herm))->orderBy('id')->get() as $h) {
                $this->porDispositivo[$h->device_id][] = $h;
            }
        }
        foreach (['P' => [$P, $idsP], 'F' => [$F, $idsF]] as $t => [$tc, $ids]) {
            $ids = array_values(array_filter(array_keys($ids), fn ($x) => ! array_key_exists($x, $this->unionesDe[$t])));
            if (! $ids) {
                continue;
            }
            foreach ($ids as $x) {
                $this->unionesDe[$t][$x] = [];
            }
            if ($this->lienzo) {
                $this->unionesLienzo ??= UnionesLienzo::cargar();
                foreach ($ids as $x) {
                    foreach ($this->unionesLienzo[$t][$x] ?? [] as $u) {
                        $this->unionesDe[$t][$x][] = $u;
                        $capasPorLeer[] = $u->layer_id;
                    }
                }
            }
            $filas = DB::table('mapared_devices_ports_connections')
                ->where(fn ($q) => $q->where('from_type', $tc)->whereIn('from_id', $ids))
                ->orWhere(fn ($q) => $q->where('to_type', $tc)->whereIn('to_id', $ids))
                ->get(['from_type', 'from_id', 'from_input', 'to_type', 'to_id', 'to_input', 'layer_id']);
            $set = array_flip($ids);
            foreach ($filas as $u) {
                $capasPorLeer[] = $u->layer_id;
                if ($u->from_type === $tc && isset($set[(int) $u->from_id])) {
                    $this->unionesDe[$t][(int) $u->from_id][] = $u;
                }
                if ($u->to_type === $tc && isset($set[(int) $u->to_id])) {
                    $this->unionesDe[$t][(int) $u->to_id][] = $u;
                }
            }
        }
        $this->cargarCapas($capasPorLeer);
    }

    private function cargarCapas(array $ids): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn ($x) => $x > 0 && ! array_key_exists($x, $this->capas))));
        if (! $ids) {
            return;
        }
        $filas = DB::table('mapared_layers')->whereIn('id', $ids)->get(['id', 'dialog', 'type', 'text', 'label', 'data', 'coords', 'distance', 'lat', 'lng'])->keyBy('id');
        foreach ($ids as $x) {
            $this->capas[$x] = $filas[$x] ?? null;
        }
    }

    /** Etiqueta/posición de cajas y recorte + distancia de cada tramo. */
    private function completar(array $nodos): array
    {
        $this->cargarCapas(array_merge(array_column($nodos, 'caja_id'), array_column($nodos, 'via_caja')));
        $hijos = [];
        foreach ($nodos as $nd) {
            if ($nd['padre']) {
                $hijos[$nd['padre']][] = $nd['id'];
            }
        }
        foreach ($nodos as $id => &$nd) {
            $c = $nd['caja_id'] ? ($this->capas[$nd['caja_id']] ?? null) : null;
            if ($c) {
                $nd['caja'] = ['id' => (int) $c->id, 'etiqueta' => $c->text ?: null, 'tipo' => $c->dialog === 'site' ? 'site' : ($c->dialog === 'junction_box' ? 'caja_empalme' : 'caja_servicio')];
            }
            if ($nd['tipo'] === 'tramo' && empty($nd['sin_dato'])) {
                $salidas = [];
                foreach ($hijos[$id] ?? [] as $h) {
                    $salidas[] = $nodos[$h]['caja_id'] ?? null;
                    $salidas[] = $nodos[$h]['via_caja'] ?? null;
                }
                $this->tramo($nd, array_values(array_filter(array_unique($salidas))));
            }
            unset($nd['via_caja']);
        }
        unset($nd);

        return array_values($nodos);
    }

    private function tramo(array &$nd, array $salidas): void
    {
        $l = $nd['cable_id'] ? ($this->capas[$nd['cable_id']] ?? null) : null;
        $pts = TrazoCable::puntos($l->coords ?? null);
        $total = $l && $l->distance !== null && (float) $l->distance > 0 ? (float) $l->distance : null;
        $nd['distancia'] = ['ruta_total' => $total, 'tramo' => null];
        $nd['sin_distancia'] = $total === null;
        $nd['recorte'] = ['aplicado' => false, 'coords' => $pts];
        // #2051: hilo cortado → el tramo es exactamente su segmento (de corte a corte, o hasta la punta del cable)
        [$desde, $hasta] = $this->segmentosDe($nd['fibra_id'])->limites($nd['segmento']);
        if ($desde !== null || $hasta !== null) {
            $corte = TrazoCable::recortar($pts, $desde, $hasta);
            if (count($corte) >= 2) {
                $nd['segmento_cortado'] = true;
                $this->ponerRecorte($nd, $pts, $corte, $total);
                $this->ponerReserva($nd, $total, TrazoCable::largo($pts), $desde ?? 0.0, $hasta ?? TrazoCable::largo($pts));

                return;
            }
        }
        $this->cargarCapas(array_filter(array_merge([$nd['via_caja'] ?? null], $salidas)));
        $idx = [];
        foreach (array_filter(array_merge([$nd['via_caja'] ?? null], $salidas)) as $cid) {
            $c = $this->capas[$cid] ?? null;
            if ($c && $c->type === 'marker' && $c->lat !== null && count($pts) >= 2) {
                $idx[] = $this->masCercano($pts, (float) $c->lat, (float) $c->lng);
            }
        }
        if (count($pts) >= 2 && count($idx) >= 2) {
            $a = min($idx);
            $b = max($idx);
            $corte = array_slice($pts, $a, $b - $a + 1);
            if (count($corte) >= 2) {
                $this->ponerRecorte($nd, $pts, $corte, $total);
                $this->ponerReserva($nd, $total, TrazoCable::largo($pts), TrazoCable::largo(array_slice($pts, 0, $a + 1)), TrazoCable::largo(array_slice($pts, 0, $b + 1)));

                return;
            }
        }
        if ($total !== null) {
            $nd['distancia']['tramo'] = $total; // sin cajas ubicables: la ruta completa
            $this->ponerReserva($nd, $total, 1.0, 0.0, 1.0);
        }
    }

    /**
     * #2798 (F2c de #2782): fibra de reserva (raquetas) que cae dentro del tramo, en `distancia.reserva`.
     * `tramo` NO se toca (regla de distancia única: la reserva se suma al leer, con ReservaFibraService).
     * $ini/$fin/$completa están en metros del trazo; se escalan a la distancia registrada ($total).
     */
    private function ponerReserva(array &$nd, ?float $total, float $completa, float $ini, float $fin): void
    {
        $cableId = (int) ($nd['cable_id'] ?? 0);
        if ($total === null || $cableId <= 0 || $completa <= 0) {
            return;
        }
        $raquetas = $this->raquetasDe($cableId, $total);
        if ($raquetas === []) {
            return;
        }
        $k = $total / $completa;
        $ini *= $k;
        $fin = min($total, $fin * $k);
        $srv = new ReservaFibraService();
        $hasta = $fin >= $total ? $srv->total($total, $raquetas) : $srv->distancia($fin, $total, $raquetas);
        $reserva = $hasta - $srv->distancia($ini, $total, $raquetas) - ($fin - $ini);
        if ($reserva > 0) {
            $nd['distancia']['reserva'] = round($reserva, 2);
        }
    }

    /** @return array<int,array{posicion:float,largo:float}> raquetas del cable (vacío si no hay tabla). */
    private function raquetasDe(int $cableId, float $total): array
    {
        static $hayTabla = null;
        $hayTabla ??= Schema::hasTable('mapared_raquetas');
        if (! $hayTabla) {
            return [];
        }
        if (! isset($this->raquetas[$cableId])) {
            $this->raquetas[$cableId] = DB::table('mapared_raquetas')->where('cable_id', $cableId)
                ->get(['posicion_m', 'largo_m'])
                ->map(fn ($r) => ['posicion' => (float) $r->posicion_m, 'largo' => (float) $r->largo_m])->all();
        }

        return array_values(array_filter($this->raquetas[$cableId], fn ($r) => $r['posicion'] >= 0 && $r['posicion'] <= $total && $r['largo'] > 0));
    }

    private function ponerRecorte(array &$nd, array $pts, array $corte, ?float $total): void
    {
        $nd['recorte'] = ['aplicado' => true, 'coords' => $corte];
        if ($total !== null) {
            $completa = TrazoCable::largo($pts);
            $nd['distancia']['tramo'] = $completa > 0 ? round($total * TrazoCable::largo($corte) / $completa, 2) : null;
        }
    }

    private function masCercano(array $pts, float $lat, float $lng): int
    {
        $mejor = 0;
        $dm = INF;
        foreach ($pts as $i => [$a, $b]) {
            $d = ($a - $lat) ** 2 + ($b - $lng) ** 2;
            if ($d < $dm) {
                $dm = $d;
                $mejor = $i;
            }
        }

        return $mejor;
    }
}
