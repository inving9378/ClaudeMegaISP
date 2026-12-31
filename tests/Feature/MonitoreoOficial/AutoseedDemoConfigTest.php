<?php

namespace Tests\Feature\MonitoreoOficial;

use App\Modules\Addons\MonitoreoOficial\ModuleDefinition;
use Illuminate\Foundation\Testing\TestCase;
use ReflectionMethod;
use Tests\CreatesApplication;

/** #4124: bandera config('monitoreo.auto_seed_demo') — default null, lectura de la env y efecto. Correr solo por nombre. */
class AutoseedDemoConfigTest extends TestCase
{
    use CreatesApplication;

    private function leerArchivoConEnv(?string $valor): mixed
    {
        $previo = getenv('MONITOREO_AUTOSEED_DEMO');
        $previoEnv = $_ENV['MONITOREO_AUTOSEED_DEMO'] ?? null;
        unset($_ENV['MONITOREO_AUTOSEED_DEMO'], $_SERVER['MONITOREO_AUTOSEED_DEMO']);
        $valor === null ? putenv('MONITOREO_AUTOSEED_DEMO') : putenv('MONITOREO_AUTOSEED_DEMO=' . $valor);
        try {
            $cfg = require config_path('monitoreo.php');
        } finally {
            $previo === false ? putenv('MONITOREO_AUTOSEED_DEMO') : putenv('MONITOREO_AUTOSEED_DEMO=' . $previo);
            if ($previoEnv !== null) {
                $_ENV['MONITOREO_AUTOSEED_DEMO'] = $previoEnv;
            }
        }
        return $cfg['auto_seed_demo'];
    }

    private function debeSembrar(): bool
    {
        $m = new ReflectionMethod(ModuleDefinition::class, 'debeSembrarDemo');
        $m->setAccessible(true);
        return $m->invoke(app(ModuleDefinition::class));
    }

    public function test_sin_env_el_default_es_null(): void
    {
        $this->assertNull($this->leerArchivoConEnv(null));
    }

    public function test_con_la_env_puesta_se_lee(): void
    {
        $this->assertTrue($this->leerArchivoConEnv('true'));
        $this->assertFalse($this->leerArchivoConEnv('false'));
    }

    public function test_true_fuerza_y_false_veta_la_siembra(): void
    {
        config(['monitoreo.auto_seed_demo' => true]);
        $this->assertTrue($this->debeSembrar());
        config(['monitoreo.auto_seed_demo' => false]);
        $this->assertFalse($this->debeSembrar());
    }
}
