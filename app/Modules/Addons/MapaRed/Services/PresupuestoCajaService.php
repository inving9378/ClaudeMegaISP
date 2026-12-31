<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Contracts\FuenteDatosOlt;
use App\Modules\Addons\MapaRed\Models\MapaRedHistorial;
use App\Modules\Addons\MapaRed\Optica\PresupuestoOptico;
use App\Modules\Addons\MapaRed\Support\ConflictoCaja;
use App\Modules\Addons\MapaRed\Support\TrazoCable;
use Illuminate\Support\Facades\DB;

/**
 * #1706 (Caja de servicio · S10) — presupuesto óptico de una caja: lee la ruta OLT → caja (RutaLuzService), los ajustes
 * guardados en el JSON `data` de los registros que ya existen (`data.presupuesto` del organizador, del puerto y de la troncal; la
 * potencia del puerto PON en su columna `potencia_inicial_dbm`) y los pasa al núcleo puro `PresupuestoOptico`. La potencia
 * DECLARADA es una medición de caja de `mapared_mediciones_potencia` (#1656/#1660): sin tabla paralela. Solo lectura de la
 * OLT (FuenteDatosOlt); nada se escribe fuera del Mapa de red.
 */
class PresupuestoCajaService
{
    public const HISTORIAL = 20;

    /** #3003 — metros de holgura para que una caja de empalme cuente como «de paso» y no como uno de los extremos del tramo. */
    private const TOLERANCIA_PASO_M = 1.0;

    public function __construct(private RutaLuzService $ruta, private FuenteDatosOlt $fuente)
    {
    }

    public function presupuesto(int $layerId): array
    {
        $this->caja($layerId);
        $sal = ['caja_id' => $layerId, 'longitud_onda_nm' => PresupuestoOptico::NM, 'pasos' => [], 'esperada_dbm' => null, 'declarada' => null,
            'desviacion_db' => null, 'semaforo' => null, 'historial_declarada' => [], 'alertas' => [], 'motivo' => null];
        $pon = $this->ruta->haciaCaja($layerId, 1)['puertos_pon'][0] ?? null;
        if (! $pon) {
            $sal['motivo'] = 'Ningún puerto PON alimenta esta caja: no hay ruta para el presupuesto.';

            return $sal + ['exacta' => false];
        }
        $arbol = $this->ruta->desdePuertoPon((int) $pon['puerto_id']);
        $cadena = $this->cadena($arbol['nodos'] ?? [], $layerId);
        if (! $cadena) {
            $sal['motivo'] = 'La caja no aparece en la ruta del puerto PON.';

            return $sal + ['exacta' => false];
        }
        [$ponAjuste, $ponInfo] = $this->ponAjuste((int) $pon['puerto_id']);
        $motor = new PresupuestoOptico(config('mapared.optica', []));
        $calc = $motor->calcular($cadena, ['pon' => $ponAjuste, 'organizadores' => $this->organizadores($cadena), 'troncales' => $this->troncales($cadena)]);
        $calc['pasos'] = $this->conIds($calc['pasos'] ?? [], $cadena);
        $esperada = PresupuestoOptico::esperadaEnCaja($calc, $layerId);
        $hist = $this->historial($layerId);
        $decl = $hist[0] ?? null;
        $dev = $motor->desviacion($decl['dbm'] ?? null, $esperada);
        $cat = $motor->catalogo();
        $alertas = [];
        if (in_array($dev['semaforo'], ['ambar', 'rojo'], true)) {
            $alertas[] = ['tipo' => 'desviacion', 'nivel' => $dev['semaforo'], 'mensaje' => 'La potencia declarada se desvía '.$dev['desviacion_db'].' dB de la esperada.'];
        }
        if ($decl && $decl['dbm'] < $cat->valor('onu_sensibilidad_dbm')) {
            $alertas[] = ['tipo' => 'bajo_sensibilidad', 'nivel' => 'rojo', 'mensaje' => 'La potencia declarada está por debajo de la sensibilidad de la ONU.'];
        }

        return array_merge($sal, $calc, ['pon' => $ponInfo, 'esperada_dbm' => $esperada, 'declarada' => $decl, 'desviacion_db' => $dev['desviacion_db'],
            'semaforo' => $dev['semaforo'], 'tolerancias_db' => ['verde' => $cat->valor('desviacion_verde_db'), 'ambar' => $cat->valor('desviacion_ambar_db')],
            'historial_declarada' => $hist, 'alertas' => $alertas, 'aviso' => 'Esperada = PON − pérdidas por tramo (catálogo, capturado o automático); la declarada la captura el técnico.']);
    }

