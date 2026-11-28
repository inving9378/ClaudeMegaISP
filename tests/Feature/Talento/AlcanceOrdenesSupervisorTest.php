<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoArea;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderType;
use App\Modules\Addons\Talento\Services\AlcanceOrdenesService;
use App\Services\Supervision\AlcanceSupervisionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\CreatesApplication;

/**
 * Item #1915 (S4.1 de #1867): un supervisor ve solo las órdenes de su equipo (AlcanceSupervisionService);
 * por id ajeno = 403; rol alto ve todo; sin equipo = lista vacía. Datos sintéticos; correr SOLO por nombre
 * de archivo contra megaisp_test.
 */
class AlcanceOrdenesSupervisorTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private TalentoWorkOrderType $tipo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $area = TalentoArea::create(['nombre' => 'Área sintética ' . Str::random(6), 'active' => true]);
        $this->tipo = TalentoWorkOrderType::create([
            'name' => 'Tipo sintético ' . Str::random(6), 'category' => 'campo', 'area' => 'planta_externa',
            'talento_area_id' => $area->id, 'project_id' => DB::table('projects')->whereNull('deleted_at')->value('id'),
            'points' => 0, 'is_billable' => false, 'requires_validation' => true, 'active' => true,
        ]);
    }

    private function colaborador(): TalentoColaborador
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return TalentoColaborador::query()->forceCreate(['user_id' => $id, 'type' => 'interno', 'status' => 'active']);
    }

    private function supervisor(): User
    {
        $u = User::find($this->colaborador()->user_id);
        $u->givePermissionTo(['talento.work_orders.view', 'talento.ordenes.editar']);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        return $u;
    }

    private function orden(TalentoColaborador $c): int
    {
        $id = DB::table('tasks')->insertGetId([
            'title' => 'Orden sintética', 'status' => 'pending', 'talento_type_id' => $this->tipo->id,
            'start_date' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('task_user')->insert(['task_id' => $id, 'user_id' => $c->user_id]);

        return $id;
    }

    public function test_supervisor_ve_a_su_equipo_y_no_a_otro(): void
    {
        $sup = $this->supervisor();
        $suyo = $this->colaborador();
        $ajeno = $this->colaborador();
        app(AlcanceSupervisionService::class)->asignar($suyo->user_id, $sup->id);

        $ids = app(AlcanceOrdenesService::class)->colaboradorIdsVisibles($sup);
        $this->assertContains($suyo->id, $ids);
        $this->assertNotContains($ajeno->id, $ids);

        $this->actingAs($sup)->getJson('/talento/api/ordenes?colaborador_id=' . $suyo->id)->assertOk();
        $this->actingAs($sup)->getJson('/talento/api/ordenes?colaborador_id=' . $ajeno->id)->assertStatus(403);
    }

    public function test_por_id_de_orden_ajena_responde_403_y_la_del_equipo_abre(): void
    {
        $sup = $this->supervisor();
        $suyo = $this->colaborador();
        $ajeno = $this->colaborador();
        app(AlcanceSupervisionService::class)->asignar($suyo->user_id, $sup->id);
        $ordenSuya = $this->orden($suyo);
        $ordenAjena = $this->orden($ajeno);

        $this->actingAs($sup)->getJson('/talento/api/ordenes/' . $ordenSuya)->assertOk();
        $this->actingAs($sup)->getJson('/talento/api/ordenes/' . $ordenAjena)->assertStatus(403);
        $this->actingAs($sup)->putJson('/talento/api/ordenes/' . $ordenAjena, ['notes' => 'x'])->assertStatus(403);
    }

    public function test_rol_alto_ve_todo(): void
    {
        $admin = User::find($this->colaborador()->user_id);
        $admin->assignRole('super-administrator');
        $admin->givePermissionTo('talento.work_orders.view');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $ordenAjena = $this->orden($this->colaborador());

        $this->assertNull(app(AlcanceOrdenesService::class)->colaboradorIdsVisibles($admin));
        $this->actingAs($admin)->getJson('/talento/api/ordenes/' . $ordenAjena)->assertOk();
    }

    public function test_usuario_sin_equipo_recibe_lista_vacia(): void
    {
        $sup = $this->supervisor();
        $this->orden($this->colaborador());

        $r = $this->actingAs($sup)->getJson('/talento/api/ordenes')->assertOk();
        $propias = collect($r->json('data'));
        $this->assertSame(0, $propias->count());
    }
}
