<?php

namespace Tests\Feature\Modules\Addons\Roadmap;

use App\Modules\Addons\Roadmap\Controllers\RoadmapController;
use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/** #4325 — RoadmapController::buscar (buscador de la Torre): número, título, bandeja vs todos. */
class RoadmapBuscarItemsTest extends TestCase
{
    private function buscar(array $q): array
    {
        $this->actingAs(new \App\Models\User());
        Gate::before(fn () => true);

        return app(RoadmapController::class)->buscar(Request::create('/api/roadmap/items/buscar', 'GET', $q))
            ->getData(true);
    }

    private function item(string $titulo, string $estado): RoadmapItem
    {
        return RoadmapItem::create(['title' => $titulo, 'status' => 'pending', 'estado_aprobacion' => $estado]);
    }

    public function test_busca_por_numero_exacto(): void
    {
        $a = $this->item('Ejemplo zeta uno', 'pendiente_revision');
        $this->item('Ejemplo zeta dos', 'pendiente_revision');

        $r = $this->buscar(['q' => (string) $a->id, 'todos' => 1]);

        $this->assertCount(1, array_filter($r['data'], fn ($d) => $d['id'] === $a->id));
        $this->assertSame($a->id, $r['data'][0]['id']);
    }

    public function test_busca_por_parte_del_titulo(): void
    {
        $a = $this->item('Revisar widget qwerty alfa', 'pendiente_revision');
        $this->item('Otro asunto distinto', 'pendiente_revision');

        $r = $this->buscar(['q' => 'qwerty', 'todos' => 1]);

        $this->assertSame([$a->id], array_column($r['data'], 'id'));
    }

    public function test_solo_bandeja_frente_a_todos(): void
    {
        $fuera = $this->item('Item qwerty fuera de bandeja', 'pendiente_revision');
        $dentro = $this->item('Item qwerty en bandeja', 'requiere_irving');

        $solo = array_column($this->buscar(['q' => 'qwerty'])['data'], 'id');
        $todos = array_column($this->buscar(['q' => 'qwerty', 'todos' => 1])['data'], 'id');

        $this->assertNotContains($fuera->id, $solo);
        $this->assertContains($fuera->id, $todos);
        $this->assertContains($dentro->id, $todos);
    }

    public function test_numero_inexistente_devuelve_lista_vacia(): void
    {
        $r = $this->buscar(['q' => '99999999', 'todos' => 1]);

        $this->assertSame([], $r['data']);
    }
}