    /**
     * #3421 — la MISMA cuenta de la barra (potencia real del PON, pérdidas capturadas, cajas de empalme de paso) para cada nodo
     * de una ruta ya resuelta: la usa PotenciaRutaService para que panel y barra den un solo valor. Los ajustes se leen una
     * vez para todo el árbol (sin consultas por nodo).
     *
     * @param  array<int,array>  $nodos  nodos de RutaLuzService::desdePuertoPon
     * @return array<string,array> id de nodo => resultado de PresupuestoOptico::calcular
     */
    public function bajadaDeRuta(int $puertoId, array $nodos): array
    {
        if (! $nodos) {
            return [];
        }
        $porId = array_column($nodos, null, 'id');
        $datos = $this->datosCajas($nodos);
        $ajustes = ['pon' => $this->ponAjuste($puertoId)[0], 'organizadores' => $this->organizadores($nodos), 'troncales' => $this->troncales($nodos)];
        $motor = new PresupuestoOptico(config('mapared.optica', []));
        $out = [];
        foreach ($nodos as $nd) {
            $cadena = $this->subir($porId, $nd);
            if (($cadena[0]['tipo'] ?? null) === 'olt_pon') {
                $out[$nd['id']] = $motor->calcular($this->conCajasDeEmpalme($cadena, (int) ($nd['caja_id'] ?? 0), $datos), $ajustes);
            }
        }

        return $out;
    }

    /**
     * #2087 — potencia de ENTRADA de la caja: puerto PON de la OLT menos las pérdidas de todo lo que está ANTES del primer
     * elemento del camino dentro de la caja (lo de dentro lo descuenta el cálculo de la propia caja). Sigue la misma ruta
     * que la ruta encendida (RutaLuzService con lienzo). Regla «sin dato» (#2056): si falta cualquier eslabón no se
     * estima nada. Una potencia de instalación medida en la caja gana al cálculo (que se informa igual).
     *
     * @return array{estado:string,entrada_dbm:?float,calculada_dbm:?float,motivo:?string,origen:?array,metros:?float,perdidas:array,perdida_total_db:?float}
     */
    public function entrada(int $layerId): array
    {
        $r = $this->entradaCalculada($layerId);
        $medida = DB::table('mapared_layers')->where('id', $layerId)->value('potencia_instalacion_dbm');
        if ($medida !== null && is_numeric($medida)) {
            return ['estado' => 'medida', 'entrada_dbm' => round((float) $medida, 2), 'motivo' => null] + $r;
        }

        return $r;
    }

