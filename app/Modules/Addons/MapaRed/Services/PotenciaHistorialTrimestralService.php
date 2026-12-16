<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Models\MapaRedPuerto;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * #2874 (F2 de #2861) — historial de potencia sin compactar: la primera medición de cada caja y una por trimestre.
 * Reutiliza PotenciaCajaCalculoService::calcular (umbrales del CatalogoOptico, nada fijo aquí). Solo inserta:
 * nunca actualiza ni borra, y el único (layer_id, periodo) lo vuelve idempotente.
 */
class PotenciaHistorialTrimestralService
{
    public const TABLA = 'mapared_potencia_historial_trimestral';

    public function __construct(private PotenciaCajaCalculoService $calculo)
    {
    }

    public static function periodo(CarbonInterface $f): string
    {
        return $f->year.'-'.(int) ceil($f->month / 3);
    }

    /** @return int[] cajas con enlaces activos (mismo criterio que la captura diaria) */
    public function cajas(): array
    {
        return MapaRedPuerto::query()
            ->where('puertable_type', MapaRedLayer::class)
            ->where('rol', MapaRedPuerto::ROL_NAP_SALIDA)
            ->distinct()->pluck('puertable_id')->map(fn ($i) => (int) $i)->all();
    }

    /**
     * Lo que se registraría hoy: por cada caja con lectura, la fila `primera` (si no tiene ninguna) o la
     * `trimestral` del periodo en curso (si falta). Cajas sin lectura de Rx se omiten (jamás se rellena con ceros).
     *
     * @return array<int,array<string,mixed>>
     */
    public function pendientes(CarbonInterface $hoy, ?array $cajas = null): array
    {
        $periodo = self::periodo($hoy);
        $filas = [];
        foreach ($cajas ?? $this->cajas() as $id) {
            $existentes = DB::table(self::TABLA)->where('layer_id', $id)->pluck('periodo')->all();
            if (in_array($periodo, $existentes, true)) {
                continue;
            }
            try {
                $c = $this->calculo->calcular($id);
            } catch (\Throwable) {
                continue;
            }
            if (($c['real_dbm'] ?? null) === null || ! $c['mejor_cliente']) {
                continue;
            }
            $mejor = $c['mejor_cliente'];
            $peor = $c['peor_cliente'] ?? $mejor;
            $filas[] = [
                'layer_id' => $id,
                'fecha' => $hoy->toDateString(),
                'tipo' => $existentes ? 'trimestral' : 'primera',
                'periodo' => $periodo,
                'rx_mejor_dbm' => $mejor['rx_dbm'],
                'esperada_dbm' => $c['esperada_dbm'],
                'real_salida_dbm' => $c['real_dbm'],
                'rx_peor_dbm' => $peor['rx_dbm'],
                'clientes_con_lectura' => (int) $c['clientes_con_lectura'],
                'origen' => 'comando',
            ];
        }

        return $filas;
    }

    /** Inserta lo pendiente; devuelve cuántas filas nuevas quedaron. */
    public function aplicar(array $filas): int
    {
        $n = 0;
        foreach ($filas as $f) {
            $n += DB::table(self::TABLA)->insertOrIgnore($f + ['created_at' => now(), 'updated_at' => now()]);
        }

        return $n;
    }

    /** Serie para la pantalla: de la más vieja a la más nueva. */
    public function serie(int $layerId): array
    {
        $filas = DB::table(self::TABLA)->where('layer_id', $layerId)->orderBy('fecha')->orderBy('id')->get();

        $cat = new \App\Modules\Addons\MapaRed\Optica\CatalogoOptico(config('mapared.optica', []));

        return [
            'caja_id' => $layerId,
            'tolerancias_db' => ['verde' => $cat->valor('desviacion_verde_db'), 'ambar' => $cat->valor('desviacion_ambar_db')],
            'puntos' => $filas->map(fn ($r) => [
                'fecha' => $r->fecha, 'tipo' => $r->tipo, 'periodo' => $r->periodo,
                'rx_mejor_dbm' => $r->rx_mejor_dbm !== null ? (float) $r->rx_mejor_dbm : null,
                'esperada_dbm' => $r->esperada_dbm !== null ? (float) $r->esperada_dbm : null,
                'real_salida_dbm' => $r->real_salida_dbm !== null ? (float) $r->real_salida_dbm : null,
                'rx_peor_dbm' => $r->rx_peor_dbm !== null ? (float) $r->rx_peor_dbm : null,
                'clientes_con_lectura' => (int) $r->clientes_con_lectura,
            ])->values()->all(),
        ];
    }
}
