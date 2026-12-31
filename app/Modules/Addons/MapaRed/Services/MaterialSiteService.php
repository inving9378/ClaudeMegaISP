<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Support\TipoConector;
use App\Modules\Addons\MapaRed\Models\MapaRedCuarto;
use App\Modules\Addons\MapaRed\Models\MapaRedDevice;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use App\Modules\Addons\MapaRed\Models\MapaRedFiber;
use Illuminate\Support\Facades\DB;

/**
 * #1402 (M-S6) — material del proyecto de un site: qué hace falta para construir las conexiones
 * dibujadas y su costo estimado, con el catálogo de precios editable (mapared_material_precios).
 *
 * Reglas (sin precio no se inventa: «sin precio» y fuera del total):
 *  - conexión puerto↔puerto: 1 latiguillo + 1 conector por extremo según el tipo del puerto;
 *  - conexión fibra↔puerto: 1 pigtail + 1 empalme + el conector del puerto;
 *  - conexión fibra↔fibra: 1 empalme;
 *  - transceiver: 1 por puerto conectado que lo declare;
 *  - metros: largo de la ruta (data.longitud_m si existe; si no, distancia en el lienzo × escala del
 *    cuarto) + holgura del cuarto por conexión + merma; sin escala ni largo cuenta 0 y se avisa;
 *  - rack y canalización: 1 organizador por equipo «organizer» y rejilla por metro de cable; con las rejillas
 *    ocultas (`mapared.rejillas_visibles` apagado, #2044) esa línea no se lista ni suma.
 * Todo se lee en pocas consultas (sin N+1) y nunca falla por faltar rutas o precios.
 */
class MaterialSiteService
{
    public const CONECTORES = ['SC/APC' => 'conector_sc_apc', 'SC/UPC' => 'conector_sc_upc', 'LC/APC' => 'conector_lc_apc', 'LC/UPC' => 'conector_lc_upc'];

    public function ajustes(): array
    {
        $a = DB::table('mapared_material_ajustes')->orderBy('id')->first();

        return ['iva_pct' => (float) ($a->iva_pct ?? 16), 'merma_pct' => (float) ($a->merma_pct ?? 5)];
    }

