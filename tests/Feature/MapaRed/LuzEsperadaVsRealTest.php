<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort as P;
use App\Modules\Addons\MapaRed\Models\MapaRedFiber as F;
use App\Modules\Addons\MapaRed\Services\LuzEsperadaVsRealService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** #1647 (luz F5) — esperada vs reportada con cadena sintética genérica. Correr por nombre de archivo (megaisp_test). */
class LuzEsperadaVsRealTest extends TestCase
{
    use DatabaseTransactions;

    private function dev(string $tipo, ?int $caja = null, ?int $olt = null): int
    {
        return DB::table('mapared_devices')->insertGetId(['name' => $tipo, 'type' => $tipo, 'layer_id' => $caja, 'olt_id' => $olt]);
    }

    private function port(int $dev, string $tipo, string $n = '1', ?int $cli = null): int
    {
        return DB::table('mapared_devices_ports')->insertGetId(['name' => $n, 'type' => $tipo, 'device_id' => $dev, 'client_id' => $cli]);
    }

    private function une(string $ta, int $a, string $tb, int $b, int $caja = 0): void
    {
        DB::table('mapared_devices_ports_connections')->insert(['from_type' => $ta, 'from_id' => $a, 'to_type' => $tb, 'to_id' => $b, 'from_element' => 'a'.$a, 'to_element' => 'b'.$b, 'layer_id' => $caja]);
    }

    private function marker(string $dialog): int
    {
        return DB::table('mapared_layers')->insertGetId(['type' => 'marker', 'dialog' => $dialog, 'text' => 'caja', 'route' => '', 'icon' => '', 'label' => '', 'coords' => '[]', 'data' => '{}', 'lat' => 0, 'lng' => 0]);
    }

    /** PON → ODF → cable (dist) → splitter 1:8 → cliente. */
    private function cadena(int $oltId, ?float $dist, array $clientes): int
    {
        $site = $this->marker('site');
        $nap = $this->marker('service_box');
        $pon = $this->port($this->dev('olt', $site, $oltId), 'out');
        $odfIn = $this->port($this->dev('odf', $site), 'in');
        $this->une(P::class, $pon, P::class, $odfIn, $site);
        $l = DB::table('mapared_layers')->insertGetId(['type' => 'polyline', 'dialog' => 'fiber', 'text' => 'ruta', 'route' => '', 'icon' => '', 'label' => '', 'data' => '{}', 'coords' => '[[0,0],[0,2]]', 'distance' => $dist ?? 0]);
        $f = DB::table('mapared_fibers')->insertGetId(['buffer' => 1, 'number' => 1, 'color' => 'azul', 'fiber_id' => $l]);
        $this->une(P::class, $odfIn, F::class, $f, $site);
        $sp = $this->dev('splitter', $nap);
        $this->une(F::class, $f, P::class, $this->port($sp, 'in'), $nap);
        $outs = [];
        for ($k = 1; $k <= 8; $k++) {
            $outs[$k] = $this->port($sp, 'out', (string) $k);
        }
        foreach ($clientes as $i => $cid) {
            $cli = $this->port($this->dev('client', $nap), 'in', '1', $cid);
            $this->une(P::class, $outs[$i + 1], P::class, $cli, $nap);
        }

        return $pon;
    }

    /** #3296: ficha (cmi.id) cuyo clients.id es otro. */
    private function ficha(int $cmiId): int
    {
        $u = (int) (DB::table('users')->value('id') ?: \App\Models\User::factory()->create()->id);
        $clientId = DB::table('clients')->insertGetId(['id' => $cmiId + 50000, 'created_by' => $u, 'updated_by' => $u, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('client_main_information')->insert(['id' => $cmiId, 'client_id' => $clientId, 'name' => 'FICTICIO']);

        return $clientId;
    }

    public function test_estados_ok_desvio_y_sin_dato(): void
    {
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $now = now()->toDateTimeString();
        $olt = DB::table('olts')->insertGetId(['name' => 'OLT PRUEBA', 'olt_hardware_version' => 'M', 'created_at' => $now, 'updated_at' => $now]);
        $pon = $this->cadena($olt, 1000, [9101, 9102, 9103, 9104]);
        // Esperada de referencia, calculada por el mismo servicio de F4 (no se hardcodea).
        $svc = app(LuzEsperadaVsRealService::class);
        $base = $svc->evaluar([9101])[9101];
        $this->assertSame('sin_dato', $base['estado']);
        $this->assertSame('sin_onu', $base['motivo']);
        $esp = $base['esperada_dbm'];
        $this->assertNotNull($esp);

        $onu = fn ($sn, $c, $rx) => DB::table('olt_onus')->insert(['olt_id' => $olt, 'sn' => $sn, 'board' => 1, 'port' => 0, 'onu' => '1', 'status' => 'Online', 'client_id' => $c, 'signal_1490' => $rx, 'created_at' => $now, 'updated_at' => $now]);
        [$c1, $c2, $c3] = [$this->ficha(9101), $this->ficha(9102), $this->ficha(9103)];
        $this->ficha(9104);
        $onu('PRUEBA01', $c1, $esp + 1.0);
        $onu('PRUEBA02', $c2, $esp - 6.0);
        $onu('PRUEBA03', $c3, null);
        // ONU de OTRO cliente cuyo clients.id coincide con la ficha 9104: no es la suya.
        $onu('PRUEBA04', 9104, $esp);

        $r = $svc->evaluar([9101, 9102, 9103, 9104, 9999]);
        $this->assertSame('ok', $r[9101]['estado']);
        $this->assertEqualsWithDelta(1.0, $r[9101]['diferencia_db'], 0.01);
        $this->assertSame('desvio', $r[9102]['estado']);
        $this->assertSame('sin_lectura', $r[9103]['motivo']);
        $this->assertSame('sin_onu', $r[9104]['motivo']);
        $this->assertSame('sin_liga', $r[9999]['motivo']);
        $this->assertArrayNotHasKey('nombre', $r[9101]);
        $this->assertSame([], $svc->evaluar([9101], $olt + 999));
    }

    public function test_esperada_no_exacta_sin_distancia(): void
    {
        $now = now()->toDateTimeString();
        $olt = DB::table('olts')->insertGetId(['name' => 'OLT PRUEBA', 'olt_hardware_version' => 'M', 'created_at' => $now, 'updated_at' => $now]);
        $this->cadena($olt, null, [9201]);
        $r = app(LuzEsperadaVsRealService::class)->evaluar([9201]);
        $this->assertSame('esperada_no_exacta', $r[9201]['motivo']);
    }
}
