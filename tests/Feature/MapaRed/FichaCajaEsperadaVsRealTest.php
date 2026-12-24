<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort as P;
use App\Modules\Addons\MapaRed\Models\MapaRedFiber as F;
use App\Modules\Addons\MapaRed\Services\FichaCajaService;
use App\Modules\Addons\MapaRed\Services\LuzEsperadaVsRealService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** #1651 — esperada vs medida por caja, etiqueta del PON y deduplicado de salidas. Datos sintéticos. Por nombre de archivo (megaisp_test). */
class FichaCajaEsperadaVsRealTest extends TestCase
{
    use DatabaseTransactions;

    private function marker(string $dialog): int
    {
        return DB::table('mapared_layers')->insertGetId(['type' => 'marker', 'dialog' => $dialog, 'text' => 'caja', 'route' => '', 'icon' => '', 'label' => '', 'coords' => '[]', 'data' => '{}', 'lat' => 0, 'lng' => 0]);
    }

    private function dev(string $t, ?int $caja = null, ?int $olt = null, string $n = null): int
    {
        return DB::table('mapared_devices')->insertGetId(['name' => $n ?? $t, 'type' => $t, 'layer_id' => $caja, 'olt_id' => $olt]);
    }

    private function port(int $dev, string $t, string $n = '1', ?int $cli = null, ?string $card = null): int
    {
        return DB::table('mapared_devices_ports')->insertGetId(['name' => $n, 'type' => $t, 'device_id' => $dev, 'client_id' => $cli, 'card' => $card]);
    }

    private function une(string $ta, int $a, string $tb, int $b, int $caja = 0): void
    {
        DB::table('mapared_devices_ports_connections')->insert(['from_type' => $ta, 'from_id' => $a, 'to_type' => $tb, 'to_id' => $b, 'from_element' => 'a'.$a, 'to_element' => 'b'.$b, 'layer_id' => $caja]);
    }

    /** @return array{nap:int,olt:int} */
    private function cadena(array $clientes): array
    {
        $now = now()->toDateTimeString();
        $olt = DB::table('olts')->insertGetId(['name' => 'OLT PRUEBA', 'olt_hardware_version' => 'M', 'created_at' => $now, 'updated_at' => $now]);
        $site = $this->marker('site');
        $nap = $this->marker('service_box');
        $pon = $this->port($this->dev('olt', $site, $olt, 'OLT-GEN'), 'out', '3', null, '2');
        $odfIn = $this->port($this->dev('odf', $site), 'in');
        $this->une(P::class, $pon, P::class, $odfIn, $site);
        $l = DB::table('mapared_layers')->insertGetId(['type' => 'polyline', 'dialog' => 'fiber', 'text' => 'ruta', 'route' => '', 'icon' => '', 'label' => '', 'data' => '{}', 'coords' => '[[0,0],[0,2]]', 'distance' => 1000]);
        $f = DB::table('mapared_fibers')->insertGetId(['buffer' => 1, 'number' => 1, 'color' => 'azul', 'fiber_id' => $l]);
        $this->une(P::class, $odfIn, F::class, $f, $site);
        $sp = $this->dev('splitter', $nap);
        $this->une(F::class, $f, P::class, $this->port($sp, 'in'), $nap);
        $outs = [];
        for ($k = 1; $k <= 8; $k++) {
            $outs[$k] = $this->port($sp, 'out', (string) $k);
        }
        foreach ($clientes as $i => $cid) {
            $cli = $this->port($this->dev('client', $nap), 'in', (string) ($i + 1), $cid);
            $this->une(P::class, $outs[$i + 1], P::class, $cli, $nap);
        }

        return ['nap' => $nap, 'olt' => $olt];
    }

