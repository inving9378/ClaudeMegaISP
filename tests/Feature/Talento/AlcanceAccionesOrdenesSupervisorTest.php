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
 * Item #1916 (S4.2 de #1867): reprogramar, cancelar y eliminar solo sobre el equipo (403 fuera, 404 si no existe,
 * rol alto sin cambio). Datos sintéticos; correr SOLO por nombre
 * de archivo contra megaisp_test.
 */
class AlcanceAccionesOrdenesSupervisorTest extends TestCase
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
        $u->givePermissionTo(['talento.work_orders.view', 'talento.ordenes.editar', 'talento.ordenes.eliminar']);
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

    private function conEquipo(): array
    {
        $sup = $this->supervisor();
        $suyo = $this->colaborador();
        app(AlcanceSupervisionService::class)->asignar($suyo->user_id, $sup->id);

        return [$sup, $this->orden($suyo), $this->orden($this->colaborador())];
    }

    public function test_reprogramar_solo_sobre_el_equipo(): void
    {
        [$sup, $suya, $ajena] = $this->conEquipo();
        $p = ['fecha' => now()->addDays(2)->toDateString(), 'motivo' => 'Motivo de prueba'];

        $this->actingAs($sup)->postJson("/talento/api/ordenes/{$ajena}/reprogramar", $p)->assertStatus(403)
            ->assertJsonFragment(['message' => 'Esa orden no es de tu equipo.']);
        $this->assertNotSame(403, $this->actingAs($sup)->postJson("/talento/api/ordenes/{$suya}/reprogramar", $p)->status());
        $this->actingAs($sup)->postJson('/talento/api/ordenes/999999999/reprogramar', $p)->assertStatus(404);
    }

    public function test_cancelar_solo_sobre_el_equipo(): void
    {
        [$sup, $suya, $ajena] = $this->conEquipo();

        $this->actingAs($sup)->postJson("/talento/api/ordenes/{$ajena}/cancelada", [])->assertStatus(403);
        $this->assertNotSame(403, $this->actingAs($sup)->postJson("/talento/api/ordenes/{$suya}/cancelada", [])->status());
    }

    public function test_eliminar_solo_sobre_el_equipo(): void
    {
        [$sup, $suya, $ajena] = $this->conEquipo();
        $p = ['motivo' => 'otro', 'detalle' => 'prueba'];

        $this->actingAs($sup)->deleteJson("/talento/api/ordenes/{$ajena}", $p)->assertStatus(403);
        $this->assertNotSame(403, $this->actingAs($sup)->deleteJson("/talento/api/ordenes/{$suya}", $p)->status());
        $this->assertNull(DB::table('tasks')->where('id', $ajena)->value('deleted_at'));
    }

    public function test_rol_alto_actua_sobre_cualquiera(): void
    {
        $admin = User::find($this->colaborador()->user_id);
        $admin->assignRole('super-administrator');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $ajena = $this->orden($this->colaborador());

        $this->assertNotSame(403, $this->actingAs($admin)->postJson("/talento/api/ordenes/{$ajena}/cancelada", [])->status());
        $this->assertNotSame(403, $this->actingAs($admin)->deleteJson("/talento/api/ordenes/{$ajena}", ['motivo' => 'otro', 'detalle' => 'x'])->status());
    }
}