    private function entradaCalculada(int $layerId): array
    {
        $r = ['estado' => 'sin_dato', 'entrada_dbm' => null, 'calculada_dbm' => null, 'motivo' => null, 'origen' => null,
            'metros' => null, 'perdidas' => [], 'perdida_total_db' => null];
        // por referencia: el «sin dato» conserva el origen (OLT y puerto) ya averiguado
        $sin = function (string $motivo) use (&$r): array {
            return ['motivo' => $motivo] + $r;
        };

        $hacia = $this->ruta->conLienzo()->haciaCaja($layerId, 2);
        $pons = $hacia['puertos_pon'];
        if (! $pons) {
            return $sin('Ninguna ruta completa desde una OLT llega a esta caja (falta una conexión o un corte de hilo registrado).');
        }
        if (count($pons) > 1 || $hacia['truncado']) {
            return $sin('A esta caja llega más de un puerto PON: no se puede saber cuál es su entrada.');
        }
        $puertoId = (int) $pons[0]['puerto_id'];
        $cadena = $this->cadena($pons[0]['camino'], $layerId);
        [$ajuste, $info] = $this->ponAjuste($puertoId);
        $r['origen'] = $this->origenPon($puertoId, $pons[0]['origen'] ?? [], $info);
        if (! $cadena) {
            return $sin('La caja no aparece en la ruta del puerto PON.');
        }
        $roto = collect($cadena)->first(fn ($n) => ! empty($n['sin_dato']));
        if ($roto) {
            return $sin($roto['motivo'] ?? 'El camino pasa por un empalme sin caja conocida.');
        }
        if (! isset($ajuste['dbm'])) {
            return $sin('El puerto PON no tiene potencia de salida: ni la OLT ligada la entrega ni está capturada en «Presupuesto».');
        }
        array_pop($cadena); // el primer elemento dentro de la caja: la entrada es lo que llega a él
        $calc = (new PresupuestoOptico(config('mapared.optica', [])))
            ->calcular($cadena, ['pon' => $ajuste, 'organizadores' => $this->organizadores($cadena), 'troncales' => $this->troncales($cadena)]);
        if (! $calc['exacta']) {
            $porId = array_column($cadena, null, 'id');
            $tramo = collect($calc['pasos'])->first(fn ($p) => $p['origen'] === 'sin_dato');

            return $sin($tramo
                ? 'Un tramo de la troncal'.(($e = $porId[$tramo['nodo']]['etiqueta'] ?? null) ? ' «'.$e.'»' : '').' no tiene longitud.'
                : 'Un splitter del camino no tiene relación 1:N.');
        }

        $grupos = ['fibra' => ['troncal'], 'empalmes' => ['empalme_caja', 'empalme_intermedio', 'fusion_pigtail'],
            'conectores' => ['latiguillo_olt', 'frontal_trasera', 'drop'], 'splitters' => ['splitter']];
        $perdidas = [];
        foreach ($grupos as $tipo => $conceptos) {
            $de = array_filter($calc['pasos'], fn ($p) => in_array($p['concepto'], $conceptos, true));
            $fila = ['tipo' => $tipo, 'cantidad' => count($de), 'db' => round(array_sum(array_column($de, 'perdida_db')), 2),
                'relaciones' => $tipo === 'splitters' ? array_values(array_map(fn ($p) => $p['detalle']['relacion'], $de)) : []];
            if ($tipo === 'empalmes') {
                // #2780 — fusiones del hilo: medida = capturada; sin medir = valor de catálogo (no se oculta como 0).
                $fus = array_filter($de, fn ($p) => $p['concepto'] === 'fusion_pigtail');
                $fila['fusiones_medidas'] = count(array_filter($fus, fn ($p) => $p['origen'] === 'capturado'));
                $fila['fusiones_sin_medir'] = count($fus) - $fila['fusiones_medidas'];
            }
            $perdidas[] = $fila;
        }
        $dbm = round($calc['potencia_final_dbm'], 2);
        $metros = array_sum(array_map(fn ($p) => $p['detalle']['longitud_m'] ?? 0, $calc['pasos']));

        return ['estado' => 'calculada', 'entrada_dbm' => $dbm, 'calculada_dbm' => $dbm, 'metros' => round($metros, 1),
            'perdidas' => $perdidas, 'perdida_total_db' => round($calc['perdida_total_db'], 2)] + $r;
    }

    private function origenPon(int $puertoId, array $o, array $info): array
    {
        return ['puerto_id' => $puertoId, 'olt' => $o['olt'] ?? null, 'tarjeta' => $o['tarjeta'] ?? null, 'puerto' => $o['puerto'] ?? null,
            'potencia_dbm' => $info['dbm'], 'potencia_origen' => $info['dbm'] === null ? null : $info['origen']];
    }

    // ── Escrituras (cada una con su historial) ────────────────────────────────────────────────────────────────────

