<?php

namespace Tests\Unit\Roadmap;

use App\Modules\Addons\Roadmap\Services\ValidadorItemService;
use PHPUnit\Framework\TestCase;

class ValidadorItemServiceTest extends TestCase
{
    public function test_item_completo_no_genera_advertencias(): void
    {
        $r = (new ValidadorItemService())->validar([
            'modulo' => 'Ejemplo',
            'nivel_riesgo' => 'B',
            'description' => 'Cambio en app/Servicio.php. Decisión recomendada: opción simple. Criterio de terminado: prueba tests/Unit/EjemploTest.php.',
        ]);
        $this->assertSame([], $r);
    }

    public function test_item_pobre_acumula_advertencias(): void
    {
        $r = (new ValidadorItemService())->validar(['modulo' => 'A y B', 'description' => 'Mejorar cosas']);
        $this->assertGreaterThanOrEqual(5, count($r));
    }

    public function test_nivel_a_incoherente(): void
    {
        $r = (new ValidadorItemService())->validar([
            'modulo' => 'Ejemplo', 'nivel_riesgo' => 'A',
            'description' => 'Migración en database/x.php, decisión recomendada, prueba tests/XTest.php',
        ]);
        $this->assertStringContainsString('Nivel A incoherente', implode('|', $r));
    }
}
