<?php

namespace Tests\Feature\Roadmap;

use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Tests\CreatesApplication;

/** #4436: circuito:vaciar-bandeja-ab manda a espera silenciosa lo que solo espera a otro item. */
class VaciarBandejaEsperaSilenciosaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function item(string $t, array $extra = []): RoadmapItem
    {
        $i = new RoadmapItem();
        $i->title = $t;
        $i->description = 'Ajuste menor de la interfaz del circuito';
        $i->status = 'pending';
        $i->nivel_riesgo = 'B';
        foreach ($extra as $k => $v) {
            $i->$k = $v;
        }
        $i->save();

        return $i;
    }

    public function test_espera_a_otro_item_sale_con_dependencia_y_sube_la_dependencia(): void
    {
        $dep = $this->item('Dependencia abierta', ['estado_aprobacion' => 'aprobado_revisor']);
        $i = $this->item('Espera', ['estado_aprobacion' => 'requiere_irving', 'estado_previo_claim' => 'aprobado_revisor',
            'motivo_espera' => 'dependencia', 'motivo_bloqueo' => "falta #{$dep->id}"]);

        $this->artisan('circuito:vaciar-bandeja-ab', ['--apply' => true, '--limit' => 100000])->assertExitCode(0);

        $i->refresh();
        $this->assertSame('aprobado_revisor', $i->estado_aprobacion);
        $this->assertSame([$dep->id], $i->depende_de);
        $this->assertNull($i->motivo_espera);
        $this->assertTrue((bool) $dep->fresh()->urgente);
    }

    public function test_sin_dependencia_identificable_se_queda(): void
    {
        $i = $this->item('Espera vaga', ['estado_aprobacion' => 'requiere_irving', 'estado_previo_claim' => 'aprobado_revisor',
            'motivo_espera' => 'prerrequisito']);

        $this->artisan('circuito:vaciar-bandeja-ab', ['--apply' => true, '--limit' => 100000])->assertExitCode(0);

        $this->assertSame('requiere_irving', $i->fresh()->estado_aprobacion);
    }
}
