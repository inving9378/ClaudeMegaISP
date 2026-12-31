<?php

namespace App\Modules\Addons\MapaRed\Support;

use App\Modules\Addons\MapaRed\Models\MapaRedDevice;
use App\Modules\Addons\MapaRed\Models\MapaRedFiber;
use App\Modules\Addons\MapaRed\Models\MapaRedHistorial;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Models\MapaRedSiteEntrada;
use Illuminate\Support\Facades\DB;

/**
 * #1680 (E3) — plan de entradas al ODF por la parte trasera: liga una entrada del site con su troncal y un ODF destino,
 * con el rango de hilos y el desfase (puerto = desfase + hilo). Se guarda en `mapared_devices.data.entradas_odf`
 * (sin migración, ver docs/mapared/entradas-site-odf.md §2). El hilo real sale de `mapared_fibers` (fuente única,
 * ratificada en #1597): el plan solo guarda `troncal_layer_id`, `hilos` y `desfase`, nunca copia hilos.
 * Solo toca el JSON del ODF: no renumera puertos ni toca conexiones o asignaciones existentes.
 */
class EntradasOdfPlan
{
    public const TIPOS_ODF = ['organizer', 'odf'];

    /** @return array<int,array<string,mixed>> el plan normalizado tal como está guardado. */
    public static function leer(MapaRedDevice $odf): array
    {
        $plan = is_array($odf->data['entradas_odf'] ?? null) ? $odf->data['entradas_odf'] : [];

        return array_values(array_map(fn ($t) => self::normalizar((array) $t), $plan));
    }

    /** @return array{plan: array, total_puertos: int, rangos: array} */
    public static function resumen(MapaRedDevice $odf): array
    {
        $plan = self::leer($odf);

        return ['plan' => $plan, 'total_puertos' => self::totalPuertos($odf), 'rangos' => array_map(fn ($t) => self::rango($t), $plan)];
    }

    /**
     * Valida y guarda el plan completo del ODF (reemplaza la lista). Lanza EntradasOdfPlanException (409 choque, 422 datos).
     *
     * @param array<int,array<string,mixed>> $items
     */
    public static function guardar(MapaRedDevice $odf, int $site, array $items): array
    {
        $plan = array_map(fn ($t) => self::normalizar((array) $t), $items);
        self::validar($odf, $site, $plan);

        DB::transaction(function () use ($odf, $plan) {
            $fresco = MapaRedDevice::lockForUpdate()->findOrFail($odf->id);
            $data = is_array($fresco->data) ? $fresco->data : [];
            $antes = $data['entradas_odf'] ?? null;
            $data['entradas_odf'] = $plan;
            $fresco->data = $data;
            $fresco->save();
            MapaRedHistorial::registrarEdicion(MapaRedDevice::class, (int) $fresco->id, 'data.entradas_odf', $antes, $plan);
        });

        return self::resumen($odf->refresh());
    }

    public static function normalizar(array $t): array
    {
        $entero = static fn ($v) => is_numeric($v) ? (int) floor((float) $v) : null;

        return [
            'entrada_id' => $entero($t['entrada_id'] ?? null),
            'troncal_layer_id' => $entero($t['troncal_layer_id'] ?? null),
            'etiqueta' => isset($t['etiqueta']) ? mb_substr(trim((string) $t['etiqueta']), 0, 120) : '',
            'hilos' => $entero($t['hilos'] ?? null),
            'desfase' => $entero($t['desfase'] ?? 0) ?? 0,
        ];
    }

    /** Primer y último puerto que ocupa la troncal (puerto = desfase + hilo). */
    public static function rango(array $t): array
    {
        $d = (int) ($t['desfase'] ?? 0);

        return ['desde' => $d + 1, 'hasta' => $d + (int) ($t['hilos'] ?? 0)];
    }

    public static function totalPuertos(MapaRedDevice $odf): int
    {
        return (int) DB::table('mapared_devices_ports')->where('device_id', $odf->id)->count();
    }

    /** Cuántos hilos tiene la troncal (capa del cable) en `mapared_fibers`. */
    public static function hilosDeTroncal(int $layerId): int
    {
        return (int) MapaRedFiber::where('fiber_id', $layerId)->count();
    }