    /** Potencia de salida del puerto PON (respaldo cuando la OLT no la entrega). null la quita. */
    public function capturarPon(int $portId, ?float $dbm): array
    {
        $p = DB::table('mapared_devices_ports as p')->join('mapared_devices as d', 'd.id', '=', 'p.device_id')->where('p.id', $portId)
            ->first(['p.id', 'p.type', 'p.potencia_inicial_dbm', 'd.type as dtype']);
        if (! $p || $p->dtype !== 'olt' || $p->type !== 'out') {
            throw new ConflictoCaja('El puerto no existe o no es un puerto PON de una OLT.', 404);
        }
        DB::table('mapared_devices_ports')->where('id', $portId)->update(['potencia_inicial_dbm' => $dbm, 'potencia_inicial_at' => $dbm !== null ? now() : null]);
        MapaRedHistorial::registrarEdicion('mapared_devices_ports', $portId, 'potencia_inicial_dbm', $p->potencia_inicial_dbm, $dbm);

        return ['puerto_id' => $portId, 'potencia_inicial_dbm' => $dbm];
    }

    /** Valores del organizador (ODF) del site: frontal-trasera y fusión del pigtail. null quita el valor y vuelve al del catálogo. */
    public function organizador(int $deviceId, array $v): array
    {
        $d = DB::table('mapared_devices')->where('id', $deviceId)->first(['id', 'type', 'data']);
        if (! $d || ! in_array($d->type, ['organizer', 'odf'], true)) {
            throw new ConflictoCaja('El equipo no existe o no es un organizador.', 404);
        }

        return ['dispositivo_id' => $deviceId, 'presupuesto' => $this->guardar('mapared_devices', $d, ['frontal_trasera_db', 'fusion_pigtail_db'], $v)];
    }

    /** Excepción de un puerto del organizador (gana al valor del organizador); exige motivo si trae algún valor. */
    public function excepcionPuerto(int $portId, array $v): array
    {
        $p = DB::table('mapared_devices_ports as p')->join('mapared_devices as d', 'd.id', '=', 'p.device_id')->where('p.id', $portId)
            ->first(['p.id', 'p.data', 'd.type as dtype']);
        if (! $p || ! in_array($p->dtype, ['organizer', 'odf'], true)) {
            throw new ConflictoCaja('El puerto no existe o no es de un organizador.', 404);
        }
        $trae = array_filter([$v['frontal_trasera_db'] ?? null, $v['fusion_pigtail_db'] ?? null], fn ($x) => $x !== null);
        if ($trae && trim((string) ($v['motivo'] ?? '')) === '') {
            throw new ConflictoCaja('La excepción de un puerto necesita su motivo.');
        }

        return ['puerto_id' => $portId, 'presupuesto' => $this->guardar('mapared_devices_ports', $p, ['frontal_trasera_db', 'fusion_pigtail_db', 'motivo'], $v)];
    }

    /** Troncal: longitud medida a mano (reflectómetro) y atenuación propia. null vuelve a la automática / global. */
    public function troncal(int $cableId, array $v): array
    {
        $l = DB::table('mapared_layers')->where('id', $cableId)->first(['id', 'type', 'data']);
        if (! $l || $l->type === 'marker') {
            throw new ConflictoCaja('La troncal no existe en el mapa.', 404);
        }

        return ['cable_id' => $cableId, 'presupuesto' => $this->guardar('mapared_layers', $l, ['longitud_manual_m', 'atenuacion_db_km'], $v)];
    }

    /** Potencia DECLARADA de la caja: una medición de caja (1490 nm) por la vía de mediciones, con su historial. */
    public function declarar(int $layerId, float $dbm, ?string $nota, int $userId): array
    {
        $this->caja($layerId);
        $ahora = now();
        $id = DB::table('mapared_mediciones_potencia')->insertGetId([
            'layer_id' => $layerId, 'puerto_id' => null, 'dbm' => $dbm, 'longitud_onda' => MedicionesPotenciaService::LONGITUD_BAJADA,
            'origen' => 'web', 'nota' => $nota, 'user_id' => $userId, 'medido_at' => $ahora, 'created_at' => $ahora, 'updated_at' => $ahora,
        ]);
        MapaRedHistorial::registrarCreacion('mapared_medicion_potencia', $id);

        return $this->presupuesto($layerId);
    }

    // ── Lectura ───────────────────────────────────────────────────────────────────────────────────────────────

    private function caja(int $layerId): void
    {
        if (! DB::table('mapared_layers')->where('id', $layerId)->where('type', 'marker')->exists()) {
            throw new ConflictoCaja('La caja no existe en el mapa.', 404);
        }
    }

