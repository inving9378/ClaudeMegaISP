<?php

namespace Tests\Unit\Ensayo;

use App\Services\Ensayo\GuardaBaseEnsayo;
use Illuminate\Database\Connection;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/** #1998 — sin base de datos: la guarda es lógica pura sobre el nombre. */
class GuardaBaseEnsayoTest extends TestCase
{
    public function test_solo_acepta_nombres_terminados_en_ensayo(): void
    {
        $guarda = new GuardaBaseEnsayo();

        $this->assertTrue($guarda->esBaseDeEnsayo('megaisp_ensayo'));
        foreach (['megaisp', 'megaisp_test', 'megaisp_ensayo_bak', 'meganet_prod_claude', '_ensayo', 'ensayo', '', null] as $base) {
            $this->assertFalse($guarda->esBaseDeEnsayo($base), var_export($base, true));
        }
    }

    public function test_aborta_por_el_nombre_configurado_sin_consultar(): void
    {
        $conexion = $this->createMock(Connection::class);
        $conexion->method('getDatabaseName')->willReturn('megaisp');
        $conexion->expects($this->never())->method('selectOne');

        $this->expectException(RuntimeException::class);
        (new GuardaBaseEnsayo())->exigir($conexion);
    }

    public function test_aborta_si_el_servidor_usa_otra_base(): void
    {
        $conexion = $this->createMock(Connection::class);
        $conexion->method('getDatabaseName')->willReturn('megaisp_ensayo');
        $conexion->method('selectOne')->willReturn((object) ['base' => 'megaisp']);

        $this->expectException(RuntimeException::class);
        (new GuardaBaseEnsayo())->exigir($conexion);
    }
}