    /**
     * Troncales con buffer incompleto (#1687): cada buffer ocupa su propia fila de `columnas` puertos, así que un
     * buffer con menos hilos deja huecos en vez de correr los hilos siguientes. Puerto = desfase + (orden del buffer)
     * × columnas + número del hilo en su buffer. Función pura sobre filas [buffer, number].
     *
     * @param array<int,array{buffer:int|string,number:int|string}> $fibras
     * @return array{puertos: array<int,array{buffer:int,number:int,puerto:int}>, hasta: int, incompleto: bool}
     */
    public static function puertosPorBuffer(array $fibras, int $desfase = 0, int $columnas = 12): array
    {
        $buffers = array_values(array_unique(array_map(fn ($f) => (int) $f['buffer'], $fibras)));
        sort($buffers);
        $orden = array_flip($buffers);
        $cuenta = array_count_values(array_map(fn ($f) => (int) $f['buffer'], $fibras));
        $puertos = [];
        $hasta = $desfase;
        foreach ($fibras as $f) {
            $b = (int) $f['buffer'];
            $n = (int) $f['number'];
            $puerto = $desfase + $orden[$b] * $columnas + $n;
            $puertos[] = ['buffer' => $b, 'number' => $n, 'puerto' => $puerto];
            $hasta = max($hasta, $puerto);
        }
        usort($puertos, fn ($a, $b) => $a['puerto'] <=> $b['puerto']);

        return ['puertos' => $puertos, 'hasta' => $hasta, 'incompleto' => (bool) array_filter($cuenta, fn ($c) => $c < $columnas)];
    }

    /** Lo mismo desde `mapared_fibers` de una troncal (fuente única del hilo). */
    public static function puertosDeTroncal(int $layerId, int $desfase = 0, int $columnas = 12): array
    {
        $fibras = MapaRedFiber::where('fiber_id', $layerId)->get(['buffer', 'number'])->map(fn ($f) => ['buffer' => $f->buffer, 'number' => $f->number])->all();

        return self::puertosPorBuffer($fibras, $desfase, $columnas);
    }

    private static function validar(MapaRedDevice $odf, int $site, array $plan): void
    {
        $total = self::totalPuertos($odf);
        $entradas = MapaRedSiteEntrada::where('layer_id', $site)->pluck('nombre', 'id');
        $vistas = [];
        $ocupados = [];   // puerto => etiqueta

        foreach ($plan as $i => $t) {
            $nombre = $t['etiqueta'] !== '' ? $t['etiqueta'] : 'Troncal ' . ($i + 1);
            if ($t['hilos'] === null || $t['hilos'] < 1) {
                throw new EntradasOdfPlanException("«{$nombre}»: los hilos deben ser un entero de 1 o más.", 422);
            }
            if ($t['desfase'] < 0) {
                throw new EntradasOdfPlanException("«{$nombre}»: el desfase no puede ser negativo.", 422);
            }
            if ($t['entrada_id'] === null || ! $entradas->has($t['entrada_id'])) {
                throw new EntradasOdfPlanException("«{$nombre}»: la entrada no existe en este site.", 422);
            }
            if (isset($vistas[$t['entrada_id']])) {
                throw new EntradasOdfPlanException("«{$nombre}»: la entrada ya está ligada en este ODF.", 422);
            }
            $vistas[$t['entrada_id']] = true;

            if ($t['troncal_layer_id'] !== null) {
                if (! MapaRedLayer::whereKey($t['troncal_layer_id'])->exists()) {
                    throw new EntradasOdfPlanException("«{$nombre}»: la troncal no existe.", 422);
                }
                $tiene = self::hilosDeTroncal($t['troncal_layer_id']);
                if ($t['hilos'] > $tiene) {
                    throw new EntradasOdfPlanException("«{$nombre}»: pide {$t['hilos']} hilos y la troncal tiene {$tiene}.", 422);
                }
            }

            $r = self::rango($t);
            if ($r['hasta'] > $total) {
                throw new EntradasOdfPlanException("«{$nombre}»: termina en el puerto {$r['hasta']} y el ODF solo tiene {$total}.", 422);
            }
            for ($p = $r['desde']; $p <= $r['hasta']; $p++) {
                if (isset($ocupados[$p])) {
                    throw new EntradasOdfPlanException("«{$nombre}» choca con «{$ocupados[$p]}» en el puerto {$p}.", 409);
                }
                $ocupados[$p] = $nombre;
            }
        }
    }
}
