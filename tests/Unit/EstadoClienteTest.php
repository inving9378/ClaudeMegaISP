<?php

namespace Tests\Unit;

use App\Support\EstadoCliente;
use PHPUnit\Framework\TestCase;

class EstadoClienteTest extends TestCase
{
    public function test_colores_de_los_estados(): void
    {
        $this->assertSame('#5cb85c', EstadoCliente::color('Activo'));
        $this->assertSame('#b52b2b', EstadoCliente::color('Bloqueado'));
        $this->assertSame('#f0ad4e', EstadoCliente::color('Inactivo'));
        $this->assertSame('#607D8B', EstadoCliente::color('Desconectado'));
        $this->assertSame('#6D4C41', EstadoCliente::color('Cancelado'));
        $this->assertSame(EstadoCliente::OTRO, EstadoCliente::color('Nuevo'));
        $this->assertSame(EstadoCliente::OTRO, EstadoCliente::color(null));
    }

    public function test_catalogo_trae_los_seis_estados_con_letra_blanca(): void
    {
        $c = EstadoCliente::catalogo();
        $this->assertCount(6, $c);
        $this->assertSame(['#FFFFFF'], array_values(array_unique(array_column($c, 'letra'))));
    }
}
