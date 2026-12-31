<?php

namespace Tests\Unit\Subastas;

use App\Modules\Addons\Subastas\Services\TotalLoteService;
use PHPUnit\Framework\TestCase;

class TotalLoteServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->servicio = new TotalLoteService(['iva_porcentaje' => 16, 'comision_porcentaje' => 10]);
    }

    private TotalLoteService $servicio;

    public function test_ejemplo_de_1000_pesos(): void
    {
        $d = $this->servicio->desglose([], 1000);
        $this->assertSame(160.0, $d['iva_martillo']);
        $this->assertSame(100.0, $d['comision']);
        $this->assertSame(16.0, $d['iva_comision']);
        $this->assertSame(1276.0, $d['total']);
    }

    public function test_comision_cero(): void
    {
        $d = $this->servicio->desglose(['comision_porcentaje' => 0], 1000);
        $this->assertSame(0.0, $d['comision']);
        $this->assertSame(0.0, $d['iva_comision']);
        $this->assertSame(1160.0, $d['total']);
    }

    public function test_comision_propia_del_lote_y_de_la_subasta(): void
    {
        $d = $this->servicio->desglose(['comision_porcentaje' => 20], 1000);
        $this->assertSame(200.0, $d['comision']);
        $this->assertSame(32.0, $d['iva_comision']);
        $this->assertSame(1392.0, $d['total']);

        $d = $this->servicio->desglose((object) ['subasta' => (object) ['comision_porcentaje' => 5]], 1000);
        $this->assertSame(50.0, $d['comision']);
    }

    public function test_redondeo_con_centavos(): void
    {
        $d = $this->servicio->desglose([], 123.45);
        $this->assertSame(19.75, $d['iva_martillo']);   // 19.752
        $this->assertSame(12.35, $d['comision']);       // 12.345
        $this->assertSame(1.98, $d['iva_comision']);    // 1.976 sobre 12.35
        $this->assertSame(157.53, $d['total']);         // suma de los redondeados
    }
}
