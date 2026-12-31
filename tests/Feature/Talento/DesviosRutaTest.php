<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoProject;
use App\Modules\Addons\Talento\Models\TalentoRoute;
use App\Modules\Addons\Talento\Services\CorridorDeviationService;
use App\Modules\Addons\Talento\Services\RouteDeviationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\CreatesApplication;

/**
 * Desvío de ruta (paradas del día) y de corredor (trazo del proyecto): un punto cuenta como «fuera» si está a más de
 * 300 m de TODAS las anclas y la racha dura 8 min o más. Geometrías inventadas de pocos puntos, en una transacción.
 * 0.001° de latitud ≈ 111 m: 0.0010 (111 m) queda dentro, 0.0027 (~300.3 m) justo fuera, 0.0026 (~289 m) justo dentro.
 */
class DesviosRutaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const LAT = 19.5000000;
    private const LNG = -99.1000000;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
    }

    private function colaborador(): TalentoColaborador
    {
        $userId = DB::table('users')->insertGetId([
            'name' => 'Tecnico', 'father_last_name' => 'Sintético', 'email' => Str::random(10) . '@example.test',
            'login_user' => 'desvio_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return TalentoColaborador::query()->forceCreate([
            'user_id' => $userId, 'type' => 'interno', 'status' => 'active', 'department' => 'Planta externa',
        ]);
    }

    private function asistencia(TalentoColaborador $c, string $entrada): int
    {
        return DB::table('talento_attendances')->insertGetId([
            'colaborador_id' => $c->id, 'check_in_at' => $entrada, 'check_in_lat' => self::LAT, 'check_in_lng' => self::LNG,
            'check_in_location_source' => 'gps', 'day_type' => 'worked', 'status' => 'open',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @param array<int,array{0:float,1:string}> $puntos [desplazamiento en latitud, hora] */
    private function pings(TalentoColaborador $c, int $asistenciaId, array $puntos): void
    {
        foreach ($puntos as [$dLat, $hora]) {
            DB::table('talento_location_pings')->insert([
                'colaborador_id' => $c->id, 'attendance_id' => $asistenciaId,
                'latitude' => self::LAT + $dLat, 'longitude' => self::LNG, 'recorded_at' => $hora,
            ]);
        }
    }

    private function rutaConUnaParada(TalentoColaborador $c, string $fecha, bool $conCoordenadas = true): TalentoRoute
    {
        $tipo = DB::table('talento_work_order_types')->insertGetId(['name' => 'Tipo ' . Str::random(6), 'created_at' => now(), 'updated_at' => now()]);
        $ot = DB::table('talento_work_orders')->insertGetId([
            'colaborador_id' => $c->id, 'type_id' => $tipo, 'points' => 1, 'is_billable' => 1,
            'latitude' => $conCoordenadas ? self::LAT : null, 'longitude' => $conCoordenadas ? self::LNG : null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $ruta = TalentoRoute::query()->create(['colaborador_id' => $c->id, 'date' => $fecha, 'status' => 'active']);
        DB::table('talento_route_stops')->insert(['route_id' => $ruta->id, 'work_order_id' => $ot, 'sequence' => 1]);

        return $ruta;
    }

    // ───────────────────────── RouteDeviationService ─────────────────────────

    public function test_ruta_sin_paradas_no_genera_desvios(): void
    {
        $c = $this->colaborador();
        $ruta = TalentoRoute::query()->create(['colaborador_id' => $c->id, 'date' => '2026-03-10', 'status' => 'active']);

        $this->assertSame([], (new RouteDeviationService())->analyze($ruta));
    }

    public function test_ruta_con_parada_sin_coordenadas_o_sin_asistencia_no_genera_desvios(): void
    {
        $c = $this->colaborador();
        $sinCoord = $this->rutaConUnaParada($c, '2026-03-10', false);
        $this->assertSame([], (new RouteDeviationService())->analyze($sinCoord));

        $sinAsistencia = $this->rutaConUnaParada($c, '2026-03-11');
        $this->assertSame([], (new RouteDeviationService())->analyze($sinAsistencia));
    }

    public function test_ruta_puntos_dentro_y_justo_en_el_limite_no_son_desvio(): void
    {
        $c = $this->colaborador();
        $ruta = $this->rutaConUnaParada($c, '2026-03-10');
        $as = $this->asistencia($c, '2026-03-10 08:00:00');
        // 0.0026° ≈ 289 m (dentro del corredor) durante 20 min; en la parada misma.
        $this->pings($c, $as, [[0.0, '2026-03-10 08:00:00'], [0.0026, '2026-03-10 08:10:00'], [0.0026, '2026-03-10 08:20:00']]);

        $this->assertSame([], (new RouteDeviationService())->analyze($ruta));
    }

    public function test_ruta_racha_fuera_sostenida_crea_un_desvio_con_la_distancia_maxima(): void
    {
        $c = $this->colaborador();
        $ruta = $this->rutaConUnaParada($c, '2026-03-10');
        $as = $this->asistencia($c, '2026-03-10 08:00:00');
        $this->pings($c, $as, [
            [0.0, '2026-03-10 08:00:00'],
            [0.0027, '2026-03-10 08:05:00'], // ≈300.3 m: justo fuera
            [0.0100, '2026-03-10 08:10:00'], // ≈1.1 km
            [0.0027, '2026-03-10 08:15:00'],
            [0.0, '2026-03-10 08:20:00'],    // regresa
        ]);

        $res = (new RouteDeviationService())->analyze($ruta);

        $this->assertCount(1, $res);
        $this->assertSame($ruta->id, (int) $res[0]->route_id);
        $this->assertSame(10, (int) $res[0]->sustained_minutes);
        $this->assertEqualsWithDelta(1111.9, (float) $res[0]->deviation_m, 5.0);
        $this->assertFalse((bool) $res[0]->supervisor_notified);
    }

    public function test_ruta_racha_corta_no_alerta_y_racha_al_final_de_los_pings_si(): void
    {
        $c = $this->colaborador();
        $ruta = $this->rutaConUnaParada($c, '2026-03-10');
        $as = $this->asistencia($c, '2026-03-10 08:00:00');
        $this->pings($c, $as, [
            [0.0, '2026-03-10 08:00:00'],
            [0.0100, '2026-03-10 08:05:00'], [0.0100, '2026-03-10 08:12:00'], // 7 min: no alcanza
            [0.0, '2026-03-10 08:13:00'],
            [0.0100, '2026-03-10 09:00:00'], [0.0100, '2026-03-10 09:08:00'], // 8 min y se acaban los pings
        ]);

        $res = (new RouteDeviationService())->analyze($ruta);

        $this->assertCount(1, $res);
        $this->assertSame(8, (int) $res[0]->sustained_minutes);
    }

    // ───────────────────────── CorridorDeviationService ─────────────────────────

    private function proyectoConCorredor(TalentoColaborador $c, ?array $corredor): TalentoProject
    {
        $p = TalentoProject::query()->create(['name' => 'Proyecto sintético ' . Str::random(5), 'status' => 'active', 'corridor_path' => $corredor]);
        $tipo = DB::table('talento_activity_types')->insertGetId(['name' => 'Act ' . Str::random(6), 'created_at' => now(), 'updated_at' => now()]);
        $act = DB::table('talento_project_activities')->insertGetId([
            'project_id' => $p->id, 'activity_type_id' => $tipo, 'planned_quantity' => 1, 'created_at' => now(),
        ]);
        $rep = DB::table('talento_project_activity_reports')->insertGetId([
            'project_activity_id' => $act, 'reported_by' => $c->user_id, 'quantity' => 1, 'report_date' => '2026-03-10',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('talento_activity_report_participants')->insert(['report_id' => $rep, 'colaborador_id' => $c->id]);

        return $p;
    }

    private function corredor(): array
    {
        return [[self::LAT, self::LNG], [self::LAT + 0.01, self::LNG]];
    }

    private function rango(): array
    {
        return [Carbon::parse('2026-03-10 00:00:00'), Carbon::parse('2026-03-10 23:59:59')];
    }

    public function test_corredor_ruta_vacia_o_de_un_solo_punto_no_analiza(): void
    {
        $c = $this->colaborador();
        [$d, $h] = $this->rango();

        $vacio = $this->proyectoConCorredor($c, []);
        $this->assertSame([], (new CorridorDeviationService())->analyze($vacio, $d, $h));

        $sinTrazo = $this->proyectoConCorredor($c, null);
        $this->assertSame([], (new CorridorDeviationService())->analyze($sinTrazo, $d, $h));

        $uno = $this->proyectoConCorredor($c, [[self::LAT, self::LNG]]);
        $this->assertSame([], (new CorridorDeviationService())->analyze($uno, $d, $h));
    }

    public function test_corredor_sin_participantes_o_sin_asistencias_no_genera_desvios(): void
    {
        $c = $this->colaborador();
        [$d, $h] = $this->rango();

        $sinParticipantes = TalentoProject::query()->create(['name' => 'Vacío ' . Str::random(5), 'status' => 'active', 'corridor_path' => $this->corredor()]);
        $this->assertSame([], (new CorridorDeviationService())->analyze($sinParticipantes, $d, $h));

        $sinAsistencia = $this->proyectoConCorredor($c, $this->corredor());
        $this->assertSame([], (new CorridorDeviationService())->analyze($sinAsistencia, $d, $h));
    }

    public function test_corredor_puntos_dentro_y_justo_en_el_limite_no_son_desvio(): void
    {
        $c = $this->colaborador();
        $p = $this->proyectoConCorredor($c, $this->corredor());
        $as = $this->asistencia($c, '2026-03-10 08:00:00');
        // Sobre el trazo, en un extremo y a ≈289 m del trazo (anclas = vértices; 0.0026° al lado del vértice inicial).
        $this->pings($c, $as, [[0.0, '2026-03-10 08:00:00'], [-0.0026, '2026-03-10 08:10:00'], [-0.0026, '2026-03-10 08:30:00']]);
        [$d, $h] = $this->rango();

        $this->assertSame([], (new CorridorDeviationService())->analyze($p, $d, $h));
    }

    public function test_corredor_racha_fuera_sostenida_crea_un_desvio(): void
    {
        $c = $this->colaborador();
        $p = $this->proyectoConCorredor($c, $this->corredor());
        $as = $this->asistencia($c, '2026-03-10 08:00:00');
        $this->pings($c, $as, [
            [0.0, '2026-03-10 08:00:00'],
            [-0.0027, '2026-03-10 08:05:00'], // ≈300.3 m del vértice inicial: justo fuera
            [-0.0100, '2026-03-10 08:10:00'],
            [-0.0027, '2026-03-10 08:15:00'],
            [0.0, '2026-03-10 08:20:00'],
        ]);
        [$d, $h] = $this->rango();

        $res = (new CorridorDeviationService())->analyze($p, $d, $h);

        $this->assertCount(1, $res);
        $this->assertSame($p->id, (int) $res[0]->project_id);
        $this->assertSame($c->id, (int) $res[0]->colaborador_id);
        $this->assertSame(10, (int) $res[0]->sustained_minutes);
        $this->assertEqualsWithDelta(1111.9, (float) $res[0]->deviation_m, 5.0);
    }

    public function test_corredor_racha_corta_no_alerta(): void
    {
        $c = $this->colaborador();
        $p = $this->proyectoConCorredor($c, $this->corredor());
        $as = $this->asistencia($c, '2026-03-10 08:00:00');
        $this->pings($c, $as, [
            [-0.0100, '2026-03-10 08:05:00'], [-0.0100, '2026-03-10 08:12:00'], // 7 min
            [0.0, '2026-03-10 08:13:00'],
        ]);
        [$d, $h] = $this->rango();

        $this->assertSame([], (new CorridorDeviationService())->analyze($p, $d, $h));
    }
}
