<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoAsistenciaSemana;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoLedgerEntry;
use App\Modules\Addons\Talento\Models\TalentoWeeklyRule;
use App\Modules\Addons\Talento\Services\LiquidationService;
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
 * Asistencia y puntualidad en la regla del puesto (18-nov-2026, F2): bonos, retardos, días sin justificar,
 * ausencias justificadas y días no laborables de la empresa. Datos sintéticos; correr SOLO por nombre
 * (megaisp_test, transacción que se deshace).
 */
class AsistenciaPuntualidadTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private User $admin;

    private array $semana;

    /** Días laborales (lunes a sábado) de la última semana cerrada. */
    private array $dias;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        DB::table('talento_weekly_rules')->update(['active' => 0]);
        DB::table('talento_ausencias')->whereNull('colaborador_id')->delete();

        $this->admin = User::find($this->usuario());
        foreach (['talento.view', 'talento.attendance.view', 'talento.attendance.manage', 'talento.reglas_desempeno.view', 'talento.reglas_desempeno.manage', 'talento.penalties.manage'] as $p) {
            $this->admin->givePermissionTo(Permission::findOrCreate($p, 'web'));
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        DB::table('talento_colaboradores')->insert(['user_id' => $this->admin->id, 'type' => 'interno', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);

        $this->semana = PayWeek::lastCompleted();
        $this->dias = [];
        for ($d = Carbon::parse($this->semana['period_start'])->addDays(2); $d->lte(Carbon::parse($this->semana['period_end'])); $d->addDay()) {
            $this->dias[] = $d->toDateString();
        }

        TalentoWeeklyRule::create([
            'name' => 'Planta interna', 'roles' => ['TECNICO_INSTALADOR'], 'metric_type' => 'tecnico', 'active' => true,
            'base_salary' => 1000, 'min_sales' => 0, 'hora_entrada' => '09:00', 'tolerancia_min' => 10,
            'bono_asistencia' => 100, 'bono_puntualidad' => 50, 'descuento_retardo' => 20,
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

    private function tecnico(): TalentoColaborador
    {
        return TalentoColaborador::find(DB::table('talento_colaboradores')->insertGetId([
            'user_id' => $this->usuario('TECNICO_INSTALADOR'), 'type' => 'interno', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    /** Marca entrada a la hora dada en los días indicados (índices de $this->dias). */
    private function marcar(TalentoColaborador $c, array $horas): void
    {
        foreach ($horas as $i => $hora) {
            DB::table('talento_attendances')->insert([
                'colaborador_id' => $c->id, 'check_in_at' => $this->dias[$i] . ' ' . $hora, 'day_type' => 'worked',
                'status' => 'closed', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function liquidar(TalentoColaborador $c)
    {
        return app(LiquidationService::class)->calculate($c->id, Carbon::parse($this->semana['period_start']), Carbon::parse($this->semana['period_end']));
    }

    private function fila(TalentoColaborador $c): TalentoAsistenciaSemana
    {
        return TalentoAsistenciaSemana::where('colaborador_id', $c->id)->where('week_start', $this->semana['period_start'])->firstOrFail();
    }

    public function test_semana_completa_y_puntual_gana_los_dos_bonos(): void
    {
        $c = $this->tecnico();
        $this->marcar($c, array_fill(0, 6, '08:55:00'));

        $liq = $this->liquidar($c);
        $f = $this->fila($c);
        $this->assertSame(6, $f->trabajados);
        $this->assertSame(0, $f->retardos);
        $this->assertSame(100.0, (float) $f->bono_asistencia);
        $this->assertSame(50.0, (float) $f->bono_puntualidad);
        $this->assertSame('no_aplica', $f->descuento_estado);
        $this->assertSame(150.0, (float) $liq->other_credits);
        $this->assertSame(1150.0, (float) $liq->gross_pay);

        // Recalcular no duplica los bonos.
        $this->assertSame(150.0, (float) $this->liquidar($c)->other_credits);
    }

    public function test_retardo_quita_puntualidad_y_el_descuento_espera_confirmacion(): void
    {
        $c = $this->tecnico();
        // 09:10 está dentro de la tolerancia; 09:20 ya es retardo.
        $this->marcar($c, ['08:50:00', '09:10:00', '09:20:00', '08:58:00', '09:00:00', '08:40:00']);

        $liq = $this->liquidar($c);
        $f = $this->fila($c);
        $this->assertSame(1, $f->retardos);
        $this->assertSame(100.0, (float) $f->bono_asistencia);
        $this->assertNull($f->bono_puntualidad);
        $this->assertSame('pendiente', $f->descuento_estado);
        $this->assertSame(20.0, (float) $f->descuento_retardos);
        $this->assertSame(0.0, (float) $liq->other_debits, 'el descuento no se aplica solo');

        $this->actingAs($this->admin);
        $this->getJson('/talento/api/reglas-desempeno/asistencia-pendientes')->assertOk()->assertJsonFragment(['id' => $f->id]);
        $this->postJson("/talento/api/reglas-desempeno/asistencia/{$f->id}/confirmar")->assertOk()->assertJsonPath('descuento_estado', 'aplicado');

        $liq = $this->liquidar($c);
        $this->assertSame(20.0, (float) $liq->other_debits);
        $this->assertSame('aplicado', $this->fila($c)->descuento_estado, 'recalcular no toca un descuento ya confirmado');
        $this->assertSame(1, TalentoLedgerEntry::where('colaborador_id', $c->id)->where('concept', 'descuento_retardos')->count());
    }

    public function test_dia_sin_marcar_quita_los_bonos_pero_no_el_sueldo(): void
    {
        $c = $this->tecnico();
        $this->marcar($c, array_fill(0, 5, '08:55:00'));

        $liq = $this->liquidar($c);
        $f = $this->fila($c);
        $this->assertSame(1, $f->sin_justificar);
        $this->assertNull($f->bono_asistencia);
        $this->assertNull($f->bono_puntualidad);
        $this->assertSame(1000.0, (float) $liq->base_paid);
    }

    public function test_vacaciones_justifican_y_permiso_sin_goce_descuenta_el_dia(): void
    {
        $c = $this->tecnico();
        $this->marcar($c, array_fill(0, 4, '08:55:00'));
        $this->actingAs($this->admin);
        $this->postJson('/talento/api/asistencia/ausencias', ['tipo' => 'vacaciones', 'colaborador_id' => $c->id, 'desde' => $this->dias[4], 'hasta' => $this->dias[4]])->assertCreated();
        $this->postJson('/talento/api/asistencia/ausencias', ['tipo' => 'permiso', 'colaborador_id' => $c->id, 'desde' => $this->dias[5], 'hasta' => $this->dias[5], 'con_goce' => false])->assertCreated();

        $liq = $this->liquidar($c);
        $f = $this->fila($c);
        $this->assertSame(2, $f->justificados);
        $this->assertSame(0, $f->sin_justificar);
        $this->assertSame(100.0, (float) $f->bono_asistencia);
        $this->assertSame(50.0, (float) $f->bono_puntualidad);
        // Un día sin goce de 7 de la semana, igual que una falta.
        $this->assertSame(round(1000 * (1 - 1 / 7), 2), (float) $liq->base_paid);

        $this->getJson("/talento/api/asistencia/ausencias?colaborador_id={$c->id}")->assertOk()->assertJsonCount(2);
    }

    public function test_dia_no_laborable_de_la_empresa_vale_para_todos(): void
    {
        $c = $this->tecnico();
        $this->marcar($c, array_fill(0, 5, '08:55:00'));
        $this->actingAs($this->admin);
        $id = $this->postJson('/talento/api/asistencia/ausencias', ['tipo' => 'no_laborable', 'colaborador_id' => $c->id, 'desde' => $this->dias[5], 'hasta' => $this->dias[5], 'con_goce' => false])
            ->assertCreated()->assertJsonPath('colaborador_id', null)->assertJsonPath('con_goce', true)->json('id');

        $this->liquidar($c);
        $this->assertSame(1, $this->fila($c)->justificados);
        $this->assertSame(100.0, (float) $this->fila($c)->bono_asistencia);
        $this->getJson('/talento/api/asistencia/ausencias?empresa=1')->assertOk()->assertJsonFragment(['id' => $id]);

        $this->deleteJson("/talento/api/asistencia/ausencias/{$id}")->assertOk();
        $this->liquidar($c);
        $this->assertSame(1, $this->fila($c)->sin_justificar);
    }

    public function test_la_regla_exige_sueldo_y_hora_de_entrada(): void
    {
        $this->actingAs($this->admin);
        $base = ['name' => 'PE', 'roles' => ['TECNICO_PLANTA'], 'metric_type' => 'tecnico', 'active' => true];

        $this->postJson('/talento/api/reglas-desempeno', $base + ['bono_asistencia' => 100])->assertStatus(422);
        $this->postJson('/talento/api/reglas-desempeno', $base + ['base_salary' => 900, 'bono_puntualidad' => 50])->assertStatus(422);
        $this->postJson('/talento/api/reglas-desempeno', $base + ['base_salary' => 900, 'bono_puntualidad' => 50, 'hora_entrada' => '08:30', 'tolerancia_min' => 5])
            ->assertCreated()->assertJsonPath('tolerancia_min', 5);
        $this->postJson('/talento/api/asistencia/ausencias', ['tipo' => 'vacaciones', 'desde' => $this->dias[0], 'hasta' => $this->dias[0]])->assertStatus(422);
    }
}
