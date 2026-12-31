<?php

namespace Tests\Feature\Roadmap;

use App\Modules\Addons\Roadmap\Services\ColaCircuitoService;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** #3952 — la petición de la cola de la Torre nunca calcula: sirve lo guardado y recalcula aparte. */
class TorreColaRapidaTest extends TestCase
{
    private function servicio(): ColaCircuitoService
    {
        return new class(app(\App\Modules\Addons\Roadmap\Services\RoadmapCircuitoService::class)) extends ColaCircuitoService {
            public int $calculos = 0;
            protected function calcular(): array { $this->calculos++; return $this->base(); }
            public function base(): array {
                return ['at' => now()->toIso8601String(), 'tomables' => ['total' => 3, 'salen_ya' => 1, 'esperan_turno' => 2, 'ids' => []],
                    'bloqueados' => ['total' => 0, 'por_causa' => []], 'en_curso' => ['total' => 1, 'ids' => []],
                    'requiere_irving' => [], 'incoherencias' => []];
            }
        };
    }

    protected function setUp(): void
    {
        parent::setUp();
        Cache::forget('circuito.cola_foto_guardada');
        Cache::forget('circuito.cola_foto');
        Cache::forget('circuito.cola_recalculo');
    }

    public function test_con_foto_guardada_no_calcula(): void
    {
        $s = $this->servicio();
        Cache::put('circuito.cola_foto_guardada', $s->base(), now()->addDay());
        $r = $s->resumenGuardado();
        $this->assertSame(0, $s->calculos);
        $this->assertFalse($r['cargando']);
        $this->assertSame(3, $r['tomables']);
    }

    public function test_sin_foto_responde_cargando_sin_calcular(): void
    {
        $s = $this->servicio();
        $r = $s->resumenGuardado();
        $this->assertTrue($r['cargando']);
        $this->assertSame(0, $s->calculos);
    }

    public function test_recalculo_aparte_es_uno_solo(): void
    {
        $s = $this->servicio();
        $s->resumenGuardado();
        $s->resumenGuardado();   // el candado impide un segundo recálculo
        $this->app->terminate();
        $this->assertSame(1, $s->calculos);
        $this->assertNotNull(Cache::get('circuito.cola_foto_guardada'));
    }
}