    /** Cadena OLT → primer nodo de la caja, siguiendo `padre`. @return array<int,array> */
    private function cadena(array $nodos, int $layerId): array
    {
        $porId = array_column($nodos, null, 'id');
        $hoja = null;
        foreach ($nodos as $n) {
            if (($n['caja_id'] ?? null) === $layerId) {
                $hoja = $n;
                break;
            }
        }
        $cadena = $this->subir($porId, $hoja);

        return ($cadena[0]['tipo'] ?? null) === 'olt_pon' ? $this->conCajasDeEmpalme($cadena, $layerId, $this->datosCajas($cadena)) : [];
    }

    /** Cadena raíz → $hoja siguiendo `padre`; [] si hay un ciclo. */
    private function subir(array $porId, ?array $hoja): array
    {
        $cadena = [];
        $vistos = [];
        for ($x = $hoja; $x !== null; $x = ($x['padre'] ?? null) !== null ? ($porId[$x['padre']] ?? null) : null) {
            if (isset($vistos[$x['id']])) {
                return [];
            }
            $vistos[$x['id']] = true;
            $cadena[] = $x;
        }

        return array_reverse($cadena);
    }

    /** Capas (cables y cajas) y mufas ligadas a cada cable de los nodos: lo que necesita conCajasDeEmpalme. */
    private function datosCajas(array $nodos): array
    {
        $cables = array_values(array_unique(array_filter(array_map(fn ($n) => $n['tipo'] === 'tramo' ? (int) ($n['cable_id'] ?? 0) : 0, $nodos))));
        $cajas = array_values(array_unique(array_filter(array_map(fn ($n) => (int) ($n['caja_id'] ?? 0), $nodos))));
        $capas = DB::table('mapared_layers')->whereIn('id', array_merge($cables, $cajas))->get(['id', 'dialog', 'coords', 'lat', 'lng'])->keyBy('id');
        $ligadas = $cables ? DB::table('mapared_layers_routes as r')->join('mapared_layers as c', 'c.id', '=', 'r.layer_id')
            ->whereIn('r.route_id', $cables)->where('c.type', 'marker')->where('c.dialog', 'junction_box')
            ->get(['r.route_id', 'r.layer_id', 'c.lat', 'c.lng'])->groupBy('route_id') : collect();

        return ['capas' => $capas, 'ligadas' => $ligadas, 'paso' => new \ArrayObject()];
    }

    /**
     * #3003 — cada caja de empalme de la ruta aporta su empalme aunque el hilo no tenga una fusión registrada en ella:
     *  - «de paso»: caja ligada al cable (mapared_layers_routes) que cae DENTRO del tramo que recorre la luz, donde el
     *    hilo pasa unido consigo mismo (#2811 no genera nodo);
     *  - «entrada a equipo»: caja de empalme donde la luz entra a un equipo (el hilo se funde a la entrada del splitter).
     * Una caja que ya trae su fusión en la cadena no se repite; una caja cercana que no está ligada al cable no cuenta;
     * la caja destino no se toca (su propio cálculo la descuenta). Cada caja agregada es un nodo «empalme» con su caja,
     * así que entra con el valor de catálogo de siempre (fusion_db) a la esperada, al semáforo y a la entrada de la caja.
     */
    private function conCajasDeEmpalme(array $cadena, int $layerId, array $datos): array
    {
        ['capas' => $capas, 'ligadas' => $ligadas, 'paso' => $paso] = $datos;
        $esEmpalme = fn (?int $caja) => $caja && ($capas[$caja]->dialog ?? null) === 'junction_box';

        $hecho = [$layerId => true];
        foreach ($cadena as $n) {
            if ($n['tipo'] === 'empalme' && ! empty($n['caja_id'])) {
                $hecho[(int) $n['caja_id']] = true;
            }
        }
        $nodo = fn (int $caja, string $motivo) => ['id' => 'cp'.$caja, 'tipo' => 'empalme', 'padre' => null, 'caja_id' => $caja, 'empalme_supuesto' => $motivo];

        $out = [];
        foreach ($cadena as $i => $n) {
            $caja = isset($n['caja_id']) ? (int) $n['caja_id'] : null;
            if (! in_array($n['tipo'], ['tramo', 'empalme', 'olt_pon'], true) && $esEmpalme($caja) && ! isset($hecho[$caja])) {
                $hecho[$caja] = true;
                $out[] = $nodo($caja, 'entrada_equipo');
            }
            $out[] = $n;
            if ($n['tipo'] === 'tramo') {
                $entra = isset($cadena[$i - 1]['caja_id']) ? (int) $cadena[$i - 1]['caja_id'] : null;
                $sale = isset($cadena[$i + 1]['caja_id']) ? (int) $cadena[$i + 1]['caja_id'] : null;
                $cable = (int) ($n['cable_id'] ?? 0);
                $paso[$cable.'|'.$entra.'|'.$sale] ??= $this->cajasDePaso($capas, $ligadas->get($cable, collect()), $cable, $entra, $sale);
                foreach ($paso[$cable.'|'.$entra.'|'.$sale] as $c) {
                    if (! isset($hecho[$c])) {
                        $hecho[$c] = true;
                        $out[] = $nodo($c, 'paso');
                    }
                }
            }
        }
        foreach ($out as $k => &$n) { // la cadena es lineal: cada nodo cuelga del anterior
            $n['padre'] = $k > 0 ? $out[$k - 1]['id'] : null;
        }
        unset($n);

        return $out;
    }

