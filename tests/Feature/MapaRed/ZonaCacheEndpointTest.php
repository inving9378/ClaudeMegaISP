<?php

namespace Tests\Feature\MapaRed;

use App\Models\ClientMainInformation;
use App\Models\User;
use App\Modules\Addons\MapaRed\Repositories\MapaRedProyectRepository;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** #1548 (M2 F3b): el endpoint de zona usa la caché por celda. Datos sintéticos; correr por nombre en megaisp_test. */
class ZonaCacheEndpointTest extends TestCase
{
    use DatabaseTransactions;

    private const Q = '?south=19&north=20&west=-100&east=-99';
    private int $proyecto;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        $this->withoutMiddleware(\App\Modules\Core\Auth\Middleware\CheckRoutePermission::class);
        $this->actingAs(User::query()->first() ?? User::factory()->create());
        $now = now()->toDateTimeString();
        $this->proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'SINT-P', 'classification' => 'network', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        for ($i = 0; $i < 5; $i++) {
            DB::table('mapared_layers')->insert(['type' => 'marker', 'route' => '', 'dialog' => 'junction_box', 'icon' => '', 'label' => 'name',
                'project_id' => $this->proyecto, 'classification' => 'network', 'coords' => json_encode(['lat' => 19.4 + $i * 0.01, 'lng' => -99.2]),
                'data' => json_encode(['name' => "SINT-{$i}"]), 'text' => "SINT-{$i}", 'created_at' => $now, 'updated_at' => $now]);
        }
        DB::table('client_main_information')->insert(['client_id' => 9200001, 'name' => 'SINTC', 'father_last_name' => 'PRUEBA',
            'mother_last_name' => 'DEMO', 'geodata' => '19.45, -99.15', 'created_at' => $now, 'updated_at' => $now]);
        Cache::flush();
    }

    public function test_con_cache_igual_a_sin_cache_y_se_sirve_de_cache(): void
    {
        foreach ([15, 6] as $z) {
            $directo = (new MapaRedProyectRepository())->getNodesByBbox(19, -100, 20, -99, $z);
            $a = $this->getJson('/mapa-red/api/projects/zona' . self::Q . "&zoom=$z")->assertOk()->json();
            $this->assertSame($directo['total'], $a['total']);
            DB::table('mapared_layers')->where('project_id', $this->proyecto)->update(['type' => 'line']); // sin evento: la caché debe seguir sirviendo
            $b = $this->getJson('/mapa-red/api/projects/zona' . self::Q . "&zoom=$z")->assertOk()->json();
            $this->assertSame($a['total'], $b['total']);
            DB::table('mapared_layers')->where('project_id', $this->proyecto)->update(['type' => 'marker']);
        }
        $this->assertSame(6, $this->getJson('/mapa-red/api/projects/zona' . self::Q . '&zoom=15')['total']);
    }

    public function test_editar_nodo_o_cliente_invalida_y_ningun_punto_desaparece(): void
    {
        $url = '/mapa-red/api/projects/zona' . self::Q . '&zoom=15';
        $this->assertSame(6, $this->getJson($url)['total']);
        $layer = \App\Modules\Addons\MapaRed\Models\MapaRedLayer::where('project_id', $this->proyecto)->first();
        $layer->text = 'EDITADO';
        $layer->save();
        $this->assertSame(6, $this->getJson($url)['total']);
        $c = ClientMainInformation::where('client_id', 9200001)->first();
        $c->geodata = '19.5, -99.5';
        $c->save();
        $r = $this->getJson($url);
        $this->assertSame(6, $r['total']);
        $c->geodata = '40, -3'; // fuera de la zona: debe dejar de contarse de inmediato
        $c->save();
        $this->assertSame(5, $this->getJson($url)['total']);
    }
}
