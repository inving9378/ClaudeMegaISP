<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Repositories\MapaRedProyectRepository;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** #1543 (M2 F1a): endpoint por bbox+zoom. Datos sintéticos; correr por nombre de archivo en megaisp_test. */
class ZonaBboxTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        $this->withoutMiddleware(\App\Modules\Core\Auth\Middleware\CheckRoutePermission::class);
        $this->actingAs(User::query()->first() ?? User::factory()->create());
        $now = now()->toDateTimeString();
        $p = DB::table('mapared_proyects')->insertGetId(['name' => 'SINT-P', 'classification' => 'network', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $f = [];
        for ($i = 0; $i < 300; $i++) {
            $f[] = ['type' => 'marker', 'route' => '', 'dialog' => 'junction_box', 'icon' => '', 'label' => 'name', 'project_id' => $p,
                'classification' => 'network', 'coords' => json_encode(['lat' => 19.4 + ($i % 20) * 0.01, 'lng' => -99.2 + intdiv($i, 20) * 0.01]),
                'data' => json_encode(['name' => "SINT-{$i}"]), 'text' => "SINT-{$i}", 'created_at' => $now, 'updated_at' => $now];
        }
        DB::table('mapared_layers')->insert($f);
        $c = [];
        for ($i = 0; $i < 100; $i++) {
            $c[] = ['client_id' => 9100000 + $i, 'name' => "SINT{$i}", 'father_last_name' => 'PRUEBA', 'mother_last_name' => 'DEMO',
                'geodata' => (19.4 + ($i % 10) * 0.01) . ', ' . (-99.2 + intdiv($i, 10) * 0.01), 'created_at' => $now, 'updated_at' => $now];
        }
        DB::table('client_main_information')->insert($c);
        // Un cliente borrado (SoftDeletes) dentro de la zona: getNodes() no lo trae, así que la zona tampoco debe contarlo.
        DB::table('client_main_information')->insert(['client_id' => 9100999, 'name' => 'SINTBORRADO', 'father_last_name' => 'PRUEBA',
            'mother_last_name' => 'DEMO', 'geodata' => '19.45, -99.15', 'created_at' => $now, 'updated_at' => $now, 'deleted_at' => $now]);
        MapaRedProyectRepository::invalidateNodesCache();
    }

    private function esperado(): int
    {
        $n = 0;
        foreach ((new MapaRedProyectRepository())->getNodes() as $x) {
            $c = $x['coords'] ?? null;
            $c = is_object($c) ? (array) $c : $c;
            if (($x['is_layer'] ?? false) && ($x['type'] ?? null) === 'marker' && is_array($c) && isset($c['lat'])
                && $c['lat'] >= 19 && $c['lat'] <= 20 && $c['lng'] >= -100 && $c['lng'] <= -99) {
                $n++;
            }
        }
        return $n;
    }

    private const Q = '?south=19&north=20&west=-100&east=-99';

    public function test_puntos_igual_a_getnodes(): void
    {
        $r = $this->getJson('/mapa-red/api/projects/zona' . self::Q . '&zoom=15')->assertOk();
        $this->assertSame('points', $r['mode']);
        $this->assertFalse($r['truncated']);
        $this->assertSame($this->esperado(), count($r['nodes']));
        $this->assertGreaterThanOrEqual(400, count($r['nodes']));
        $this->assertArrayHasKey('layers', $r['nodes'][0]);
    }

    public function test_cuadricula_suma_igual_a_puntos(): void
    {
        $r = $this->getJson('/mapa-red/api/projects/zona' . self::Q . '&zoom=10')->assertOk();
        $this->assertSame('grid', $r['mode']);
        $this->assertSame($this->esperado(), $r['total']);
        $this->assertSame($r['total'], array_sum(array_column($r['cells'], 'count')));
    }

    public function test_validacion_y_tope(): void
    {
        $this->getJson('/mapa-red/api/projects/zona?south=19&north=90&west=-100&east=-99&zoom=15')->assertStatus(422);
        $this->getJson('/mapa-red/api/projects/zona?south=99&north=100&west=-100&east=-99&zoom=15')->assertStatus(422);
        config(['mapared.zona.max_puntos' => 50]);
        $r = $this->getJson('/mapa-red/api/projects/zona' . self::Q . '&zoom=15')->assertOk();
        $this->assertTrue($r['truncated']);
        $this->assertCount(50, $r['nodes']);
    }

    public function test_cuadricula_de_todo_el_pais_no_tiene_tope_de_tamano(): void
    {
        // Vista de país (zoom mínimo del mapa = 5): la caja pasa de 20°, pero en cuadrícula sí se responde.
        $r = $this->getJson('/mapa-red/api/projects/zona?south=5&north=35&west=-120&east=-80&zoom=5')->assertOk();
        $this->assertSame('grid', $r['mode']);
        $this->assertSame($this->esperado(), $r['total']);
        // Con puntos (zoom alto) el tope sigue.
        $this->getJson('/mapa-red/api/projects/zona?south=5&north=35&west=-120&east=-80&zoom=15')->assertStatus(422);
    }

    public function test_peso_y_consultas(): void
    {
        $n = 0;
        DB::listen(function () use (&$n) { $n++; });
        $r = $this->getJson('/mapa-red/api/projects/zona' . self::Q . '&zoom=15')->assertOk();
        $this->assertLessThan(500, strlen($r->getContent()) / 1024);
        $this->assertLessThan(15, $n);
    }
}
