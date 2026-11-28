<?php

namespace Tests\Unit;

use App\Modules\Addons\MapaRed\Support\FiberColorScheme;
use PHPUnit\Framework\TestCase;

class FiberColorSchemeTest extends TestCase
{
    public function test_tamanos_de_troncal_ciclan_y_agrupan_tubos(): void
    {
        foreach ([12 => 1, 24 => 2, 96 => 8, 144 => 12, 288 => 24] as $total => $tubos) {
            $p = FiberColorScheme::posicion($total);
            $this->assertSame($tubos, intdiv($total - 1, 12) + 1);
            $this->assertSame('Aqua', $p['fibra']['nombre'], "posición $total");
            $this->assertSame(FiberColorScheme::color($tubos)['nombre'], $p['tubo']['nombre']);
        }
        $this->assertSame(1, FiberColorScheme::posicion(144)['ciclo']);
        $this->assertSame(2, FiberColorScheme::posicion(145)['ciclo']);
        $this->assertSame(2, FiberColorScheme::posicion(288)['ciclo']);
    }

    public function test_casos_conocidos(): void
    {
        $this->assertSame('Aqua', FiberColorScheme::posicion(12)['fibra']['nombre']);
        $this->assertSame('Azul', FiberColorScheme::posicion(13)['fibra']['nombre']);
        $this->assertSame('Naranja', FiberColorScheme::posicion(13)['tubo']['nombre']);
        $this->assertSame('Azul', FiberColorScheme::posicion(1)['tubo']['nombre']);
        $this->assertSame('Azul', FiberColorScheme::posicion(145)['tubo']['nombre']);
    }

    public function test_resuelve_nombres_tokens_y_alias_heredado(): void
    {
        $this->assertSame('Aqua', FiberColorScheme::resolver('indigo-11')['nombre']);
        $this->assertSame('Azul', FiberColorScheme::resolver('blue-7')['nombre']);
        $this->assertSame('Café', FiberColorScheme::resolver('café')['nombre']);
        $this->assertNull(FiberColorScheme::resolver('nada'));
        $this->assertCount(12, FiberColorScheme::tokens());
    }
}
