<?php

namespace Tests\Feature\Talento;

use App\Modules\Addons\Talento\Controllers\TalentoEscalafonController;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Services\CompositeScoreService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Tests\CreatesApplication;

/**
 * Pruebas de CompositeScoreService (escalafón) y de GET /talento/escalafon (ranking).
 * Solo lectura: prueban el comportamiento actual sin tocar pesos. Datos inventados; correr SOLO por nombre (megaisp_test).
 */
class EscalafonServicioTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        // Solo cuentan los colaboradores de la prueba: se apartan los activos que ya hubiera.
        DB::table('talento_colaboradores')->where('status', 'active')->update(['status' => 'inactive']);
    }

    private function colaborador(): TalentoColaborador
    {
        $uid = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return TalentoColaborador::find(DB::table('talento_colaboradores')->insertGetId([
            'user_id' => $uid, 'type' => 'interno', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    private function usuarioSuelto(): \App\Models\User
    {
        $uid = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return \App\Models\User::find($uid);
    }

    private function asistencias(TalentoColaborador $c, int $dias): void
    {
        for ($i = 1; $i <= $dias; $i++) {
            DB::table('talento_attendances')->insert([
                'colaborador_id' => $c->id, 'check_in_at' => now()->subDays($i)->setTime(8, 0), 'day_type' => 'worked',
                'status' => 'closed', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function test_colaborador_sin_datos_tiene_puntaje_base(): void
    {
        $c = $this->colaborador();

        $r = app(CompositeScoreService::class)->scoreOne($c);

        // Sin inspecciones ni sanciones: calidad y normas valen 100; el resto 0.
        $this->assertSame(100.0, $r['components']['quality']);
        $this->assertSame(100.0, $r['components']['normas']);
        $this->assertSame(0.0, $r['components']['quota']);
        $this->assertSame(0.0, $r['components']['health_bonus']);
        $this->assertSame(0.0, $r['components']['attendance']);
        $this->assertEquals(40.0, $r['total_score']); // 25 + 15 con los pesos por defecto
        $this->assertSame(2, $r['stars']);
        $this->assertSame($c->id, $r['colaborador_id']);
    }

    public function test_pesos_se_normalizan_a_cien(): void
    {
        $r = app(CompositeScoreService::class)->scoreAll(['quota' => 70, 'quality' => 50, 'health_bonus' => 30, 'normas' => 30, 'attendance' => 20]);

        $this->assertEqualsWithDelta(100.0, array_sum($r['weights']), 0.5);
        $this->assertEquals(35.0, $r['weights']['quota']);
    }

    public function test_ranking_ordena_por_puntaje_y_empata_sin_romper_rangos(): void
    {
        $mejor = $this->colaborador();
        $b = $this->colaborador();
        $c = $this->colaborador();
        $this->asistencias($mejor, 10);

        $r = app(CompositeScoreService::class)->scoreAll();
        $rank = $r['ranking'];

        $this->assertCount(3, $rank);
        $this->assertSame($mejor->id, $rank[0]['colaborador_id']);
        $this->assertGreaterThan($rank[1]['total_score'], $rank[0]['total_score']);
        // Empate: mismo puntaje, rangos distintos y consecutivos.
        $this->assertEquals($rank[1]['total_score'], $rank[2]['total_score']);
        $this->assertEqualsCanonicalizing([$b->id, $c->id], [$rank[1]['colaborador_id'], $rank[2]['colaborador_id']]);
        $this->assertSame([1, 2, 3], array_column($rank->all(), 'rank'));
        $this->assertArrayHasKey('improvement_delta', $rank[0]);
    }

    public function test_endpoint_ranking_responde_el_ranking_con_pesos_por_defecto(): void
    {
        $mejor = $this->colaborador();
        $this->colaborador();
        $this->asistencias($mejor, 10);
        $this->actingAs($this->usuarioSuelto());
        Gate::before(fn () => true);
        Cache::flush();

        $resp = app(TalentoEscalafonController::class)->ranking(Request::create('/talento/escalafon', 'GET', ['weeks_back' => 4]));
        $data = $resp->getData(true);

        $this->assertSame(4, $data['weeks_back']);
        $this->assertCount(2, $data['ranking']);
        $this->assertSame($mejor->id, $data['ranking'][0]['colaborador_id']);
        $this->assertSame(1, $data['ranking'][0]['rank']);
        Cache::flush();
    }

    public function test_endpoint_sin_colaboradores_devuelve_ranking_vacio(): void
    {
        $this->actingAs($this->usuarioSuelto());
        Gate::before(fn () => true);
        Cache::flush();

        $data = app(TalentoEscalafonController::class)->ranking(Request::create('/talento/escalafon', 'GET'))->getData(true);

        $this->assertSame([], $data['ranking']);
        Cache::flush();
    }
}
