<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort as P;
use App\Modules\Addons\MapaRed\Models\MapaRedFiber as F;
use App\Modules\Addons\MapaRed\Services\RutaEncendidaService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Item #2508 — en una caja de paso (el hilo se fusiona consigo mismo E1→E2 y no tiene corte ahí) la vista de la caja
 * recibe el paso de luz de la ruta encendida, en el sentido del trazo, y solo de ese hilo. Datos genéricos.
 * Correr por nombre de archivo.
 */
class RutaLuzPasoSinCorteTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
    }

    private function caja(string $dialog, float $lng): int
    {
        return DB::table('mapared_layers')->insertGetId(['type' => 'marker', 'dialog' => $dialog, 'text' => 'caja '.$dialog.' '.$lng, 'route' => '', 'icon' => '', 'label' => '', 'coords' => '[]', 'data' => '{}', 'lat' => 0, 'lng' => $lng]);
    }

    /** @param array<int,int[]> $entradas caja → entradas del cable en esa caja · @return int[] hilos 1 y 2 */
    private function cable(array $entradas): array
    {
        $l = DB::table('mapared_layers')->insertGetId(['type' => 'polyline', 'dialog' => 'fiber', 'text' => 'ruta', 'route' => '', 'icon' => '', 'label' => '', 'data' => '{}', 'coords' => json_encode([[0, 0], [0, 10]]), 'distance' => 1000]);
        foreach ($entradas as $caja => $es) {
            foreach ($es as $e) {
                DB::table('mapared_layers_routes')->insert(['route_id' => $l, 'layer_id' => $caja, 'input' => $e]);
            }
        }

        return [
            DB::table('mapared_fibers')->insertGetId(['buffer' => 4, 'number' => 1, 'color' => 'azul', 'fiber_id' => $l]),
            DB::table('mapared_fibers')->insertGetId(['buffer' => 4, 'number' => 2, 'color' => 'naranja', 'fiber_id' => $l]),
        ];
    }

    private function port(string $tipo, int $caja, string $io): int
    {
        $dev = DB::table('mapared_devices')->insertGetId(['name' => $tipo, 'type' => $tipo, 'layer_id' => $caja]);

        return DB::table('mapared_devices_ports')->insertGetId(['name' => '1', 'type' => $io, 'device_id' => $dev]);
    }

    private function une(string $ta, int $a, string $tb, int $b, int $caja, int $ea = 0, int $eb = 0): void
    {
        DB::table('mapared_devices_ports_connections')->insert(['from_type' => $ta, 'from_id' => $a, 'to_type' => $tb, 'to_id' => $b, 'from_element' => 'a'.$a, 'to_element' => 'b'.$b, 'layer_id' => $caja, 'from_input' => $ea, 'to_input' => $eb]);
    }

    /** Site en `$lngSite`, caja de paso en 5 (entradas 1 y 2), hilos 1 y 2 fusionados consigo mismos; la PON alimenta el hilo 1. */
    private function escenario(float $lngSite): array
    {
        $site = $this->caja('site', $lngSite);
        $paso = $this->caja('junction_box', 5);
        [$h1, $h2] = $this->cable([$site => [1], $paso => [1, 2]]);
        $pon = $this->port('olt', $site, 'out');
        $odf = $this->port('odf', $site, 'in');
        $this->une(P::class, $pon, P::class, $odf, $site);
        $this->une(P::class, $odf, F::class, $h1, $site, 0, 1);
        $this->une(F::class, $h1, F::class, $h1, $paso, 2, 1); // guardada al revés a propósito: el sentido no sale del orden
        $this->une(F::class, $h2, F::class, $h2, $paso, 1, 2);

        return [$pon, $paso, $h1];
    }

    private function pasos(int $caja, int $pon): array
    {
        return app(RutaEncendidaService::class)->pasosEnCaja($caja, ['zona-'.$pon])['pasos'];
    }

    public function test_la_luz_cruza_la_caja_de_paso_de_e1_a_e2_solo_por_el_hilo_de_la_ruta(): void
    {
        [$pon, $paso, $h1] = $this->escenario(0);

        $this->assertSame([['de' => 'F'.$h1.'@1', 'a' => 'F'.$h1.'@2']], $this->pasos($paso, $pon));
    }

    public function test_con_la_luz_desde_el_fin_del_trazo_cruza_de_e2_a_e1(): void
    {
        [$pon, $paso, $h1] = $this->escenario(10);

        $this->assertSame([['de' => 'F'.$h1.'@2', 'a' => 'F'.$h1.'@1']], $this->pasos($paso, $pon));
    }

    public function test_una_ruta_que_no_llega_a_la_caja_no_ilumina_nada(): void
    {
        [, $paso] = $this->escenario(0);
        $otra = $this->port('olt', $this->caja('site', 20), 'out');

        $this->assertSame([], $this->pasos($paso, $otra));
    }
}
