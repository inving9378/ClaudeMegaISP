<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort as P;
use App\Modules\Addons\MapaRed\Models\MapaRedFiber as F;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use App\Modules\Addons\MapaRed\Services\RutaEncendidaService;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Item #2476 — una ruta encendida solo pinta lo que continúa por HILO desde su puerto, aunque otro cable comparta la caja. Correr por nombre de archivo. */
class RutaEncendidaPorHiloTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::firstOrCreate(['name' => 'mapa_red_view', 'guard_name' => 'web']);
        $u = User::forceCreate(['name' => 'Prueba ruta encendida', 'login_user' => 'prueba_ruta_enc', 'email' => 'prueba_ruta_enc@sistema.local', 'estado' => 'activo']);
        $u->givePermissionTo('mapa_red_view');
        $this->actingAs($u);
    }

    private function caja(string $dialog, float $lat, float $lng): int
    {
        return DB::table('mapared_layers')->insertGetId(['type' => 'marker', 'dialog' => $dialog, 'text' => 'caja '.$dialog, 'route' => '', 'icon' => '', 'label' => '', 'coords' => '[]', 'data' => '{}', 'lat' => $lat, 'lng' => $lng]);
    }

    /** Cable entre dos cajas, con una entrada en cada extremo (como la traza de #2477 lo espera). @return array{0:int,1:int} */
    private function cable(int $a, array $pa, int $b, array $pb): array
    {
        $l = DB::table('mapared_layers')->insertGetId(['type' => 'polyline', 'dialog' => 'fiber', 'text' => 'ruta', 'route' => '', 'icon' => '', 'label' => '', 'data' => '{}', 'coords' => json_encode([$pa, $pb]), 'distance' => 1000]);
        foreach ([$a, $b] as $caja) {
            DB::table('mapared_layers_routes')->insert(['route_id' => $l, 'layer_id' => $caja, 'input' => 1]);
        }

        return [$l, DB::table('mapared_fibers')->insertGetId(['buffer' => 1, 'number' => 1, 'color' => 'azul', 'fiber_id' => $l])];
    }

    private function dev(string $tipo, ?int $caja = null): int
    {
        return DB::table('mapared_devices')->insertGetId(['name' => $tipo, 'type' => $tipo, 'layer_id' => $caja]);
    }

    private function port(int $dev, string $tipo, string $n = '1', ?int $cli = null): int
    {
        return DB::table('mapared_devices_ports')->insertGetId(['name' => $n, 'type' => $tipo, 'device_id' => $dev, 'client_id' => $cli]);
    }

    private function une(string $ta, int $a, string $tb, int $b, int $caja = 0, int $ea = 0, int $eb = 0): void
    {
        DB::table('mapared_devices_ports_connections')->insert(['from_type' => $ta, 'from_id' => $a, 'to_type' => $tb, 'to_id' => $b, 'from_element' => 'a'.$a, 'to_element' => 'b'.$b, 'layer_id' => $caja, 'from_input' => $ea, 'to_input' => $eb]);
    }

    public function test_cable_de_otra_ruta_en_la_misma_caja_sin_fusion_no_se_pinta(): void
    {
        $site = $this->caja('site', 0, 0);
        $mufa = $this->caja('junction_box', 0, 4);
        $fin = $this->caja('service_box', 0, 8);
        $otraA = $this->caja('service_box', 1, 4);
        $otraB = $this->caja('service_box', -4, 4);
        $pon = $this->port($this->dev('olt', $site), 'out');
        $odfIn = $this->port($this->dev('odf', $site), 'in');
        $this->une(P::class, $pon, P::class, $odfIn, $site);

        [$lA, $fa] = $this->cable($site, [0, 0], $mufa, [0, 4]);
        [$lB, $fb] = $this->cable($mufa, [0, 4], $fin, [0, 8]);
        $this->une(P::class, $odfIn, F::class, $fa, $site, 0, 1);
        $this->une(F::class, $fa, F::class, $fb, $mufa, 1, 1);   // ruta encendida: A -> B
        $sp = $this->dev('splitter', $fin);
        $this->une(F::class, $fb, P::class, $this->port($sp, 'in'), $fin, 1, 0);
        $this->une(P::class, $this->port($sp, 'out'), P::class, $this->port($this->dev('client', $fin), 'in', '1', 777001), $fin);

        // otra ruta, física y lógicamente separada, que llega a la MISMA caja con otros hilos y se funde solo entre sí
        [$lC, $fc] = $this->cable($otraA, [1, 4], $mufa, [0, 4]);
        [$lD, $fd] = $this->cable($mufa, [0, 4], $otraB, [-4, 4]);
        $this->une(F::class, $fc, F::class, $fd, $mufa, 1, 1);

        $r = $this->getJson('/mapa-red/api/rutas-encendidas/puerto/'.$pon.'?fresco=1')->assertOk()->json();
        $cables = array_column($r['tramos'], 'layer_id');
        $this->assertContains($lA, $cables);
        $this->assertContains($lB, $cables);
        $this->assertNotContains($lC, $cables);
        $this->assertNotContains($lD, $cables);
    }

    public function test_el_aviso_de_rama_cortada_dice_en_que_cajas(): void
    {
        $site = $this->caja('site', 0, 0);
        $mufa = $this->caja('junction_box', 0, 4);
        $fin = $this->caja('service_box', 0, 8);
        $pon = $this->port($this->dev('olt', $site), 'out');
        $odfIn = $this->port($this->dev('odf', $site), 'in');
        $this->une(P::class, $pon, P::class, $odfIn, $site);
        [$la, $fa] = $this->cable($site, [0, 0], $mufa, [0, 4]);
        [, $fb] = $this->cable($mufa, [0, 4], $fin, [0, 8]);
        // el cable A pasa por la caja con dos entradas y el hilo no tiene corte ahí: no se sabe por dónde sigue
        DB::table('mapared_layers_routes')->insert(['route_id' => $la, 'layer_id' => $mufa, 'input' => 2]);
        $this->une(P::class, $odfIn, F::class, $fa, $site, 0, 1);
        $this->une(F::class, $fa, F::class, $fb, $mufa, 1, 1);

        $r = app(RutaEncendidaService::class)->porPuerto($pon, true);
        $this->assertNotEmpty($r['avisos']);
        $this->assertSame([$mufa], array_column($r['avisos'][0]['cajas'], 'id'));
        $this->assertSame('caja junction_box', $r['avisos'][0]['cajas'][0]['nombre']);
    }
}
