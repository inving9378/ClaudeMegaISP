<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Optica\CatalogoOptico;
use Illuminate\Support\Facades\DB;

/**
 * #1656 (luz F7) — mediciones de potencia del técnico ligadas a caja/puerto. La evaluación compara contra la
 * potencia esperada de bajada (1490 nm; PotenciaRutaService) con el umbral de LuzEsperadaVsRealService y contra la
 * sensibilidad de la ONU del CatalogoOptico. Solo ids y números: sin nombres de clientes.
 */
class MedicionesPotenciaService
{
    public const LONGITUDES_ONDA = [1490, 1550, 1310];
    /** Única longitud comparable con la esperada (bajada). */
    public const LONGITUD_BAJADA = 1490;
    public const DBM_MIN = -40;
    public const DBM_MAX = 10;
    public const LIMITE_LISTA = 50;
    public const ORIGENES = ['web', 'qr', 'app', 'orden'];

    public function __construct(private RutaLuzService $ruta, private PotenciaRutaService $potencia)
    {
    }

    /** Evaluación pura de una medición. Devuelve [diferencia|null, estado ok|desvio|sin_esperada]. */
    public static function evaluar(float $dbm, int $longitud, ?float $esperada): array
    {
        if ($esperada === null || $longitud !== self::LONGITUD_BAJADA) {
            return [null, 'sin_esperada'];
        }
        [$dif, $estado] = LuzEsperadaVsRealService::comparar($esperada, $dbm);

        return [$dif, $estado === 'ok' ? 'ok' : 'desvio'];
    }

    public static function fueraDeRango(float $dbm, ?CatalogoOptico $cat = null): bool
    {
        return $dbm < ($cat ?? new CatalogoOptico())->valor('onu_sensibilidad_dbm');
    }

    /**
     * Esperada exacta de bajada: por puerto de cliente y de la caja (primer nodo exacto de la propia caja).
     *
     * @return array{puertos:array<int,float>,caja:?float}
     */
    public function esperadas(int $layerId): array
    {
        $r = ['puertos' => [], 'caja' => null];
        $pons = $this->ruta->haciaCaja($layerId)['puertos_pon'] ?? [];
        if (! $pons) {
            return $r;
        }
        $pid = $pons[0]['puerto_id'];
        $arbol = $this->ruta->desdePuertoPon($pid);
        $porId = array_column($arbol['nodos'], null, 'id');
        foreach ($this->potencia->calcular($arbol)['nodos'] as $n) {
            $p = $n['bajada']['potencia_dbm'] ?? null;
            if ($p === null) {
                continue;
            }
            $nd = $porId[$n['id']] ?? null;
            if ($nd && $nd['tipo'] === 'puerto_cliente' && ! empty($nd['puerto_id'])) {
                $r['puertos'][(int) $nd['puerto_id']] = (float) $p;
            }
            if ($r['caja'] === null && ($n['caja_id'] ?? null) === $layerId) {
                $r['caja'] = (float) $p;
            }
        }

        return $r;
    }

    /**
     * #1660 — potencia esperada en la propia caja (primer nodo de la caja en el camino del primer PON que la alimenta),
     * exacta o con su cota, para la ficha del QR. null si no hay camino hasta un PON.
     */
    public function potenciaCaja(int $layerId): ?array
    {
        $pons = $this->ruta->haciaCaja($layerId)['puertos_pon'] ?? [];
        if (! $pons) {
            return null;
        }
        foreach ($this->potencia->desdePuertoPon((int) $pons[0]['puerto_id'])['nodos'] ?? [] as $n) {
            if (($n['caja_id'] ?? null) === $layerId) {
                return ['exacta' => (bool) ($n['exacta'] ?? false), 'bajada' => $n['bajada'] ?? null, 'supuestos' => $n['supuestos'] ?? []];
            }
        }

        return null;
    }

    /**
     * Últimas mediciones de la caja con su evaluación. #1660: con `$soloUsuario` solo las de ese usuario (el técnico
     * ve únicamente las suyas; el supervisor, todas). Quién, cuándo, caja/puerto y valor; la marca de dudosa y la
     * corrección van aparte, sin borrar nada.
     */
    public function lista(int $layerId, ?int $soloUsuario = null, ?int $yo = null): array
    {
        $q = DB::table('mapared_mediciones_potencia as m')
            ->leftJoin('users as u', 'u.id', '=', 'm.user_id')
            ->leftJoin('users as s', 's.id', '=', 'm.dudosa_por')
            ->leftJoin('mapared_devices_ports as p', 'p.id', '=', 'm.puerto_id')
            ->where('m.layer_id', $layerId);
        if ($soloUsuario !== null) {
            $q->where('m.user_id', $soloUsuario);
        }
        $filas = $q->orderByDesc('m.medido_at')->orderByDesc('m.id')->limit(self::LIMITE_LISTA)
            ->get(['m.id', 'm.user_id', 'm.puerto_id', 'p.name as puerto', 'm.dbm', 'm.longitud_onda', 'm.origen', 'm.nota', 'm.medido_at',
                'u.login_user as usuario', 'm.dudosa', 'm.dudosa_at', 'm.dudosa_motivo', 's.login_user as dudosa_por', 'm.corregida_at']);
        $esp = $filas->isEmpty() ? ['puertos' => [], 'caja' => null] : $this->esperadas($layerId);
        $cat = new CatalogoOptico();

        return $filas->map(function ($m) use ($esp, $cat, $yo) {
            $e = $m->puerto_id ? ($esp['puertos'][(int) $m->puerto_id] ?? null) : $esp['caja'];
            [$dif, $estado] = self::evaluar((float) $m->dbm, (int) $m->longitud_onda, $e);

            return ['id' => (int) $m->id, 'puerto_id' => $m->puerto_id ? (int) $m->puerto_id : null, 'puerto' => $m->puerto,
                'dbm' => (float) $m->dbm, 'longitud_onda' => (int) $m->longitud_onda, 'origen' => $m->origen, 'nota' => $m->nota,
                'medido_at' => $m->medido_at, 'usuario' => $m->usuario, 'esperada_dbm' => $e, 'diferencia_db' => $dif,
                'estado' => $estado, 'fuera_de_rango' => self::fueraDeRango((float) $m->dbm, $cat),
                'propia' => $yo !== null && (int) $m->user_id === $yo,
                'dudosa' => (bool) $m->dudosa, 'dudosa_por' => $m->dudosa_por, 'dudosa_at' => $m->dudosa_at, 'dudosa_motivo' => $m->dudosa_motivo,
                'corregida_at' => $m->corregida_at];
        })->all();
    }

