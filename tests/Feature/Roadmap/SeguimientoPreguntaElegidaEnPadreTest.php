<?php

namespace Tests\Feature\Roadmap;

use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Services\JarvisService;
use Tests\TestCase;

/** #4468 — una pregunta ya elegida en un ancestro cuenta como resuelta en el seguimiento. */
class SeguimientoPreguntaElegidaEnPadreTest extends TestCase
{
    private function par(?string $elegida): RoadmapItem
    {
        $q = fn ($e) => [['pregunta' => 'Pregunta inventada A', 'requiere_irving' => true, 'opcion_elegida' => $e]];
        $padre = RoadmapItem::create(['title' => 'Padre demo', 'status' => 'pending', 'nivel_riesgo' => 'A', 'preguntas' => $q($elegida)]);

        return RoadmapItem::create([
            'title' => 'Seguimiento demo', 'status' => 'pending', 'nivel_riesgo' => 'A',
            'origen_item_id' => $padre->id, 'preguntas' => $q(null),
        ]);
    }

    public function test_pregunta_elegida_en_el_padre_cuenta_como_resuelta(): void
    {
        $seg = $this->par('opcion_1');
        $this->assertSame([], app(JarvisService::class)->preguntasSinResolver($seg));
    }

    public function test_padre_sin_elegir_la_devuelve(): void
    {
        $seg = $this->par(null);
        $this->assertCount(1, app(JarvisService::class)->preguntasSinResolver($seg));
    }
}
