<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoWeeklyRule;
use App\Modules\Addons\Talento\Services\TalentoWeeklyRuleEvaluationService;
use App\Modules\Addons\Talento\Support\PayWeek;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * La regla de desempeño «Mostrador» cuenta los pagos de la semana con el mismo corte que el pago (sábado 18:00).
 * Hasta el 21-dic-2026 los contaba por días completos de sábado a sábado, y el pago capturado un sábado le contaba
 * en dos semanas seguidas. Datos sintéticos; correr SOLO por nombre (megaisp_test, transacción que se deshace).
 */
class ReglaMostradorCorteSemanaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('Mostrador', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Carbon::setTestNow('2026-12-16 12:00:00');   // miércoles; la semana va del sáb 12-dic 18:00 al sáb 19-dic 18:00
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_los_pagos_del_sabado_cuentan_solo_en_su_semana(): void
    {
        TalentoWeeklyRule::query()->update(['active' => false]);   // solo la de esta prueba
        TalentoWeeklyRule::create([
            'name' => 'Mostrador prueba corte', 'roles' => ['Mostrador'], 'metric_type' => 'mostrador',
            'min_sales' => 2, 'active' => true,
        ]);

        $u = User::find(DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]));
        $u->assignRole('Mostrador');
        $ficha = TalentoColaborador::find(DB::table('talento_colaboradores')->insertGetId([
            'user_id' => $u->id, 'type' => 'interno', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]));

        foreach ([
            '2026-12-12 10:00:00',   // sábado antes del corte: es de la semana pasada
            '2026-12-12 18:00:00',   // el corte exacto cierra la semana pasada
            '2026-12-12 19:00:00',   // ya es de esta semana
            '2026-12-16 09:00:00',
            '2026-12-19 17:59:59',
            '2026-12-19 18:00:00',   // el corte exacto cierra esta semana
            '2026-12-19 19:00:00',   // de la semana siguiente
        ] as $cuando) {
            $this->pago($u, $cuando);
        }

        $avance = app(TalentoWeeklyRuleEvaluationService::class)->avanceEnCurso($ficha);
        $this->assertSame(4, collect($avance)->firstWhere('metrica', 'mostrador')['actual']);

        // La semana pasada, evaluada: solo los dos de antes del corte del sábado.
        $evaluaciones = app(TalentoWeeklyRuleEvaluationService::class)->evaluateColaborador($ficha, PayWeek::lastCompleted());
        $this->assertSame(2, (int) $evaluaciones->first()->sales_count);
    }

    private function pago(User $u, string $cuando): void
    {
        $fila = [];
        foreach (Schema::getColumns('payments') as $c) {
            if (! $c['nullable'] && $c['default'] === null && ! $c['auto_increment']) {
                $t = $c['type_name'];
                $fila[$c['name']] = str_contains($t, 'int') || str_contains($t, 'decimal') || str_contains($t, 'double')
                    ? 0 : (in_array($t, ['datetime', 'timestamp', 'date'], true) ? now() : 'x');
            }
        }
        Schema::disableForeignKeyConstraints();
        DB::table('payments')->insert(['add_by' => $u->id, 'amount' => 100, 'created_at' => $cuando, 'updated_at' => $cuando] + $fila);
        Schema::enableForeignKeyConstraints();
    }
}
