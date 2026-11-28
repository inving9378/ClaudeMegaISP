<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort as P;
use App\Modules\Addons\MapaRed\Services\RedGraphService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Item #1555 — el abanico PON lee por niveles: pocas consultas con 100 cajas en 3 niveles de splitter (datos sintéticos). */
class AbanicoPonNivelesTest extends TestCase
{
    use DatabaseTransactions;

    private function dev(string $tipo, ?int $layer = null): int
    {
        return DB::table('mapared_devices')->insertGetId(['name' => $tipo, 'type' => $tipo, 'layer_id' => $layer]);
    }

    private function port(int $dev, string $tipo, string $n = '1', ?int $cli = null): int
    {
        return DB::table('mapared_devices_ports')->insertGetId(['name' => $n, 'type' => $tipo, 'device_id' => $dev, 'client_id' => $cli]);
    }

    private function une(int $a, int $b): void
    {
        DB::table('mapared_devices_ports_connections')->insert(['from_type' => P::class, 'from_id' => $a, 'to_type' => P::class, 'to_id' => $b, 'from_element' => 'p'.$a, 'to_element' => 'p'.$b, 'layer_id' => 0]);
    }

    private function caja(int $n): int
    {
        return DB::table('mapared_layers')->insertGetId(['type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'coords' => '[]', 'dialog' => 'service_box', 'data' => json_encode(['name' => 'CAJA '.$n]), 'text' => 'CAJA '.$n]);
    }

    /** Cuelga un splitter 1xN de $in; devuelve los puertos de salida. */
    private function splitter(int $in, int $n): array
    {
        $sp = $this->dev('splitter');
        $this->une($in, $this->port($sp, 'in'));
        $outs = [];
        for ($k = 1; $k <= $n; $k++) {
            $outs[] = $this->port($sp, 'out', (string) $k);
        }

        return $outs;
    }

    public function test_cien_cajas_en_tres_niveles_con_pocas_consultas(): void
    {
        $pon = $this->port($this->dev('olt'), 'out');
        $n = 0;
        $nivel2 = $this->splitter($pon, 4);
        foreach ($nivel2 as $o2) {
            foreach ($this->splitter($o2, 5) as $o3) {
                foreach ($this->splitter($o3, 5) as $o4) {
                    $n++;
                    $this->une($o4, $this->port($this->dev('client', $this->caja($n)), 'in', '1', 910000 + $n));
                }
            }
        }
        $this->assertSame(100, $n);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $r = app(RedGraphService::class)->abanicoDesdePuertoPon($pon);
        $consultas = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertFalse($r['truncado']);
        $this->assertCount(100, $r['cajas']);
        $this->assertSame(100, $r['total_clientes']);
        $this->assertLessThan(60, $consultas, "consultas: $consultas");
    }

    public function test_tope_de_nodos_marca_truncado(): void
    {
        $pon = $this->port($this->dev('olt'), 'out');
        foreach ($this->splitter($pon, 3) as $o) {
            $this->une($o, $this->port($this->dev('client'), 'in', '1', 920000 + $o));
        }
        $r = app(RedGraphService::class)->abanicoDesdePuertoPon($pon, 2);
        $this->assertTrue($r['truncado']);
    }
}
