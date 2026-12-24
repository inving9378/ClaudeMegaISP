<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Models\MapaRedModeloCaja;
use App\Modules\Addons\MapaRed\Repositories\MapaRedProyectRepository;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** #3229 — catálogo de modelos de caja. Correr SOLO por nombre de archivo. */
class ModelosCajaApiTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $usuario = User::forceCreate([
            'name' => 'Prueba modelos caja', 'login_user' => 'prueba_modelos_caja',
            'email' => 'prueba_modelos_caja@sistema.local', 'estado' => 'activo',
        ]);
        foreach (['mapa_red_view', 'maps_service_box_edit'] as $permiso) {
            Permission::firstOrCreate(['name' => $permiso, 'guard_name' => 'web']);
            $usuario->givePermissionTo($permiso);
        }
        $this->actingAs($usuario);
    }

    private function caja(?int $modelo = null): MapaRedLayer
    {
        return MapaRedLayer::create([
            'type' => 'marker', 'route' => '', 'dialog' => 'service_box', 'icon' => '', 'label' => 'name',
            'classification' => 'project', 'coords' => ['lat' => 19.4, 'lng' => -99.1],
            'data' => ['name' => 'PRUEBA-CAJA'], 'text' => 'PRUEBA-CAJA', 'modelo_caja_id' => $modelo,
        ]);
    }

    public function test_lista_los_genericos_con_ids_fijos(): void
    {
        $datos = $this->getJson('/mapa-red/api/modelos-caja')->assertOk()->json();

        $this->assertSame(range(1, 8), array_column($datos['modelos'], 'id'));
        $this->assertSame('NAP de 8 puertos', $datos['modelos'][0]['nombre']);
        $this->assertContains('mdi-help-box', $datos['iconos']);
        foreach (MapaRedModeloCaja::GENERICOS as [, $icono]) {
            $this->assertContains($icono, MapaRedModeloCaja::ICONOS);
        }
        // Volver a sembrar no duplica ni pisa lo editado.
        MapaRedModeloCaja::whereKey(1)->update(['nombre' => 'PRUEBA-EDITADO']);
        MapaRedModeloCaja::sembrar();
        $this->assertSame(8, MapaRedModeloCaja::count());
        $this->assertSame('PRUEBA-EDITADO', MapaRedModeloCaja::find(1)->nombre);
    }

    public function test_crea_edita_y_ordena(): void
    {
        $id = $this->postJson('/mapa-red/api/modelos-caja', ['nombre' => 'PRUEBA-MODELO', 'marca' => 'Genérica', 'icono' => 'mdi-lan'])
            ->assertCreated()->json('id');
        $this->assertSame(9, MapaRedModeloCaja::find($id)->orden);

        $this->putJson("/mapa-red/api/modelos-caja/{$id}", ['nombre' => 'PRUEBA-OTRO', 'marca' => null])->assertOk();
        $this->assertSame('PRUEBA-OTRO', MapaRedModeloCaja::find($id)->nombre);

        $this->postJson('/mapa-red/api/modelos-caja', ['nombre' => 'X', 'icono' => 'fa-inventado'])->assertStatus(422);
        $this->putJson("/mapa-red/api/modelos-caja/{$id}", ['nombre' => ''])->assertStatus(422);

        $orden = [$id, 1, 2, 3, 4, 5, 6, 7, 8];
        $this->assertSame($orden, array_column($this->putJson('/mapa-red/api/modelos-caja/orden', ['ids' => $orden])->assertOk()->json('modelos'), 'id'));
        $this->deleteJson("/mapa-red/api/modelos-caja/{$id}")->assertStatus(405);
    }

    public function test_desactivar_uno_en_uso_lo_conserva_en_la_caja(): void
    {
        $caja = $this->caja(3);

        $usos = array_column($this->getJson('/mapa-red/api/modelos-caja?usos=1')->assertOk()->json('modelos'), 'usos', 'id');
        $this->assertSame(1, $usos[3]);
        $this->assertSame(0, $usos[1]);

        $this->putJson('/mapa-red/api/modelos-caja/3', ['activo' => false])->assertOk()->assertJson(['activo' => false]);
        $this->assertSame(3, (int) $caja->fresh()->modelo_caja_id);
        $this->assertNotNull(MapaRedModeloCaja::find(3));
    }

    public function test_caja_sin_modelo_y_con_modelo(): void
    {
        $sin = $this->caja();
        $con = $this->caja();

        $this->putJson("/mapa-red/api/layers/{$con->id}", ['modelo_caja_id' => 999999])->assertStatus(422);
        $this->putJson("/mapa-red/api/layers/{$con->id}", ['modelo_caja_id' => 2])->assertOk()->assertJson(['modelo_caja_id' => 2]);

        // La carga del mapa (rama completa y detalle) trae el modelo solo en la caja que lo tiene.
        $nodos = collect(app(MapaRedProyectRepository::class)->getDetalle(["layer-{$sin->id}", "layer-{$con->id}"]))->keyBy('id');
        $this->assertArrayNotHasKey('modelo_caja_id', $nodos[$sin->id]);
        $this->assertSame(2, $nodos[$con->id]['modelo_caja_id']);
        MapaRedProyectRepository::invalidateNodesCache();
        $arbol = collect(app(MapaRedProyectRepository::class)->getNodes())->keyBy('key');
        $this->assertSame(2, $arbol["layer-{$con->id}"]['modelo_caja_id']);
        $this->assertArrayNotHasKey('modelo_caja_id', $arbol["layer-{$sin->id}"]);
    }
}