    /**
     * Cajas de empalme ligadas al cable que caen estrictamente entre la caja por la que la luz entra al tramo y la caja
     * por la que sale, en orden de recorrido. Sin trazo o sin la posición de alguno de los extremos no se supone nada.
     *
     * @return array<int,int>
     */
    private function cajasDePaso(\Illuminate\Support\Collection $capas, \Illuminate\Support\Collection $ligadas, int $cable, ?int $entra, ?int $sale): array
    {
        $pts = TrazoCable::puntos($capas[$cable]->coords ?? null);
        $pos = function (?int $caja, ?object $fila = null) use ($capas, $pts): ?float {
            $c = $fila ?? ($caja ? ($capas[$caja] ?? null) : null);

            return $c && $c->lat !== null && $c->lng !== null ? TrazoCable::posicion($pts, (float) $c->lat, (float) $c->lng) : null;
        };
        if (count($pts) < 2 || $ligadas->isEmpty() || ($desde = $pos($entra)) === null || ($hasta = $pos($sale)) === null) {
            return [];
        }
        [$lo, $hi] = [min($desde, $hasta) + self::TOLERANCIA_PASO_M, max($desde, $hasta) - self::TOLERANCIA_PASO_M];
        $dentro = [];
        foreach ($ligadas->unique('layer_id') as $f) {
            $c = (int) $f->layer_id;
            if ($c !== $entra && $c !== $sale && ($p = $pos($c, $f)) !== null && $p > $lo && $p < $hi) {
                $dentro[$c] = abs($p - $desde);
            }
        }
        asort($dentro);

        return array_keys($dentro);
    }

    /** @return array{0:array,1:array} ajuste para el motor e info de origen. PON: la OLT (FuenteDatosOlt) y, si no, la capturada. */
    private function ponAjuste(int $puertoId): array
    {
        $f = DB::table('mapared_devices_ports as p')->join('mapared_devices as d', 'd.id', '=', 'p.device_id')->where('p.id', $puertoId)
            ->first(['p.name', 'p.card', 'p.potencia_inicial_dbm', 'p.potencia_inicial_at', 'd.olt_id', 'd.data']);
        $olt = null;
        if ($f && $f->olt_id) {
            try {
                $data = json_decode((string) $f->data, true);
                $slot = max(0, (int) $f->card - 1) + (is_array($data) ? (int) ($data['primera_tarjeta'] ?? 1) : 1);
                foreach ($this->fuente->puertosPon((int) $f->olt_id) as $pp) {
                    if ((int) $pp['slot'] === $slot && (int) $pp['puerto'] === (int) $f->name && isset($pp['tx_dbm']) && is_numeric($pp['tx_dbm'])) {
                        $olt = (float) $pp['tx_dbm'];
                    }
                }
            } catch (\Throwable) {
                // la capa o la OLT fallan: no se declara nada, se cae a la captura
            }
        }
        $cap = $f && $f->potencia_inicial_dbm !== null ? (float) $f->potencia_inicial_dbm : null;
        if ($olt !== null) {
            return [['dbm' => $olt, 'origen' => 'olt'], ['puerto_id' => $puertoId, 'dbm' => $olt, 'origen' => 'olt', 'capturada_dbm' => $cap]];
        }
        if ($cap !== null) {
            return [['dbm' => $cap, 'origen' => 'capturado'], ['puerto_id' => $puertoId, 'dbm' => $cap, 'origen' => 'capturado', 'capturada_at' => $f->potencia_inicial_at]];
        }

        return [[], ['puerto_id' => $puertoId, 'dbm' => null, 'origen' => 'catalogo']];
    }

