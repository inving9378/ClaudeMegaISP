<?php

namespace Tests\Feature\Roadmap;

use App\Modules\Addons\Roadmap\Models\CircuitoEjecucion;
use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Services\EstimadorTiempo;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Tests\CreatesApplication;

/** #2394 — la mediana histórica usa duración de vueltas, no el lapso hasta completed_at. */
class EstimadorTiempoDuracionRealTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    public function test_item_que_espero_dias_no_infla_la_mediana(): void
    {
        $mod = 'Modulo2394'.uniqid();
        foreach ([300, 360, 420] as $seg) {
            $i = RoadmapItem::create([
                'title' => 'Item 2394 '.uniqid(), 'modulo' => $mod, 'nivel_riesgo' => 'B',
                'estado_aprobacion' => 'completado', 'status' => 'pending',
            ]);
            $i->forceFill(['estado_aprobacion' => 'completado', 'trabajo_iniciado_at' => now()->subDays(6), 'completed_at' => now()])->saveQuietly();
            CircuitoEjecucion::create(['duracion_seg' => $seg, 'items_tocados' => [$i->id]]);
        }

        $r = (new EstimadorTiempo)->estimar($mod, 'B');

        $this->assertSame('historico', $r['eta_metodo']);
        $this->assertSame(360, $r['eta_crudo_segundos']);
    }
}
