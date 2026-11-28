<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Services\PuertoPonResumenService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Item #1445 — resumen del puerto PON, datos sintéticos (sin clientes reales). */
class PuertoPonResumenServiceTest extends TestCase
{
    use DatabaseTransactions;

    private function dev(string $tipo, ?int $layer = null): int
    {
        return DB::table('mapared_devices')->insertGetId(['name' => $tipo, 'type' => $tipo, 'layer_id' => $layer]);
    }

    private function port(int $dev, string $tipo, ?int $cli = null): int
    {
        return DB::table('mapared_devices_ports')->insertGetId(['name' => '1', 'type' => $tipo, 'device_id' => $dev, 'client_id' => $cli]);
    }

    private function une(int $a, int $b): void
    {
        $p = \App\Modules\Addons\MapaRed\Models\MapaRedDevicePort::class;
        DB::table('mapared_devices_ports_connections')->insert(['from_type' => $p, 'from_id' => $a, 'to_type' => $p, 'to_id' => $b, 'from_element' => 'p'.$a, 'to_element' => 'p'.$b, 'layer_id' => 0]);
    }

    private ?int $oltCache = null;

    private function oltId(): int
    {
        return $this->oltCache ??= DB::table('olts')->insertGetId(['name' => 'OLT-PRUEBA-1445']);
    }

    private function onu(int $cli, string $status, string $signal, ?float $rx): void
    {
        DB::table('olt_onus')->insert(['sn' => 'TEST'.$cli, 'olt_id' => $this->oltId(), 'client_id' => $cli, 'status' => $status, 'signal' => $signal, 'signal_1490' => $rx]);
    }

    public function test_resume_cajas_clientes_y_potencia(): void
    {
        $caja = DB::table('mapared_layers')->insertGetId(['type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'coords' => '[]', 'dialog' => 'service_box', 'data' => json_encode(['name' => 'CAJA TEST']), 'text' => 'CAJA TEST']);
        $pon = $this->port($this->dev('olt'), 'out');
        $sp = $this->dev('splitter');
        $this->une($pon, $this->port($sp, 'in'));
        foreach ([[900001, 'Online', 'Very good', -20.0], [900002, 'Offline', 'Warning', -26.0], [900003, 'Online', 'Very good', null]] as [$cli, $st, $sg, $rx]) {
            $this->une($this->port($sp, 'out'), $this->port($this->dev('client', $caja), 'in', $cli));
            $this->onu($cli, $st, $sg, $rx);
        }

        $r = app(PuertoPonResumenService::class)->resumir($pon);

        $this->assertSame(3, $r['resumen']['num_clientes']);
        $this->assertSame(1, $r['resumen']['num_cajas']);
        $this->assertSame(-26.0, $r['resumen']['potencia_min']);
        $this->assertSame(-23.0, $r['resumen']['potencia_prom']);
        $this->assertSame(1, $r['resumen']['clientes_alarma']);
        $this->assertSame('rojo', $r['cajas'][0]['semaforo']);
        $this->assertSame(3, $r['cajas'][0]['num_clientes']);
        // #1551: la ficha centra el mapa con la posición de la caja (null si la capa no tiene coordenadas).
        $this->assertArrayHasKey('posicion', $r['cajas'][0]);
    }

    public function test_puerto_sin_cajas_resumen_en_cero(): void
    {
        $pon = $this->port($this->dev('olt'), 'out');
        $r = app(PuertoPonResumenService::class)->resumir($pon);
        $this->assertSame([], $r['cajas']);
        $this->assertSame(0, $r['resumen']['num_clientes']);
        $this->assertSame(0, $r['resumen']['num_cajas']);
        $this->assertNull($r['resumen']['potencia_min']);
    }

    public function test_pocas_consultas_de_onus(): void
    {
        $pon = $this->port($this->dev('olt'), 'out');
        $sp = $this->dev('splitter');
        $this->une($pon, $this->port($sp, 'in'));
        for ($k = 0; $k < 10; $k++) {
            $this->une($this->port($sp, 'out'), $this->port($this->dev('client'), 'in', 910000 + $k));
        }
        $svc = app(PuertoPonResumenService::class);
        DB::enableQueryLog();
        $svc->resumir($pon);
        $onu = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'olt_onus'))->count();
        $this->assertSame(1, $onu);
    }
}
