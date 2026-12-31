<?php

namespace Tests\Unit\Modules\Addons\Roadmap;

use PHPUnit\Framework\TestCase;

/**
 * #3877 — candado estático: la bandera del Revisor preciso existe, nace apagada y gobierna
 * los tres puntos (válvula de contexto, 2 módulos, timeout sin commits).
 */
class RevisorContextoBanderaTest extends TestCase
{
    private function src(string $rel): string
    {
        return file_get_contents(dirname(__DIR__, 5) . '/' . $rel);
    }

    public function test_bandera_existe_y_es_falla_segura(): void
    {
        $s = $this->src('app/Modules/Addons/Roadmap/Services/RoadmapCircuitoService.php');
        $this->assertStringContainsString("REVISOR_CONTEXTO_KEY = 'circuito_revisor_contexto'", $s);
        $this->assertStringContainsString("=== '1'", $s);   // sin fila = apagada
    }

    public function test_revisor_consulta_valvula_solo_con_bandera_y_registra_frase(): void
    {
        $s = $this->src('app/Modules/Addons/Roadmap/Services/RevisorService.php');
        $this->assertStringContainsString('! $al[\'en_alcance\'] && $this->contextoActivo()', $s);
        $this->assertStringContainsString("'evento'    => 'revisor_contexto'", $s);
        $this->assertStringContainsString('Frase que lo provocó', $s);
    }

    public function test_timeout_reencola_una_vez_nunca_sigkill(): void
    {
        $s = $this->src('app/Modules/Addons/Roadmap/Console/ParquearTimeoutCommand.php');
        $this->assertStringContainsString("\$causa !== 'sigkill' && (int) \$item->veces_timeouteo < 1", $s);
        $this->assertStringContainsString('timeout_reencolado_sin_avance', $s);
    }
}
