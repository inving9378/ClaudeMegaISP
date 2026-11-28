<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Nomenclatura\NumeroCaja;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * #1809 — trazabilidad de cajas (NAP) por lotes para colorear el mapa por zona PON o por puerto de salida.
 * Solo lectura. Reusa NumeroCaja (zona, #1625) y RutaLuzService::haciaCaja (OLT → tarjeta → PON → organizadores).
 * Si falta un dato NO se inventa: la caja queda «sin trazabilidad» con su motivo.
 */
class TrazabilidadCajasService
{
    public const MAX_IDS = 200;
    private const TTL_INDICE = 1800;
    private const CLAVE = 'mapared:traza-caja:indice';

    public const MOTIVO_SIN_ZONA = 'sin_zona';
    public const MOTIVO_SIN_PON = 'sin_puerto_pon';

    public function __construct(private RutaLuzService $ruta, private ?NumeroCaja $numero = null)
    {
        $this->numero ??= new NumeroCaja();
    }

    /**
     * @param int[] $ids
     * @return array{cajas: array<int, array>, resumen: array<string,int>}
     */
    public function lote(array $ids): array
    {
        $ids = array_slice(array_values(array_unique(array_map('intval', $ids))), 0, self::MAX_IDS);
        $capas = DB::table('mapared_layers')->whereIn('id', $ids)->where('type', 'marker')->get(['id', 'nombre_gen'])->keyBy('id');
        $indice = $this->indice();
        if ($indice === null) {
            return ['pendiente' => true, 'cajas' => [], 'resumen' => []];
        }
        $cajas = [];
        $resumen = ['total' => 0, 'sin_zona' => 0, 'sin_puerto_pon' => 0];
        foreach ($ids as $id) {
            $capa = $capas[$id] ?? null;
            if (! $capa) {
                continue;
            }
            $resumen['total']++;
            $p = $this->numero->reconocer($capa->nombre_gen);
            $zona = $p ? ($p['distrito'] !== '' ? $p['distrito'].'-' : '').'Z'.$p['zona'] : null;
            $pon = $indice[$id] ?? null;
            $motivos = [];
            if ($zona === null) {
                $motivos[] = self::MOTIVO_SIN_ZONA;
                $resumen['sin_zona']++;
            }
            if ($pon === null) {
                $motivos[] = self::MOTIVO_SIN_PON;
                $resumen['sin_puerto_pon']++;
            }
            $cajas[$id] = ['zona' => $zona, 'pon' => $pon, 'sin_trazabilidad' => $motivos];
        }

        return ['cajas' => $cajas, 'resumen' => $resumen];
    }

    /** Índice caja_id => primer PON que la alimenta (con su ruta). Se arma UNA vez por todos los PON y se cachea. */
    private function indice(): ?array
    {
        return Cache::get(self::CLAVE);
    }

    /** ¿Ya está armado el índice? Si no, el controlador lo arma tras responder (tarda ~1 min en frío). */
    public function indiceListo(): bool
    {
        return Cache::has(self::CLAVE);
    }

    /** Arma (con candado) el índice de todos los PON. Lo usan el controlador (afterResponse) y el comando de calentamiento. */
    public function construirIndice(): void
    {
        $lock = Cache::lock(self::CLAVE.':lock', 600);
        if (! $lock->get()) {
            return;
        }
        try {
            @set_time_limit(600);
            Cache::put(self::CLAVE, $this->armarIndice(), self::TTL_INDICE);
        } finally {
            $lock->release();
        }
    }

    private function armarIndice(): array
    {
        return (function () {
            $pons = DB::table('mapared_devices_ports as p')->join('mapared_devices as d', 'd.id', '=', 'p.device_id')
                ->where('d.type', 'olt')->where('p.type', 'out')->orderBy('p.id')->pluck('p.id');
            $idx = [];
            foreach ($pons as $pid) {
                $arbol = $this->ruta->desdePuertoPon((int) $pid);
                if (empty($arbol['origen'])) {
                    continue;
                }
                $porId = array_column($arbol['nodos'], null, 'id');
                foreach ($arbol['nodos'] as $nd) {
                    $caja = $nd['caja_id'] ?? null;
                    if (! $caja || isset($idx[$caja]) || ($nd['caja']['tipo'] ?? '') !== 'caja_servicio') {
                        continue;
                    }
                    $ruta = [];
                    for ($x = $nd['id']; $x !== null && count($ruta) < 40; $x = $porId[$x]['padre'] ?? null) {
                        $n = $porId[$x];
                        $et = $n['etiqueta'] ?? ($n['caja']['etiqueta'] ?? null);
                        if ($et && ! in_array($n['tipo'] ?? '', ['tramo', 'puerto_cliente'], true)) {
                            array_unshift($ruta, $et);
                        }
                    }
                    $idx[$caja] = [
                        'puerto_id' => (int) $pid,
                        'olt' => $arbol['origen']['olt'] ?? null,
                        'tarjeta' => $arbol['origen']['tarjeta'] ?? null,
                        'puerto' => $arbol['origen']['puerto'] ?? null,
                        'ruta' => array_slice($ruta, 0, 12),
                    ];
                }
            }

            return $idx;
        })();
    }
}
