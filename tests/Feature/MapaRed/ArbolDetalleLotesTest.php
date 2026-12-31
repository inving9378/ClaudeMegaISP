<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Repositories\MapaRedProyectRepository;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Item #4210 — complementa ArbolEsqueletoTest: /projects/detalle pedido en varios lotes reconstruye el
 * árbol, y el árbol completo (el que usa ?arbol=completo) sigue entero con el esqueleto encendido.
 * Datos inventados. Correr SOLO por nombre de archivo (megaisp_test).
 */
class ArbolDetalleLotesTest extends TestCase
{
    use DatabaseTransactions;

    private int $proyecto = 0;
    private array $capas = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $now = now()->toDateTimeString();
        $this->proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'SINT-LOTES', 'classification' => 'network', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        foreach ([0, 1, 2, 3] as $i) {
            $this->capas[$i] = DB::table('mapared_layers')->insertGetId([
                'type' => 'marker', 'route' => '', 'dialog' => 'junction_box', 'icon' => '', 'label' => 'name', 'level' => $i + 1,
                'project_id' => $this->proyecto, 'classification' => 'network', 'coords' => json_encode(['lat' => 19.0 + $i, 'lng' => -99.0 - $i]),
                'data' => json_encode(['name' => "SINT-LOTE-$i"]), 'text' => 'SINT', 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        MapaRedProyectRepository::invalidateNodesCache();
        $usuario = User::forceCreate(['name' => 'Prueba lotes', 'login_user' => 'prueba_lotes_4210', 'email' => 'prueba_lotes_4210@sistema.local', 'estado' => 'activo']);
        Permission::firstOrCreate(['name' => 'mapa_red_view', 'guard_name' => 'web']);
        $usuario->givePermissionTo('mapa_red_view');
        $this->actingAs($usuario);
    }

    public function test_el_detalle_por_lotes_devuelve_cada_nodo_pedido(): void
    {
        config(['mapared.arbol.detalle_max' => 2]);
        $completo = array_column($this->getJson('/mapa-red/api/projects')->assertOk()->json(), null, 'key');
        $claves = array_map(fn ($id) => "layer-$id", $this->capas);

        $reunidos = [];
        foreach (array_chunk($claves, 2) as $lote) {
            $nodos = $this->getJson('/mapa-red/api/projects/detalle?keys=' . implode(',', $lote))->assertOk()->json('nodes');
            $this->assertSame($lote, array_column($nodos, 'key'), 'cada lote trae justo lo pedido');
            $reunidos = array_merge($reunidos, $nodos);
        }
        $this->assertCount(4, $reunidos);
        foreach ($reunidos as $n) {
            $this->assertEquals($completo[$n['key']], $n);
        }
    }

    public function test_el_arbol_completo_sigue_entero_con_el_esqueleto_encendido_o_apagado(): void
    {
        foreach ([true, false] as $interruptor) {
            config(['mapared.arbol.esqueleto' => $interruptor]);
            $nodos = array_column($this->getJson('/mapa-red/api/projects')->assertOk()->json(), null, 'key');
            foreach ($this->capas as $i => $id) {
                $this->assertArrayHasKey("layer-$id", $nodos);
                $this->assertEquals(['lat' => 19.0 + $i, 'lng' => -99.0 - $i], $nodos["layer-$id"]['coords']);
                $this->assertSame("SINT-LOTE-$i", $nodos["layer-$id"]['data']['name']);
            }
        }
    }
}