    /** #1747: agrega a cada paso los ids que necesitan las capturas del site (puerto, dispositivo del organizador, cable). Solo claves nuevas. */
    private function conIds(array $pasos, array $cadena): array
    {
        $porId = array_column($cadena, null, 'id');
        $puertos = array_values(array_filter(array_map(fn ($n) => in_array($n['tipo'], ['odf', 'organizador'], true) ? ($n['puerto_id'] ?? null) : null, $cadena)));
        $devices = $puertos ? DB::table('mapared_devices_ports')->whereIn('id', $puertos)->pluck('device_id', 'id') : collect();
        foreach ($pasos as &$p) {
            $n = $porId[$p['nodo']] ?? [];
            $p['puerto_id'] = $n['puerto_id'] ?? null;
            $p['cable_id'] = $n['cable_id'] ?? null;
            $p['fibra_id'] = $n['fibra_id'] ?? null; // #3338
            $p['dispositivo_id'] = ! empty($n['puerto_id']) && isset($devices[$n['puerto_id']]) ? (int) $devices[$n['puerto_id']] : null;
        }
        unset($p);

        return $pasos;
    }

    private function organizadores(array $cadena): array
    {
        $ids = array_values(array_filter(array_map(fn ($n) => in_array($n['tipo'], ['odf', 'organizador'], true) ? ($n['puerto_id'] ?? null) : null, $cadena)));
        $out = [];
        if (! $ids) {
            return $out;
        }
        $filas = DB::table('mapared_devices_ports as p')->join('mapared_devices as d', 'd.id', '=', 'p.device_id')->whereIn('p.id', $ids)
            ->get(['p.id', 'p.name', 'p.device_id', 'p.data as pdata', 'd.data as ddata']);
        $fusiones = $this->fusionesDeHilo($filas);
        foreach ($filas as $f) {
            $out[(int) $f->id] = ['organizador' => self::ajuste($f->ddata), 'puerto' => self::ajuste($f->pdata)];
            if (isset($fusiones[(int) $f->id])) {
                $out[(int) $f->id]['hilo'] = ['fusion_pigtail_db' => $fusiones[(int) $f->id]];
            }
        }

        return $out;
    }

    /**
     * #2178 — fusión capturada del hilo colocado en cada puerto del camino: en el mismo puerto o en el del mismo nombre
     * de la otra cara (la ruta entra por un lado del organizador y el hilo se funde atrás). Una consulta para todos.
     *
     * @return array<int,float> por id de puerto del camino
     */
    private function fusionesDeHilo(\Illuminate\Support\Collection $puertos): array
    {
        if ($puertos->isEmpty()) {
            return [];
        }
        // `a.*`: antes de aplicar la migración la columna no existe y simplemente no hay capturas.
        $asig = DB::table('mapared_asignaciones_hilo as a')->join('mapared_devices_ports as p', 'p.id', '=', 'a.device_port_id')
            ->whereIn('p.device_id', $puertos->pluck('device_id')->unique())->get(['a.*', 'p.device_id', 'p.name']);
        $porPuerto = $asig->keyBy('device_port_id');
        $porNombre = $asig->keyBy(fn ($a) => $a->device_id.'|'.$a->name);
        $out = [];
        foreach ($puertos as $p) {
            $a = $porPuerto[$p->id] ?? $porNombre[$p->device_id.'|'.$p->name] ?? null;
            if ($a && ($a->perdida_fusion_db ?? null) !== null) {
                $out[(int) $p->id] = (float) $a->perdida_fusion_db;
            }
        }

        return $out;
    }

