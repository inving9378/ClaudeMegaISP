<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort as P;
use App\Modules\Addons\MapaRed\Models\MapaRedFiber as F;
use App\Modules\Addons\MapaRed\Services\FichaCajaService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Item #1629 (cajas F-B) — ficha de caja sobre la cadena sintética de F1. Correr por nombre de archivo. */
class FichaCajaTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
    }

    private function caja(string $dialog, float $lat, float $lng): int
    {
        return DB::table('mapared_layers')->insertGetId(['type' => 'marker', 'dialog' => $dialog, 'text' => 'caja '.$dialog, 'route' => '', 'icon' => '', 'label' => '', 'coords' => '[]', 'data' => '{}', 'lat' => $lat, 'lng' => $lng]);
    }

    private function cable(array $coords, ?float $dist): array
    {
        $l = DB::table('mapared_layers')->insertGetId(['type' => 'polyline', 'dialog' => 'fiber', 'text' => 'ruta', 'route' => '', 'icon' => '', 'label' => '', 'data' => '{}', 'coords' => json_encode($coords), 'distance' => $dist ?? 0]);
        $f = DB::table('mapared_fibers')->insertGetId(['buffer' => 1, 'number' => 1, 'color' => 'azul', 'fiber_id' => $l]);

        return [$l, $f];
    }

    private function dev(string $tipo, ?int $caja = null): int
    {
        return DB::table('mapared_devices')->insertGetId(['name' => $tipo, 'type' => $tipo, 'layer_id' => $caja]);
    }

    private function port(int $dev, string $tipo, string $n = '1', ?int $cli = null): int
    {
        return DB::table('mapared_devices_ports')->insertGetId(['name' => $n, 'type' => $tipo, 'device_id' => $dev, 'client_id' => $cli]);
    }

    private function une(string $ta, int $a, string $tb, int $b, int $caja = 0): void
    {
        DB::table('mapared_devices_ports_connections')->insert(['from_type' => $ta, 'from_id' => $a, 'to_type' => $tb, 'to_id' => $b, 'from_element' => 'a'.$a, 'to_element' => 'b'.$b, 'layer_id' => $caja]);
    }

    /** @return array{pon:int, mufa:int, nap:int, cli:int, cli2:int} */
    private function cadena(): array
    {
        $site = $this->caja('site', 0, 0);
        $mufa = $this->caja('junction_box', 0, 4);
        $nap = $this->caja('service_box', 0, 8);
        $pon = $this->port($this->dev('olt', $site), 'out');
        $odfIn = $this->port($this->dev('odf', $site), 'in');
        $this->une(P::class, $pon, P::class, $odfIn, $site);

        // troncal A: 0..10 en longitud, 1000 de distancia; la luz solo va de la mufa... del site a la mufa
        [, $fa] = $this->cable([[0, 0], [0, 2], [0, 4], [0, 6], [0, 8], [0, 10]], 1000);
        $this->une(P::class, $odfIn, F::class, $fa, $site);
        $sp1 = $this->dev('splitter', $mufa);
        $sp1In = $this->port($sp1, 'in');
        $this->une(F::class, $fa, P::class, $sp1In, $mufa);
        $o1 = $this->port($sp1, 'out', '1');
        $o2 = $this->port($sp1, 'out', '2');
        for ($k = 3; $k <= 8; $k++) {
            $this->port($sp1, 'out', (string) $k);
        }

        // salida 1: ruta B sin distancia → NAP con splitter 1:8 (N2) → cliente
        [, $fb] = $this->cable([[0, 4], [0, 6], [0, 8]], null);
        $this->une(P::class, $o1, F::class, $fb, $mufa);
        $sp2 = $this->dev('splitter', $nap);
        $sp2In = $this->port($sp2, 'in');
        $this->une(F::class, $fb, P::class, $sp2In, $nap);
        $cli = $this->port($this->dev('client', $nap), 'in', '1', 777001);
        $out1 = $this->port($sp2, 'out', '1');
        for ($k = 2; $k <= 8; $k++) {
            $this->port($sp2, 'out', (string) $k);
        }
        $this->une(P::class, $out1, P::class, $cli, $nap);

        // salida 2: dos hilos fusionados sin caja conocida (fusión sin dato) → cliente
        [, $fc] = $this->cable([[0, 4], [1, 4]], 50);
        [, $fd] = $this->cable([[1, 4], [2, 4]], 60);
        $this->une(P::class, $o2, F::class, $fc, $mufa);
        $this->une(F::class, $fc, F::class, $fd, 0);
        $cli2 = $this->port($this->dev('client'), 'in', '1', 777002);
        $this->une(F::class, $fd, P::class, $cli2, 0);

        return compact('pon', 'mufa', 'nap', 'cli', 'cli2');
    }

    public function test_mufa_nap_bandejas_cortes_y_fusiones(): void
    {
        $c = $this->cadena();
        $this->dev('charole', $c['mufa']);
        $svc = app(FichaCajaService::class);

        $m = $svc->ficha($c['mufa']);
        $this->assertTrue($m['existe']);
        $this->assertSame('mufa_empalme', $m['tipo']);
        $this->assertSame('N1', $m['nivel']);
        $this->assertSame('N1', $m['estado_nivel']);
        $this->assertCount(1, $m['bandejas']);
        $this->assertSame('1:8', $m['splitters'][0]['relacion']);
        $this->assertNotEmpty($m['alimentada_por']);
        $this->assertNotEmpty($m['hilos_entrada']);
        $this->assertNotEmpty($m['hilos_salida']);
        $this->assertSame('azul', $m['hilos_entrada'][0]['color']);

        $n = $svc->ficha($c['nap']);
        $this->assertSame('nap', $n['tipo']);
        $this->assertSame('N2', $n['nivel']);
        $this->assertStringContainsString('n.º 2', $n['splitters'][0]['razon']);

        $fib = DB::table('mapared_fibers')->value('id');
        DB::table('mapared_fibers_cut')->insert(['fiber_id' => $fib, 'layer_id' => $c['mufa'], 'state' => 'open']);
        $this->assertCount(1, $svc->ficha($c['mufa'])['cortes']);
    }

    public function test_sin_camino_es_sin_determinar_y_sin_splitter_es_empalme(): void
    {
        $caja = $this->caja('service_box', 5, 5);
        $sp = $this->dev('splitter', $caja);
        $this->port($sp, 'in');
        $this->port($sp, 'out');
        $f = app(FichaCajaService::class)->ficha($caja);
        $this->assertSame('sin determinar', $f['nivel']);
        $this->assertSame('sin_clasificar', $f['estado_nivel']);
        $this->assertSame('sin determinar', $f['splitters'][0]['nivel']);

        $vacia = $this->caja('junction_box', 6, 6);
        $this->assertSame('empalme', app(FichaCajaService::class)->ficha($vacia)['estado_nivel']);
        $this->assertFalse(app(FichaCajaService::class)->ficha(987654321)['existe']);
    }

    public function test_endpoint_con_y_sin_permiso(): void
    {
        $c = $this->cadena();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $mk = function (array $permisos, string $n) {
            $u = User::forceCreate(['name' => 'Prueba ficha caja', 'login_user' => 'prueba_ficha_caja_'.$n, 'email' => "prueba_ficha_caja_{$n}@sistema.local", 'estado' => 'activo']);
            foreach ($permisos as $p) {
                Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
            }
            $u->givePermissionTo($permisos);

            return $u;
        };
        $this->actingAs($mk(['mapa_red_view'], 'a'))->getJson('/mapa-red/api/cajas/'.$c['nap'].'/ficha')
            ->assertOk()->assertJsonStructure(['caja_id', 'tipo', 'nivel', 'splitters', 'hilos_entrada', 'hilos_salida', 'cortes', 'bandejas']);
        $this->actingAs($mk(['mapa_red_view'], 'b'))->getJson('/mapa-red/api/cajas/987654321/ficha')->assertNotFound();
        $this->actingAs($mk([], 'c'))->getJson('/mapa-red/api/cajas/'.$c['nap'].'/ficha')->assertForbidden();
    }
}
