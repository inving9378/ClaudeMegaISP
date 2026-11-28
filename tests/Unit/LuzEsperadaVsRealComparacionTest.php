<?php

namespace Tests\Unit;

use App\Modules\Addons\MapaRed\Services\LuzEsperadaVsRealService as S;
use PHPUnit\Framework\TestCase;

/** #1647 — comparación pura esperada vs real (sin BD). */
class LuzEsperadaVsRealComparacionTest extends TestCase
{
    public function test_ok_dentro_del_umbral_y_desvio_fuera(): void
    {
        $this->assertSame([1.0, 'ok'], S::comparar(-20.0, -19.0));
        $this->assertSame([-3.0, 'ok'], S::comparar(-20.0, -23.0));
        $this->assertSame([3.5, 'desvio'], S::comparar(-20.0, -16.5));
        $this->assertSame([-3.01, 'desvio'], S::comparar(-20.0, -23.01));
    }

    public function test_sin_dato_si_falta_alguno(): void
    {
        $this->assertSame([null, 'sin_dato'], S::comparar(null, -20.0));
        $this->assertSame([null, 'sin_dato'], S::comparar(-20.0, null));
    }
}
