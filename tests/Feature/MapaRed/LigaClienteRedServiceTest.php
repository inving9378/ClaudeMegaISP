<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Services\LigaClienteRedService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** #1631 — datos sintéticos: cliente → drop → NAP(splitter) → fibra → splitter 1er nivel → fibra → OLT. */
class LigaClienteRedServiceTest extends TestCase
{
    private const P = 'App\\Modules\\Addons\\MapaRed\\Models\\MapaRedDevicePort';

    private function dev(string $type, ?int $layer, ?array $data = null): int
    {
        return DB::table('mapared_devices')->insertGetId(['name' => 'x', 'type' => $type, 'layer_id' => $layer, 'data' => $data ? json_encode($data) : null]);
    }

    private function port(int $dev, string $type, string $name, ?int $cliente = null): int
    {
        return DB::table('mapared_devices_ports')->insertGetId(['name' => $name, 'type' => $type, 'device_id' => $dev, 'client_id' => $cliente]);
    }

    private function con(int $a, int $b): void
    {
        DB::table('mapared_devices_ports_connections')->insert(['from_type' => self::P, 'from_id' => $a, 'to_type' => self::P, 'to_id' => $b, 'from_element' => 'p', 'to_element' => 'p', 'layer_id' => 0]);
    }

    public function test_liga_completa_y_sin_determinar(): void
    {
        $cli = $this->port($this->dev('client', null), 'in', '', 990001);
        $nap = $this->dev('splitter', 111, ['ports' => 16]);
        $napIn = $this->port($nap, 'in', 'IN');
        $napOut = $this->port($nap, 'out', '03');
        $this->con($cli, $napOut);
        $spl = $this->dev('splitter', 222, ['ports' => 8]);
        $splIn = $this->port($spl, 'in', 'IN');
        $splOut = $this->port($spl, 'out', '01');
        $this->con($napIn, $splOut);
        $olt = $this->dev('olt', null);
        $pon = $this->port($olt, 'out', '05');
        $this->con($splIn, $pon);

        $s = new LigaClienteRedService();
        $r = $s->paraCliente(990001);
        $this->assertSame('ligado', $r['estado']);
        $l = $r['liga'];
        $this->assertSame(111, $l['caja_layer_id']);
        $this->assertSame($napOut, $l['nap_puerto_id']);
        $this->assertSame('1:16', $l['splitter_razon']);
        $this->assertSame(2, $l['splitters_en_ruta']);
        $this->assertSame($pon, $l['pon_puerto_id']);
        $this->assertSame($olt, $l['olt_device_id']);

        $sin = $s->paraCliente(990002);
        $this->assertSame(LigaClienteRedService::SIN_DETERMINAR, $sin['estado']);
        $this->assertNull($sin['liga']);
    }
}
