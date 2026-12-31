<?php

namespace Tests\Feature\Roadmap;

use App\Models\User;
use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Gate;
use Tests\CreatesApplication;

/** #4402 — la Torre cuenta aparte los items que esperan a otro (depende_de abierto). */
class TorreEsperanDependenciaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function item(array $attrs = []): RoadmapItem
    {
        return RoadmapItem::create($attrs + [
            'title'             => 'UNI-PRUEBA dependencia ' . uniqid(),
            'status'            => 'pending',
            'estado_aprobacion' => 'aprobado_irving',
            'nivel_riesgo'      => 'A',
            'modulo'            => 'UNI-PRUEBA',
        ]);
    }

    public function test_resumen_cola_cuenta_los_que_esperan_dependencia(): void
    {
        Gate::before(fn () => true);
        $this->actingAs(User::query()->firstOrFail());

        $antes = $this->getJson('/api/roadmap/torre')->assertOk()->json('resumen_cola.espera_dependencia');
        $this->assertIsInt($antes);

        $base = $this->item(['estado_aprobacion' => 'pendiente_revision']);
        $dep  = $this->item(['depende_de' => [$base->id]]);
        $this->assertStringStartsWith('espera a #', (string) $dep->fresh()->motivoEsperaCola());

        $despues = $this->getJson('/api/roadmap/torre')->assertOk()->json('resumen_cola.espera_dependencia');
        $this->assertSame($antes + 1, $despues);
    }
}
