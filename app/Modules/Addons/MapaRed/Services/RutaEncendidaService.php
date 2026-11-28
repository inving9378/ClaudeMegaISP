<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Support\TrazoCable;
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

    public function __construct(RutaLuzService $ruta)
    {
        $this->ruta = $ruta->conLienzo();
    }

    public static function claveCache(int $puertoId): string
    {
        return 'mapared:ruta-encendida:v2:'.$puertoId;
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
            'El puerto llega a una OLT, pero no se encontró un camino dibujado hacia abajo desde él.');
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
        $k = 'mapared:ruta-encendida-hilo:v2:'.implode(',', $ids);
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
    private function armar(array $r, array $pons, string $que, \Closure $objetivosDe, string $sinCamino): array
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
        foreach ($pons as $ponId) {
            $arbol = $this->ruta->desdePuertoPon($ponId);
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
            foreach ($sel as $id => $_) {
                $nd = $porId[$id];
                self::anotar($nd, $cables, $avisos);
                if ($nd['caja_id']) {
                    $cajas[(int) $nd['caja_id']] ??= ['clientes_puerto' => 0, 'ids_puerto' => [], 'ultima' => false];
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
        if (! $cables && ! $cajas) {
            $r['motivo'] = $sinCamino;

            return $r;
        }
        $r['puertos'] = $this->puertos($puertos);
        $r['tramos'] = $this->tramos($cables, $r);
        $r['cajas'] = $this->cajas($cajas);
        $r['total_clientes'] = array_sum(array_column($r['cajas'], 'clientes'));
        $r['clientes_mapa'] = $this->clientesMapa($r['cajas']);
        self::avisar($r, $avisos);

        return $r;
    }

    /** #2051 — de un nodo del árbol: el tramo a dibujar (un cable cortado se dibuja por segmento) o la rama sin dato. */
    private static function anotar(array $nd, array &$cables, array &$avisos): void
    {
        if (! empty($nd['sin_dato']) && isset($nd['motivo'])) {
            $avisos[$nd['motivo']][($nd['fibra_id'] ?? '').'|'.($nd['caja_aviso_id'] ?? '').'|'.$nd['padre']] = true;
        } elseif ($nd['tipo'] === 'tramo' && ! empty($nd['cable_id'])) {
            $cortado = ! empty($nd['segmento_cortado']);
            $cables[$nd['cable_id'].($cortado ? ':'.$nd['segmento'] : '')] = [
                'cable_id' => (int) $nd['cable_id'], 'coords' => $cortado ? $nd['recorte']['coords'] : null,
            ];
        }
    }

    private static function avisar(array &$r, array $avisos): void
    {
        foreach ($avisos as $motivo => $ramas) {
            $r['avisos'][] = ['motivo' => $motivo, 'ramas' => count($ramas)];
        }
        if ($avisos && ! $r['motivo']) {
            $r['motivo'] = 'Hay ramas cortadas por datos incompletos: '.array_key_first($avisos);
        }
    }

    /** #2176 — sentido de la luz en las uniones de una caja (vista «Banderas»). Sin caché: se pide tras cada fusión. */
    public function pasosEnCaja(int $layerId): array
    {
        return ['caja_id' => $layerId] + $this->ruta->pasosEnCaja($layerId);
    }

    /**
     * Ruta encendida desde una caja (de abajo hacia arriba): sube hasta la OLT/PON de origen y deja la caja resaltada
     * con los clientes que alimenta. Reutiliza RutaLuzService::haciaCaja.
     */
    public function porCaja(int $layerId, bool $fresco = false): array
    {
        $k = 'mapared:ruta-encendida-caja:v2:'.$layerId;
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
        $capas = DB::table('mapared_layers')->whereIn('id', array_column($pedidos, 'cable_id'))->get(['id', 'text', 'coords'])->keyBy('id');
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
                $out[] = ['layer_id' => (int) $l->id, 'etiqueta' => $l->text, 'coords' => $pts];
            }
        }

        return $out;
    }

    /** Cajas con su posición y el conteo de clientes (puertos de cliente + enlaces de servicio + nomenclatura). */
    private function cajas(array $cajas): array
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
            $out[] = ['id' => (int) $id, 'etiqueta' => $l->text ?: 'Caja '.$id,
                'tipo' => $l->dialog === 'site' ? 'site' : ($l->dialog === 'junction_box' ? 'caja_empalme' : 'caja_servicio'),
                'posicion' => ['lat' => (float) $l->lat, 'lng' => (float) $l->lng],
                'ultima' => (bool) $c['ultima'], 'clientes' => $n, 'cliente_ids' => $quienes,
                'sin_clientes_motivo' => $n === 0 && $c['ultima'] ? 'Sin enlaces de servicio ni nomenclatura ligados a esta caja todavía.' : null];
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
            ->where('geodata', 'like', '%,%')->orderBy('id')->get(['id', 'geodata']);
        foreach ($filas as $f) {
            [$lat, $lng] = array_map('trim', explode(',', $f->geodata, 2));
            if (is_numeric($lat) && is_numeric($lng)) {
                $out[] = ['id' => (int) $f->id, 'lat' => (float) $lat, 'lng' => (float) $lng];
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
        $cajasDe = [];
        foreach ($ruta['cajas'] ?? [] as $c) {
            foreach ($c['cliente_ids'] as $id) {
                $cajasDe[$id][] = $c['etiqueta'];
            }
        }
        $pintables = array_column($ruta['clientes_mapa'] ?? [], 'id');
        $faltan = array_values(array_diff(array_keys($cajasDe), $pintables));
        $clientes = [];
        if ($faltan) {
            $filas = DB::table('client_main_information')->whereIn('id', $faltan)->whereNull('deleted_at')
                ->orderBy('client_id')->get(['id', 'client_id', 'name', 'father_last_name', 'mother_last_name']);
            foreach ($filas as $f) {
                $clientes[] = ['numero' => (int) $f->client_id,
                    'nombre' => trim(preg_replace('/\s+/u', ' ', $f->name.' '.$f->father_last_name.' '.$f->mother_last_name)),
                    'caja' => implode(', ', array_unique($cajasDe[$f->id]))];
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
