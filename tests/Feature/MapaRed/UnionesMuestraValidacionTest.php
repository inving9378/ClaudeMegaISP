<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedFiber as F;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Item #4441 — muestra de uniones R2 para campo: máx. 10 filas y cero escrituras. Correr por nombre de archivo. */
class UnionesMuestraValidacionTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
    }

    public function test_devuelve_maximo_10_filas_y_no_escribe(): void
    {
        for ($i = 0; $i < 12; $i++) {
            $caja = DB::table('mapared_layers')->insertGetId(['type' => 'marker', 'dialog' => 'junction_box', 'text' => 'c'.$i, 'route' => '', 'icon' => '', 'label' => '', 'coords' => '[]', 'data' => '{}', 'lat' => 0, 'lng' => 5]);
            $l = DB::table('mapared_layers')->insertGetId(['type' => 'polyline', 'dialog' => 'fiber', 'text' => 'r', 'route' => '', 'icon' => '', 'label' => '', 'data' => '{}', 'coords' => json_encode([[0, 0], [0, 10]]), 'distance' => 1000]);
            foreach ([1, 2] as $e) {
                DB::table('mapared_layers_routes')->insert(['route_id' => $l, 'layer_id' => $caja, 'input' => $e]);
            }
            $h = DB::table('mapared_fibers')->insertGetId(['buffer' => 1, 'number' => 1, 'color' => 'azul', 'fiber_id' => $l]);
            DB::table('mapared_devices_ports_connections')->insert(['from_type' => F::class, 'from_id' => $h, 'to_type' => F::class, 'to_id' => $h, 'from_element' => 'a', 'to_element' => 'b', 'layer_id' => $caja, 'from_input' => 1, 'to_input' => 2]);
        }
        $antes = [DB::table('mapared_fibers_cut')->count(), DB::table('mapared_devices_ports_connections')->count(), DB::table('mapared_layers')->count()];

        $csv = tempnam(sys_get_temp_dir(), 'muestra');
        $this->artisan('mapared:uniones-muestra-validacion', ['--csv' => $csv, '--n' => 50])->assertExitCode(0);
        $lineas = array_map('str_getcsv', file($csv));
        unlink($csv);

        $this->assertCount(11, $lineas);
        $this->assertContains('confirmado_campo (si/no)', $lineas[0]);
        $this->assertContains('observacion', $lineas[0]);
        $this->assertNotContains('caja', $lineas[0]);
        $this->assertSame($antes, [DB::table('mapared_fibers_cut')->count(), DB::table('mapared_devices_ports_connections')->count(), DB::table('mapared_layers')->count()]);
    }
}