    public function calcular(int $siteId): array
    {
        $ajustes = $this->ajustes();
        $precios = DB::table('mapared_material_precios')->orderBy('id')->get()->keyBy('clave');
        if (! config('mapared.rejillas_visibles')) {
            $precios->forget('rejilla_m'); // #2044: no se compra lo que no se usa
        }
        $cuarto = MapaRedCuarto::where('layer_id', $siteId)->first();
        $escala = $cuarto?->metros_por_px ?: null;
        $holgura = $cuarto ? (float) $cuarto->holgura_m : 1.0;
        $merma = 1 + $ajustes['merma_pct'] / 100;

        $equipos = MapaRedDevice::where('layer_id', $siteId)->get(['id', 'name', 'type', 'parent_id', 'position_x', 'position_y'])->keyBy('id');
        $conexiones = DB::table('mapared_devices_ports_connections')->where('layer_id', $siteId)->get();
        $rutas = DB::table('mapared_layers_routes')->where('layer_id', $siteId)->get(['id', 'position_x', 'position_y'])->keyBy('id');

        $tipoPuerto = MapaRedDevicePort::class;
        $tipoFibra = MapaRedFiber::class;
        $idsPuertos = [];
        foreach ($conexiones as $c) {
            foreach ([['from_type', 'from_id'], ['to_type', 'to_id']] as [$t, $i]) {
                if ($c->$t === $tipoPuerto) {
                    $idsPuertos[] = $c->$i;
                }
            }
        }
        $puertos = $idsPuertos ? MapaRedDevicePort::whereIn('id', array_unique($idsPuertos))->get(['id', 'device_id', 'conector_tipo', 'transceiver', 'type', 'transfer', 'name'])->keyBy('id') : collect();

        $buckets = ['comunes' => $this->vacio()];
        $porEquipo = [];
        $totalMetros = 0.0;
        $sinLargo = 0;
        $conectados = [];
        $puertosConFibra = [];
        $idsConexiones = $conexiones->pluck('id')->flip();

        foreach ($conexiones as $c) {
            $extremos = [];
            foreach ([['from_type', 'from_id', 'from_route_id'], ['to_type', 'to_id', 'to_route_id']] as [$t, $i, $r]) {
                $extremos[] = $c->$t === $tipoPuerto
                    ? ['puerto' => $puertos->get($c->$i), 'ruta' => null]
                    : ['puerto' => null, 'ruta' => $rutas->get($c->$r)];
            }
            $nPuertos = count(array_filter($extremos, fn ($e) => $e['puerto']));
            $fibras = count(array_filter([$c->from_type, $c->to_type], fn ($t) => $t === $tipoFibra));

            // Rack al que se carga: el del primer equipo que participa; si no hay, «comunes».
            $equipoIds = array_values(array_filter(array_map(fn ($e) => $e['puerto']?->device_id, $extremos)));
            $rackId = null;
            foreach ($equipoIds as $eid) {
                $d = $equipos->get($eid);
                if ($d) {
                    $rackId = $d->type === 'rack' ? $d->id : ($d->parent_id && $equipos->has($d->parent_id) ? $d->parent_id : null);
                    if ($rackId) {
                        break;
                    }
                }
            }
            $b = $rackId ? "rack:$rackId" : 'comunes';
            $buckets[$b] ??= $this->vacio();

            $b0 = &$buckets[$b];
            $b0['conexiones']++;
            if ($nPuertos === 2) {
                $b0['q']['latiguillo']++;
            }
            if ($fibras === 1 && $nPuertos === 1) {
                $b0['q']['pigtail']++;
                foreach ($extremos as $e) {
                    if ($e['puerto']) {
                        $puertosConFibra[$e['puerto']->id] = true;
                    }
                }
            }
            if ($fibras >= 1) {
                $b0['q']['empalme']++;
            }
            foreach ($extremos as $e) {
                if (! $e['puerto']) {
                    continue;
                }
                $p = $e['puerto'];
                $clave = self::CONECTORES[$this->normalizaConector($p->conector_tipo)] ?? null;
                if ($clave) {
                    $b0['q'][$clave]++;
                    $b0['conectores']++;
                } else {
                    // #2721 (opción A): un puerto óptico sin dato hereda la forma (SC; LC en switch/router) y APC,
                    // igual que el dibujo y TipoConector::aplicar. No escribe en BD; sigue contando como «sin tipo»
                    // para que el estimado quede marcado incompleto y se invite a capturarlo.
                    $tipoEq = $equipos->get($p->device_id)?->type;
                    if (TipoConector::esOptico($tipoEq, $p->type, $p->transfer, (string) $p->name)) {
                        $forma = in_array($tipoEq, ['switch', 'router'], true) ? 'LC/APC' : 'SC/APC';
                        $clave = self::CONECTORES[$forma];
                        $b0['q'][$clave]++;
                        $b0['conectores']++;
                        $b0['supuestos']++;
                    }
                    $b0['sin_tipo']++;
                }
                if (! isset($conectados[$p->id]) && $this->tieneTransceiver($p->transceiver)) {
                    $b0['q']['transceiver']++;
                }
                $conectados[$p->id] = true;
                $porEquipo[$p->device_id]['conexiones'] = ($porEquipo[$p->device_id]['conexiones'] ?? 0) + 1;
                $porEquipo[$p->device_id]['conectores'] = ($porEquipo[$p->device_id]['conectores'] ?? 0) + ($clave ? 1 : 0);
            }

            $largo = $this->largo($c, $extremos, $equipos, $escala);
            if ($largo === null) {
                $sinLargo++;
                $largo = 0.0;
            } else {
                $largo = ($largo + $holgura) * $merma;
            }
            $b0['q']['cable_m'] += $largo;
            $b0['q']['rejilla_m'] += $largo;
            $totalMetros += $largo;
            unset($b0);
        }

        // #1533 (M-S8 F4a) — un empalme y un pigtail por hilo terminado en un puerto de ODF (asignación F1),
        // sin duplicar los que ya contó una conexión fibra↔puerto. Largo de ruta = largo_px × escala + holgura, × merma.
        $term = ['hilos' => 0, 'empalmes' => 0, 'pigtails' => 0, 'metros_ruta' => 0.0, 'sin_largo' => 0];
        $asignaciones = DB::table('mapared_asignaciones_hilo')->where('layer_id', $siteId)->get(['hilo_id', 'device_port_id', 'ruta_connection_id', 'largo_px']);
        $devPuertos = $asignaciones->isEmpty() ? collect() : DB::table('mapared_devices_ports')->whereIn('id', $asignaciones->pluck('device_port_id'))->pluck('device_id', 'id');
        foreach ($asignaciones->unique('hilo_id') as $a) {
            if (isset($puertosConFibra[$a->device_port_id])) {
                continue;
            }
            $d = $equipos->get($devPuertos[$a->device_port_id] ?? 0);
            $rackId = $d ? ($d->type === 'rack' ? $d->id : ($d->parent_id && $equipos->has($d->parent_id) ? $d->parent_id : null)) : null;
            $b = $rackId ? "rack:$rackId" : 'comunes';
            $buckets[$b] ??= $this->vacio();
            $buckets[$b]['q']['pigtail']++;
            $buckets[$b]['q']['empalme']++;
            $term['hilos']++;
            $term['empalmes']++;
            $term['pigtails']++;
            if ($escala && $a->largo_px) {
                $m = ((float) $a->largo_px * $escala + $holgura) * $merma;
                $term['metros_ruta'] += $m;
                if (! isset($idsConexiones[$a->ruta_connection_id])) { // si la conexión ya está en el lienzo, sus metros ya cuentan
                    $buckets[$b]['q']['cable_m'] += $m;
                    $buckets[$b]['q']['rejilla_m'] += $m;
                    $totalMetros += $m;
                }
            } else {
                $term['sin_largo']++;
            }
        }
        $term['metros_ruta'] = round($term['metros_ruta'], 2);

        foreach ($equipos as $d) {
            if ($d->type === 'organizer') {
                $b = $d->parent_id && $equipos->has($d->parent_id) ? 'rack:' . $d->parent_id : 'comunes';
                $buckets[$b] ??= $this->vacio();
                $buckets[$b]['q']['organizador']++;
            }
        }

        $total = $this->vacio();
        foreach ($buckets as $b) {
            foreach ($b['q'] as $k => $v) {
                $total['q'][$k] += $v;
            }
            foreach (['conexiones', 'conectores', 'sin_tipo', 'supuestos'] as $k) {
                $total[$k] += $b[$k];
            }
        }

        $lineas = [];
        $subtotal = 0.0;
        foreach ($precios as $clave => $p) {
            $cant = round($total['q'][$clave] ?? 0, 2);
            $sub = $this->importe($cant, $p);
            $subtotal += $sub ?? 0;
            $lineas[] = [
                'clave' => $clave, 'concepto' => $p->concepto, 'categoria' => $p->categoria, 'unidad' => $p->unidad,
                'cantidad' => $cant, 'precio_unitario' => $p->precio_unitario === null ? null : (float) $p->precio_unitario,
                'vigente' => (bool) $p->vigente, 'sin_precio' => $sub === null, 'subtotal' => $sub,
            ];
        }

        $porCategoria = [];
        foreach ($lineas as $l) {
            $porCategoria[$l['categoria']] = round(($porCategoria[$l['categoria']] ?? 0) + ($l['subtotal'] ?? 0), 2);
        }

        // #2706: mismo nombre y orden que la pestaña Información (racks por id; el genérico «Rack» se numera
        // «Rack 1», «Rack 2»… por su posición entre TODOS los racks del site) y «Comunes» al final.
        $nombresRack = [];
        foreach ($equipos->where('type', 'rack')->sortKeys()->values() as $i => $r) {
            $n = trim((string) $r->name);
            // #2772: un rack sin nombre propio se rotula con su id; el genérico «Rack» sigue numerándose por posición.
            $nombresRack[$r->id] = $n === '' ? "Rack sin nombre (#{$r->id})" : (mb_strtolower($n) === 'rack' ? 'Rack ' . ($i + 1) : $n);
        }
        $orden = array_flip(array_map(fn ($id) => "rack:$id", array_keys($nombresRack)));
        uksort($buckets, fn ($a, $b) => ($orden[$a] ?? PHP_INT_MAX) <=> ($orden[$b] ?? PHP_INT_MAX));

        $racks = [];
        foreach ($buckets as $nombre => $b) {
            $costo = 0.0;
            foreach ($b['q'] as $k => $v) {
                $costo += $this->importe($v, $precios->get($k)) ?? 0;
            }
            $etq = $nombre === 'comunes' ? 'Comunes' : ($nombresRack[(int) substr($nombre, 5)] ?? 'Rack');
            $racks[] = ['clave' => $nombre, 'nombre' => $etq, 'conexiones' => $b['conexiones'], 'costo' => round($costo, 2)];
        }

        $equiposOut = [];
        foreach ($porEquipo as $id => $v) {
            $equiposOut[] = ['id' => (int) $id, 'nombre' => $equipos->get($id)->name ?? 'Equipo'] + $v;
        }

        $subtotal = round($subtotal, 2);
        $iva = round($subtotal * $ajustes['iva_pct'] / 100, 2);

        return [
            'site_id' => $siteId,
            'ajustes' => $ajustes,
            'kpis' => [
                'conexiones' => $total['conexiones'],
                'metros' => round($totalMetros, 2),
                'conectores' => $total['conectores'],
                'total_con_iva' => round($subtotal + $iva, 2),
            ],
            'conectores_por_tipo' => array_map(fn ($clave) => (int) round($total['q'][$clave], 0), self::CONECTORES),
            'lineas' => $lineas,
            'por_categoria' => $porCategoria,
            'subtotal' => $subtotal,
            'iva' => $iva,
            'total' => round($subtotal + $iva, 2),
            // #2706: con extremos sin tipo de conector faltan conectores en el total → no es cifra firme.
            'estimado_incompleto' => $total['sin_tipo'] > 0,
            'terminaciones_odf' => $term,
            'por_rack' => $racks,
            'por_equipo' => $equiposOut,
            'avisos' => [
                'conexiones_sin_largo' => $sinLargo,
                'puertos_sin_tipo_conector' => $total['sin_tipo'],
                'puertos_tipo_supuesto' => $total['supuestos'],
                'conceptos_sin_precio' => count(array_filter($lineas, fn ($l) => $l['sin_precio'] && $l['cantidad'] > 0)),
                'sin_escala_cuarto' => $escala === null,
            ],
        ];
    }

