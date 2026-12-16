<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** #2829 — columnas y accesores SFP activos (fixtures: Router de prueba / Switch de prueba). */
class PuertoSfpActivoTest extends TestCase
{
    public function test_columnas_existen(): void
    {
        foreach (['transceiver', 'conector_forma', 'pulido'] as $c) {
            $this->assertTrue(Schema::hasColumn('mapared_devices_ports', $c));
        }
    }

    public function test_legacy_es_simple_sc_apc(): void
    {
        $p = new MapaRedDevicePort(['name' => 'SFP1 Router de prueba']);
        $this->assertSame('simple', $p->transceiver_modo);
        $this->assertSame('SC', $p->conector_forma_efectiva);
        $this->assertSame('APC', $p->pulido_efectivo);
        $this->assertSame(1, $p->hilosOcupados());
    }

    public function test_ocupacion_de_hilos(): void
    {
        $dual = new MapaRedDevicePort(['name' => 'SFP+ Switch de prueba', 'transceiver' => 'dual', 'conector_forma' => 'LC', 'pulido' => 'UPC']);
        $this->assertSame(2, $dual->hilosOcupados());
        $this->assertSame('LC', $dual->conector_forma_efectiva);
        $this->assertSame('UPC', $dual->pulido_efectivo);
        $this->assertSame(0, (new MapaRedDevicePort(['transceiver' => 'vacio']))->hilosOcupados());
        $this->assertSame(1, (new MapaRedDevicePort(['transceiver' => 'simple']))->hilosOcupados());
    }

    /** #2830 — la lectura serializa los valores efectivos y la ocupación. */
    public function test_serializa_efectivos_y_ocupacion(): void
    {
        $activo = fn (array $a) => (new MapaRedDevicePort($a))->setRelation('device', new \App\Modules\Addons\MapaRed\Models\MapaRedDevice(['type' => 'router']));
        $legacy = $activo(['name' => 'SFP1 Router de prueba'])->toArray();
        $this->assertSame('simple', $legacy['transceiver_modo']);
        $this->assertSame('SC', $legacy['conector_forma_efectiva']);
        $this->assertSame('APC', $legacy['pulido_efectivo']);
        $this->assertSame(1, $legacy['hilos_ocupados']);

        $dual = $activo(['transceiver' => 'dual', 'conector_forma' => 'LC', 'pulido' => 'UPC'])->toArray();
        $this->assertSame(['dual', 'LC', 'UPC', 2], [$dual['transceiver_modo'], $dual['conector_forma_efectiva'], $dual['pulido_efectivo'], $dual['hilos_ocupados']]);
    }

    /** #2848 — en equipos pasivos o sin equipo cargado los 4 campos no viajan. */
    public function test_no_serializa_campos_sfp_en_pasivos(): void
    {
        $odf = (new MapaRedDevicePort(['name' => 'P1']))->setRelation('device', new \App\Modules\Addons\MapaRed\Models\MapaRedDevice(['type' => 'odf']))->toArray();
        $sin = (new MapaRedDevicePort(['name' => 'P1']))->toArray();
        foreach (MapaRedDevicePort::CAMPOS_SFP as $c) {
            $this->assertArrayNotHasKey($c, $odf);
            $this->assertArrayNotHasKey($c, $sin);
        }
    }
}
