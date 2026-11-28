<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoLiquidation;
use App\Modules\Addons\Talento\Models\TalentoWeeklyRule;
use App\Modules\Addons\Talento\Services\LiquidationService;
use App\Modules\Addons\Talento\Services\ReglaDePagoService;
use App\Modules\Addons\Talento\Support\PayWeek;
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
 * Regla de pago por puesto (17-nov-2026): la regla de desempeño de un puesto pone el sueldo y la cuota de
 * todos los de ese puesto; la regla propia de la ficha es la excepción. Datos sintéticos; correr SOLO por
 * nombre (megaisp_test, transacción que se deshace).
 */
class ReglaDePagoPorPuestoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        // Solo las reglas de esta prueba.
        DB::table('talento_weekly_rules')->update(['active' => 0]);

        $this->admin = User::find($this->usuario());
        foreach (['talento.view', 'talento.compensation.view', 'talento.compensation.manage', 'talento.reglas_desempeno.view', 'talento.reglas_desempeno.manage'] as $p) {
            $this->admin->givePermissionTo(Permission::findOrCreate($p, 'web'));
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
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

    private function colaborador(string $rol): int
    {
        return DB::table('talento_colaboradores')->insertGetId([
            'user_id' => $this->usuario($rol), 'type' => 'interno', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function regla(array $roles, array $datos = []): TalentoWeeklyRule
    {
        return TalentoWeeklyRule::create($datos + [
            'name' => 'Regla ' . implode('+', $roles), 'roles' => $roles, 'metric_type' => 'tecnico',
            'base_salary' => 2000, 'min_sales' => 72, 'active' => true,
        ]);
    }

    private function vigente(int $colaboradorId): ?array
    {
        return app(ReglaDePagoService::class)->vigente($colaboradorId);
    }

    public function test_los_roles_nuevos_existen_con_los_permisos_de_tecnico(): void
    {
        $tecnico = Role::findByName('TECNICO', 'web')->permissions->pluck('name')->sort()->values();
        foreach (['TECNICO_INSTALADOR', 'TECNICO_PLANTA'] as $rol) {
            $this->assertEquals($tecnico, Role::findByName($rol, 'web')->permissions->pluck('name')->sort()->values(), $rol);
        }
    }

    public function test_toma_la_regla_de_su_puesto(): void
    {
        $regla = $this->regla(['TECNICO_INSTALADOR']);
        $col = $this->colaborador('TECNICO_INSTALADOR');

        $v = $this->vigente($col);
        $this->assertSame('puesto', $v['origen']);
        $this->assertSame($regla->id, $v['regla_id']);
        $this->assertSame(2000.0, $v['data']['base_salary']);
        $this->assertSame(72, $v['data']['weekly_quota_units']);

        // Otro puesto no la recibe; una regla sin sueldo (solo bono) tampoco paga.
        $this->assertNull($this->vigente($this->colaborador('TECNICO_PLANTA')));
        $this->regla(['TECNICO_PLANTA'], ['base_salary' => null]);
        $this->assertNull($this->vigente($this->colaborador('TECNICO_PLANTA')));
    }

    public function test_regla_propia_gana_y_se_puede_quitar(): void
    {
        $this->regla(['TECNICO_INSTALADOR']);
        $col = $this->colaborador('TECNICO_INSTALADOR');
        $this->actingAs($this->admin);

        $this->postJson("/talento/api/colaboradores/{$col}/regla-propia", ['base_salary' => 3000, 'weekly_quota_units' => 50])->assertCreated();
        $v = $this->vigente($col);
        $this->assertSame('propia', $v['origen']);
        $this->assertSame(3000, (int) $v['data']['base_salary']);
        $this->assertSame(50, $v['data']['weekly_quota_units']);

        $this->getJson("/talento/api/colaboradores/{$col}/regla")->assertOk()
            ->assertJsonPath('regla.origen', 'propia')->assertJsonPath('puesto', 'Técnico de planta interna');

        $this->postJson("/talento/api/colaboradores/{$col}/regla-puesto")->assertCreated();
        $this->assertSame('puesto', $this->vigente($col)['origen']);
        // Ya usa la de su puesto: no hay nada que quitar.
        $this->postJson("/talento/api/colaboradores/{$col}/regla-puesto")->assertStatus(422);
    }

    public function test_la_asignacion_de_antes_sigue_valiendo(): void
    {
        $this->regla(['TECNICO_INSTALADOR']);
        $col = $this->colaborador('TECNICO_INSTALADOR');
        $catalogo = DB::table('talento_compensation_rules')->insertGetId([
            'name' => 'Catálogo viejo', 'target_type' => 'technician', 'base_salary' => 1500, 'period' => 'daily',
            'weekly_quota_units' => 3, 'active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('talento_compensation_rule_history')->insert([
            'colaborador_id' => $col, 'rule_id' => $catalogo, 'assigned_at' => now()->subWeek(),
            'data' => json_encode(['name' => 'Catálogo viejo', 'base_salary' => 1500, 'period' => 'daily', 'weekly_quota_units' => 3]),
        ]);

        $v = $this->vigente($col);
        $this->assertSame('propia', $v['origen']);
        $this->assertSame(18, \App\Modules\Addons\Talento\Models\TalentoCompensationRule::cuotaSemanal($v['data']));
    }

    public function test_la_liquidacion_paga_con_la_regla_del_puesto(): void
    {
        $this->regla(['TECNICO_INSTALADOR'], ['base_salary' => 1000, 'min_sales' => 10]);
        $col = $this->colaborador('TECNICO_INSTALADOR');
        $semana = PayWeek::lastCompleted();

        // 12 puntos validados en la semana: 2 arriba de la cuota, a 1000 ÷ 10 = $100 cada uno.
        $userId = DB::table('talento_colaboradores')->where('id', $col)->value('user_id');
        $tarea = DB::table('tasks')->insertGetId([
            'title' => 'Orden sintética', 'status' => 'Done', 'talento_type_id' => DB::table('talento_work_order_types')->value('id'),
            'points' => 12, 'is_billable' => 1, 'validated_at' => $semana['start_instant']->copy()->addDay(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('task_user')->insert(['task_id' => $tarea, 'user_id' => $userId]);

        $liq = app(LiquidationService::class)->calculate($col, Carbon::parse($semana['period_start']), Carbon::parse($semana['period_end']));
        $this->assertSame(12, (int) $liq->total_units);
        $this->assertSame(1000.0, (float) $liq->base_paid);
        $this->assertSame(200.0, (float) $liq->overproduction_paid);
        $this->assertSame('draft', $liq->status);
    }

    public function test_un_solo_sueldo_por_puesto_y_calidad_no_paga(): void
    {
        $this->actingAs($this->admin);
        $base = ['roles' => ['TECNICO_INSTALADOR'], 'active' => true];

        $this->postJson('/talento/api/reglas-desempeno', $base + ['name' => 'PI', 'metric_type' => 'tecnico', 'base_salary' => 2000, 'min_sales' => 72])->assertCreated();
        $this->postJson('/talento/api/reglas-desempeno', $base + ['name' => 'PI mostrador', 'metric_type' => 'mostrador', 'base_salary' => 500])
            ->assertStatus(422);
        $calidad = $this->postJson('/talento/api/reglas-desempeno', $base + ['name' => 'PI calidad', 'metric_type' => 'calidad_senal', 'base_salary' => 900, 'max_loss_db' => 1])
            ->assertCreated();
        $this->assertNull($calidad->json('base_salary'));
    }

    public function test_lista_de_puestos_con_su_nombre(): void
    {
        $this->actingAs($this->admin);
        $puestos = collect($this->getJson('/talento/api/reglas-desempeno/puestos')->assertOk()->json())->pluck('label', 'value');

        $this->assertSame('Técnico de planta interna', $puestos['TECNICO_INSTALADOR']);
        $this->assertSame('Técnico de planta externa', $puestos['TECNICO_PLANTA']);
        foreach (['DESARROLLADOR', 'client', 'super-administrator', 'Solo lectura'] as $fuera) {
            $this->assertArrayNotHasKey($fuera, $puestos->all());
        }
    }

    public function test_el_comando_deja_borradores_solo_a_quien_tiene_regla(): void
    {
        $this->regla(['TECNICO_INSTALADOR'], ['base_salary' => 1000, 'min_sales' => 10]);
        $conRegla = $this->colaborador('TECNICO_INSTALADOR');
        $sinRegla = $this->colaborador('TECNICO_PLANTA');
        $semana = PayWeek::lastCompleted();

        $this->artisan('talento:liquidar-semana')->assertSuccessful();

        $liq = TalentoLiquidation::where('colaborador_id', $conRegla)->where('period_start', $semana['period_start'])->first();
        $this->assertNotNull($liq);
        $this->assertSame('draft', $liq->status);
        $this->assertFalse(TalentoLiquidation::where('colaborador_id', $sinRegla)->exists());
    }
}
