<?php

namespace Tests\Feature\Roadmap;

use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Services\MergesPendientesService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Tests\CreatesApplication;

/**
 * MergesPendientesService::listar (fila «Para mergear»): total, items que liberan a otros y el
 * campo desbloquea. El servicio solo lee la BD (no usa git), así que no hay ramas que simular.
 * Se mide contra la línea base de la BD de pruebas para no depender de filas ajenas.
 */
class MergesPendientesListarTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function base(): array
    {
        return app(MergesPendientesService::class)->listar();
    }

    public function test_total_y_liberan_suben_con_los_items_de_prueba(): void
    {
        $antes = $this->base();

        $a = $this->item(['esperando_merge_irving' => 1]);
        $b = $this->item(['esperando_merge_irving' => 1]);
        $this->item(['depende_de' => json_encode([$a])]);
        $this->item(['depende_de' => json_encode([$a, $b])]);

        $r = $this->base();

        $this->assertSame($antes['total'] + 2, $r['total']);
        $this->assertSame($antes['liberan'] + 3, $r['liberan']);
    }

    public function test_desbloquea_cuenta_dependientes_abiertos_y_cero_si_ninguno(): void
    {
        $libera = $this->item(['esperando_merge_irving' => 1]);
        $sola   = $this->item(['esperando_merge_irving' => 1]);
        $this->item(['depende_de' => json_encode([$libera])]);
        $this->item(['depende_de' => json_encode([$libera])]);
        // Un dependiente ya cerrado no cuenta como frenado.
        $this->item(['depende_de' => json_encode([$libera]), 'estado_aprobacion' => 'completado']);

        $items = collect($this->base()['items']);

        $this->assertSame(2, $items->firstWhere('id', $libera)['desbloquea']);
        $this->assertSame(0, $items->firstWhere('id', $sola)['desbloquea']);
    }

    public function test_el_que_libera_va_antes_y_el_empate_se_ordena_por_id(): void
    {
        $x = $this->item(['esperando_merge_irving' => 1]);
        $y = $this->item(['esperando_merge_irving' => 1]);
        $z = $this->item(['esperando_merge_irving' => 1]);
        $this->item(['depende_de' => json_encode([$z])]);

        $ids = array_column($this->base()['items'], 'id');

        $this->assertLessThan(array_search($x, $ids), array_search($z, $ids));
        $this->assertLessThan(array_search($y, $ids), array_search($x, $ids));
    }

    public function test_excluye_mergeados_archivados_y_cerrados(): void
    {
        $merge = $this->item(['esperando_merge_irving' => 1, 'merge_commit' => 'abc1234']);
        $arch  = $this->item(['esperando_merge_irving' => 1, 'archivado_at' => now()]);
        $cerr  = $this->item(['esperando_merge_irving' => 1, 'estado_aprobacion' => 'cancelado']);
        $no    = $this->item(['esperando_merge_irving' => 0]);

        $ids = array_column($this->base()['items'], 'id');

        foreach ([$merge, $arch, $cerr, $no] as $fuera) {
            $this->assertNotContains($fuera, $ids);
        }
    }

    public function test_tope_recorta_items_pero_no_el_total_y_el_titulo_se_corta_a_60(): void
    {
        $id = $this->item(['esperando_merge_irving' => 1, 'title' => str_repeat('é', 100)]);
        $this->item(['esperando_merge_irving' => 1]);

        $r = app(MergesPendientesService::class)->listar(1);

        $this->assertCount(1, $r['items']);
        $this->assertGreaterThanOrEqual(2, $r['total']);
        $todos = collect($this->base()['items'])->firstWhere('id', $id);
        $this->assertSame(60, mb_strlen($todos['title']));
    }

    public function test_depende_de_que_no_es_lista_no_rompe_la_lista(): void
    {
        $a = $this->item(['esperando_merge_irving' => 1]);
        $this->item(['depende_de' => json_encode('no-es-lista')]);

        $items = collect($this->base()['items']);

        $this->assertSame(0, $items->firstWhere('id', $a)['desbloquea']);
    }

    private function item(array $campos): int
    {
        $item = RoadmapItem::create([
            'title' => 'Merge de ejemplo ' . uniqid(),
            'status' => 'pending',
            'estado_aprobacion' => 'aprobado_irving',
            'priority' => 'media',
        ]);
        DB::table('roadmap_items')->where('id', $item->id)->update($campos);

        return $item->id;
    }
}
