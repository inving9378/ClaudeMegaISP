<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort as P;
use App\Modules\Addons\MapaRed\Models\MapaRedFiber as F;
use App\Modules\Addons\MapaRed\Services\RutaEncendidaService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Item #2507 — la ruta encendida marca también las cajas por las que el hilo PASA sin fusión (ligadas al cable, sobre el
 * trazo y dentro del tramo recorrido). Datos genéricos. Correr por nombre de archivo.
 */
class RutaEncendidaCajasPasoTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
    }

    private function caja(string $dialog, float $lng, float $lat = 0): int
    {
        return DB::table('mapared_layers')->insertGetId(['type' => 'marker', 'dialog' => $dialog, 'text' => 'caja '.$dialog.' '.$lng, 'route' => '', 'icon' => '', 'label' => '', 'coords' => '[]', 'data' => '{}', 'lat' => $lat, 'lng' => $lng]);
    }

    /** @param array<int,int[]> $entradas caja → entradas del cable en esa caja */
    private function cable(float $desde, float $hasta, array $entradas): array
    {
        $l = DB::table('mapared_layers')->insertGetId(['type' => 'polyline', 'dialog' => 'fiber', 'text' => 'ruta', 'route' => '', 'icon' => '', 'label' => '', 'data' => '{}', 'coords' => json_encode([[0, $desde], [0, $hasta]]), 'distance' => 1000]);
        foreach ($entradas as $caja => $es) {
            foreach ($es as $e) {
                DB::table('mapared_layers_routes')->insert(['route_id' => $l, 'layer_id' => $caja, 'input' => $e]);
            }
        }

        return [$l, DB::table('mapared_fibers')->insertGetId(['buffer' => 1, 'number' => 1, 'color' => 'azul', 'fiber_id' => $l])];
    }

    private function dev(string $tipo, int $caja): int
    {
        return DB::table('mapared_devices')->insertGetId(['name' => $tipo, 'type' => $tipo, 'layer_id' => $caja]);
    }

    private function port(int $dev, string $tipo): int
    {
        return DB::table('mapared_devices_ports')->insertGetId(['name' => '1', 'type' => $tipo, 'device_id' => $dev]);
    }

    private function une(string $ta, int $a, string $tb, int $b, int $caja, int $ea = 0, int $eb = 0): void
    {
        DB::table('mapared_devices_ports_connections')->insert(['from_type' => $ta, 'from_id' => $a, 'to_type' => $tb, 'to_id' => $b, 'from_element' => 'a'.$a, 'to_element' => 'b'.$b, 'layer_id' => $caja, 'from_input' => $ea, 'to_input' => $eb]);
    }

    private function pon(int $site, int $fibra): int
    {
        $pon = $this->port($this->dev('olt', $site), 'out');
        $odf = $this->port($this->dev('odf', $site), 'in');
        $this->une(P::class, $pon, P::class, $odf, $site);
        $this->une(P::class, $odf, F::class, $fibra, $site, 0, 1);

        return $pon;
    }

    /** @return array<int,array> cajas de la ruta encendida por id */
    private function cajas(int $pon): array
    {
        Cache::flush();

        return array_column(app(RutaEncendidaService::class)->calcular($pon)['cajas'], null, 'id');
    }

    public function test_caja_ligada_sobre_el_trazo_se_marca_de_paso_y_la_lejana_no(): void
    {
        $site = $this->caja('site', 0);
        $fin = $this->caja('junction_box', 10);
        $paso = $this->caja('junction_box', 5);
        $lejos = $this->caja('junction_box', 5, 0.001); // ~111 m fuera del trazo
        [, $a] = $this->cable(0, 10, [$site => [1], $fin => [1], $paso => [1], $lejos => [1]]);
        $pon = $this->pon($site, $a);

        $cajas = $this->cajas($pon);
        $this->assertArrayHasKey($paso, $cajas, 'La caja por la que pasa el hilo debe marcarse');
        $this->assertTrue($cajas[$paso]['por_paso']);
        $this->assertArrayNotHasKey($lejos, $cajas, 'Una caja ligada a más de 30 m del trazo no es de paso');
    }

    public function test_con_el_hilo_cortado_solo_se_marcan_las_cajas_de_su_segmento(): void
    {
        [$site, $mufa, $nap] = [$this->caja('site', 0), $this->caja('junction_box', 4), $this->caja('service_box', 6)];
        $dentro = $this->caja('junction_box', 2);
        $fuera = $this->caja('junction_box', 7);
        [, $a] = $this->cable(0, 10, [$site => [1], $mufa => [1, 2], $dentro => [1], $fuera => [1]]);
        [, $b] = $this->cable(4, 6, [$mufa => [3], $nap => [1]]);
        DB::table('mapared_fibers_cut')->insert(['fiber_id' => $a, 'layer_id' => $mufa, 'state' => 'close', 'current_input' => 1]);
        $pon = $this->pon($site, $a);
        $this->une(F::class, $a, F::class, $b, $mufa, 1, 3);
        $this->une(F::class, $b, P::class, $this->port($this->dev('splitter', $nap), 'in'), $nap, 1);

        $cajas = $this->cajas($pon);
        $this->assertArrayHasKey($dentro, $cajas, 'Caja ligada dentro del segmento recorrido → marcada');
        $this->assertTrue($cajas[$dentro]['por_paso']);
        $this->assertArrayNotHasKey($fuera, $cajas, 'Más allá del corte la luz no llega');
        $this->assertFalse($cajas[$mufa]['por_paso'], 'La mufa con fusión no es de paso');
    }
}
