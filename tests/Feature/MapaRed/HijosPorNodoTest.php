<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Repositories\MapaRedProyectRepository;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Item #1544 (M2 F1b): recorrer todas las ramas de getChildren() desde 'root-node' == getNodes().
 * Datos sintéticos. Correr SOLO por nombre de archivo (megaisp_test).
 */
class HijosPorNodoTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $this->withoutMiddleware(\App\Modules\Core\Auth\Middleware\CheckRoutePermission::class);
        $this->actingAs(User::query()->first() ?? User::factory()->create());
        MapaRedProyectRepository::invalidateNodesCache();
    }

    private function sembrar(): void
    {
        $now = now()->toDateTimeString();
        $a = DB::table('mapared_proyects')->insertGetId(['name' => 'SINT-A', 'classification' => 'network', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $b = DB::table('mapared_proyects')->insertGetId(['name' => 'SINT-B', 'parent_id' => $a, 'classification' => 'network', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        foreach ([[$a, 'network'], [$b, 'network'], [$b, 'project'], [null, 'network']] as $i => [$p, $c]) {
            $id = DB::table('mapared_layers')->insertGetId([
                'type' => 'marker', 'route' => '', 'dialog' => 'junction_box', 'icon' => '', 'label' => 'name',
                'project_id' => $p, 'classification' => $c, 'coords' => '[]', 'data' => json_encode(['name' => "SINT-CAPA-$i"]),
                'text' => "SINT-CAPA-$i", 'created_at' => $now, 'updated_at' => $now,
            ]);
            if ($i === 0) {
                $this->capa = $id;
            }
        }
    }

    private int $capa = 0;

    private function recorrer(MapaRedProyectRepository $repo, string $key, array &$out): void
    {
        foreach ($repo->getChildren($key) as $n) {
            $out[$n['key']] = $n;
            $this->recorrer($repo, $n['key'], $out);
        }
    }

    public function test_recorrer_ramas_equivale_al_arbol_completo(): void
    {
        $this->sembrar();
        $repo = new MapaRedProyectRepository();
        $todos = [];
        foreach ($repo->getNodes() as $n) {
            $todos[$n['key']] = $n;
        }
        unset($todos['root-node']); // es el punto de partida, no hijo de nadie
        $visto = [];
        $this->recorrer($repo, 'root-node', $visto);
        $a = array_keys($todos);
        $b = array_keys($visto);
        sort($a);
        sort($b);
        $this->assertEquals($a, $b, 'mismos nodos');
        foreach ($todos as $k => $n) {
            $this->assertEquals($n, $visto[$k], "mismo contenido en $k");
            $this->assertArrayHasKey('layers', $n['is_layer'] && $n['classification'] !== 'client' ? $n : ['layers' => 1]);
        }
    }

    public function test_endpoint(): void
    {
        $this->sembrar();
        $r = $this->getJson('/mapa-red/api/projects/children?parent_key=root-node');
        $r->assertOk();
        $this->assertCount(3, $r->json());
        $this->getJson('/mapa-red/api/projects/children?parent_key=basura')->assertOk()->assertExactJson([]);
    }
}
