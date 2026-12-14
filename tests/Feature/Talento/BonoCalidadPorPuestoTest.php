<?php

namespace Tests\Feature\Talento;

use App\Models\Task;
use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoWeeklyRule;
use App\Modules\Addons\Talento\Services\HealthBonusService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\CreatesApplication;

/**
 * Bono por instalación con buena potencia propio del puesto (18-nov-2026, F2b): la regla de sueldo del puesto
 * manda sobre el bono general de Potencia de cajas. Datos sintéticos; correr SOLO por nombre (megaisp_test,
 * transacción que se deshace).
 */
class BonoCalidadPorPuestoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('talento_weekly_rules')->update(['active' => 0]);
        foreach (['talento_health_bonus_amount' => '30', 'talento_health_bonus_max_loss_db' => '1.0'] as $k => $v) {
            DB::table('settings')->updateOrInsert(['key' => $k], ['value' => $v]);
        }
    }

    private function tecnico(string $rol): array
    {
        $userId = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        User::find($userId)->assignRole(Role::findByName($rol, 'web'));
        DB::table('talento_colaboradores')->insert(['user_id' => $userId, 'type' => 'interno', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);

        return [$userId];
    }

    /** Instalación validada: la ONU del cliente marca -21.8 en una caja cuya referencia es -21.0 (pérdida 0.8 dB). */
    private function instalacion(int $userId): Task
    {
        $caja = 'CAJA-PRUEBA-' . Str::random(5);
        DB::table('talento_caja_baselines')->insert(['caja_ref' => $caja, 'baseline_power_dbm' => -21.0, 'registered_at' => now()]);
        DB::statement('SET FOREIGN_KEY_CHECKS=0'); // la ONU apunta a una OLT sintética
        $onu = DB::table('olt_onus')->insertGetId([
            'sn' => 'SN' . Str::random(10), 'olt_id' => 999999, 'odb_name' => $caja, 'signal_1490' => -21.8, 'signal_1310' => -25.3,
        ]);
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
        $tarea = DB::table('tasks')->insertGetId([
            'title' => 'Instalación sintética', 'status' => 'Done', 'talento_type_id' => DB::table('talento_work_order_types')->value('id'),
            'points' => 9, 'is_billable' => 1, 'olt_onu_id' => $onu, 'validated_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('task_user')->insert(['task_id' => $tarea, 'user_id' => $userId]);

        return Task::find($tarea);
    }

    public function test_sin_bono_en_la_regla_sigue_el_general(): void
    {
        [$userId] = $this->tecnico('TECNICO_PLANTA');
        $log = app(HealthBonusService::class)->evaluateTask($this->instalacion($userId));

        $this->assertEquals(0.8, (float) $log->loss_db);
        $this->assertTrue((bool) $log->bonus_awarded);
        $this->assertSame(30.0, (float) $log->bonus_amount);
    }

    public function test_la_regla_del_puesto_pone_su_monto_y_su_tolerancia(): void
    {
        TalentoWeeklyRule::create([
            'name' => 'Planta interna', 'roles' => ['TECNICO_INSTALADOR'], 'metric_type' => 'tecnico', 'active' => true,
            'base_salary' => 1000, 'min_sales' => 72, 'bono_calidad' => 45, 'calidad_max_db' => 1.0,
        ]);
        [$userId] = $this->tecnico('TECNICO_INSTALADOR');
        $log = app(HealthBonusService::class)->evaluateTask($this->instalacion($userId));
        $this->assertTrue((bool) $log->bonus_awarded);
        $this->assertSame(45.0, (float) $log->bonus_amount);

        // Más estricta que el general: con 0.5 dB la misma instalación ya no gana.
        TalentoWeeklyRule::where('name', 'Planta interna')->update(['calidad_max_db' => 0.5]);
        [$otro] = $this->tecnico('TECNICO_INSTALADOR');
        $log = app(HealthBonusService::class)->evaluateTask($this->instalacion($otro));
        $this->assertFalse((bool) $log->bonus_awarded);
        $this->assertEquals(0.5, (float) $log->max_loss_db);
    }
}
