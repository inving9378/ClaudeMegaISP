<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoWeeklyRule;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\CreatesApplication;

/**
 * Órdenes de la app 1.35 (18-nov-2026, plática Irving–David): «Órdenes» es lo terminado que aún no se
 * paga y sale de ahí cuando su semana queda pagada; el historial lista las semanas cerradas. Datos
 * sintéticos y fecha fija (miércoles 18-nov-2026: la semana va del sábado 14 a las 18:00 al sábado 21).
 * Correr SOLO por nombre (megaisp_test).
 */
class OrdenesPorPagarAppTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private int $tecnicoId;

    private int $colaboradorId;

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
        $this->tecnicoId     = $this->usuario();
        $this->colaboradorId = (int) DB::table('talento_colaboradores')->where('user_id', $this->tecnicoId)->value('id');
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

    private function orden(string $dia, string $status = 'Done', ?string $validada = null, ?int $userId = null): int
    {
        $id = DB::table('tasks')->insertGetId([
            'title' => 'Orden de prueba', 'status' => $status, 'tipo' => 'campo', 'talento_type_id' => $this->tipoOrden,
            'points' => 9, 'is_billable' => 1, 'start_date' => $dia, 'validated_at' => $validada,
            'finish_at' => $status === 'Done' ? now() : null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('task_user')->insert(['task_id' => $id, 'user_id' => $userId ?? $this->tecnicoId]);

        return $id;
    }

    private function liquidacion(string $inicio, string $fin, string $status, float $monto): void
    {
        $fila = [
            'colaborador_id' => $this->colaboradorId, 'period_start' => $inicio, 'period_end' => $fin,
            'status' => $status, 'gross_pay' => $monto, 'total_units' => 9,
            'paid_at' => $status === 'paid' ? '2026-11-15 10:00:00' : null,
            'created_at' => now(), 'updated_at' => now(),
        ];
        foreach (Schema::getColumns('talento_liquidations') as $c) {
            if (! $c['nullable'] && $c['default'] === null && ! $c['auto_increment'] && ! array_key_exists($c['name'], $fila)) {
                $t = $c['type_name'];
                $fila[$c['name']] = str_contains($t, 'int') || str_contains($t, 'decimal') ? 0 : (in_array($t, ['datetime', 'timestamp', 'date'], true) ? now() : 'x');
            }
        }
        DB::table('talento_liquidations')->insert($fila);
    }

    private function respuesta(string $url): array
    {
        Sanctum::actingAs(User::find($this->tecnicoId));

        return $this->getJson($url)->assertOk()->json();
    }

    public function test_ordenes_es_lo_terminado_que_aun_no_se_paga(): void
    {
        $porValidar  = $this->orden('2026-11-17');
        $estaSemana  = $this->orden('2026-11-16', 'Done', '2026-11-17 10:00:00');
        $pagada      = $this->orden('2026-11-09', 'Done', '2026-11-10 10:00:00');
        $liquidada   = $this->orden('2026-11-02', 'Done', '2026-11-03 10:00:00');
        $sinLiquidar = $this->orden('2026-10-26', 'Done', '2026-10-27 10:00:00');
        $muyVieja    = $this->orden('2026-08-19', 'Done', '2026-08-20 10:00:00');
        $pendiente   = $this->orden('2026-11-19', 'ToDo');
        $deOtro      = $this->orden('2026-11-17', 'Done', null, $this->usuario());
        $this->liquidacion('2026-11-07', '2026-11-14', 'paid', 1200);
        $this->liquidacion('2026-10-31', '2026-11-07', 'closed', 1500);

        $r = $this->respuesta('/talento/api/ots/por-pagar');

        $this->assertSame([$porValidar], array_column($r['por_validar'], 'id'));
        $this->assertEquals(9, $r['puntos_por_validar']);
        $this->assertSame(['2026-11-14', '2026-10-31', '2026-10-24'], array_column($r['semanas'], 'periodo_inicio'));
        $this->assertSame(['en_curso', 'liquidada', 'por_pagar'], array_column($r['semanas'], 'estado'));
        [$actual, $cerrada, $abierta] = $r['semanas'];
        $this->assertSame([$estaSemana], array_column($actual['ordenes'], 'id'));
        $this->assertTrue($actual['ordenes'][0]['cuenta']);
        $this->assertSame(9, $actual['puntos']);
        $this->assertSame(72, $actual['cuota']);
        $this->assertNull($actual['monto']);
        $this->assertSame([$liquidada], array_column($cerrada['ordenes'], 'id'));
        $this->assertEquals(1500, $cerrada['monto']);
        $this->assertSame([$sinLiquidar], array_column($abierta['ordenes'], 'id'));

        $todas = array_merge(array_column($r['por_validar'], 'id'), ...array_map(fn ($s) => array_column($s['ordenes'], 'id'), $r['semanas']));
        foreach ([$pagada, $muyVieja, $pendiente, $deOtro] as $fuera) {
            $this->assertNotContains($fuera, $todas);
        }
    }

    public function test_el_historial_lista_las_semanas_cerradas_y_si_se_pagaron(): void
    {
        $this->orden('2026-11-16', 'Done', '2026-11-17 10:00:00'); // semana en curso: no es historial
        $pagada = $this->orden('2026-11-09', 'Done', '2026-11-10 10:00:00');
        $this->orden('2026-11-11', 'Done', '2026-11-12 10:00:00');
        $this->orden('2026-10-26', 'Done', '2026-10-27 10:00:00');
        $this->orden('2026-08-19', 'Done', '2026-08-20 10:00:00');
        $this->liquidacion('2026-11-07', '2026-11-14', 'paid', 1200);

        $semanas = $this->respuesta('/talento/api/ots/semanas')['semanas'];

        $this->assertSame(['2026-11-07', '2026-10-24', '2026-08-15'], array_column($semanas, 'periodo_inicio'));
        $this->assertSame(['pagada', 'por_pagar', 'por_pagar'], array_column($semanas, 'estado'));
        $this->assertSame(2, $semanas[0]['ordenes']);
        $this->assertSame('2026-11-14', $semanas[0]['periodo_fin']);
        $this->assertEquals(1200, $semanas[0]['monto']);
        $this->assertSame('2026-11-15', $semanas[0]['pagada_el']);
        $this->assertNull($semanas[1]['monto']);

        // El detalle de una semana del historial, por su sábado de apertura.
        $r = $this->respuesta('/talento/api/ots/semana?semana=2026-11-07');
        $this->assertSame(['2026-11-07', '2026-11-14', '2026-11-07'], [$r['periodo_inicio'], $r['periodo_fin'], $r['semana']]);
        $detalle = collect($r['ordenes'])->keyBy('id');
        $this->assertTrue($detalle[$pagada]['cuenta']);
        $this->assertSame(18, $r['puntos']);
    }
}
