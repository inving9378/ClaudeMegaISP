<?php

namespace Tests\Feature\Roadmap;

use App\Modules\Addons\Roadmap\Services\AuditorService;
use App\Modules\Addons\Roadmap\Services\BarridoService;
use Tests\TestCase;

/**
 * Foco por módulo (4-dic, Irving): `circuito.auditor.solo_modulos` limita el auditor mecánico y el
 * barrido a los módulos indicados. Vacío = los carriles de siempre.
 */
class AuditorSoloModulosTest extends TestCase
{
    public function test_sin_solo_modulos_usa_los_carriles(): void
    {
        config(['circuito.auditor.solo_modulos' => []]);

        $modulos = app(AuditorService::class)->modulosCandidatos();

        $this->assertContains('Talento', $modulos);
        $this->assertContains('Inventario', $modulos);
        $this->assertGreaterThan(2, count($modulos));
    }

    public function test_con_solo_modulos_el_auditor_recorre_solo_esos(): void
    {
        config(['circuito.auditor.solo_modulos' => ['MapaRed', 'Inventario']]);
        $auditor = app(AuditorService::class);

        $this->assertSame(['MapaRed', 'Inventario'], $auditor->modulosCandidatos());

        $aAuditar = $auditor->modulosAAuditar();
        sort($aAuditar);
        $this->assertSame(['Inventario', 'MapaRed'], $aAuditar);
    }

    public function test_el_barrido_elige_solo_entre_esos_modulos(): void
    {
        config(['circuito.auditor.solo_modulos' => ['MapaRed', 'Inventario']]);

        $this->assertContains(app(BarridoService::class)->elegirModulo(), ['MapaRed', 'Inventario']);
    }

    public function test_excluir_modulos_sigue_aplicando(): void
    {
        config(['circuito.auditor.solo_modulos' => ['MapaRed', ' Demo ', '']]);

        $this->assertSame(['MapaRed'], app(AuditorService::class)->modulosCandidatos());
    }
}
