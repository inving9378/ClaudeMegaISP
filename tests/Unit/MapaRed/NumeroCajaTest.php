<?php

namespace Tests\Unit\MapaRed;

use App\Modules\Addons\MapaRed\Nomenclatura\NumeroCaja;
use PHPUnit\Framework\TestCase;

/** #1625 — reconocedor de número de caja por zona (función pura). */
class NumeroCajaTest extends TestCase
{
    public function test_reconoce_con_y_sin_distrito(): void
    {
        $n = new NumeroCaja();
        $this->assertSame(['distrito' => '', 'zona' => 25, 'caja' => 2], $n->reconocer('Z25C2'));
        $this->assertSame(['distrito' => 'S1', 'zona' => 25, 'caja' => 2], $n->reconocer('s1z25c2'));
    }

    public function test_rechaza_lo_que_no_sigue_el_patron(): void
    {
        $n = new NumeroCaja();
        foreach (['', null, 'basura', 'Z25', 'Z25C', 'Z25C2:3', 'Caja 4'] as $x) {
            $this->assertNull($n->reconocer($x));
        }
    }

    public function test_prefijos_configurables(): void
    {
        $this->assertSame(25, (new NumeroCaja('ZN', 'CJ'))->reconocer('ZN25CJ7')['zona']);
        $this->assertNull((new NumeroCaja('ZN', 'CJ'))->reconocer('Z25C7'));
    }

    public function test_repetidos_solo_dentro_de_la_misma_zona(): void
    {
        $r = (new NumeroCaja())->repetidos([1 => 'Z25C2', 2 => 'Z25C2', 3 => 'Z26C2', 4 => 'S1Z25C2', 5 => 'libre']);
        $this->assertCount(1, $r);
        $this->assertSame([1, 2], array_values($r)[0]);
    }
}
