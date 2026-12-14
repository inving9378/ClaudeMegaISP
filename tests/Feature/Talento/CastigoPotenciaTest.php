<?php

namespace Tests\Feature\Talento;

use App\Models\Task;
use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoPenalty;
use App\Modules\Addons\Talento\Models\TalentoWeeklyRule;
use App\Modules\Addons\Talento\Services\HealthBonusService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\CreatesApplication;

/**
 * Castigo por potencia baja del cliente (18-nov-2026, plática Irving–David): con la caja en -23, dejar al
 * cliente en -23.3 da el bono; en -26 o menos se le descuentan $20 y peor que -27, $200 — como
 * penalización «Potencia baja del cliente» que cae en la semana de la orden. Datos sintéticos; correr SOLO
 * por nombre (megaisp_test, transacción que se deshace).
 */
class CastigoPotenciaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('talento_weekly_rules')->update(['active' => 0]);
        TalentoWeeklyRule::create([
            'name' => 'Planta interna', 'roles' => ['TECNICO_INSTALADOR'], 'metric_type' => 'tecnico', 'active' => true,
            'base_salary' => 1000, 'min_sales' => 72, 'bono_calidad' => 40, 'calidad_max_db' => 1.0,
            'calidad_dbm_bajo' => -26, 'descuento_calidad_bajo' => 20, 'calidad_dbm_fuera' => -27, 'descuento_calidad_fuera' => 200,
        ]);
    }

    private function tecnico(string $rol = 'TECNICO_INSTALADOR'): int
    {
        $userId = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        User::find($userId)->assignRole(Role::findByName($rol, 'web'));
        DB::table('talento_colaboradores')->insert(['user_id' => $userId, 'type' => 'interno', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);

        return $userId;
    }

    /**
     * Instalación validada en una caja cuya referencia es -23 y con el cliente en $cliente dBm de bajada (lo que recibe
     * su ONU). 14-dic-2026: la subida va aparte, 3.5 dB más baja como en una línea sana, si no se da.
     */
    private function instalacion(int $userId, float $cliente, ?float $subida = null): Task
    {
        $caja = 'CAJA-PRUEBA-' . Str::random(5);
        DB::table('talento_caja_baselines')->insert(['caja_ref' => $caja, 'baseline_power_dbm' => -23.0, 'registered_at' => now()]);
        DB::statement('SET FOREIGN_KEY_CHECKS=0'); // la ONU apunta a una OLT sintética
        $onu = DB::table('olt_onus')->insertGetId(['sn' => 'SN' . Str::random(10), 'olt_id' => 999999, 'odb_name' => $caja,
            'signal_1490' => $cliente, 'signal_1310' => $subida ?? $cliente - 3.5]);
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
        $tarea = DB::table('tasks')->insertGetId([
            'title' => 'Instalación sintética', 'status' => 'Done', 'talento_type_id' => DB::table('talento_work_order_types')->value('id'),
            'points' => 9, 'is_billable' => 1, 'olt_onu_id' => $onu, 'validated_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('task_user')->insert(['task_id' => $tarea, 'user_id' => $userId]);

        return Task::find($tarea);
    }

    private function castigos(int $userId)
    {
        $colaborador = DB::table('talento_colaboradores')->where('user_id', $userId)->value('id');

        return TalentoPenalty::where('colaborador_id', $colaborador)->get();
    }

    public function test_cerca_de_la_caja_gana_el_bono_y_no_hay_castigo(): void
    {
        $userId = $this->tecnico();
        $log = app(HealthBonusService::class)->evaluateTask($this->instalacion($userId, -23.3));

        $this->assertTrue((bool) $log->bonus_awarded);
        $this->assertSame(40.0, (float) $log->bonus_amount);
        $this->assertCount(0, $this->castigos($userId));
    }

    public function test_en_el_rango_bajo_se_descuentan_20_en_lugar_del_bono(): void
    {
        $userId = $this->tecnico();
        $tarea  = $this->instalacion($userId, -26.4);
        $log    = app(HealthBonusService::class)->evaluateTask($tarea);

        $this->assertFalse((bool) $log->bonus_awarded);
        $this->assertStringStartsWith('Castigo: el cliente quedó en -26.4 dBm, en el rango bajo', $log->skip_reason);
        $castigos = $this->castigos($userId);
        $this->assertCount(1, $castigos);
        $this->assertSame(20.0, (float) $castigos[0]->amount);
        $this->assertSame('Potencia baja del cliente', $castigos[0]->penaltyType->name);
        $this->assertStringStartsWith("Orden #{$tarea->id}.", $castigos[0]->notes);
        $this->assertDatabaseHas('talento_ledger_entries', [
            'reference_type' => TalentoPenalty::class, 'reference_id' => $castigos[0]->id, 'type' => 'debit', 'concept' => 'penalty',
        ]);

        // Evaluarla otra vez no la castiga dos veces.
        app(HealthBonusService::class)->evaluateTask($tarea->fresh());
        $this->assertCount(1, $this->castigos($userId));
    }

    public function test_fuera_de_rango_se_descuentan_200(): void
    {
        $userId = $this->tecnico();
        app(HealthBonusService::class)->evaluateTask($this->instalacion($userId, -27.8));
        $this->assertSame([200.0], $this->castigos($userId)->pluck('amount')->map(fn ($m) => (float) $m)->all());

        // -27 exacto todavía es el rango bajo.
        $otro = $this->tecnico();
        app(HealthBonusService::class)->evaluateTask($this->instalacion($otro, -27.0));
        $this->assertSame([20.0], $this->castigos($otro)->pluck('amount')->map(fn ($m) => (float) $m)->all());
    }

    public function test_entre_el_bono_y_el_rango_bajo_no_hay_ni_uno_ni_otro(): void
    {
        $userId = $this->tecnico();
        $log = app(HealthBonusService::class)->evaluateTask($this->instalacion($userId, -25.0));

        $this->assertFalse((bool) $log->bonus_awarded);
        $this->assertCount(0, $this->castigos($userId));
    }

    public function test_un_puesto_sin_castigo_en_su_regla_no_se_castiga(): void
    {
        TalentoWeeklyRule::where('name', 'Planta interna')->update([
            'calidad_dbm_bajo' => null, 'descuento_calidad_bajo' => null, 'calidad_dbm_fuera' => null, 'descuento_calidad_fuera' => null,
        ]);
        $userId = $this->tecnico();
        app(HealthBonusService::class)->evaluateTask($this->instalacion($userId, -27.8));
        $this->assertCount(0, $this->castigos($userId));
    }

    /** 14-dic-2026: con la bajada bien, una subida peor que -27 (lo normal) no castiga; antes se castigaba con la subida. */
    public function test_la_subida_baja_con_la_bajada_bien_no_castiga(): void
    {
        $userId = $this->tecnico();
        $log = app(HealthBonusService::class)->evaluateTask($this->instalacion($userId, -23.3, -29.6));

        $this->assertEquals(-23.3, (float) $log->client_power_dbm);
        $this->assertTrue((bool) $log->bonus_awarded);
        $this->assertCount(0, $this->castigos($userId));
    }

    /** 14-dic-2026: manda lo que leyó la ONU al cerrar la orden, no la última sincronización de SmartOLT. */
    public function test_manda_la_lectura_de_la_onu_al_cerrar(): void
    {
        $userId = $this->tecnico();
        $tarea = $this->instalacion($userId, -27.8); // la sincronización vieja, antes de que la arreglara
        DB::table('talento_orden_potencia_onu')->insert([
            'origen' => 'task', 'orden_id' => $tarea->id, 'user_id' => $userId, 'olt_onu_id' => $tarea->olt_onu_id,
            'dbm' => -23.4, 'limite_dbm' => -26.7, 'resultado' => 'ok', 'created_at' => now(),
        ]);
        $log = app(HealthBonusService::class)->evaluateTask($tarea);

        $this->assertSame('onu_al_cerrar', $log->power_source);
        $this->assertEquals(-23.4, (float) $log->client_power_dbm);
        $this->assertCount(0, $this->castigos($userId));
    }
}
