<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort as P;
use App\Modules\Addons\MapaRed\Models\MapaRedFiber as F;
use App\Modules\Addons\MapaRed\Services\RutaEncendidaService;
use App\Modules\Addons\MapaRed\Support\OtrosExtremosCaja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Item #2477 — la ruta encendida de un puerto marca EXACTAMENTE las cajas que se visitan al recorrer el camino a mano
 * con «Ir al otro extremo» (site → empalme → empalme → servicio → cliente). Datos sintéticos. Correr por nombre de archivo.
 */
class RutaEncendidaCompletaTest extends TestCase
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

    /** @return array{0:int,1:int} cable y su hilo, con una entrada en cada caja extremo */
    private function cable(int $a, float $lngA, int $b, float $lngB): array
    {
        $l = DB::table('mapared_layers')->insertGetId(['type' => 'polyline', 'dialog' => 'fiber', 'text' => 'ruta', 'route' => '', 'icon' => '', 'label' => '', 'data' => '{}', 'coords' => json_encode([[0, $lngA], [0, $lngB]]), 'distance' => 1000]);
        foreach ([$a, $b] as $caja) {
            DB::table('mapared_layers_routes')->insert(['route_id' => $l, 'layer_id' => $caja, 'input' => 1]);
        }

        return [$l, DB::table('mapared_fibers')->insertGetId(['buffer' => 1, 'number' => 1, 'color' => 'azul', 'fiber_id' => $l])];
    }

    private function une(string $ta, int $a, string $tb, int $b, int $caja, int $ea = 0, int $eb = 0): void
    {
        DB::table('mapared_devices_ports_connections')->insert(['from_type' => $ta, 'from_id' => $a, 'to_type' => $tb, 'to_id' => $b, 'from_element' => 'a'.$a, 'to_element' => 'b'.$b, 'layer_id' => $caja, 'from_input' => $ea, 'to_input' => $eb]);
    }

    private function dev(string $tipo, int $caja): int
    {
        return DB::table('mapared_devices')->insertGetId(['name' => $tipo, 'type' => $tipo, 'layer_id' => $caja]);
    }

    private function port(int $dev, string $tipo, string $n = '1', ?int $cli = null): int
    {
        return DB::table('mapared_devices_ports')->insertGetId(['name' => $n, 'type' => $tipo, 'device_id' => $dev, 'client_id' => $cli]);
    }

    public function test_las_cajas_marcadas_son_las_mismas_que_recorriendo_con_ir_al_otro_extremo(): void
    {
        $site = $this->caja('site', 0);
        $j1 = $this->caja('junction_box', 4);
        $j2 = $this->caja('junction_box', 8);
        $nap = $this->caja('service_box', 12);
        [, $fa] = $this->cable($site, 0, $j1, 4);
        [, $fb] = $this->cable($j1, 4, $j2, 8);
        [, $fc] = $this->cable($j2, 8, $nap, 12);

        $pon = $this->port($this->dev('olt', $site), 'out');
        $odf = $this->port($this->dev('odf', $site), 'in');
        $this->une(P::class, $pon, P::class, $odf, $site);
        $this->une(P::class, $odf, F::class, $fa, $site, 0, 1);
        $this->une(F::class, $fa, F::class, $fb, $j1, 1, 1);
        $this->une(F::class, $fb, F::class, $fc, $j2, 1, 1);
        $sp = $this->dev('splitter', $nap);
        $spIn = $this->port($sp, 'in');
        $out = $this->port($sp, 'out', '1');
        $this->une(F::class, $fc, P::class, $spIn, $nap, 1, 0);
        $cli = $this->port($this->dev('client', $nap), 'in', '1', 777001);
        $this->une(P::class, $out, P::class, $cli, $nap);

        Cache::flush();
        $r = app(RutaEncendidaService::class)->porPuerto($pon, true);
        $marcadas = array_column($r['cajas'], 'id');
        sort($marcadas);

        // Recorrido a mano: desde el site, siguiendo «Ir al otro extremo» hasta agotar cajas nuevas.
        $otro = new OtrosExtremosCaja();
        $visitadas = [$site => true];
        $pila = [$site];
        while ($pila) {
            foreach ($otro->deCaja(array_pop($pila)) as $e) {
                foreach ($e['destinos'] as $d) {
                    if (! isset($visitadas[$d['id']])) {
                        $visitadas[$d['id']] = true;
                        $pila[] = $d['id'];
                    }
                }
            }
        }
        $aMano = array_keys($visitadas);
        sort($aMano);

        $this->assertSame($aMano, $marcadas, 'La ruta encendida y «Ir al otro extremo» deben tocar las mismas cajas');
        $this->assertContains($nap, $marcadas);
        $this->assertSame(1, $r['total_clientes']);
        $this->assertSame(['cajas' => 4, 'clientes' => 1, 'cajas_inferidas' => 0, 'cajas_sin_posicion' => 0], $r['resumen']); // #2685: contadores del panel
        $this->assertArrayNotHasKey('avisos', $r);
    }

    public function test_una_caja_de_paso_sin_corte_dice_en_que_caja_y_hilo_se_detiene(): void
    {
        $site = $this->caja('site', 0);
        $j1 = $this->caja('junction_box', 4);
        $fin = $this->caja('service_box', 8);
        [$la, $fa] = $this->cable($site, 0, $j1, 4);
        [, $fb] = $this->cable($j1, 4, $fin, 8);
        // el cable A pasa por J1 con dos entradas y el hilo no tiene corte ahí: no se sabe por dónde sigue
        DB::table('mapared_layers_routes')->insert(['route_id' => $la, 'layer_id' => $j1, 'input' => 2]);
        $pon = $this->port($this->dev('olt', $site), 'out');
        $odf = $this->port($this->dev('odf', $site), 'in');
        $this->une(P::class, $pon, P::class, $odf, $site);
        $this->une(P::class, $odf, F::class, $fa, $site, 0, 1);
        $this->une(F::class, $fa, F::class, $fb, $j1, 1, 1);

        Cache::flush();
        $r = app(RutaEncendidaService::class)->porPuerto($pon, true);
        $det = $r['avisos'][0]['detalle'][0] ?? null;
        $this->assertNotNull($det, 'El aviso debe traer detalle de la caja');
        $this->assertSame($j1, $det['caja_id']);
        $this->assertStringContainsString('caja junction_box', $det['caja']);
        $this->assertNotEmpty($r['avisos'][0]['motivo']);
    }
}
