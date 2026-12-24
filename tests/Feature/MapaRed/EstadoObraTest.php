<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Models\MapaRedCajaEmpalme;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** #3094 — estado de obra de elementos y fusiones: historial y lectura. Correr SOLO por nombre de archivo (megaisp_test). */
class EstadoObraTest extends TestCase
{
    use DatabaseTransactions;

    public function test_estado_de_obra_deja_historial_y_se_lee_en_la_ficha(): void
    {
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $now = now()->toDateTimeString();
        $proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'PRUEBA-ESTADO-OBRA', 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $id = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'dialog' => 'pole', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto,
            'classification' => 'project', 'coords' => json_encode(['lat' => 19.4, 'lng' => -99.1]),
            'data' => json_encode(['name' => 'PRUEBA']), 'text' => 'PRUEBA', 'created_at' => $now, 'updated_at' => $now,
        ]);
        Permission::firstOrCreate(['name' => 'mapa_red_view', 'guard_name' => 'web']);
        $u = User::forceCreate(['name' => 'Prueba estado obra', 'login_user' => 'prueba_estado_obra',
            'email' => 'prueba_estado_obra@sistema.local', 'estado' => 'activo']);
        $u->givePermissionTo('mapa_red_view');
        $this->actingAs($u);

        $this->getJson("/mapa-red/api/layers/{$id}/resumen")->assertOk()->assertJsonPath('estado_obra', null);

        $poste = MapaRedLayer::findOrFail($id);
        $poste->estado_obra = 'planeado';
        $poste->save();

        $fusion = MapaRedCajaEmpalme::create(['layer_id' => $id, 'union' => 'hilo_hilo', 'tipo' => 'fusion', 'perdida_db' => 0.1, 'estimado' => true]);
        $fusion->estado_obra = 'ejecutado';
        $fusion->save();

        $this->getJson("/mapa-red/api/layers/{$id}/resumen")->assertOk()
            ->assertJsonPath('estado_obra', 'planeado')
            ->assertJsonPath('fusiones_por_estado.ejecutado', 1);

        $this->assertSame('project', DB::table('mapared_layers')->where('id', $id)->value('classification'));
        $this->assertDatabaseHas('mapared_historial', ['entidad_tipo' => MapaRedLayer::class, 'entidad_id' => $id, 'campo' => 'estado_obra', 'valor_nuevo' => 'planeado']);
        $this->assertDatabaseHas('mapared_historial', ['entidad_tipo' => 'mapared_caja_empalme', 'entidad_id' => $fusion->id, 'campo' => 'estado_obra', 'valor_nuevo' => 'ejecutado']);
    }
}
