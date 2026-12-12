<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedFiber as F;
use App\Modules\Addons\MapaRed\Services\UnionesSinDatoService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Item #2056 — diagnóstico de uniones «sin dato»: causa, regla simulada, CSV y cero escrituras. Correr por nombre de archivo. */
class UnionesSinDatoTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
    }

    private function caja(string $dialog): int
    {
        return DB::table('mapared_layers')->insertGetId(['type' => 'marker', 'dialog' => $dialog, 'text' => 'caja '.$dialog, 'route' => '', 'icon' => '', 'label' => '', 'coords' => '[]', 'data' => '{}', 'lat' => 0, 'lng' => 5]);
    }

    /** Un cable por hilo, con las entradas indicadas en la caja. */
    private function hilo(int $caja, array $entradas): int
    {
        $l = DB::table('mapared_layers')->insertGetId(['type' => 'polyline', 'dialog' => 'fiber', 'text' => 'ruta', 'route' => '', 'icon' => '', 'label' => '', 'data' => '{}', 'coords' => json_encode([[0, 0], [0, 10]]), 'distance' => 1000]);
        foreach ($entradas as $e) {
            DB::table('mapared_layers_routes')->insert(['route_id' => $l, 'layer_id' => $caja, 'input' => $e]);
        }

        return DB::table('mapared_fibers')->insertGetId(['buffer' => 1, 'number' => 1, 'color' => 'azul', 'fiber_id' => $l]);
    }

    private function une(int $a, int $ea, int $b, int $eb, int $caja): void
    {
        DB::table('mapared_devices_ports_connections')->insert(['from_type' => F::class, 'from_id' => $a, 'to_type' => F::class, 'to_id' => $b, 'from_element' => 'a'.$a, 'to_element' => 'b'.$b, 'layer_id' => $caja, 'from_input' => $ea, 'to_input' => $eb]);
    }

    private function huella(): array
    {
        return array_map(fn ($t) => [DB::table($t)->count(), DB::table($t)->max('id'), DB::table($t)->max('updated_at')],
            ['mapared_fibers_cut', 'mapared_devices_ports_connections', 'mapared_layers_routes', 'mapared_fibers', 'mapared_layers']);
    }

    public function test_separa_causas_simula_reglas_y_no_escribe(): void
    {
        $caja = $this->caja('junction_box');
        $paso = $this->hilo($caja, [1, 2]);      // continuidad guardada como unión
        $suelto = $this->hilo($caja, [3, 4]);    // una sola entrada con unión
        $punta = $this->hilo($caja, [5]);        // punta del cable: sí tiene dato
        $repetida = $this->hilo($caja, [6, 6]);  // entrada repetida: manual
        $cortado = $this->hilo($caja, [7, 8]);   // con corte: sí tiene dato
        DB::table('mapared_fibers_cut')->insert(['fiber_id' => $cortado, 'layer_id' => $caja, 'state' => 'close', 'current_input' => 7]);
        $this->une($paso, 1, $paso, 2, $caja);
        $this->une($suelto, 3, $punta, 5, $caja);
        $this->une($repetida, 6, $cortado, 7, $caja);

        $antes = $this->huella();
        $r = app(UnionesSinDatoService::class)->diagnosticar();
        $mias = array_values(array_filter($r['filas'], fn ($f) => $f['caja_id'] === $caja));
        $porHilo = [];
        foreach ($mias as $f) {
            $porHilo[$f['hilo_id']][] = [$f['causa'], $f['regla']];
        }

        $this->assertSame([['continuidad_guardada_como_union', 'R2'], ['continuidad_guardada_como_union', 'R2']], $porHilo[$paso]);
        $this->assertSame([['fusion_en_una_entrada', 'R3']], $porHilo[$suelto]);
        $this->assertSame([['entradas_repetidas', 'manual']], $porHilo[$repetida]);
        $this->assertArrayNotHasKey($punta, $porHilo);
        $this->assertArrayNotHasKey($cortado, $porHilo);
        $this->assertSame($r['total'], $r['ok'] + $r['sin_dato']);
        $this->assertSame($r['sin_dato'], array_sum($r['causas']));
        $this->assertSame(2, $r['simulacion']['R1'] - $r['simulacion']['R2']);
        $this->assertSame(1, $r['simulacion']['R2'] - $r['simulacion']['R3']);

        $csv = tempnam(sys_get_temp_dir(), 'uniones');
        $this->artisan('mapared:uniones-sin-dato', ['--csv' => $csv, '--caja' => $caja])->assertExitCode(0);
        $lineas = array_map('str_getcsv', file($csv));
        unlink($csv);
        $this->assertSame(count($mias) + 1, count($lineas));
        $this->assertContains('causa', $lineas[0]);
        $this->assertSame(count($lineas[0]), count($lineas[1]));
        $this->assertSame($antes, $this->huella());
    }
}
