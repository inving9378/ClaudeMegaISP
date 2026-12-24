<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Support\CableDeRuta;
use App\Modules\Addons\MapaRed\Support\TrazoCable;
use App\Modules\Addons\MapaRed\Support\TroncalesCercanas;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Item #1947 — ruta encendida completa de un puerto (de cualquier equipo): hacia ARRIBA hasta su origen
 * (PON de OLT) y hacia ABAJO hasta la última caja, con geometrías simplificadas y clientes por caja.
 * Solo lectura. Reutiliza el árbol de RutaLuzService (#1624): no recorre la red por su cuenta.
 * #2047: también desde un HILO o una ZONA PON, y siguiendo además las conexiones del lienzo nuevo.
 */
class RutaEncendidaService
{
    public const MAX_TRAMOS = 600;
    public const MAX_PUNTOS_TRAMO = 400;
    public const TOLERANCIA = 0.00002; // ~2 m en grados
    public const TTL = 300;
    public const MAX_PON = 3;
    public const SIN_FIBRA = 'Este puerto no lleva fibra a una OLT: no hay ruta que encender.';

    private RutaLuzService $ruta;

    /** #2685 — para encender rutas hacia abajo: además sigue fusiones en cajas sin corte registrado (marcadas inferidas). */
    private RutaLuzService $rutaCompleta;

    public function __construct(RutaLuzService $ruta)
    {
        $this->ruta = $ruta->conLienzo();
        $this->rutaCompleta = $this->ruta->conSinCorte();
    }

    public static function claveCache(int $puertoId): string
    {
        return 'mapared:ruta-encendida:v6:'.$puertoId;
    }

    public function porPuerto(int $puertoId, bool $fresco = false): array
    {
        if ($fresco) {
            Cache::forget(self::claveCache($puertoId));
        }

        return Cache::remember(self::claveCache($puertoId), self::TTL, fn () => $this->calcular($puertoId));
    }

    public function calcular(int $puertoId): array
    {
        $r = ['puerto_id' => $puertoId, 'origen' => null, 'tramos' => [], 'cajas' => [], 'puertos' => [], 'total_clientes' => 0, 'clientes_mapa' => [],
            'truncado' => false, 'motivo' => null, 'aviso' => RutaLuzService::AVISO];
        $p = DB::table('mapared_devices_ports')->find($puertoId);
        $d = $p ? DB::table('mapared_devices')->find($p->device_id) : null;
        if (! $p || ! $d) {
            $r['motivo'] = 'El puerto no existe.';

            return $r;
        }
        $pons = ($d->type === 'olt' && $p->type === 'out') ? [$puertoId] : $this->ruta->ponsDesdePuerto($puertoId);
        if (! $pons) {
            $r['sin_olt'] = true;
            $r['motivo'] = in_array($d->type, ['switch', 'router'], true) ? self::SIN_FIBRA
                : 'El puerto no está conectado a ninguna OLT en el mapa, así que no hay ruta que encender.';

            return $r;
        }
        $mismoEquipo = DB::table('mapared_devices_ports')->where('device_id', $p->device_id)->pluck('id')->map(fn ($i) => (int) $i)->all();

        return $this->armar($r, $pons, 'puerto',
            fn (int $ponId, array $nodos) => $ponId === $puertoId ? ['n1'] : array_column(array_filter($nodos, fn ($nd) => isset($nd['puerto_id']) && in_array((int) $nd['puerto_id'], $mismoEquipo, true)), 'id'),
            'El puerto llega a una OLT, pero no se encontró un camino dibujado hacia abajo desde él.',
            // #3153 — la ruta de UN cliente solo lo resalta a él (0 = puerto de cliente sin ficha: a nadie)
            $d->type === 'client' ? (int) $p->client_id : null);
    }

    /** #2047 — ruta de un hilo (`mapared_fibers`): sube hasta la OLT y baja desde ese hilo hasta la última caja. */
    public function porHilo(int $fibraId, bool $fresco = false): array
    {
        return $this->porHilos([$fibraId], $fresco);
    }

    /** Varios hilos a la vez (un buffer): un solo recorrido hacia arriba para todos. */
    public function porHilos(array $ids, bool $fresco = false): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);
        $k = 'mapared:ruta-encendida-hilo:v5:'.implode(',', $ids);
        if ($fresco) {
            Cache::forget($k);
        }

        return Cache::remember($k, self::TTL, fn () => $this->calcularHilos($ids));
    }

    private function calcularHilos(array $ids): array
    {
        $r = ['hilo_id' => $ids[0] ?? null, 'origen' => null, 'tramos' => [], 'cajas' => [], 'total_clientes' => 0, 'clientes_mapa' => [],
            'truncado' => false, 'motivo' => null, 'aviso' => RutaLuzService::AVISO];
        $ids = DB::table('mapared_fibers')->whereIn('id', $ids)->pluck('id')->map(fn ($i) => (int) $i)->all();
        if (! $ids) {
            $r['motivo'] = 'El hilo no existe.';

            return $r;
        }
        $pons = $this->ruta->ponsDesdeHilos($ids);
        if (! $pons) {
            $r['motivo'] = 'Este hilo no está conectado a ninguna OLT en el mapa, así que no hay ruta que encender.';

            return $r;
        }

        return $this->armar($r, $pons, 'hilo',
            fn (int $ponId, array $nodos) => array_column(array_filter($nodos, fn ($nd) => in_array($nd['fibra_id'] ?? null, $ids, true)), 'id'),
            'El hilo llega a una OLT, pero no se encontró un camino dibujado que pase por él.');
    }

    /**
     * #2047 — zona PON (todo el árbol de ese puerto). `$ref` = id del puerto PON, o el código de zona del site
     * («Z12» o la etiqueta completa «S1Z12») junto con `$siteId`.
     */
    public function porZona(string $ref, ?int $siteId = null, bool $fresco = false): array
    {
        $vacia = ['puerto_id' => null, 'zona' => null, 'origen' => null, 'tramos' => [], 'cajas' => [], 'total_clientes' => 0, 'clientes_mapa' => [],
            'truncado' => false, 'motivo' => null, 'aviso' => RutaLuzService::AVISO];
        $pon = DB::table('mapared_devices_ports as p')->join('mapared_devices as d', 'd.id', '=', 'p.device_id')
            ->where('d.type', 'olt')->where('p.type', 'out');
        if (ctype_digit($ref)) {
            $pon->where('p.id', (int) $ref);
        } else {
            if (! $siteId) {
                return array_merge($vacia, ['motivo' => 'Para buscar una zona por su código hay que indicar el site.']);
            }
            $datos = json_decode((string) DB::table('mapared_layers')->where('id', $siteId)->value('data'), true);
            $codigo = mb_strtoupper(trim($ref));
            $prefijo = mb_strtoupper((string) ($datos['zonas']['codigo'] ?? ''));
            $codigos = [$codigo];
            if ($prefijo !== '' && str_starts_with($codigo, $prefijo) && strlen($codigo) > strlen($prefijo)) {
                $codigos[] = substr($codigo, strlen($prefijo));
            }
            $pon->where('d.layer_id', $siteId)->whereIn(DB::raw('UPPER(p.zone)'), $codigos);
        }
        $p = $pon->first(['p.id', 'p.zone']);
        if (! $p) {
            return array_merge($vacia, ['motivo' => 'No hay un puerto PON de OLT con esa zona.']);
        }

        return ['zona' => $p->zone] + $this->porPuerto((int) $p->id, $fresco);
    }

    /**
     * Junta los árboles de los PON que alimentan el origen pedido: de cada uno toma los nodos objetivo, todo lo que
     * hay arriba de ellos y todo lo que cuelga de ellos.
     */
    private function armar(array $r, array $pons, string $que, \Closure $objetivosDe, string $sinCamino, ?int $soloCliente = null): array
    {
        if (count($pons) > self::MAX_PON) {
            $r['truncado'] = true;
            $r['motivo'] = 'Varios puertos PON alimentan este '.$que.'; se muestran los primeros '.self::MAX_PON.'.';
            $pons = array_slice($pons, 0, self::MAX_PON);
        }

        $cables = [];   // «cable[:segmento]» => nodo de tramo
        $avisos = [];
        $cajas = [];    // caja_id => ['id', 'clientes_puerto', 'ultima']
        $puertos = [];  // #2053 — puerto => ¿extremo de la ruta en su site/caja?
        $origenes = [];
        $recorridos = []; // #2507 — [cable, coords del recorte] de cada tramo con dato
        foreach ($pons as $ponId) {
            $arbol = $this->rutaCompleta->desdePuertoPon($ponId);
            $origenes[] = $this->conSite($arbol['origen'], $ponId);
            $r['truncado'] = $r['truncado'] || $arbol['truncado'];
            $porId = array_column($arbol['nodos'], null, 'id');
            $hijos = [];
            foreach ($arbol['nodos'] as $nd) {
                if ($nd['padre']) {
                    $hijos[$nd['padre']][] = $nd['id'];
                }
            }
            $objetivos = $objetivosDe($ponId, $arbol['nodos']);
            if (! $objetivos) {
                continue;
            }
            $sel = [];
            foreach ($objetivos as $o) {
                for ($x = $o; $x !== null && ! isset($sel[$x]); $x = $porId[$x]['padre'] ?? null) { // arriba
                    $sel[$x] = true;
                }
                $pila = [$o];                                                                         // abajo
                while ($pila) {
                    $x = array_pop($pila);
                    foreach ($hijos[$x] ?? [] as $h) {
                        if (! isset($sel[$h])) {
                            $sel[$h] = true;
                        }
                        $pila[] = $h;
                    }
                }
            }
            self::anotarPuertos($porId, array_keys($sel), $puertos);
            $inferido = []; // #2685 — nodo => ¿cuelga de una fusión seguida en caja sin corte?
            $esInferido = function (string $id) use (&$esInferido, &$inferido, $porId): bool {
                if (! isset($inferido[$id])) {
                    $nd = $porId[$id];
                    $inferido[$id] = ! empty($nd['inferido']) || ($nd['padre'] !== null && isset($porId[$nd['padre']]) && $esInferido($nd['padre']));
                }

                return $inferido[$id];
            };
            foreach ($sel as $id => $_) {
                $nd = $porId[$id];
                self::anotar($nd, $cables, $avisos);
                if ($nd['tipo'] === 'tramo' && empty($nd['sin_dato']) && ! empty($nd['cable_id'])) {
                    // hilo cortado: solo su segmento; sin corte la fibra es continua y pasa por todo el cable
                    $recorridos[] = [(int) $nd['cable_id'], ! empty($nd['recorte']['aplicado']) ? $nd['recorte']['coords'] : null, $esInferido((string) $id)];
                }
                if ($nd['caja_id']) {
                    $cajas[(int) $nd['caja_id']] ??= ['clientes_puerto' => 0, 'ids_puerto' => [], 'ultima' => false, 'inferida' => true];
                    // una caja es confirmada si al menos un camino con datos completos llega a ella
                    if (! $esInferido((string) $id)) {
                        $cajas[(int) $nd['caja_id']]['inferida'] = false;
                    }
                    if ($nd['tipo'] === 'puerto_cliente') {
                        self::contarPuertoCliente($cajas[(int) $nd['caja_id']], $nd);
                    }
                    // «última caja»: nodo hoja de la selección (sin hijos seleccionados) que cae en una caja
                    $tieneHijoSel = false;
                    foreach ($hijos[$id] ?? [] as $h) {
                        if (isset($sel[$h])) {
                            $tieneHijoSel = true;
                            break;
                        }
                    }
                    if (! $tieneHijoSel || $nd['tipo'] === 'puerto_cliente') {
                        $cajas[(int) $nd['caja_id']]['ultima'] = true;
                    }
                }
            }
        }
        $r['origen'] = $origenes[0] ?? null;
        foreach ([false, true] as $inf) {
            $deEste = array_values(array_filter($recorridos, fn ($x) => $x[2] === $inf));
            foreach ($this->cajasDePaso($deEste) as $cid) {
                $cajas[$cid] ??= ['clientes_puerto' => 0, 'ids_puerto' => [], 'ultima' => false, 'paso' => true, 'inferida' => $inf];
            }
        }
        if (! $cables && ! $cajas) {
            $r['motivo'] = $sinCamino;

            return $r;
        }
        $r['puertos'] = $this->puertos($puertos);
        $r['tramos'] = $this->tramos($cables, $r);
        $r['cajas'] = $this->cajas($cajas, $soloCliente);
        $r['total_clientes'] = array_sum(array_column($r['cajas'], 'clientes'));
        $r['clientes_mapa'] = $this->clientesMapa($r['cajas']);
        $r['drops_ruta'] = app(RutaDropService::class)->deRuta($r['cajas'], $r['clientes_mapa']); // #3274
        $r['resumen'] = ['cajas' => count($r['cajas']), 'clientes' => $r['total_clientes']]; // #2477
        // #2685 — cuántas de esas cajas se alcanzaron siguiendo fusiones en cajas sin corte registrado (se dice en pantalla)
        $r['resumen']['cajas_inferidas'] = count(array_filter($r['cajas'], fn ($c) => ! empty($c['inferida'])));
        // cajas de la ruta sin posición en el mapa: no se pueden dibujar, pero se dicen (nunca un tope callado)
        $r['resumen']['cajas_sin_posicion'] = count($cajas) - count($r['cajas']);
        self::avisar($r, $avisos);

        return $r;
    }

    /**
     * #2507 — cajas por las que el hilo PASA sin fusión: las ligadas al cable (`mapared_layers_routes`) que caen,
     * a lo largo del trazo, dentro del tramo recorrido. Una capa a más de 30 m del trazo no es vecina (como en
     * «Ir al otro extremo», #2498).
     *
     * @param  array<int,array{0:int,1:?array,2?:bool}>  $recorridos
     * @return int[]
     */
    private function cajasDePaso(array $recorridos): array
    {
        if (! $recorridos) {
            return [];
        }
        $cableIds = array_values(array_unique(array_column($recorridos, 0)));
        $trazos = DB::table('mapared_layers')->whereIn('id', $cableIds)->pluck('coords', 'id');
        $ligadas = DB::table('mapared_layers_routes as lr')->join('mapared_layers as l', 'l.id', '=', 'lr.layer_id')
            ->whereIn('lr.route_id', $cableIds)->where('l.type', 'marker')->whereNotNull('l.lat')
            ->get(['lr.route_id', 'l.id', 'l.lat', 'l.lng'])->groupBy('route_id');
        $out = [];
        foreach ($recorridos as [$cable, $corte]) { // #2685 — el 3.er dato (inferido) lo separa quien llama
            $pts = TrazoCable::puntos($trazos[$cable] ?? null);
            if (count($pts) < 2) {
                continue;
            }
            if ($corte && count($corte) >= 2) {
                $a = TrazoCable::posicion($pts, (float) $corte[0][0], (float) $corte[0][1]);
                $b = TrazoCable::posicion($pts, (float) end($corte)[0], (float) end($corte)[1]);
                if ($a === null || $b === null) {
                    continue;
                }
                [$desde, $hasta] = [min($a, $b) - 3, max($a, $b) + 3];
            } else {
                [$desde, $hasta] = [-INF, INF];
            }
            foreach ($ligadas[$cable] ?? [] as $c) {
                $pos = TrazoCable::posicion($pts, (float) $c->lat, (float) $c->lng);
                if ($pos === null || $pos < $desde || $pos > $hasta || self::distanciaATrazo($pts, (float) $c->lat, (float) $c->lng) > 30) {
                    continue;
                }
                $out[(int) $c->id] = true;
            }
        }

        return array_keys($out);
    }

    private static function distanciaATrazo(array $pts, float $lat, float $lng): float
    {
        $min = INF;
        for ($i = 1; $i < count($pts); $i++) {
            [$p, $q] = [$pts[$i - 1], $pts[$i]];
            $k = cos(deg2rad($lat));
            $dy = $q[0] - $p[0];
            $dx = ($q[1] - $p[1]) * $k;
            $l2 = $dx * $dx + $dy * $dy;
            $t = $l2 > 0 ? max(0, min(1, (($lat - $p[0]) * $dy + (($lng - $p[1]) * $k) * $dx) / $l2)) : 0;
            $min = min($min, TrazoCable::metros([$lat, $lng], [$p[0] + $t * $dy, $p[1] + $t * ($q[1] - $p[1])]));
        }

        return $min;
    }

    /** #2051 — de un nodo del árbol: el tramo a dibujar (un cable cortado se dibuja por segmento) o la rama sin dato. */
    private static function anotar(array $nd, array &$cables, array &$avisos): void
    {
        if (! empty($nd['sin_dato']) && isset($nd['motivo'])) {
            // #2477 — se guarda QUÉ caja e hilo se quedaron sin dato (no solo cuántas ramas), para decirlo en el panel.
            $avisos[$nd['motivo']][($nd['fibra_id'] ?? '').'|'.($nd['caja_aviso_id'] ?? '').'|'.$nd['padre']] = [
                'hilo_id' => isset($nd['fibra_id']) ? (int) $nd['fibra_id'] : null,
                'caja_id' => isset($nd['caja_aviso_id']) ? (int) $nd['caja_aviso_id'] : null,
            ];
        } elseif ($nd['tipo'] === 'tramo' && ! empty($nd['cable_id'])) {
            $cortado = ! empty($nd['segmento_cortado']);
            // #2366 — buffer y hilo REALES de este tramo (los lee la pantalla para pintar dos colores). Si por el mismo
            // cable pasan hilos distintos de la selección, el tramo es «mixto»: no hay un solo par que mostrar.
            $k = $nd['cable_id'].($cortado ? ':'.$nd['segmento'] : '');
            $h = $nd['hilo'] ?? null;
            $hilo = $h ? ['tubo' => $h['tubo'] ?? null, 'numero' => $h['numero'] ?? null, 'color' => $h['color'] ?? null] : null;
            if (isset($cables[$k])) {
                $cables[$k]['mixto'] = $cables[$k]['mixto'] || $cables[$k]['hilo'] !== $hilo;

                return;
            }
            $cables[$k] = [
                'cable_id' => (int) $nd['cable_id'], 'coords' => $cortado ? $nd['recorte']['coords'] : null,
                'hilo' => $hilo, 'mixto' => false,
            ];
        }
    }

    private static function avisar(array &$r, array $avisos): void
    {
        $cajaIds = [];
        foreach ($avisos as $ramas) {
            foreach ($ramas as $x) {
                $cajaIds[(int) ($x['caja_id'] ?? 0)] = true;
            }
        }
        $nombres = $cajaIds ? DB::table('mapared_layers')->whereIn('id', array_keys($cajaIds))->pluck('text', 'id') : collect();
        foreach ($avisos as $motivo => $ramas) {
            // #2477 — dónde se detiene la ruta: caja, hilo y qué falta (el motivo). Tope de 10 por motivo.
            $detalle = [];
            foreach (array_slice(array_values($ramas), 0, 10) as $x) {
                $detalle[] = ['caja_id' => $x['caja_id'], 'caja' => $x['caja_id'] ? ($nombres[$x['caja_id']] ?? null ?: 'Caja '.$x['caja_id']) : null, 'hilo_id' => $x['hilo_id']];
            }
            // #2476 — además, las cajas distintas donde falta el corte (id y nombre en el mapa), hasta 10.
            $cajas = array_slice(array_values(array_unique(array_filter(array_map(fn ($x) => (int) ($x['caja_id'] ?? 0), $ramas)))), 0, 10);
            $r['avisos'][] = ['motivo' => $motivo, 'ramas' => count($ramas), 'detalle' => $detalle,
                'cajas' => array_map(fn ($i) => ['id' => $i, 'nombre' => (string) ($nombres[$i] ?? '')], $cajas)];
        }
        // #2507 — texto corto del corte en la propia caja donde la ruta se detiene
        $corte = [];
        foreach ($r['avisos'] ?? [] as $a) {
            foreach ($a['cajas'] as $c) {
                $corte[$c['id']] ??= $a['motivo'];
            }
        }
        $dibujadas = [];
        foreach ($r['cajas'] ?? [] as $i => $c) {
            if (isset($corte[$c['id']])) {
                $r['cajas'][$i]['corte_motivo'] = $corte[$c['id']];
            }
            $dibujadas[(int) $c['id']] = true;
        }
        // #2771 — una sola cuenta con el mismo conjunto que se pinta: todas las ramas cortadas, cuántas tienen su caja
        // dibujada (con corte_motivo) y cuántas quedan sin geometría visible (caja ausente del mapa o sin identificar).
        $total = 0;
        $visibles = 0;
        foreach ($avisos as $ramas) {
            foreach ($ramas as $x) {
                $total++;
                if (isset($dibujadas[(int) ($x['caja_id'] ?? 0)])) {
                    $visibles++;
                }
            }
        }
        $r['cortes'] = ['total' => $total, 'dibujados' => $visibles, 'sin_geometria' => $total - $visibles];
        if ($avisos && ! $r['motivo']) {
            $r['motivo'] = 'Hay ramas cortadas por datos incompletos: '.array_key_first($avisos);
        }
    }

    /** #2176 — sentido de la luz en las uniones de una caja (vista «Banderas»). Sin caché: se pide tras cada fusión. */
    public function pasosEnCaja(int $layerId, array $rutas = []): array
    {
        $soloPons = $rutas ? $this->ponsDeRutas($rutas) : null;

        return ['caja_id' => $layerId] + $this->ruta->pasosEnCaja($layerId, 20, 20000, $soloPons);
    }

    /**
     * #2475 — PON de OLT de las rutas encendidas (ids de lista: «hilo-N», «hilos-N.N», «zona-N», «caja-N» o el puerto).
     * Misma lectura que las rutas encendidas (`refDeRuta` del front); lo que no se entienda se ignora.
     */
    public function ponsDeRutas(array $rutas): array
    {
        $pons = [];
        foreach (array_slice($rutas, 0, 12) as $id) {
            $id = (string) $id;
            if (preg_match('/^(caja|hilo|zona)-(\d+)$/', $id, $m)) {
                [$tipo, $ref] = [$m[1], (int) $m[2]];
            } elseif (preg_match('/^hilos-(\d+(?:\.\d+)*)$/', $id, $m)) {
                [$tipo, $ref] = ['hilos', array_map('intval', explode('.', $m[1]))];
            } elseif (preg_match('/^polyline-port-(\d+)-\d+$/', $id, $m)) {
                [$tipo, $ref] = ['hilo', (int) $m[1]];
            } elseif (preg_match('/(\d+)$/', $id, $m)) {
                [$tipo, $ref] = ['puerto', (int) $m[1]];
            } else {
                continue;
            }
            $nuevos = match ($tipo) {
                'zona' => [$ref],
                'hilo' => $this->ruta->ponsDesdeHilos([$ref]),
                'hilos' => $this->ruta->ponsDesdeHilos($ref),
                'caja' => array_column($this->ruta->haciaCaja($ref)['puertos_pon'] ?? [], 'puerto_id'),
                default => $this->ruta->ponsDesdePuerto($ref),
            };
            foreach ($nuevos as $p) {
                $pons[(int) $p] = true;
            }
        }

        return array_keys($pons);
    }

    /**
     * Ruta encendida desde una caja (de abajo hacia arriba): sube hasta la OLT/PON de origen y deja la caja resaltada
     * con los clientes que alimenta. Reutiliza RutaLuzService::haciaCaja.
     */
    public function porCaja(int $layerId, bool $fresco = false): array
    {
        $k = 'mapared:ruta-encendida-caja:v5:'.$layerId;
        if ($fresco) {
            Cache::forget($k);
        }

        return Cache::remember($k, self::TTL, fn () => $this->calcularCaja($layerId));
    }

    public function calcularCaja(int $layerId): array
    {
        $r = ['caja_id' => $layerId, 'origen' => null, 'tramos' => [], 'cajas' => [], 'total_clientes' => 0, 'clientes_mapa' => [],
            'truncado' => false, 'motivo' => null, 'aviso' => RutaLuzService::AVISO];
        $h = $this->ruta->haciaCaja($layerId, self::MAX_PON);
        $r['truncado'] = (bool) $h['truncado'];
        if (! $h['puertos_pon']) {
            $r['motivo'] = $h['motivo'] ?: 'Esta caja no está conectada a ninguna OLT en el mapa, así que no hay ruta que encender.';

            return $r;
        }
        $r['motivo'] = $h['motivo'];
        $cables = $avisos = $puertos = [];
        $cajas = [$layerId => ['clientes_puerto' => 0, 'ids_puerto' => [], 'ultima' => true]];
        foreach ($h['puertos_pon'] as $pon) {
            $r['origen'] ??= $this->conSite($pon['origen'], (int) $pon['puerto_id']);
            $porId = array_column($pon['camino'], null, 'id');
            self::anotarPuertos($porId, array_keys($porId), $puertos);
            foreach ($pon['camino'] as $nd) {
                self::anotar($nd, $cables, $avisos);
                if ($nd['caja_id'] && (int) $nd['caja_id'] !== $layerId) {
                    $cajas[(int) $nd['caja_id']] ??= ['clientes_puerto' => 0, 'ids_puerto' => [], 'ultima' => false];
                }
                if ((int) ($nd['caja_id'] ?? 0) === $layerId && $nd['tipo'] === 'puerto_cliente') {
                    self::contarPuertoCliente($cajas[$layerId], $nd);
                }
            }
        }
        $r['puertos'] = $this->puertos($puertos);
        $r['tramos'] = $this->tramos($cables, $r);
        $r['cajas'] = $this->cajas($cajas);
        $r['total_clientes'] = array_sum(array_column($r['cajas'], 'clientes'));
        $r['clientes_mapa'] = $this->clientesMapa($r['cajas']);
        $r['drops_ruta'] = app(RutaDropService::class)->deRuta($r['cajas'], $r['clientes_mapa']); // #3274

        return $r;
    }

    /**
     * #2053 — puertos de equipo por los que pasa la selección (nodo y puerto de paso). «Extremo» = no le sigue otro
     * puerto de su mismo site o caja (o es el PON de origen); los demás son intermedios.
     */
    private static function anotarPuertos(array $porId, array $ids, array &$puertos): void
    {
        $conSiguiente = [];   // nodo con puerto que tiene otro puerto de su caja más abajo
        $pasos = [];          // [puerto de paso, nodo que lo sigue]
        foreach ($ids as $id) {
            $nd = $porId[$id];
            if (isset($nd['puerto_paso'])) {
                $pasos[] = [(int) $nd['puerto_paso'], $id];
            }
            if (! isset($nd['puerto_id'])) {
                continue;
            }
            for ($x = $nd['padre'] ?? null; $x !== null; $x = $porId[$x]['padre'] ?? null) {
                if (isset($porId[$x]['puerto_id']) && $porId[$x]['caja_id'] === $nd['caja_id']) {
                    $conSiguiente[$x] = true;

                    break; // los de más arriba ya los marca ese puerto
                }
            }
        }
        foreach ($ids as $id) {
            $nd = $porId[$id];
            if (isset($nd['puerto_id'])) {
                $p = (int) $nd['puerto_id'];
                $puertos[$p] = ($puertos[$p] ?? false) || $nd['tipo'] === 'olt_pon' || ! isset($conSiguiente[$id]);
            }
        }
        foreach ($pasos as [$p, $id]) {
            // el puerto de paso es del equipo anterior: es extremo si lo que le sigue ya no es un puerto de ese site
            $antes = $porId[$porId[$id]['padre'] ?? ''] ?? null;
            $sigue = isset($porId[$id]['puerto_id']) && $antes && $porId[$id]['caja_id'] === $antes['caja_id'];
            $puertos[$p] = ($puertos[$p] ?? false) || (! $sigue && ! isset($conSiguiente[$id]));
        }
    }

    /**
     * #2053 — lista para el lienzo. En un organizador, la cara delantera y la trasera de una misma posición son el
     * mismo punto de la ruta (el lienzo enseña solo una): se encienden juntas. Una sola consulta para todos.
     */
    private function puertos(array $puertos): array
    {
        if ($puertos) {
            $pares = DB::table('mapared_devices_ports as p')
                ->join('mapared_devices as d', 'd.id', '=', 'p.device_id')
                ->join('mapared_devices_ports as o', fn ($j) => $j->on('o.device_id', '=', 'p.device_id')->on('o.name', '=', 'p.name')->on('o.id', '!=', 'p.id'))
                ->where('d.type', 'organizer')->whereIn('p.id', array_keys($puertos))
                ->get(['p.id as de', 'o.id as par']);
            foreach ($pares as $x) {
                $puertos[(int) $x->par] = ($puertos[(int) $x->par] ?? false) || $puertos[(int) $x->de];
            }
            ksort($puertos);
        }
        $out = [];
        foreach ($puertos as $id => $extremo) {
            $out[] = ['id' => (int) $id, 'extremo' => (bool) $extremo];
        }

        return $out;
    }

    /** #2048 — el origen dice además en qué site está su OLT, para marcarlo en el árbol del mapa. */
    private function conSite(?array $origen, int $ponId): ?array
    {
        if ($origen === null) {
            return null;
        }
        $site = DB::table('mapared_devices_ports as p')->join('mapared_devices as d', 'd.id', '=', 'p.device_id')
            ->where('p.id', $ponId)->value('d.layer_id');

        return $origen + ['site_id' => $site ? (int) $site : null];
    }

    private function tramos(array $pedidos, array &$r): array
    {
        if (count($pedidos) > self::MAX_TRAMOS) {
            $pedidos = array_slice($pedidos, 0, self::MAX_TRAMOS);
            $r['truncado'] = true;
            $r['motivo'] = 'La ruta es muy extensa; se muestran los primeros '.self::MAX_TRAMOS.' tramos.';
        }
        $out = [];
        $capas = DB::table('mapared_layers')->whereIn('id', array_column($pedidos, 'cable_id'))->get(['id', 'text', 'coords', 'data'])->keyBy('id');
        $tamanos = $this->tamanos($capas);
        foreach ($pedidos as $pedido) {
            if (! $l = $capas[$pedido['cable_id']] ?? null) {
                continue;
            }
            $pts = self::simplificar($pedido['coords'] ?? TrazoCable::puntos($l->coords), self::TOLERANCIA);
            if (count($pts) > self::MAX_PUNTOS_TRAMO) {
                $paso = (int) ceil(count($pts) / self::MAX_PUNTOS_TRAMO);
                $ultimo = end($pts);
                $pts = array_values(array_filter($pts, fn ($k) => $k % $paso === 0, ARRAY_FILTER_USE_KEY));
                $pts[] = $ultimo;
            }
            if (count($pts) >= 2) {
                $out[] = ['layer_id' => (int) $l->id, 'etiqueta' => $l->text, 'coords' => $pts, 'hilo' => $pedido['hilo'] ?? null, 'mixto' => (bool) ($pedido['mixto'] ?? false),
                    'numero_hilos' => $tamanos[$l->id] ?? null];
            }
        }

        return $out;
    }

    /**
     * #3069 — tamaño (número de hilos) del cable de cada tramo: el del cable ligado a la capa; si no, sus hilos
     * dibujados; si no, el «FOnn» del nombre. Dos consultas por ruta, sin importar cuántos tramos. Sin dato = no sale.
     *
     * @return array<int,int> capa => hilos
     */
    private function tamanos(\Illuminate\Support\Collection $capas): array
    {
        $ids = $capas->keys()->all();
        if (! $ids) {
            return [];
        }
        $cables = DB::table('mapared_cables')->whereIn('ruta_layer_id', $ids)->orderByDesc('id')->pluck('numero_hilos', 'ruta_layer_id');
        $dibujados = DB::table('mapared_fibers')->whereIn('fiber_id', $ids)->groupBy('fiber_id')
            ->selectRaw('fiber_id, count(*) as n')->pluck('n', 'fiber_id');
        $out = [];
        foreach ($capas as $id => $capa) {
            $n = (int) ($cables[$id] ?? 0) ?: CableDeRuta::numeroHilos((int) ($dibujados[$id] ?? 0), TroncalesCercanas::nombre($capa));
            if ($n > 0) {
                $out[(int) $id] = $n;
            }
        }

        return $out;
    }

    /**
     * Cajas con su posición y el conteo de clientes (puertos de cliente + enlaces de servicio + nomenclatura).
     * #3153 — una caja de paso no aporta clientes; con `$soloCliente` solo cuenta ese, en la caja de su puerto.
     */
    private function cajas(array $cajas, ?int $soloCliente = null): array
    {
        $ids = array_keys($cajas);
        $capas = DB::table('mapared_layers')->whereIn('id', $ids)->where('type', 'marker')->get(['id', 'text', 'dialog', 'lat', 'lng'])->keyBy('id');
        $enlaces = DB::table('mapared_enlaces_servicio as e')
            ->join('mapared_devices_ports as p', 'p.id', '=', 'e.puerto_nap_id')
            ->join('mapared_devices as d', 'd.id', '=', 'p.device_id')
            ->where('e.estado', 'activo')->whereIn('d.layer_id', $ids)
            ->selectRaw('d.layer_id as caja, count(distinct e.id) as n')->groupBy('d.layer_id')->pluck('n', 'caja');
        // `nomenclatures.client_id` es el cliente (`clients.id`); el mapa lo identifica por `client_main_information.id`.
        $nomen = \Illuminate\Support\Facades\Schema::hasColumn('nomenclatures', 'mapared_layer_id')
            ? DB::table('nomenclatures as n')
                ->leftJoin('client_main_information as c', fn ($j) => $j->on('c.client_id', '=', 'n.client_id')->whereNull('c.deleted_at'))
                ->whereIn('n.mapared_layer_id', $ids)->whereNotNull('n.client_id')
                ->distinct()->get(['n.mapared_layer_id as caja', 'n.client_id', 'c.id as cmi'])->groupBy('caja')
            : collect();
        $out = [];
        foreach ($cajas as $id => $c) {
            $l = $capas[$id] ?? null;
            if (! $l || $l->lat === null) {
                continue;
            }
            $ligados = $nomen[$id] ?? collect();
            $porLiga = (int) ($enlaces[$id] ?? 0) + $ligados->unique('client_id')->count();
            $n = max((int) $c['clientes_puerto'], $porLiga);
            // #2152 — quiénes son: del mismo origen que ganó el conteo. Un puerto sin cliente o un enlace de servicio
            // (no guarda cliente) cuentan pero no se pueden identificar.
            $quienes = (int) $c['clientes_puerto'] >= $porLiga ? array_keys($c['ids_puerto'] ?? [])
                : $ligados->pluck('cmi')->filter()->map(fn ($i) => (int) $i)->unique()->values()->all();
            if (! empty($c['paso'])) {
                [$n, $quienes] = [0, []];
            } elseif ($soloCliente !== null) {
                $quienes = isset($c['ids_puerto'][$soloCliente]) ? [$soloCliente] : [];
                $n = count($quienes);
            }
            $out[] = ['id' => (int) $id, 'etiqueta' => $l->text ?: 'Caja '.$id,
                'tipo' => $l->dialog === 'site' ? 'site' : ($l->dialog === 'junction_box' ? 'caja_empalme' : 'caja_servicio'),
                'posicion' => ['lat' => (float) $l->lat, 'lng' => (float) $l->lng],
                'ultima' => (bool) $c['ultima'], 'por_paso' => ! empty($c['paso']), 'inferida' => ! empty($c['inferida']), 'clientes' => $n, 'cliente_ids' => $quienes,
                'sin_clientes_motivo' => $soloCliente === null && $n === 0 && $c['ultima'] ? 'Sin enlaces de servicio ni nomenclatura ligados a esta caja todavía.' : null];
        }

        return $out;
    }

    /** Suma un puerto de cliente a su caja y guarda quién es (si el puerto lo tiene). */
    private static function contarPuertoCliente(array &$caja, array $nodo): void
    {
        $caja['clientes_puerto']++;
        if (! empty($nodo['cliente_id'])) {
            $caja['ids_puerto'][(int) $nodo['cliente_id']] = true;
        }
    }

    /**
     * #2152 — clientes de la ruta que se pueden pintar en el mapa (con ubicación), sin repetir. Solo id y posición:
     * el nombre y la ficha los pone el árbol del mapa. Una sola consulta.
     */
    private function clientesMapa(array $cajas): array
    {
        $ids = array_values(array_unique(array_merge([], ...array_column($cajas, 'cliente_ids'))));
        if (! $ids) {
            return [];
        }
        $out = [];
        $filas = DB::table('client_main_information')->whereIn('id', $ids)->whereNull('deleted_at')
            ->where('geodata', 'like', '%,%')->orderBy('id')->get(['id', 'geodata', 'estado']);
        foreach ($filas as $f) {
            [$lat, $lng] = array_map('trim', explode(',', $f->geodata, 2));
            if (is_numeric($lat) && is_numeric($lng)) {
                $out[] = ['id' => (int) $f->id, 'lat' => (float) $lat, 'lng' => (float) $lng, 'estado' => $f->estado];
            }
        }

        return $out;
    }

    /**
     * #2186 — clientes de una ruta ya calculada que tienen ficha pero no ubicación: los mismos que cuenta el panel
     * (`cajas[].cliente_ids`) menos los pintables (`clientes_mapa`). Los contados sin ficha identificable (puerto sin
     * cliente, enlace de servicio) no se pueden listar y se informan aparte. Una sola consulta.
     */
    public function sinUbicacion(array $ruta): array
    {
        // #3033 — la caja real del cliente es la de servicio (NAP); empalmes y sites solo si no hay ninguna.
        $cajasDe = [];
        $cajasTodas = [];
        foreach ($ruta['cajas'] ?? [] as $c) {
            foreach ($c['cliente_ids'] as $id) {
                $cajasTodas[$id][] = $c['etiqueta'];
                if (($c['tipo'] ?? null) === 'caja_servicio') {
                    $cajasDe[$id][] = $c['etiqueta'];
                }
            }
        }
        foreach ($cajasTodas as $id => $et) {
            $cajasDe[$id] ??= $et;
        }
        // #3033 — etiqueta de esquina «OLT · PON n · zona» (la zona es el nombre que ya trae la ruta).
        $o = $ruta['origen'] ?? null;
        $pon = implode(' · ', array_filter([
            $o['olt'] ?? null,
            isset($o['puerto']) ? 'PON '.$o['puerto'] : null,
            $ruta['zona'] ?? null,
        ], fn ($x) => $x !== null && $x !== ''));
        $pintables = array_column($ruta['clientes_mapa'] ?? [], 'id');
        $faltan = array_values(array_diff(array_keys($cajasDe), $pintables));
        $clientes = [];
        if ($faltan) {
            $filas = DB::table('client_main_information')->whereIn('id', $faltan)->whereNull('deleted_at')
                ->orderBy('client_id')->get(['id', 'client_id', 'name', 'father_last_name', 'mother_last_name']);
            foreach ($filas as $f) {
                $clientes[] = ['numero' => (int) $f->client_id,
                    'nombre' => trim(preg_replace('/\s+/u', ' ', $f->name.' '.$f->father_last_name.' '.$f->mother_last_name)),
                    'caja' => implode(', ', array_unique($cajasDe[$f->id])), 'pon' => $pon,
                    'motivo' => 'Su ficha no tiene coordenadas'];
            }
        }
        $total = (int) ($ruta['total_clientes'] ?? 0);

        return ['total_clientes' => $total, 'con_ubicacion' => count($pintables), 'sin_ubicacion' => count($clientes),
            'sin_identificar' => max(0, $total - count($pintables) - count($clientes)), 'clientes' => $clientes];
    }

    /** Douglas–Peucker iterativo sobre [lat, lng]. */
    public static function simplificar(array $pts, float $tol): array
    {
        $n = count($pts);
        if ($n < 3) {
            return $pts;
        }
        $mantener = array_fill(0, $n, false);
        $mantener[0] = $mantener[$n - 1] = true;
        $pila = [[0, $n - 1]];
        while ($pila) {
            [$a, $b] = array_pop($pila);
            $max = 0.0;
            $idx = -1;
            for ($i = $a + 1; $i < $b; $i++) {
                $dd = self::distSegmento($pts[$i], $pts[$a], $pts[$b]);
                if ($dd > $max) {
                    $max = $dd;
                    $idx = $i;
                }
            }
            if ($idx !== -1 && $max > $tol) {
                $mantener[$idx] = true;
                $pila[] = [$a, $idx];
                $pila[] = [$idx, $b];
            }
        }
        $out = [];
        foreach ($pts as $i => $q) {
            if ($mantener[$i]) {
                $out[] = $q;
            }
        }

        return $out;
    }

    private static function distSegmento(array $p, array $a, array $b): float
    {
        $dx = $b[0] - $a[0];
        $dy = $b[1] - $a[1];
        $l2 = $dx * $dx + $dy * $dy;
        $t = $l2 > 0 ? max(0, min(1, (($p[0] - $a[0]) * $dx + ($p[1] - $a[1]) * $dy) / $l2)) : 0;

        return hypot($p[0] - ($a[0] + $t * $dx), $p[1] - ($a[1] + $t * $dy));
    }
}
