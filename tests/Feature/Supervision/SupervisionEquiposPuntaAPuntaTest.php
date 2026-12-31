<?php

namespace Tests\Feature\Supervision;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoArea;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderType;
use App\Services\Supervision\AlcanceSupervisionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\CreatesApplication;

/**
 * #1869 (S6 de «Supervisión de equipos»): recorrido de punta a punta con datos sintéticos.
 * Áreas → marcar supervisor → asignar y mover subalternos → alcance en órdenes → cancelar sin permiso
 * (bandeja del supervisor) → autorizar un cierre con alerta roja. Correr SOLO por nombre contra megaisp_test.
 */
class SupervisionEquiposPuntaAPuntaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private TalentoWorkOrderType $tipo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        foreach (['supervision.ver', 'supervision.asignar', 'supervision.areas.editar',
            'talento.evidencia_cierre.autorizar_equipo', 'talento.evidencia_alertas.editar'] as $p) {
            Permission::findOrCreate($p, 'web');
        }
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
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'active' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return TalentoColaborador::query()->forceCreate(['user_id' => $id, 'type' => 'interno', 'status' => 'active']);
    }

    private function usuario(array $permisos = []): User
    {
        $u = User::find($this->colaborador()->user_id);
        $u->givePermissionTo($permisos);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        return $u;
    }

    private function orden(TalentoColaborador $c): int
    {
        $id = DB::table('tasks')->insertGetId([
            'title' => 'Orden sintética', 'status' => 'ToDo', 'talento_type_id' => $this->tipo->id,
            'start_date' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('task_user')->insert(['task_id' => $id, 'user_id' => $c->user_id]);

        return $id;
    }

    private function ids(User $u, string $query = ''): array
    {
        return collect($this->actingAs($u)->getJson('/talento/api/ordenes' . $query)->assertOk()->json('data'))
            ->pluck('id')->map(fn ($v) => (int) $v)->all();
    }

    public function test_configuracion_areas_supervisor_asignar_y_mover_con_bitacora(): void
    {
        $admin = $this->usuario(['supervision.ver', 'supervision.asignar', 'supervision.areas.editar']);
        $supA = $this->usuario();
        $supB = $this->usuario();
        $sub = $this->usuario();

        // 1. Alta de área y asignación al supervisor.
        $areaId = $this->actingAs($admin)->postJson('/supervision/areas', ['nombre' => 'Área E2E ' . Str::random(5)])
            ->assertStatus(201)->json('id');
        $this->actingAs($admin)->postJson('/supervision/areas', ['nombre' => DB::table('supervision_areas')->where('id', $areaId)->value('nombre')])
            ->assertStatus(422); // nombre repetido

        // 2. Marcar supervisores.
        $this->actingAs($admin)->postJson("/supervision/api/supervisores/{$supA->id}/marcar")->assertOk();
        $this->actingAs($admin)->postJson("/supervision/api/supervisores/{$supB->id}/marcar")->assertOk();
        $this->actingAs($admin)->postJson("/supervision/areas/supervisor/{$supA->id}/asignar", ['area_id' => $areaId])->assertOk();

        // 3. Asignar; asignar a otro pide confirmar; mover con confirmación.
        $this->actingAs($admin)->postJson('/supervision/api/asignar', ['subalterno_id' => $sub->id, 'supervisor_id' => $supA->id])->assertOk();
        $this->actingAs($admin)->postJson('/supervision/api/asignar', ['subalterno_id' => $sub->id, 'supervisor_id' => $supB->id])
            ->assertStatus(409)->assertJson(['requiere_confirmar' => true]);
        $this->actingAs($admin)->postJson('/supervision/api/mover', ['de_supervisor_id' => $supA->id, 'a_supervisor_id' => $supB->id])
            ->assertOk()->assertJson(['movidos' => 1]);
        $this->assertSame($supB->id, app(AlcanceSupervisionService::class)->supervisorDe($sub));

        // 4. Quitar la marca con gente a cargo se rechaza; sin ella, sí.
        $this->actingAs($admin)->postJson("/supervision/api/supervisores/{$supB->id}/quitar")->assertStatus(422);
        $this->actingAs($admin)->postJson("/supervision/api/subalternos/{$sub->id}/quitar")->assertOk();
        $this->actingAs($admin)->postJson("/supervision/api/supervisores/{$supB->id}/quitar")->assertOk();

        // 5. La bitácora conserva quién, cuándo y de quién a quién.
        $h = $this->actingAs($admin)->getJson("/supervision/api/historial/{$sub->id}")->assertOk()->json('historial');
        $this->assertGreaterThanOrEqual(3, count($h));
        $this->assertSame([$admin->id], collect($h)->pluck('cambiado_por')->map(fn ($v) => (int) $v)->unique()->values()->all());
        $this->assertTrue(collect($h)->contains(fn ($f) => (int) $f['de_supervisor_user_id'] === $supA->id && (int) $f['a_supervisor_user_id'] === $supB->id));
    }

    public function test_el_supervisor_ve_solo_su_equipo_y_no_cicla(): void
    {
        $alcance = app(AlcanceSupervisionService::class);
        $sup = $this->usuario(['talento.work_orders.view']);
        $suyo = $this->colaborador();
        $ajeno = $this->colaborador();
        $alcance->asignar($suyo->user_id, $sup->id);
        $ordenSuya = $this->orden($suyo);
        $ordenAjena = $this->orden($ajeno);

        $ids = $this->ids($sup, '?colaborador_id=' . $suyo->id);
        $this->assertContains($ordenSuya, $ids);
        $this->assertNotContains($ordenAjena, $ids);
        $this->actingAs($sup)->getJson('/talento/api/ordenes/' . $ordenAjena)->assertStatus(403);

        // Sin ciclos: el subalterno no puede supervisar a su propio supervisor.
        $this->expectException(\InvalidArgumentException::class);
        $alcance->asignar($sup->id, $suyo->user_id);
    }

    public function test_cancelar_sin_permiso_llega_al_supervisor_y_este_autoriza_cierre_en_rojo(): void
    {
        $alcance = app(AlcanceSupervisionService::class);
        $tecnico = $this->colaborador();
        $operador = $this->usuario(['talento.work_orders.view', 'talento.ordenes.editar']); // sin eliminar
        $jefe = $this->usuario(['talento.work_orders.view', 'talento.ordenes.editar', 'talento.ordenes.eliminar',
            'talento.evidencia_alertas.editar', 'talento.evidencia_cierre.autorizar_equipo']);
        $alcance->asignar($tecnico->user_id, $operador->id);
        $orden = $this->orden($tecnico);

        $this->actingAs($operador)->postJson("/talento/api/ordenes/{$orden}/cancelada", [])->assertOk();
        $this->actingAs($operador)->deleteJson("/talento/api/ordenes/{$orden}", ['motivo' => 'otro', 'detalle' => 'x'])->assertStatus(403);

        $alcance->asignar($tecnico->user_id, $jefe->id);
        $bandeja = collect($this->actingAs($jefe)->getJson('/talento/api/ordenes?status=incidencia&per_page=50')->assertOk()->json('data'))
            ->pluck('id')->map(fn ($v) => (int) $v)->all();
        $this->assertContains($orden, $bandeja);

        // Cierre con alerta roja sobre otra orden del mismo técnico: lo autoriza el supervisor directo.
        $otra = $this->orden($tecnico);
        $alerta = DB::table('talento_evidencia_alertas')->insertGetId([
            'origen' => 'task', 'orden_id' => $otra, 'regla' => 'ubicacion', 'semaforo' => 'rojo', 'mensaje' => 'Alerta sintética',
            'estado' => 'abierta', 'detectada_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($operador)->postJson("/talento/api/evidencia-alertas/{$alerta}/resolver", ['estado' => 'autorizada', 'motivo' => 'x'])->assertStatus(403);
        $this->actingAs($jefe)->postJson("/talento/api/evidencia-alertas/{$alerta}/resolver", ['estado' => 'autorizada', 'motivo' => 'Motivo sintético'])->assertOk();
        $this->assertSame('autorizada', DB::table('talento_evidencia_alertas')->where('id', $alerta)->value('estado'));
    }
}
