<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** #4382: AudienciaCliente ya no lee client_additional_information.segmento_id (previo a su drop, #4159). */
class AudienciaClienteSinSegmentoFichaTest extends TestCase
{
    public function test_no_lee_segmento_id_de_la_ficha(): void
    {
        $src = file_get_contents(dirname(__DIR__, 2).'/app/Modules/Addons/PortalCliente/Services/AudienciaCliente.php');

        $this->assertStringNotContainsString('segmento_id', $src);
        $this->assertStringContainsString('TIPO_A_SEGMENTO[', $src);
    }
}