    /** #3296: ficha (cmi.id) cuyo clients.id es otro. */
    private function ficha(int $cmiId): int
    {
        $u = (int) (DB::table('users')->value('id') ?: \App\Models\User::factory()->create()->id);
        $clientId = DB::table('clients')->insertGetId(['id' => $cmiId + 50000, 'created_by' => $u, 'updated_by' => $u, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('client_main_information')->insert(['id' => $cmiId, 'client_id' => $clientId, 'name' => 'FICTICIO']);

        return $clientId;
    }

    public function test_por_caja_ok_desvio_y_sin_dato(): void
    {
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $now = now()->toDateTimeString();
        $c = $this->cadena([9201, 9202, 9203]);
        $svc = app(LuzEsperadaVsRealService::class);
        $base = $svc->porCaja($c['nap']);
        $this->assertSame('sin_onu', $base['filas'][0]['motivo']);
        $this->assertStringContainsString('ONU', $base['filas'][0]['motivo_texto']);
        $esp = $base['filas'][0]['esperada_dbm'];
        $this->assertNotNull($esp);

        $onu = fn ($sn, $cid, $rx) => DB::table('olt_onus')->insert(['olt_id' => $c['olt'], 'sn' => $sn, 'board' => 1, 'port' => 0, 'onu' => '1', 'status' => 'Online', 'client_id' => $cid, 'signal_1490' => $rx, 'created_at' => $now, 'updated_at' => $now]);
        $onu('PRUEBA11', $this->ficha(9201), $esp + 1.0);
        $onu('PRUEBA12', $this->ficha(9202), $esp - 6.0);

        $r = $svc->porCaja($c['nap']);
        $this->assertSame(['ok' => 1, 'desvio' => 1, 'sin_dato' => 1], $r['resumen']);
        $this->assertSame('Cliente #9201', $r['filas'][0]['cliente']);
        $this->assertSame('ok', $r['filas'][0]['estado']);
        $this->assertSame('desvio', $r['filas'][1]['estado']);
        $this->assertSame('sin_onu', $r['filas'][2]['motivo']);
        $this->assertArrayNotHasKey('nombre', $r['filas'][0]);
        $this->assertFalse($svc->porCaja(987654321)['existe']);
    }

    public function test_endpoint_y_permiso(): void
    {
        $c = $this->cadena([9301]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $mk = function (array $permisos, string $n) {
            $u = User::forceCreate(['name' => 'Prueba esperada caja', 'login_user' => 'prueba_esp_caja_'.$n, 'email' => "prueba_esp_caja_{$n}@sistema.local", 'estado' => 'activo']);
            foreach ($permisos as $p) {
                Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
            }
            $u->givePermissionTo($permisos);

            return $u;
        };
        $this->actingAs($mk(['mapa_red_view'], 'a'))->getJson('/mapa-red/api/luz/esperada-vs-real/caja/'.$c['nap'])
            ->assertOk()->assertJsonStructure(['caja_id', 'resumen' => ['ok', 'desvio', 'sin_dato'], 'filas'])->assertJsonPath('filas.0.cliente', 'Cliente #9301');
        $this->actingAs($mk(['mapa_red_view'], 'b'))->getJson('/mapa-red/api/luz/esperada-vs-real/caja/987654321')->assertNotFound();
        $this->actingAs($mk([], 'c'))->getJson('/mapa-red/api/luz/esperada-vs-real/caja/'.$c['nap'])->assertForbidden();
    }

    public function test_etiqueta_del_pon_y_salidas_sin_repetir(): void
    {
        $c = $this->cadena([9401]);
        // Dos filas de hilo que son el mismo hilo físico (mismo cable, tubo y número), ambas unidas en la caja.
        $cable = DB::table('mapared_layers')->insertGetId(['type' => 'polyline', 'dialog' => 'fiber', 'text' => 'sal', 'route' => '', 'icon' => '', 'label' => '', 'data' => '{}', 'coords' => '[[0,2],[0,4]]', 'distance' => 10]);
        $h1 = DB::table('mapared_fibers')->insertGetId(['buffer' => 1, 'number' => 5, 'color' => 'verde', 'fiber_id' => $cable]);
        $h2 = DB::table('mapared_fibers')->insertGetId(['buffer' => 1, 'number' => 5, 'color' => 'verde', 'fiber_id' => $cable]);
        $p = DB::table('mapared_devices_ports')->where('type', 'out')->value('id');
        $this->une(P::class, $p, F::class, $h1, $c['nap']);
        $this->une(P::class, $p, F::class, $h2, $c['nap']);

        $f = app(FichaCajaService::class)->ficha($c['nap']);
        $this->assertCount(1, $f['hilos_salida']);
        $this->assertSame('OLT OLT-GEN · tarjeta 2 / puerto 3', $f['alimentada_por'][0]['etiqueta']);
    }
}
