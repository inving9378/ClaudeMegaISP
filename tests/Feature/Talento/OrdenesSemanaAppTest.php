<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoWeeklyRule;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\CreatesApplication;

/**
 * Órdenes de la semana en la app (18-nov-2026, app 1.34): lo de la semana de pago se acumula con sus
 * puntos y se marca qué ya cuenta. Datos sintéticos y fecha fija (miércoles 18-nov-2026: la semana va del
 * sábado 14 a las 18:00 al sábado 21 a las 18:00). Correr SOLO por nombre (megaisp_test).
 */
class OrdenesSemanaAppTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private int $tecnicoId;

    private int $tipoOrden;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-18 12:00:00'));
        DB::table('talento_weekly_rules')->update(['active' => 0]);
        TalentoWeeklyRule::create([
            'name' => 'Planta interna', 'roles' => ['TECNICO_INSTALADOR'], 'metric_type' => 'tecnico', 'active' => true,
            'base_salary' => 1000, 'min_sales' => 72,
        ]);
        $this->tipoOrden = DB::table('talento_work_order_types')->insertGetId([
            'name' => 'Orden sintética ' . Str::random(6), 'category' => 'campo', 'points' => 9,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->tecnicoId = $this->usuario();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function usuario(): int
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        User::find($id)->assignRole(Role::findByName('TECNICO_INSTALADOR', 'web'));
        DB::table('talento_colaboradores')->insert([
            'user_id' => $id, 'type' => 'interno', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    private function orden(string $dia, string $status = 'ToDo', ?string $validada = null, int $puntos = 9, ?int $userId = null): int
    {
        $id = DB::table('tasks')->insertGetId([
            'title' => 'Orden de prueba', 'status' => $status, 'tipo' => 'campo', 'talento_type_id' => $this->tipoOrden,
            'points' => $puntos, 'is_billable' => $puntos > 0, 'start_date' => $dia, 'validated_at' => $validada,
            'finish_at' => $status === 'Done' ? now() : null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('task_user')->insert(['task_id' => $id, 'user_id' => $userId ?? $this->tecnicoId]);

        return $id;
    }

    private function semana(?string $cual = null): array
    {
        Sanctum::actingAs(User::find($this->tecnicoId));

        return $this->getJson('/talento/api/ots/semana' . ($cual ? "?semana={$cual}" : ''))->assertOk()->json();
    }

    private function porId(array $r): array
    {
        return collect($r['ordenes'])->keyBy('id')->all();
    }

    public function test_la_semana_en_curso_acumula_lo_pendiente_lo_terminado_y_lo_validado(): void
    {
        $pendiente   = $this->orden('2026-11-19');
        $atrasada    = $this->orden('2026-11-10', 'InProgress');
        $porValidar  = $this->orden('2026-11-17', 'Done');
        $validada    = $this->orden('2026-11-16', 'Done', '2026-11-17 10:00:00');
        $deAntes     = $this->orden('2026-11-12', 'Done', '2026-11-13 10:00:00'); // se pagó la semana pasada
        $sinPuntos   = $this->orden('2026-11-18', 'Done', '2026-11-18 09:00:00', 0);
        $otroId      = $this->usuario();
        $deOtro      = $this->orden('2026-11-18', 'ToDo', null, 9, $otroId);

        $r = $this->semana();
        $ordenes = $this->porId($r);

        $this->assertSame(['2026-11-14', '2026-11-21'], [$r['periodo_inicio'], $r['periodo_fin']]);
        $this->assertEqualsCanonicalizing([$pendiente, $atrasada, $porValidar, $validada, $sinPuntos], array_keys($ordenes));
        $this->assertArrayNotHasKey($deAntes, $ordenes);
        $this->assertArrayNotHasKey($deOtro, $ordenes);

        $this->assertSame('por_hacer', $ordenes[$pendiente]['grupo']);
        $this->assertTrue($ordenes[$atrasada]['atrasada']);
        $this->assertSame('por_validar', $ordenes[$porValidar]['grupo']);
        $this->assertFalse($ordenes[$porValidar]['cuenta']);
        $this->assertSame('validada', $ordenes[$validada]['grupo']);
        $this->assertTrue($ordenes[$validada]['cuenta']);
        $this->assertEquals(0, $ordenes[$sinPuntos]['puntos']);
        $this->assertFalse($ordenes[$sinPuntos]['cuenta']);

        // Los puntos son los del pago: solo la validada en la semana.
        $this->assertSame(9, $r['puntos']);
        $this->assertSame(72, $r['cuota']);
        $this->assertEquals(9, $r['puntos_por_validar']);
        $this->assertSame(['por_hacer' => 2, 'por_validar' => 1, 'validadas' => 2, 'otras' => 0], $r['conteo']);
    }

    public function test_la_semana_pasada_muestra_lo_que_conto_entonces(): void
    {
        $deAntes        = $this->orden('2026-11-12', 'Done', '2026-11-13 10:00:00');
        $validadaDespues = $this->orden('2026-11-11', 'Done', '2026-11-16 10:00:00'); // cuenta en esta semana
        $atrasada       = $this->orden('2026-11-10', 'InProgress');

        $r = $this->semana('anterior');
        $ordenes = $this->porId($r);

        $this->assertSame(['2026-11-07', '2026-11-14'], [$r['periodo_inicio'], $r['periodo_fin']]);
        $this->assertTrue($ordenes[$deAntes]['cuenta']);
        $this->assertSame('validada', $ordenes[$validadaDespues]['grupo']);
        $this->assertFalse($ordenes[$validadaDespues]['cuenta']);
        $this->assertSame('por_hacer', $ordenes[$atrasada]['grupo']);
        $this->assertSame(9, $r['puntos']);

        $this->getJson('/talento/api/ots/semana?semana=otra')->assertStatus(422);
    }
}
