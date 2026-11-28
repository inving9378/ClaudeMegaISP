<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort as P;
use App\Modules\Addons\MapaRed\Models\MapaRedFiber as F;
use App\Modules\Addons\MapaRed\Services\RutaLuzService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Item #1624 (luz F1) — árbol de la luz desde un puerto PON, cadena sintética genérica. Correr por nombre de archivo. */
class RutaLuzTest extends TestCase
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

    private function porTipo(array $nodos, string $tipo): array
    {
        return array_values(array_filter($nodos, fn ($n) => $n['tipo'] === $tipo));
    }

    public function test_cadena_completa_con_padres_niveles_y_clientes(): void
    {
        $c = $this->cadena();
        $r = app(RutaLuzService::class)->desdePuertoPon($c['pon']);

        $this->assertNull($r['motivo']);
        $this->assertSame(2, $r['total_clientes']);
        $this->assertStringContainsString('no es estado en vivo', $r['aviso']);
        $nodos = array_column($r['nodos'], null, 'id');

        $this->assertSame('olt_pon', $r['nodos'][0]['tipo']);
        $this->assertNull($r['nodos'][0]['padre']);
        $this->assertCount(1, $this->porTipo($r['nodos'], 'odf'));
        $sps = $this->porTipo($r['nodos'], 'splitter');
        $this->assertSame(['N1', 'N2'], array_column($sps, 'nivel'));
        $this->assertSame('1:8', $sps[0]['relacion']);
        $this->assertSame($c['mufa'], $sps[0]['caja_id']);
        $this->assertSame($c['nap'], $sps[1]['caja_id']);

        // cada nodo (salvo la raíz) tiene un padre que existe y la cadena sube hasta la OLT
        foreach ($r['nodos'] as $n) {
            for ($x = $n; $x['padre'] !== null; $x = $nodos[$x['padre']]) {
                $this->assertArrayHasKey($x['padre'], $nodos);
            }
            $this->assertSame('olt_pon', $x['tipo']);
        }
        // N2 cuelga de un tramo que cuelga de N1
        $padreN2 = $nodos[$sps[1]['padre']];
        $this->assertSame('tramo', $padreN2['tipo']);
        $this->assertSame($sps[0]['id'], $padreN2['padre']);
        $cli = $this->porTipo($r['nodos'], 'puerto_cliente');
        $this->assertCount(2, $cli);
        // La etiqueta del puerto de cliente nunca lleva el nombre del equipo del cliente (suele ser su nombre).
        foreach ($cli as $x) {
            $this->assertMatchesRegularExpression('/^(Cliente #\d+|Puerto de cliente )/', $x['etiqueta']);
        }
    }

    public function test_ruta_recortada_y_distancia_proporcional_o_sin_distancia(): void
    {
        $c = $this->cadena();
        $r = app(RutaLuzService::class)->desdePuertoPon($c['pon']);
        $tramos = $this->porTipo($r['nodos'], 'tramo');

        $a = $tramos[0]; // troncal: de la caja site (0,0) a la mufa (0,4) de una ruta de 0..10
        $this->assertTrue($a['recorte']['aplicado']);
        $this->assertCount(3, $a['recorte']['coords']);
        $this->assertSame(1000.0, $a['distancia']['ruta_total']);
        $this->assertEqualsWithDelta(400.0, $a['distancia']['tramo'], 1.0);
        $this->assertFalse($a['sin_distancia']);
        $this->assertSame('azul', $a['hilo']['color']);

        $sin = array_values(array_filter($tramos, fn ($t) => $t['sin_distancia']));
        $this->assertNotEmpty($sin);
        $this->assertNull($sin[0]['distancia']['tramo']);
        $this->assertNull($sin[0]['distancia']['ruta_total']);
    }

    public function test_fusion_sin_dato(): void
    {
        $c = $this->cadena();
        $r = app(RutaLuzService::class)->desdePuertoPon($c['pon']);
        $emp = $this->porTipo($r['nodos'], 'empalme');
        $this->assertCount(1, $emp);
        $this->assertTrue($emp[0]['sin_dato']);
        $this->assertNull($emp[0]['caja_id']);
    }

    public function test_tope_de_nodos_y_puerto_invalido(): void
    {
        $c = $this->cadena();
        $svc = app(RutaLuzService::class);
        $this->assertTrue($svc->desdePuertoPon($c['pon'], 3)['truncado']);
        $this->assertNotNull($svc->desdePuertoPon(987654321)['motivo']);
        $this->assertNotNull($svc->desdePuertoPon($c['cli'])['motivo']);
    }

    public function test_hacia_caja_devuelve_pon_y_camino(): void
    {
        $c = $this->cadena();
        $r = app(RutaLuzService::class)->haciaCaja($c['nap']);
        $this->assertCount(1, $r['puertos_pon']);
        $this->assertSame($c['pon'], $r['puertos_pon'][0]['puerto_id']);
        $tipos = array_column($r['puertos_pon'][0]['camino'], 'tipo');
        $this->assertContains('splitter', $tipos);
        $this->assertSame('olt_pon', $tipos[0]);
        $this->assertNotNull(app(RutaLuzService::class)->haciaCaja(987654321)['motivo']);
    }

    public function test_endpoints_con_y_sin_permiso(): void
    {
        $c = $this->cadena();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $mk = function (array $permisos, string $n) {
            $u = User::forceCreate(['name' => 'Prueba ruta luz', 'login_user' => 'prueba_ruta_luz_'.$n, 'email' => "prueba_ruta_luz_{$n}@sistema.local", 'estado' => 'activo']);
            foreach ($permisos as $p) {
                Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
            }
            $u->givePermissionTo($permisos);

            return $u;
        };
        $this->actingAs($mk(['mapa_red_view'], 'a'))->getJson('/mapa-red/api/ruta-luz/puerto/'.$c['pon'].'?fresco=1')
            ->assertOk()->assertJsonStructure(['puerto_id', 'origen', 'nodos', 'aviso']);
        $this->actingAs($mk(['mapa_red_view'], 'b'))->getJson('/mapa-red/api/ruta-luz/caja/'.$c['nap'].'?fresco=1')
            ->assertOk()->assertJsonStructure(['caja_id', 'puertos_pon']);
        $this->actingAs($mk([], 'c'))->getJson('/mapa-red/api/ruta-luz/puerto/'.$c['pon'])->assertForbidden();
    }

    public function test_potencia_opcional_es_aditiva_y_no_cambia_la_respuesta_por_defecto(): void
    {
        $c = $this->cadena();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::firstOrCreate(['name' => 'mapa_red_view', 'guard_name' => 'web']);
        $u = User::forceCreate(['name' => 'Prueba ruta luz', 'login_user' => 'prueba_ruta_luz_p', 'email' => 'prueba_ruta_luz_p@sistema.local', 'estado' => 'activo']);
        $u->givePermissionTo('mapa_red_view');
        $this->actingAs($u);

        $base = $this->getJson('/mapa-red/api/ruta-luz/puerto/'.$c['pon'].'?fresco=1')->assertOk()->json();
        $this->assertArrayNotHasKey('potencia', $base);
        $con = $this->getJson('/mapa-red/api/ruta-luz/puerto/'.$c['pon'].'?fresco=1&potencia=1')->assertOk()->json();
        $this->assertSame($base, array_diff_key($con, ['potencia' => 1]));
        $this->assertNotEmpty($con['potencia']['nodos']);
        $this->assertStringContainsString('esperado', $con['potencia']['etiqueta']);

        $cajaBase = $this->getJson('/mapa-red/api/ruta-luz/caja/'.$c['nap'].'?fresco=1')->assertOk()->json();
        $this->assertArrayNotHasKey('potencia', $cajaBase['puertos_pon'][0]);
        $cajaCon = $this->getJson('/mapa-red/api/ruta-luz/caja/'.$c['nap'].'?fresco=1&potencia=1')->assertOk()->json();
        $this->assertNotEmpty($cajaCon['puertos_pon'][0]['potencia']);

        // la clave de caché distingue ambas variantes: pedir sin el parámetro tras pedir con él no lo arrastra
        $this->getJson('/mapa-red/api/ruta-luz/puerto/'.$c['pon'].'?potencia=1')->assertOk();
        $this->assertArrayNotHasKey('potencia', $this->getJson('/mapa-red/api/ruta-luz/puerto/'.$c['pon'])->json());
    }
}
