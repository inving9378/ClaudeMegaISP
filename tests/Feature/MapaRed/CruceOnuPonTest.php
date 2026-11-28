<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Services\CruceOnuPonService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * #1633 — cruce opcional liga↔ONU vía FuenteDatosOlt: solo conteos de coincidencias y diferencias.
 * Datos sintéticos genéricos en transacción; correr SOLO por nombre de archivo (megaisp_test).
 */
class CruceOnuPonTest extends TestCase
{
    use DatabaseTransactions;

    public function test_cuenta_coincidencias_diferencias_sin_onu_y_sin_olt(): void
    {
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $now = now()->toDateTimeString();
        $olt = DB::table('olts')->insertGetId(['name' => 'OLT PRUEBA', 'olt_hardware_version' => 'M', 'created_at' => $now, 'updated_at' => $now]);
        // ONUs: clientes 9001 en 1/0, 9002 en 1/1; 9003 sin ONU.
        foreach ([['PRUEBA01', 1, 0, 9001], ['PRUEBA02', 1, 1, 9002]] as [$sn, $b, $p, $c]) {
            DB::table('olt_onus')->insert(['olt_id' => $olt, 'sn' => $sn, 'board' => $b, 'port' => $p, 'onu' => '1', 'status' => 'Online', 'client_id' => $c, 'created_at' => $now, 'updated_at' => $now]);
        }
        $equipo = fn ($oltId) => DB::table('mapared_devices')->insertGetId(['name' => 'Olt prueba', 'type' => 'olt', 'olt_id' => $oltId, 'data' => json_encode(['primera_tarjeta' => 1]), 'created_at' => $now, 'updated_at' => $now]);
        $puerto = fn ($dev, $card, $name) => DB::table('mapared_devices_ports')->insertGetId(['device_id' => $dev, 'name' => $name, 'type' => 'out', 'card' => $card, 'created_at' => $now, 'updated_at' => $now]);
        $ligada = $equipo($olt);
        $suelta = $equipo(null);
        $p10 = $puerto($ligada, 1, '00'); // slot 1 puerto 0
        $p11 = $puerto($ligada, 1, '01');
        $pSin = $puerto($suelta, 1, '00');

        $r = app(CruceOnuPonService::class)->cruzar([9001 => $p10, 9002 => $p10, 9003 => $p11, 9004 => $pSin]);

        $this->assertSame(4, $r['evaluados']);
        $this->assertSame(1, $r['coinciden']);
        $this->assertSame(1, $r['difieren']);
        $this->assertSame(1, $r['sin_onu']);
        $this->assertSame(1, $r['sin_olt']);
        $this->assertSame([['cliente_id' => 9002, 'puerto_id' => $p10, 'topologico' => '1/0', 'olt' => '1/1']], $r['diferencias']);
        $this->assertSame('sin_olt_ligada', app(CruceOnuPonService::class)->cruzar([9004 => $pSin])['estado']);
    }
}
