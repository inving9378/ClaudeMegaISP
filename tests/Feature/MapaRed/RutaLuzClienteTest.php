<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort as P;
use App\Modules\Addons\MapaRed\Models\MapaRedFiber as F;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Item #1653 — rama de luz desde el cliente, datos sintéticos genéricos. Correr por nombre de archivo. */
class RutaLuzClienteTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::firstOrCreate(['name' => 'mapa_red_view', 'guard_name' => 'web']);
        $u = User::forceCreate(['name' => 'Prueba ruta luz cliente', 'login_user' => 'prueba_ruta_luz_cli', 'email' => 'prueba_ruta_luz_cli@sistema.local', 'estado' => 'activo']);
        $u->givePermissionTo('mapa_red_view');
        $this->actingAs($u);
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

    public function test_cliente_ligado_devuelve_solo_su_rama(): void
    {
        $c = $this->cadena();
        $r = $this->getJson('/mapa-red/api/ruta-luz/cliente/777001?fresco=1')->assertOk()->json();
        $this->assertSame('Cliente #777001', $r['cliente']);
        $this->assertNull($r['motivo']);
        $this->assertCount(1, $r['puertos']);
        $p = $r['puertos'][0];
        $this->assertSame($c['pon'], $p['pon_puerto_id']);
        $tipos = array_column($p['camino'], 'tipo');
        $this->assertSame('olt_pon', $tipos[0]);
        $this->assertSame('puerto_cliente', end($tipos));
        $this->assertSame(1, count(array_filter($tipos, fn ($t) => $t === 'puerto_cliente')));
        // la rama del otro cliente (sin NAP) no entra: ni su puerto ni su empalme
        $this->assertNotContains('empalme', $tipos);
        $ids = array_column($p['camino'], 'id');
        $byId = array_column($p['camino'], null, 'id');
        foreach ($p['camino'] as $n) {
            $this->assertTrue($n['padre'] === null || in_array($n['padre'], $ids, true));
        }
        $this->assertSame('Cliente #777001', end($p['camino'])['etiqueta']);
        $this->assertArrayNotHasKey('potencia', $p);
        $this->assertNotEmpty($byId);
    }

    private function cliente(int $id, ?string $geodata): void
    {
        DB::table('client_main_information')->where('id', $id)->delete();
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        DB::table('client_main_information')->insert(['id' => $id, 'client_id' => $id, 'name' => 'Prueba', 'geodata' => $geodata]);
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }

    private function tramoFinal(): array
    {
        return $this->getJson('/mapa-red/api/ruta-luz/cliente/777001?fresco=1')->assertOk()->json('puertos.0.tramo_final');
    }

    public function test_tramo_final_sin_traza_es_recta_aproximada(): void
    {
        $this->cadena(); // la NAP está en (0, 8)
        $this->cliente(777001, '0.001,8');
        $t = $this->tramoFinal();
        $this->assertTrue($t['aproximado']);
        $this->assertEquals([[0, 8], [0.001, 8]], $t['coords']);
        $this->assertGreaterThan(100, $t['longitud_m']);
        $this->assertNotEmpty($t['aviso']);
    }

    public function test_tramo_final_por_postes(): void
    {
        $this->cadena();
        $this->cliente(777001, '0.0006,8');
        config(['mapared.drop_postes.tramo_max_m' => 50, 'mapared.drop_postes.desvio_max_fraccion' => 0.5]);
        $this->caja('pole', 0.0003, 8.0001);
        $t = $this->tramoFinal();
        $this->assertFalse($t['aproximado']);
        $this->assertNull($t['aviso']);
        $this->assertCount(3, $t['coords']);
        $this->assertEquals([0.0003, 8.0001], $t['coords'][1]);
    }

    public function test_tramo_final_sin_ubicacion_dice_que_falta(): void
    {
        $this->cadena();
        $this->cliente(777001, '');
        $t = $this->tramoFinal();
        $this->assertNull($t['coords']);
        $this->assertStringContainsString('cliente', $t['aviso']);
    }

    public function test_cliente_sin_liga_da_motivo(): void
    {
        $this->cadena();
        $r = $this->getJson('/mapa-red/api/ruta-luz/cliente/999999?fresco=1')->assertOk()->json();
        $this->assertNull($r['liga']);
        $this->assertSame([], $r['puertos']);
        $this->assertNotEmpty($r['motivo']);
        // puerto suelto, sin camino
        $this->port($this->dev('client'), 'in', '1', 555001);
        $r = $this->getJson('/mapa-red/api/ruta-luz/cliente/555001?fresco=1')->assertOk()->json();
        $this->assertNull($r['liga']);
        $this->assertNotEmpty($r['motivo']);
    }

    public function test_potencia_opcional_y_permiso(): void
    {
        $this->cadena();
        $r = $this->getJson('/mapa-red/api/ruta-luz/cliente/777001?fresco=1&potencia=1')->assertOk()->json();
        $this->assertNotEmpty($r['puertos'][0]['potencia']);
        $ids = array_column($r['puertos'][0]['camino'], 'id');
        foreach ($r['puertos'][0]['potencia'] as $n) {
            $this->assertContains($n['id'], $ids);
        }
        $sin = User::forceCreate(['name' => 'Sin permiso', 'login_user' => 'prueba_ruta_luz_cli_n', 'email' => 'prueba_ruta_luz_cli_n@sistema.local', 'estado' => 'activo']);
        $this->actingAs($sin)->getJson('/mapa-red/api/ruta-luz/cliente/777001')->assertForbidden();
    }
}
