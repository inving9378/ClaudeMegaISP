<?php

namespace Tests\Feature\Roadmap;

use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Services\RevisorService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Artisan;
use Tests\CreatesApplication;

/** #1816: brief-C con interruptor de opción recomendada dev-only. */
class BriefCOpcionRecomendadaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function item(string $titulo, string $desc): RoadmapItem
    {
        $i = new RoadmapItem();
        $i->title = $titulo;
        $i->description = $desc;
        $i->estado_aprobacion = 'pendiente_revision';
        $i->nivel_riesgo = 'C';
        $i->status = 'pending';

        return $i;
    }

    public function test_dev_only_sin_frontera_toma_la_opcion_recomendada(): void
    {
        Artisan::call('circuito:opcion-recomendada', ['accion' => 'encender', '--quien' => 'prueba']);
        $r = app(RevisorService::class);
        $this->assertNotNull($r->opcionRecomendadaDevBriefC($this->item('Ajustar texto del tablero', 'Cambiar una etiqueta de la Torre.')));
    }

    public function test_frontera_dura_sigue_con_irving(): void
    {
        Artisan::call('circuito:opcion-recomendada', ['accion' => 'encender', '--quien' => 'prueba']);
        $r = app(RevisorService::class);
        $this->assertNull($r->opcionRecomendadaDevBriefC($this->item('Cambiar cobro', 'Modifica el cobro a clientes en producción.')));
    }

    public function test_interruptor_apagado_es_comportamiento_anterior(): void
    {
        Artisan::call('circuito:opcion-recomendada', ['accion' => 'apagar', '--quien' => 'prueba']);
        $r = app(RevisorService::class);
        $this->assertNull($r->opcionRecomendadaDevBriefC($this->item('Ajustar texto del tablero', 'Cambiar una etiqueta de la Torre.')));
    }
}