    private function vacio(): array
    {
        $q = array_fill_keys(['pigtail', 'empalme', 'latiguillo', 'cable_m', 'transceiver', 'organizador', 'rejilla_m'], 0);
        foreach (self::CONECTORES as $clave) {
            $q[$clave] = 0;
        }

        return ['q' => $q, 'conexiones' => 0, 'conectores' => 0, 'sin_tipo' => 0, 'supuestos' => 0];
    }

    private function importe(float|int $cantidad, ?object $precio): ?float
    {
        if (! $precio || ! $precio->vigente || $precio->precio_unitario === null) {
            return null;
        }

        return round($cantidad * (float) $precio->precio_unitario, 2);
    }

    private function normalizaConector(?string $t): string
    {
        // #3062: «SC/APC/DUAL» cuenta como su conector base (SC/APC).
        return preg_replace('#/DUAL$#', '', strtoupper(str_replace([' ', '-', '_'], ['', '/', '/'], trim((string) $t))));
    }

    private function tieneTransceiver($t): bool
    {
        return $t !== null && ! in_array(strtolower(trim((string) $t)), ['', '0', 'no', 'ninguno', 'none', 'false', 'vacio'], true);
    }

    /** Largo en metros sin holgura ni merma; null si no se puede saber. */
    private function largo(object $c, array $extremos, $equipos, ?float $escala): ?float
    {
        $data = is_string($c->data) ? json_decode($c->data, true) : (array) $c->data;
        $m = $data['longitud_m'] ?? $data['length_m'] ?? null;
        if (is_numeric($m) && $m >= 0) {
            return (float) $m;
        }
        if (! $escala) {
            return null;
        }
        $pts = [];
        foreach ($extremos as $e) {
            if ($e['puerto']) {
                $d = $equipos->get($e['puerto']->device_id);
                if ($d && $d->parent_id && $equipos->has($d->parent_id)) {
                    $d = $equipos->get($d->parent_id);
                }
                $pts[] = $d ? [$d->position_x, $d->position_y] : null;
            } else {
                $pts[] = $e['ruta'] ? [$e['ruta']->position_x, $e['ruta']->position_y] : null;
            }
        }
        if (in_array(null, $pts, true)) {
            return null;
        }

        return hypot($pts[0][0] - $pts[1][0], $pts[0][1] - $pts[1][1]) * $escala;
    }
}
