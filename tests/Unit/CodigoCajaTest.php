<?php

namespace Tests\Unit;

use App\Modules\Addons\MapaRed\Support\CodigoCaja;
use PHPUnit\Framework\TestCase;

/** #1649 — formato del código de caja. */
class CodigoCajaTest extends TestCase
{
    public function test_formato_y_sin_caracteres_ambiguos(): void
    {
        for ($i = 0; $i < 200; $i++) {
            $c = CodigoCaja::generar();
            $this->assertSame(8, strlen($c));
            $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{8}$/', $c);
            $this->assertTrue(CodigoCaja::esValido($c));
        }
    }

    public function test_validacion_rechaza_malos(): void
    {
        foreach (['', 'abcdefgh', 'ILOU0000', '1234567', '123456789', null] as $m) {
            $this->assertFalse(CodigoCaja::esValido($m));
        }
    }
}
