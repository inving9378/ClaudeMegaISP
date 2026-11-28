<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort as P;
use App\Modules\Addons\MapaRed\Services\RedGraphService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Item #1367 — abanico aguas abajo desde un puerto PON, datos sintéticos. */
class LamparaPuertoOltTest extends TestCase
{
    use DatabaseTransactions;

    private function dev(string $tipo, string $nombre = null): int
    {
        return DB::table('mapared_devices')->insertGetId(['name' => $nombre ?? $tipo, 'type' => $tipo]);
    }

    private function port(int $dev, string $tipo, string $n = '1', ?int $cli = null): int
    {
        return DB::table('mapared_devices_ports')->insertGetId(['name' => $n, 'type' => $tipo, 'device_id' => $dev, 'client_id' => $cli]);
    }

    private function une(int $a, int $b): void
    {
        DB::table('mapared_devices_ports_connections')->insert(['from_type' => P::class, 'from_id' => $a, 'to_type' => P::class, 'to_id' => $b, 'from_element' => 'p'.$a, 'to_element' => 'p'.$b, 'layer_id' => 0]);
    }

    /** OLT.pon → splitter.in ; splitter.out1..n → cliente_i */
    private function abanico(int $pon, int $clientes, int $base): void
    {
        $sp = $this->dev('splitter');
        $in = $this->port($sp, 'in');
        $this->une($pon, $in);
        for ($k = 0; $k < $clientes; $k++) {
            $o = $this->port($sp, 'out', (string) ($k + 1));
            $c = $this->port($this->dev('client'), 'in', '1', $base + $k);
            $this->une($o, $c);
        }
    }

    public function test_abanico_con_fan_out_y_clientes(): void
    {
        $olt = $this->dev('olt');
        $pon = $this->port($olt, 'out');
        $sp = $this->dev('splitter');
        $in = $this->port($sp, 'in');
        $this->une($pon, $in);
        $o1 = $this->port($sp, 'out', '1');
        $o2 = $this->port($sp, 'out', '2');
        $sp2 = $this->dev('splitter');
        $in2 = $this->port($sp2, 'in');
        $this->une($o1, $in2);
        foreach ([111, 112] as $cli) {
            $this->une($this->port($sp2, 'out', (string) $cli), $this->port($this->dev('client'), 'in', '1', 900000 + $cli));
        }
        $this->une($o2, $this->port($this->dev('client'), 'in', '1', 900113));

        $r = app(RedGraphService::class)->abanicoDesdePuertoPon($pon);
        $this->assertSame(3, $r['total_clientes']);
        $this->assertEqualsCanonicalizing([900111, 900112, 900113], array_column($r['clientes'], 'cliente_id'));
        $this->assertFalse($r['truncado']);
    }

    public function test_dos_puertos_no_se_mezclan(): void
    {
        $olt = $this->dev('olt');
        $a = $this->port($olt, 'out', '1');
        $b = $this->port($olt, 'out', '2');
        $this->abanico($a, 2, 910000);
        $this->abanico($b, 1, 920000);
        $svc = app(RedGraphService::class);
        $this->assertSame(2, $svc->abanicoDesdePuertoPon($a)['total_clientes']);
        $this->assertSame(1, $svc->abanicoDesdePuertoPon($b)['total_clientes']);
    }

    public function test_puerto_vacio_y_puerto_invalido(): void
    {
        $olt = $this->dev('olt');
        $pon = $this->port($olt, 'out');
        $svc = app(RedGraphService::class);
        $this->assertSame(0, $svc->abanicoDesdePuertoPon($pon)['total_clientes']);
        $this->assertNotNull($svc->abanicoDesdePuertoPon(987654321)['motivo']);
        $cli = $this->port($this->dev('client'), 'in');
        $this->assertNotNull($svc->abanicoDesdePuertoPon($cli)['motivo']);
    }

    public function test_ciclo_y_limite_de_nodos(): void
    {
        $olt = $this->dev('olt');
        $pon = $this->port($olt, 'out');
        $org = $this->dev('organizer');
        $i = $this->port($org, 'in', 'x');
        $o = $this->port($org, 'out', 'x');
        $this->une($pon, $i);
        $this->une($o, $i); // ciclo
        $svc = app(RedGraphService::class);
        $this->assertSame(0, $svc->abanicoDesdePuertoPon($pon)['total_clientes']);
        $this->abanico($pon, 5, 930000);
        $r = $svc->abanicoDesdePuertoPon($pon, 3);
        $this->assertTrue($r['truncado']);
    }
}
