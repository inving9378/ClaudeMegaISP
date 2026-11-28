<?php

namespace Tests\Feature\Roadmap;

use App\Modules\Addons\Roadmap\Services\RoadmapCircuitoService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Artisan;
use Tests\CreatesApplication;

/** #1803: el interruptor arranca ON (config) y el comando lo apaga/enciende. */
class OpcionRecomendadaInterruptorTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    public function test_default_encendido_y_el_comando_lo_mueve(): void
    {
        $this->assertTrue(config('circuito.opcion_recomendada_dev.enabled'));
        $svc = app(RoadmapCircuitoService::class);
        $this->assertTrue($svc->opcionRecomendadaActiva());

        Artisan::call('circuito:opcion-recomendada', ['accion' => 'apagar', '--quien' => 'prueba']);
        $this->assertFalse(app(RoadmapCircuitoService::class)->opcionRecomendadaActiva());
        Artisan::call('circuito:opcion-recomendada', ['accion' => 'estado']);
        $this->assertStringContainsString('APAGADA', Artisan::output());

        Artisan::call('circuito:opcion-recomendada', ['accion' => 'encender', '--quien' => 'prueba']);
        $this->assertTrue(app(RoadmapCircuitoService::class)->opcionRecomendadaActiva());
    }

    public function test_accion_desconocida_falla(): void
    {
        $this->assertSame(1, Artisan::call('circuito:opcion-recomendada', ['accion' => 'x']));
    }
}
