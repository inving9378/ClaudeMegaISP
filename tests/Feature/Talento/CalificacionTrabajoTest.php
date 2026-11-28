<?php

namespace Tests\Feature\Talento;

use App\Models\Task;
use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoCalificacionTrabajo;
use App\Modules\Addons\Talento\Models\TalentoWeeklyRule;
use App\Modules\Addons\Talento\Services\CalificacionTrabajoService;
use App\Modules\Addons\Talento\Services\LiquidationService;
use App\Modules\Addons\Talento\Support\PayWeek;
use App\Services\Supervision\AlcanceSupervisionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Calidad del trabajo calificada por el supervisor (18-nov-2026, F2c): de 1 a 5 al validar; la regla del puesto
 * paga el bono si el promedio de la semana llega al mínimo. Datos sintéticos; correr SOLO por nombre
 * (megaisp_test, transacción que se deshace).
 */
class CalificacionTrabajoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private User $admin;

    private array $semana;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        DB::table('talento_weekly_rules')->update(['active' => 0]);
        $this->semana = PayWeek::lastCompleted();

        $this->admin = User::find($this->usuario());
        foreach (['talento.view', 'talento.work_orders.view', 'talento.work_orders.manage', 'talento.work_orders.validate', 'talento.reglas_desempeno.view', 'talento.reglas_desempeno.manage'] as $p) {
            $this->admin->givePermissionTo(Permission::findOrCreate($p, 'web'));
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        TalentoWeeklyRule::create([
            'name' => 'Planta externa', 'roles' => ['TECNICO_PLANTA'], 'metric_type' => 'tecnico', 'active' => true,
            'base_salary' => 1000, 'min_sales' => 0, 'bono_calificacion' => 200, 'calificacion_minima' => 4,
        ]);
    }

    private function usuario(?string $rol = null): int
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($rol) {
            User::find($id)->assignRole(Role::findByName($rol, 'web'));
        }

        return $id;
    }

    /** Técnico con su ficha; devuelve [user_id, colaborador_id]. */
    private function tecnico(string $rol = 'TECNICO_PLANTA'): array
    {
        $userId = $this->usuario($rol);
        // #1915: quien valida solo ve las órdenes de su equipo.
        app(AlcanceSupervisionService::class)->asignar($userId, $this->admin);

        return [$userId, DB::table('talento_colaboradores')->insertGetId(['user_id' => $userId, 'type' => 'interno', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()])];
    }

    private function orden(int $userId, ?Carbon $validada = null): Task
    {
        $id = DB::table('tasks')->insertGetId([
            'title' => 'Orden sintética', 'status' => 'Done', 'talento_type_id' => DB::table('talento_work_order_types')->value('id'),
            'points' => 0, 'is_billable' => 0, 'validated_at' => $validada, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('task_user')->insert(['task_id' => $id, 'user_id' => $userId]);

        return Task::find($id);
    }

    private function liquidar(int $colaboradorId)
    {
        return app(LiquidationService::class)->calculate($colaboradorId, Carbon::parse($this->semana['period_start']), Carbon::parse($this->semana['period_end']));
    }

    public function test_promedio_que_llega_al_minimo_paga_el_bono(): void
    {
        [$userId, $col] = $this->tecnico();
        $dentro = $this->semana['start_instant']->copy()->addDays(2);
        $servicio = app(CalificacionTrabajoService::class);
        $servicio->calificar($this->orden($userId, $dentro), 5, $this->admin->id);
        $servicio->calificar($this->orden($userId, $dentro), 4, $this->admin->id);

        $this->assertSame(200.0, (float) $this->liquidar($col)->other_credits);
        // Recalcular no lo duplica.
        $this->assertSame(200.0, (float) $this->liquidar($col)->other_credits);
    }

    public function test_promedio_bajo_no_paga_y_otra_semana_no_cuenta(): void
    {
        [$userId, $col] = $this->tecnico();
        $servicio = app(CalificacionTrabajoService::class);
        $servicio->calificar($this->orden($userId, $this->semana['start_instant']->copy()->addDays(2)), 3, $this->admin->id);
        $servicio->calificar($this->orden($userId, $this->semana['start_instant']->copy()->addDays(3)), 4, $this->admin->id);
        // Un 5 de la semana anterior no sube el promedio de esta.
        $servicio->calificar($this->orden($userId, $this->semana['start_instant']->copy()->subDays(2)), 5, $this->admin->id);

        $this->assertSame(0.0, (float) $this->liquidar($col)->other_credits);
    }

    public function test_al_validar_en_la_web_se_guarda_la_calificacion(): void
    {
        [$userId] = $this->tecnico();
        $orden = $this->orden($userId);
        $this->actingAs($this->admin);

        $this->getJson("/talento/api/ordenes/{$orden->id}/calificacion")->assertOk()->assertJsonPath('pide', true)->assertJsonPath('calificacion', null);
        $this->postJson("/talento/api/ordenes/{$orden->id}/validate", ['calificacion' => 7])->assertStatus(422);
        $this->assertNull($orden->fresh()->validated_at, 'una calificación inválida no valida la orden');

        $this->postJson("/talento/api/ordenes/{$orden->id}/validate", ['calificacion' => 5])->assertOk();
        $this->assertNotNull($orden->fresh()->validated_at);
        $this->assertSame(5, TalentoCalificacionTrabajo::where('tarea_id', $orden->id)->value('calificacion'));
    }

    public function test_otro_puesto_no_pide_estrellas_y_la_regla_exige_minimo(): void
    {
        [$userId] = $this->tecnico('TECNICO_INSTALADOR');
        $this->actingAs($this->admin);
        $this->getJson('/talento/api/ordenes/' . $this->orden($userId)->id . '/calificacion')->assertOk()->assertJsonPath('pide', false);

        $this->postJson('/talento/api/reglas-desempeno', [
            'name' => 'PI', 'roles' => ['TECNICO_INSTALADOR'], 'metric_type' => 'tecnico', 'active' => true,
            'base_salary' => 900, 'bono_calificacion' => 100,
        ])->assertStatus(422);
    }
}
