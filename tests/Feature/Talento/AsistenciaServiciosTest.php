<?php

namespace Tests\Feature\Talento;

use App\Modules\Addons\Talento\Models\TalentoAttendance;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoWeeklyRule;
use App\Modules\Addons\Talento\Services\AsistenciaSemanaService;
use App\Modules\Addons\Talento\Services\AttendanceService;
use App\Modules\Addons\Talento\Support\PayWeek;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\CreatesApplication;

/**
 * Pruebas de AttendanceService (entrada/salida) y AsistenciaSemanaService (semana sábado→sábado, retardo).
 * Prueban el comportamiento actual, sin cambiarlo. Datos inventados; correr SOLO por nombre (megaisp_test).
 */
class AsistenciaServiciosTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('talento_ausencias')->whereNull('colaborador_id')->delete();
    }

    private function colaborador(array $extra = []): TalentoColaborador
    {
        $uid = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return TalentoColaborador::find(DB::table('talento_colaboradores')->insertGetId([
            'user_id' => $uid, 'type' => 'interno', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ] + $extra));
    }

    private function marca(TalentoColaborador $c, string $fecha, string $hora): void
    {
        DB::table('talento_attendances')->insert([
            'colaborador_id' => $c->id, 'check_in_at' => "$fecha $hora", 'day_type' => 'worked',
            'status' => 'closed', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_entrada_y_salida_el_mismo_dia(): void
    {
        $c = $this->colaborador();
        $svc = app(AttendanceService::class);

        $in = $svc->checkIn($c->id, 19.4326, -99.1332, 20.0);
        $this->assertContains($in['status'], ['ok', 'flagged']);
        $this->assertSame('worked', $in['attendance']->day_type);
        $this->assertNull($in['attendance']->check_out_at);

        $out = $svc->checkOut($c->id, 19.4326, -99.1332);
        $this->assertSame('ok', $out['status']);
        $this->assertSame('closed', $out['attendance']->status);
        $this->assertNotNull($out['attendance']->check_out_at);
        $this->assertTrue($out['attendance']->check_in_at->isSameDay($out['attendance']->check_out_at));
        $this->assertSame($in['attendance']->id, $out['attendance']->id);
    }

    public function test_doble_marca_de_entrada_no_crea_otra_asistencia(): void
    {
        $c = $this->colaborador();
        $svc = app(AttendanceService::class);

        $primera = $svc->checkIn($c->id, 19.4326, -99.1332, 20.0);
        $segunda = $svc->checkIn($c->id, 19.4326, -99.1332, 20.0);

        $this->assertSame('already_open', $segunda['status']);
        $this->assertSame($primera['attendance']->id, $segunda['attendance']->id);
        $this->assertSame(1, TalentoAttendance::where('colaborador_id', $c->id)->count());
    }

    public function test_salida_sin_entrada_abierta_y_doble_salida_son_rechazadas(): void
    {
        $c = $this->colaborador();
        $svc = app(AttendanceService::class);

        $this->assertSame('no_open_attendance', $svc->checkOut($c->id)['status']);

        $svc->checkIn($c->id, 19.4326, -99.1332, 20.0);
        $this->assertSame('ok', $svc->checkOut($c->id)['status']);
        $this->assertSame('no_open_attendance', $svc->checkOut($c->id)['status']);
    }

    public function test_gps_impreciso_marca_la_entrada_para_revision(): void
    {
        $c = $this->colaborador();
        $in = app(AttendanceService::class)->checkIn($c->id, 19.4326, -99.1332, 250.0);

        $this->assertSame('flagged', $in['status']);
        $this->assertTrue($in['attendance']->check_in_flagged);
    }

    public function test_semana_de_pago_corre_de_sabado_a_sabado_y_sus_dias_van_de_domingo_a_sabado(): void
    {
        $semana = PayWeek::lastCompleted();
        $this->assertSame(6, Carbon::parse($semana['period_start'])->dayOfWeekIso, 'empieza en sábado');
        $this->assertSame(6, Carbon::parse($semana['period_end'])->dayOfWeekIso, 'termina en sábado');

        $svc = app(AsistenciaSemanaService::class);
        // Sin días en la ficha: lunes a sábado (el domingo no cuenta).
        $dias = $svc->diasLaborales($this->colaborador(), $semana);
        $this->assertCount(6, $dias);
        $this->assertSame(1, Carbon::parse($dias[0])->dayOfWeekIso);
        $this->assertSame(6, Carbon::parse($dias[5])->dayOfWeekIso);
        $this->assertSame(Carbon::parse($semana['period_end'])->toDateString(), $dias[5]);
        $this->assertNotContains(Carbon::parse($semana['period_start'])->toDateString(), $dias);

        // Con días en la ficha (1,3,5 = lunes, miércoles, viernes) solo esos.
        $tres = $svc->diasLaborales($this->colaborador(['work_days' => '1,3,5']), $semana);
        $this->assertSame([1, 3, 5], array_map(fn ($f) => Carbon::parse($f)->dayOfWeekIso, $tres));
    }

    public function test_retardo_segun_hora_de_entrada_y_tolerancia_de_la_regla(): void
    {
        $semana = PayWeek::lastCompleted();
        $regla = new TalentoWeeklyRule(['hora_entrada' => '09:00', 'tolerancia_min' => 10]);
        $svc = app(AsistenciaSemanaService::class);
        $c = $this->colaborador();
        $dias = $svc->diasLaborales($c, $semana);

        $this->marca($c, $dias[0], '09:00:00');  // a tiempo
        $this->marca($c, $dias[1], '09:10:00');  // justo en la tolerancia
        $this->marca($c, $dias[2], '09:11:00');  // retardo
        $r = $svc->clasificar($c, $semana, $regla);

        $this->assertSame(['trabajado', 'trabajado', 'retardo'], array_column(array_slice($r['dias'], 0, 3), 'estado'));
        $this->assertSame(3, $r['trabajados']);
        $this->assertSame(1, $r['retardos']);
        $this->assertSame(3, $r['sin_justificar'], 'los 3 días restantes no marcaron nada');
    }

    public function test_la_hora_de_la_ficha_manda_sobre_la_de_la_regla_y_sin_hora_no_hay_retardo(): void
    {
        $semana = PayWeek::lastCompleted();
        $regla = new TalentoWeeklyRule(['hora_entrada' => '09:00', 'tolerancia_min' => 0]);
        $svc = app(AsistenciaSemanaService::class);

        $conFicha = $this->colaborador(['shift_start' => '10:00:00']);
        $dia = $svc->diasLaborales($conFicha, $semana)[0];
        $this->marca($conFicha, $dia, '09:45:00');
        $this->assertSame(0, $svc->clasificar($conFicha, $semana, $regla)['retardos']);

        $sinHora = $this->colaborador();
        $this->marca($sinHora, $dia, '15:00:00');
        $this->assertSame(0, $svc->clasificar($sinHora, $semana)['retardos']);
    }

    public function test_falta_y_dia_no_laborable_de_la_empresa_se_clasifican_aparte(): void
    {
        $semana = PayWeek::lastCompleted();
        $svc = app(AsistenciaSemanaService::class);
        $c = $this->colaborador();
        $dias = $svc->diasLaborales($c, $semana);

        foreach ([[$dias[0], 'absent'], [$dias[1], 'no_work_company']] as [$f, $tipo]) {
            DB::table('talento_attendances')->insert([
                'colaborador_id' => $c->id, 'check_in_at' => "$f 08:00:00", 'day_type' => $tipo,
                'status' => 'closed', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $r = $svc->clasificar($c, $semana);

        $this->assertSame('falta', $r['dias'][0]['estado']);
        $this->assertSame('justificado', $r['dias'][1]['estado']);
        $this->assertSame('no_laborable', $r['dias'][1]['motivo']);
        $this->assertSame(1, $r['faltas']);
        $this->assertSame(1, $r['justificados']);
    }

    public function test_dias_que_todavia_no_llegan_no_cuentan(): void
    {
        $svc = app(AsistenciaSemanaService::class);
        $semana = PayWeek::current();
        $c = $this->colaborador();

        $r = $svc->clasificar($c, $semana);
        foreach ($r['dias'] as $d) {
            $this->assertLessThanOrEqual(now()->toDateString(), $d['fecha']);
        }
    }
}