    public const REVISION_POR_PAGINA = 50;
    /** Tope de filas a evaluar cuando se filtra por estado (el estado se calcula, no vive en la tabla). */
    public const REVISION_TOPE_ESTADO = 1000;
    public const ESTADOS_REVISION = ['ok', 'desvio', 'sin_esperada', 'fuera_de_rango'];

    /**
     * #1661 — panel del supervisor: mediciones de TODAS las cajas, de la más reciente a la más antigua, con caja,
     * evaluación y marca de dudosa. La esperada se calcula UNA vez por caja de la página (agrupa por layer_id).
     * Sin filtro de estado se pagina en SQL; con él se evalúan hasta REVISION_TOPE_ESTADO filas recientes y se pagina
     * en memoria (el estado no es una columna). Solo ids, login del sistema y números: nunca datos de clientes.
     *
     * @return array{datos:array,pagina:int,por_pagina:int,total:int,hay_mas:bool}
     */
    public function revision(?string $estado, ?bool $dudosa, ?string $desde, ?string $hasta, int $pagina): array
    {
        $pagina = max(1, $pagina);
        $pp = self::REVISION_POR_PAGINA;
        $q = DB::table('mapared_mediciones_potencia as m')
            ->join('mapared_layers as l', 'l.id', '=', 'm.layer_id')
            ->leftJoin('users as u', 'u.id', '=', 'm.user_id')
            ->leftJoin('users as s', 's.id', '=', 'm.dudosa_por')
            ->leftJoin('mapared_devices_ports as p', 'p.id', '=', 'm.puerto_id');
        if ($dudosa !== null) {
            $q->where('m.dudosa', $dudosa ? 1 : 0);
        }
        if ($desde) {
            $q->where('m.medido_at', '>=', $desde.' 00:00:00');
        }
        if ($hasta) {
            $q->where('m.medido_at', '<=', $hasta.' 23:59:59');
        }
        $cols = ['m.id', 'm.layer_id', 'l.text as caja', 'l.codigo_qr', 'm.puerto_id', 'p.name as puerto', 'm.dbm', 'm.longitud_onda', 'm.origen',
            'm.nota', 'm.medido_at', 'u.login_user as usuario', 'm.dudosa', 'm.dudosa_at', 'm.dudosa_motivo', 's.login_user as dudosa_por', 'm.corregida_at'];
        $q->orderByDesc('m.medido_at')->orderByDesc('m.id');
        if ($estado === null) {
            $total = (clone $q)->count();
            $filas = $q->offset(($pagina - 1) * $pp)->limit($pp)->get($cols);
        } else {
            $total = null;
            $filas = $q->limit(self::REVISION_TOPE_ESTADO)->get($cols);
        }
        $esperadas = [];
        $cat = new CatalogoOptico();
        $datos = $filas->map(function ($m) use (&$esperadas, $cat) {
            $esp = $esperadas[$m->layer_id] ??= $this->esperadas((int) $m->layer_id);
            $e = $m->puerto_id ? ($esp['puertos'][(int) $m->puerto_id] ?? null) : $esp['caja'];
            [$dif, $est] = self::evaluar((float) $m->dbm, (int) $m->longitud_onda, $e);

            return ['id' => (int) $m->id, 'caja_id' => (int) $m->layer_id, 'caja' => $m->caja, 'codigo_qr' => $m->codigo_qr,
                'puerto_id' => $m->puerto_id ? (int) $m->puerto_id : null, 'puerto' => $m->puerto,
                'dbm' => (float) $m->dbm, 'longitud_onda' => (int) $m->longitud_onda, 'origen' => $m->origen, 'nota' => $m->nota,
                'medido_at' => $m->medido_at, 'usuario' => $m->usuario, 'esperada_dbm' => $e, 'diferencia_db' => $dif,
                'estado' => $est, 'fuera_de_rango' => self::fueraDeRango((float) $m->dbm, $cat),
                'dudosa' => (bool) $m->dudosa, 'dudosa_por' => $m->dudosa_por, 'dudosa_at' => $m->dudosa_at, 'dudosa_motivo' => $m->dudosa_motivo,
                'corregida_at' => $m->corregida_at];
        });
        if ($estado !== null) {
            $datos = $datos->filter(fn ($d) => $estado === 'fuera_de_rango' ? $d['fuera_de_rango'] : $d['estado'] === $estado)->values();
            $total = $datos->count();
            $datos = $datos->slice(($pagina - 1) * $pp, $pp)->values();
        }

        return ['datos' => $datos->all(), 'pagina' => $pagina, 'por_pagina' => $pp, 'total' => (int) $total, 'hay_mas' => $pagina * $pp < $total];
    }
}