    private function troncales(array $cadena): array
    {
        $ids = array_values(array_unique(array_filter(array_map(fn ($n) => $n['tipo'] === 'tramo' ? ($n['cable_id'] ?? null) : null, $cadena))));
        $out = [];
        foreach ($ids ? DB::table('mapared_layers')->whereIn('id', $ids)->get(['id', 'data']) : [] as $l) {
            $out[(int) $l->id] = self::ajuste($l->data);
        }
        // #2787: fibra extra de las raquetas del cable (mapared_cables.ruta_layer_id = capa). Sin raquetas no se agrega nada.
        foreach ($this->reservasPorCapa(array_keys($out)) as $capa => $m) {
            $out[$capa]['reserva_m'] = $m;
        }

        return $out;
    }

    /** @return array<int,float> capa (layer_id) => metros de raquetas; vacío si no hay raquetas o falta la tabla (F1). */
    private function reservasPorCapa(array $capas): array
    {
        if (! $capas || ! \Illuminate\Support\Facades\Schema::hasTable('mapared_raquetas')) {
            return [];
        }

        return DB::table('mapared_raquetas as r')->join('mapared_cables as c', 'c.id', '=', 'r.cable_id')
            ->whereIn('c.ruta_layer_id', $capas)->groupBy('c.ruta_layer_id')
            ->selectRaw('c.ruta_layer_id as capa, SUM(r.largo_m) as metros')->pluck('metros', 'capa')
            ->map(fn ($m) => (float) $m)->filter(fn ($m) => $m > 0)->all();
    }

    /** Los ajustes de presupuesto guardados en el JSON `data` de un registro. */
    public static function ajuste(mixed $json): array
    {
        $d = is_string($json) ? json_decode($json, true) : $json;

        return is_array($d) && is_array($d['presupuesto'] ?? null) ? $d['presupuesto'] : [];
    }

    /** Últimas declaradas de la caja (mediciones de caja a 1490 nm no marcadas dudosas), la más reciente primero. */
    private function historial(int $layerId): array
    {
        return DB::table('mapared_mediciones_potencia as m')->leftJoin('users as u', 'u.id', '=', 'm.user_id')
            ->where('m.layer_id', $layerId)->whereNull('m.puerto_id')->where('m.longitud_onda', MedicionesPotenciaService::LONGITUD_BAJADA)->where('m.dudosa', 0)
            ->orderByDesc('m.medido_at')->orderByDesc('m.id')->limit(self::HISTORIAL)
            ->get(['m.id', 'm.dbm', 'm.medido_at', 'm.nota', 'u.login_user as tecnico'])
            ->map(fn ($m) => ['id' => (int) $m->id, 'dbm' => (float) $m->dbm, 'fecha' => $m->medido_at, 'tecnico' => $m->tecnico, 'nota' => $m->nota, 'origen' => 'declarado'])->all();
    }

    /** Fusiona las claves dadas (null = quitar) en data.presupuesto del registro y deja historial por campo. */
    private function guardar(string $tabla, object $fila, array $claves, array $v): array
    {
        $data = is_string($fila->data ?? null) ? (json_decode($fila->data, true) ?: []) : [];
        $pres = is_array($data['presupuesto'] ?? null) ? $data['presupuesto'] : [];
        foreach ($claves as $k) {
            if (! array_key_exists($k, $v)) {
                continue;
            }
            $antes = $pres[$k] ?? null;
            $nuevo = $v[$k];
            if ($nuevo === null || $nuevo === '') {
                unset($pres[$k]);
                $nuevo = null;
            } else {
                $pres[$k] = $k === 'motivo' ? (string) $nuevo : (float) $nuevo;
            }
            if ($antes !== $nuevo) {
                MapaRedHistorial::registrarEdicion($tabla, (int) $fila->id, 'presupuesto.'.$k, $antes, $nuevo);
            }
        }
        $data['presupuesto'] = $pres;
        if (! $pres) {
            unset($data['presupuesto']);
        }
        DB::table($tabla)->where('id', $fila->id)->update(['data' => json_encode($data)]);

        return $pres;
    }
}
