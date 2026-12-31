<?php

namespace Tests\Feature\Roadmap;

use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Services\ColaCircuitoService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\CreatesApplication;

/**
 * ColaCircuitoService::causa() — una prueba por cada causa de bloqueo, con items inventados, más el
 * caso negativo: un item aprobado y elegible no cae en ninguna de ellas.
 */
class CausaColaCircuitoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Http::fake();
        Cache::forget('circuito.cola_foto');
        Cache::forget('circuito.que_sigue');
    }

    private function item(array $campos = []): RoadmapItem
    {
        $i = RoadmapItem::create(['title' => 'Pendiente de ejemplo ' . uniqid(), 'status' => 'pending',
            'estado_aprobacion' => 'aprobado_irving', 'priority' => 'media', 'nivel_riesgo' => 'A', 'modulo' => 'Modulo de ejemplo']);
        if ($campos) {
            DB::table('roadmap_items')->where('id', $i->id)->update($campos);
        }

        return $i->fresh();
    }

    private function causa(RoadmapItem $i): string
    {
        return app(ColaCircuitoService::class)->causa($i->fresh());
    }

    public function test_paraguas_con_hijos_abiertos(): void
    {
        $p = $this->item();
        $hijo = $this->item(['origen_item_id' => $p->id]);
        $this->assertSame('paraguas', $this->causa($p));

        // Con el hijo cerrado ya no es paraguas.
        DB::table('roadmap_items')->where('id', $hijo->id)->update(['estado_aprobacion' => 'completado', 'status' => 'done']);
        $this->assertNotSame('paraguas', $this->causa($p));
    }

    public function test_espera_merge(): void
    {
        $this->assertSame('espera_merge', $this->causa($this->item(['esperando_merge_irving' => 1, 'nivel_riesgo' => 'C'])));
    }

    public function test_dependencia_de_un_item_abierto(): void
    {
        $base = $this->item();
        $this->assertSame('dependencia', $this->causa($this->item(['depende_de' => json_encode([$base->id])])));
    }

    public function test_apartado_fuera_del_pool(): void
    {
        $this->assertSame('apartado', $this->causa($this->item(['excluir_pool_automatico' => 1])));
    }

    public function test_decision_cuando_requiere_irving(): void
    {
        $this->assertSame('decision', $this->causa($this->item(['estado_aprobacion' => 'requiere_irving', 'motivo_espera' => 'decision'])));
        $this->assertSame('decision', $this->causa($this->item(['estado_aprobacion' => 'requiere_irving', 'motivo_espera' => null])));
        $this->assertSame('insumo', $this->causa($this->item(['estado_aprobacion' => 'requiere_irving', 'motivo_espera' => 'adjunto_faltante'])));
    }

    public function test_sin_aprobar(): void
    {
        $this->assertSame('sin_aprobar', $this->causa($this->item(['estado_aprobacion' => 'pendiente_revision'])));
        $this->assertSame('sin_aprobar', $this->causa($this->item(['estado_aprobacion' => 'aprobado_revisor'])));
    }

    public function test_item_aprobado_y_elegible_no_cae_en_ninguna_causa(): void
    {
        $libre = $this->item();
        $this->assertTrue(RoadmapItem::query()->whereKey($libre->id)->despachable()->exists());

        // causa() solo se consulta para lo que el despachador NO toma; la foto lo deja tomable.
        $foto = app(ColaCircuitoService::class)->foto(true);
        $this->assertContains((int) $libre->id, array_map('intval', $foto['tomables']['ids']));
        foreach ($foto['bloqueados']['por_causa'] as $c) {
            $this->assertNotContains((int) $libre->id, array_map('intval', $c['ids']), 'cayó en la causa ' . $c['causa']);
        }
    }
}
