<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** #1948 — conteos por nivel, hijos bajo pedido, paginación y grupos del árbol lateral (datos sintéticos). */
class ArbolLateralTest extends TestCase
{
    use DatabaseTransactions;

    private int $zona = 0;
    private int $seg = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $this->withoutMiddleware(\App\Modules\Core\Auth\Middleware\CheckRoutePermission::class);
        $this->actingAs(User::query()->first() ?? User::factory()->create());
        $now = now()->toDateTimeString();
        $this->zona = DB::table('mapared_proyects')->insertGetId(['name' => 'SINT-ZONA', 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $sub = DB::table('mapared_proyects')->insertGetId(['name' => 'SINT-SUB', 'parent_id' => $this->zona, 'classification' => 'project', 'level' => 2, 'created_at' => $now, 'updated_at' => $now]);
        $this->seg = DB::table('mapared_proyects')->insertGetId(['name' => 'SINT-SEG', 'classification' => 'network', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        foreach ([[$this->zona, 'project', 3], [$sub, 'project', 2], [$this->seg, 'network', 4]] as [$pid, $cl, $n]) {
            for ($i = 1; $i <= $n; $i++) {
                DB::table('mapared_layers')->insert(['type' => 'marker', 'route' => '', 'dialog' => 'junction_box', 'icon' => '', 'label' => 'name', 'project_id' => $pid,
                    'classification' => $cl, 'coords' => json_encode(['lat' => 19.4, 'lng' => -99.1]), 'data' => json_encode(['name' => "SINT-$pid-$i"]), 'text' => "SINT-$pid-$i", 'created_at' => $now, 'updated_at' => $now]);
            }
        }
        $colonia = DB::table('colonies')->insertGetId(['name' => 'SINT-COLONIA', 'municipality_id' => 1]);
        for ($i = 1; $i <= 3; $i++) {
            DB::table('client_main_information')->insert(['client_id' => 9100000 + $i, 'name' => "SINT$i", 'father_last_name' => 'PRUEBA', 'mother_last_name' => 'DEMO',
                'geodata' => '19.4,-99.1', 'colony_id' => $colonia, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function test_conteos_por_nivel(): void
    {
        $j = $this->getJson('/mapa-red/api/arbol/conteos')->assertOk()->json();
        $this->assertGreaterThanOrEqual(9, $j['por_nivel']['junction_box']);
        $this->assertGreaterThanOrEqual(3, $j['clientes']);
        $this->assertSame(array_sum($j['por_nivel']) + $j['clientes'], $j['total']);
    }

    public function test_hijos_bajo_pedido_con_conteo_y_paginacion(): void
    {
        $j = $this->getJson("/mapa-red/api/arbol/hijos?parent_key=project-{$this->zona}&per_page=2&page=1")->assertOk()->json();
        $this->assertSame(4, $j['meta']['total']); // 1 subcarpeta + 3 capas
        $this->assertCount(2, $j['data']);
        $this->assertSame('carpeta', $j['data'][0]['tipo']);
        $this->assertSame(2, $j['data'][0]['hijos_count']);
        $p2 = $this->getJson("/mapa-red/api/arbol/hijos?parent_key=project-{$this->zona}&per_page=2&page=2")->json();
        $this->assertCount(2, $p2['data']);
        $this->assertNotSame($j['data'][1]['key'], $p2['data'][0]['key']);
        $this->getJson('/mapa-red/api/arbol/hijos?parent_key=basura')->assertOk()->assertJsonPath('data', []);
    }

    public function test_grupos_zona_segmento_colonia(): void
    {
        $z = collect($this->getJson('/mapa-red/api/arbol/grupos?agrupar=zona&q=SINT-ZONA')->assertOk()->json('data'))->firstWhere('id', $this->zona);
        $this->assertSame(5, $z['total']); // descendientes incluidos
        $s = collect($this->getJson('/mapa-red/api/arbol/grupos?agrupar=segmento&q=SINT-SEG')->json('data'))->firstWhere('id', $this->seg);
        $this->assertSame(4, $s['total']);
        $c = collect($this->getJson('/mapa-red/api/arbol/grupos?agrupar=colonia&q=SINT-COLONIA')->json('data'))->first();
        $this->assertSame(3, $c['total']);
        $this->getJson('/mapa-red/api/arbol/grupos?agrupar=otra')->assertStatus(422);
    }

    public function test_elementos_de_un_grupo_paginados(): void
    {
        $j = $this->getJson("/mapa-red/api/arbol/grupos/zona/{$this->zona}/elementos?per_page=3&page=2")->assertOk()->json();
        $this->assertSame(5, $j['meta']['total']);
        $this->assertCount(2, $j['data']);
        $this->assertEqualsWithDelta(19.4, $j['data'][0]['lat'], 0.0001);
        $cid = DB::table('colonies')->where('name', 'SINT-COLONIA')->value('id');
        $this->assertSame(3, $this->getJson("/mapa-red/api/arbol/grupos/colonia/{$cid}/elementos")->json('meta.total'));
        $this->getJson('/mapa-red/api/arbol/grupos/zona/abc/elementos')->assertNotFound();
    }
}
