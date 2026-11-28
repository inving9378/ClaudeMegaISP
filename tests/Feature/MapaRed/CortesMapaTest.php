<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Controllers\CortesMapaController;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** #1703 — el tramo roto es el segmento de la troncal más cercano a la caja (datos ficticios). */
class CortesMapaTest extends TestCase
{
    use DatabaseTransactions;

    public function test_tramo_cercano_elige_el_segmento_junto_a_la_caja(): void
    {
        $troncal = [[0.0, 0.0], [0.0, 1.0], [0.0, 2.0]];
        $this->assertSame([[0.0, 1.0], [0.0, 2.0]], CortesMapaController::tramoCercano($troncal, [0.01, 1.6]));
        $this->assertSame([[0.0, 0.0], [0.0, 1.0]], CortesMapaController::tramoCercano($troncal, [0.01, 0.2]));
    }

    public function test_sin_segmentos_no_hay_tramo(): void
    {
        $this->assertNull(CortesMapaController::tramoCercano([[0.0, 0.0]], [0.0, 0.0]));
    }

    private function capa(string $dialog, array $extra = []): int
    {
        return DB::table('mapared_layers')->insertGetId($extra + ['type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'x', 'coords' => '[]',
            'dialog' => $dialog, 'data' => '{}', 'text' => strtoupper($dialog)]);
    }

    /** #1759 — solo salen los cortes con fila en mapared_caja_hilos (estado corte); los viejos no (datos ficticios). */
    public function test_solo_devuelve_cortes_marcados_desde_una_caja(): void
    {
        $troncal = $this->capa('route', ['coords' => json_encode([[0, 0], [0, 1]])]);
        $caja = $this->capa('service_box', ['lat' => 0.0, 'lng' => 0.5]);
        $hiloViejo = DB::table('mapared_fibers')->insertGetId(['buffer' => 1, 'number' => 1, 'color' => 'azul', 'fiber_id' => $troncal]);
        $hiloCaja = DB::table('mapared_fibers')->insertGetId(['buffer' => 1, 'number' => 2, 'color' => 'naranja', 'fiber_id' => $troncal]);
        foreach ([$hiloViejo, $hiloCaja] as $h) {
            DB::table('mapared_fibers_cut')->insert(['fiber_id' => $h, 'layer_id' => $caja, 'state' => 'open']);
        }
        DB::table('mapared_caja_hilos')->insert(['layer_id' => $caja, 'entrada_id' => 1, 'fiber_id' => $hiloCaja, 'estado' => 'corte']);

        $cortes = (new CortesMapaController)->index()->getData(true)['cortes'];

        $this->assertCount(1, $cortes);
        $this->assertSame($caja, $cortes[0]['caja_id']);
        $this->assertSame([2], array_column($cortes[0]['hilos'], 'numero'));
    }
}
