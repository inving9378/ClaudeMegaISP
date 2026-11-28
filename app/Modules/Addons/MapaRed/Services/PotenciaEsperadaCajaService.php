<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Optica\CatalogoOptico;
use Illuminate\Support\Facades\DB;

/**
 * #1696 (S1) — potencia ESPERADA (topología + CatalogoOptico) dentro de una caja de servicio: recorre splitters y
 * cascadas sumando pérdidas. No es otro motor: la potencia que ENTRA a la caja sale de
 * PresupuestoCajaService::entrada() (#2087), y todos los valores salen de CatalogoOptico + config('mapared.optica').
 * Sin potencia de entrada no se inventa nada: los valores salen null.
 */
class PotenciaEsperadaCajaService
{
    public const DESVIACION_ALERTA_DB = 3.0;
    private const PROFUNDIDAD_MAX = 6;

    /**
     * @return array{entrada_dbm:?float,entrada:?array,salidas:array<int,array>,hilos:array<int,?float>}
     *   salidas indexadas por id de caja_salidas: ['esperado_dbm','codigo_relativo'].
     */
    public function calcular(int $layerId, ?float $entradaDbm = null, array $catalogo = []): array
    {
        $cat = new CatalogoOptico($catalogo + config('mapared.optica', []));
        $entrada = null;
        if ($entradaDbm === null) {
            $entrada = app(PresupuestoCajaService::class)->entrada($layerId);
            $entradaDbm = $entrada['entrada_dbm'];
        }
        $splitters = DB::table('mapared_devices')->where('layer_id', $layerId)->where('type', 'splitter')->get()->keyBy('id');
        $salidas = DB::table('mapared_caja_salidas')->where('layer_id', $layerId)->orderBy('salida')->get()->groupBy('splitter_id');
        $hilos = DB::table('mapared_caja_hilos')->where('layer_id', $layerId)->get();

        $res = ['entrada_dbm' => $entradaDbm, 'entrada' => $entrada, 'salidas' => [], 'hilos' => []];
        foreach ($hilos as $h) {
            $res['hilos'][$h->id] = $entradaDbm === null || $h->estado === 'corte' ? null : round($entradaDbm - (float) $h->perdida_db, 2);
        }
        foreach ($hilos->where('estado', 'split') as $h) {
            $spl = $splitters->first(fn ($s) => (json_decode($s->data ?? '{}', true)['entrada_hilo_id'] ?? null) == $h->id);
            if ($spl && $entradaDbm !== null) {
                $this->recorrer($spl, $entradaDbm - (float) $h->perdida_db, [], $splitters, $salidas, $cat, $res, 1);
            }
        }

        return $res;
    }

    private function recorrer(object $spl, float $p, array $ruta, $splitters, $salidas, CatalogoOptico $cat, array &$res, int $nivel): void
    {
        $rel = (int) (json_decode($spl->data ?? '{}', true)['relacion'] ?? 0);
        if ($rel < 2 || $nivel > self::PROFUNDIDAD_MAX) {
            return;
        }
        $p -= $cat->splitterDb($rel);
        foreach ($salidas[$spl->id] ?? [] as $s) {
            $camino = [...$ruta, (int) $s->salida];
            $sufijo = implode('.', $camino); // la nomenclatura completa la arma NomenclaturaCaja con el código de la caja
            if ($s->estado === 'cascada' && $s->hijo_splitter_id && isset($splitters[$s->hijo_splitter_id])) {
                $hijo = $splitters[$s->hijo_splitter_id];
                $fus = (float) (json_decode($hijo->data ?? '{}', true)['perdida_fusion_db'] ?? $cat->fusionDb());
                $res['salidas'][$s->id] = ['esperado_dbm' => round($p, 2), 'ruta' => $sufijo];
                $this->recorrer($hijo, $p - $fus, $camino, $splitters, $salidas, $cat, $res, $nivel + 1);
                continue;
            }
            $v = $s->estado === 'drop' ? $p - $cat->valor('drop_db') : $p;
            $res['salidas'][$s->id] = ['esperado_dbm' => round($v, 2), 'ruta' => $sufijo];
        }
    }
}
