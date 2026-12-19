<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderType;
use App\Modules\Addons\Talento\Services\PuntosHorasService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * 17-dic-2026, pedido del jefe de planta externa: puntos por horas. Cada orden terminada y validada vale sus horas
 * estimadas (1 h 30 min = 1.5); la meta de la semana es 46; lo que se ahorró contra lo estimado es la eficiencia.
 * Datos sintéticos, reloj simulado; la semana es la de pago (sábado 18:00 a sábado 18:00).
 */
class PuntosHorasSemanaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private TalentoWorkOrderType $tipo;
    private TalentoColaborador $tecnico;
    private TalentoColaborador $apoyo;
    private User $jefe;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        // Miércoles: la semana de pago va del sábado 12 a las 18:00 al sábado 19 a las 18:00.
        Carbon::setTestNow(Carbon::parse('2026-12-16 12:00:00'));
        DB::table('settings')->where('key', PuntosHorasService::CLAVE_META)->delete();
        $this->tipo = TalentoWorkOrderType::create([
            'name' => 'Tipo sintético ' . Str::random(6), 'category' => 'campo', 'area' => TalentoWorkOrderType::AREA_PLANTA_EXTERNA,
            'points' => 0, 'is_billable' => false, 'requires_validation' => true, 'active' => true,
        ]);
        $this->tecnico = $this->colaborador('Tecnico');
        $this->apoyo = $this->colaborador('Apoyo');
        $this->jefe = User::find($this->colaborador('Jefe')->user_id);
        foreach (['talento.work_orders.view', 'talento.work_orders.manage', 'talento.recorridos.view'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $this->jefe->givePermissionTo(['talento.work_orders.view', 'talento.work_orders.manage', 'talento.recorridos.view']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function colaborador(string $nombre): TalentoColaborador
    {
        $userId = DB::table('users')->insertGetId([
            'name' => $nombre, 'father_last_name' => 'Sintético', 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return TalentoColaborador::query()->forceCreate(['user_id' => $userId, 'type' => 'interno', 'status' => 'active', 'department' => 'Planta externa']);
    }

    /** Orden terminada con estimado/real en minutos, validada (o no) en la fecha dada, para los colaboradores dados. */
    private function orden(array $colaboradores, ?int $estimado, ?int $real, ?string $validada, string $cerrada = '2026-12-15 10:00:00', array $extra = []): int
    {
        $id = DB::table('tasks')->insertGetId(array_merge([
            'title' => 'Orden sintética', 'status' => 'Done', 'talento_type_id' => $this->tipo->id,
            'estimado_minutos' => $estimado, 'minutos_reales' => $real, 'finish_at' => $cerrada, 'validated_at' => $validada,
            'created_at' => now(), 'updated_at' => now(),
        ], $extra));
        foreach ($colaboradores as $c) {
            DB::table('task_user')->insert(['task_id' => $id, 'user_id' => $c->user_id, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }

    private function de(array $semana, TalentoColaborador $c): ?array
    {
        return collect($semana['personas'])->firstWhere('colaborador_id', $c->id);
    }

    public function test_cada_orden_validada_vale_sus_horas_estimadas_y_lo_ahorrado_es_la_eficiencia(): void
    {
        // 1 h 30 min estimada, cerrada en 1 h; 4 h estimada, cerrada en 3 h. Las dos validadas esta semana.
        $this->orden([$this->tecnico], 90, 60, '2026-12-15 12:00:00');
        $this->orden([$this->tecnico], 240, 180, '2026-12-16 09:00:00');

        $p = $this->de(app(PuntosHorasService::class)->semana(), $this->tecnico);

        $this->assertSame(5.5, $p['puntos'], '1.5 + 4 puntos: cuenta lo estimado aunque la cierre antes.');
        $this->assertSame(46.0, $p['meta']);
        $this->assertSame(40.5, $p['faltan']);
        $this->assertSame(1.5, $p['horas_ahorradas'], 'Estimado 5 h 30 min, real 4 h.');
        $this->assertSame([5.5, 4.0, 2], [$p['horas_estimadas'], $p['horas_reales'], $p['ordenes']]);
    }

    public function test_un_reloj_iniciado_al_final_da_sus_puntos_pero_no_entra_a_las_horas_ahorradas(): void
    {
        $this->orden([$this->tecnico], 480, 2, '2026-12-15 12:00:00');   // 8 h con 2 min reales: se inició al cerrar
        $this->orden([$this->tecnico], 120, 100, '2026-12-15 13:00:00');

        $p = $this->de(app(PuntosHorasService::class)->semana(), $this->tecnico);

        $this->assertSame(10.0, $p['puntos']);
        $this->assertSame(1, $p['reloj_dudoso']);
        $this->assertSame([2.0, 1.67, 0.33], [$p['horas_estimadas'], $p['horas_reales'], $p['horas_ahorradas']]);
        $this->assertTrue(collect($p['detalle'])->firstWhere('estimado_min', 480)['reloj_dudoso']);
    }

    public function test_lo_cerrado_sin_validar_va_aparte_y_lo_validado_otra_semana_no_cuenta(): void
    {
        $this->orden([$this->tecnico], 120, 100, null, '2026-12-16 08:00:00');            // cerrada esta semana, sin validar
        $this->orden([$this->tecnico], 60, 60, '2026-12-12 17:00:00', '2026-12-11 10:00:00'); // validada la semana pasada
        $this->orden([$this->tecnico], 60, 50, '2026-12-12 18:30:00', '2026-12-12 15:00:00'); // validada tras el corte: esta

        $p = $this->de(app(PuntosHorasService::class)->semana(), $this->tecnico);

        $this->assertSame([1.0, 2.0, 1, 1], [$p['puntos'], $p['por_validar'], $p['ordenes'], $p['ordenes_por_validar']]);
        $pasada = $this->de(app(PuntosHorasService::class)->semana(Carbon::parse('2026-12-10 12:00:00')), $this->tecnico);
        $this->assertSame(1.0, $pasada['puntos'], 'La validada el sábado 12 a las 17:00 es de la semana anterior.');
    }

    public function test_la_cuadrilla_suma_las_horas_cada_uno_y_sin_estimado_o_garantia_no_dan_puntos(): void
    {
        $original = $this->orden([$this->tecnico], 60, 60, '2026-11-20 10:00:00', '2026-11-20 09:00:00');
        $this->orden([$this->tecnico, $this->apoyo], 180, 150, '2026-12-15 18:00:00');
        $this->orden([$this->tecnico], null, 40, '2026-12-15 19:00:00');
        $extra = \Illuminate\Support\Facades\Schema::hasColumn('tasks', 'garantia_de_tarea_id') ? ['garantia_de_tarea_id' => $original] : [];
        if ($extra) {
            $this->orden([$this->tecnico], 120, 90, '2026-12-16 10:00:00', '2026-12-16 09:00:00', $extra);
        }

        $semana = app(PuntosHorasService::class)->semana();
        $t = $this->de($semana, $this->tecnico);
        $a = $this->de($semana, $this->apoyo);

        $this->assertSame(3.0, $t['puntos']);
        $this->assertSame(3.0, $a['puntos'], 'El auxiliar también trabajó las 3 horas.');
        $this->assertSame(1, $t['sin_estimado']);
        if ($extra) {
            $this->assertSame(1, $t['garantias']);
            $this->assertSame('garantia', collect($t['detalle'])->firstWhere('estado', 'garantia')['estado']);
        }
    }

    public function test_la_meta_se_cambia_y_la_pantalla_pide_permiso(): void
    {
        $this->orden([$this->tecnico], 120, 90, '2026-12-15 12:00:00');

        $this->actingAs($this->jefe)->putJson('/talento/api/recorridos/puntos-semana/meta', ['meta' => 40])
            ->assertOk()->assertJsonPath('meta', 40);
        $resp = $this->actingAs($this->jefe)->getJson('/talento/api/recorridos/puntos-semana?semana=2026-12-16')->assertOk();
        $this->assertEquals(40, $resp->json('meta'));
        $this->assertTrue($resp->json('puede_cambiar_meta'));
        $this->assertSame('2026-12-12 18:00:01', $resp->json('periodo.inicio'));
        $this->assertEquals(2, collect($resp->json('personas'))->firstWhere('colaborador_id', $this->tecnico->id)['puntos']);

        $this->actingAs($this->jefe)->putJson('/talento/api/recorridos/puntos-semana/meta', ['meta' => 500])->assertStatus(422);
        $sinPermiso = User::find($this->colaborador('Otro')->user_id);
        $this->actingAs($sinPermiso)->getJson('/talento/api/recorridos/puntos-semana')->assertForbidden();
    }

    public function test_la_app_le_dice_a_cada_quien_sus_puntos_de_la_semana(): void
    {
        $this->orden([$this->tecnico], 90, 80, '2026-12-15 12:00:00');

        Sanctum::actingAs(User::find($this->tecnico->user_id));
        $this->getJson('/talento/api/tiempos/mio')->assertOk()
            ->assertJsonPath('puntos.puntos', 1.5)
            ->assertJsonPath('puntos.meta', 46)
            ->assertJsonPath('puntos.faltan', 44.5);
    }
}
