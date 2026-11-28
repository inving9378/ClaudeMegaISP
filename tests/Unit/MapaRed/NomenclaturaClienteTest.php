<?php

namespace Tests\Unit\MapaRed;

use App\Modules\Addons\MapaRed\Nomenclatura\NomenclaturaCliente;
use PHPUnit\Framework\TestCase;

/** #1621 — armar, descomponer y validar la nomenclatura (datos genéricos, sin BD). */
class NomenclaturaClienteTest extends TestCase
{
    public function test_arma_con_los_valores_por_defecto(): void
    {
        $this->assertSame('S1Z25C2:3', (new NomenclaturaCliente())->armar('S1', 25, 2, 3));
    }

    public function test_descompone_y_es_inverso_de_armar(): void
    {
        $n = new NomenclaturaCliente();
        $this->assertSame(['distrito' => 'S1', 'zona' => 25, 'caja' => 2, 'puerto' => 3], $n->descomponer('S1Z25C2:3'));
        $this->assertSame('D4Z7C12:16', $n->armar(...array_values($n->descomponer('D4Z7C12:16'))));
    }

    public function test_formatos_invalidos(): void
    {
        $n = new NomenclaturaCliente();
        foreach (['', 'S1Z25C2', 'S1Z25C2:', 'Z25C2:3', 'S1Z25C2-3', 'S1W25C2:3', 'S1Z25C2:3x', 'S1ZxC2:3'] as $malo) {
            $this->assertFalse($n->esValida($malo), $malo);
        }
    }

    public function test_prefijos_y_separador_configurables(): void
    {
        $n = new NomenclaturaCliente('W', 'K', '-');
        $this->assertSame('S1W5K6-7', $n->armar('S1', 5, 6, 7));
        $this->assertSame(['distrito' => 'S1', 'zona' => 5, 'caja' => 6, 'puerto' => 7], $n->descomponer('S1W5K6-7'));
        $this->assertFalse($n->esValida('S1Z5C6:7'));
    }

    public function test_puerto_dentro_de_la_razon(): void
    {
        $n = new NomenclaturaCliente();
        $this->assertTrue($n->puertoDentroDeRazon(1, 8));
        $this->assertTrue($n->puertoDentroDeRazon(8, 8));
        $this->assertFalse($n->puertoDentroDeRazon(9, 8));
        $this->assertFalse($n->puertoDentroDeRazon(0, 8));
        $this->assertTrue($n->puertoDentroDeRazon(99, null));
    }
}
