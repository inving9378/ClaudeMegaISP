<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\CreatesApplication;

/**
 * 10-dic-2026 (plática de la dirección): registro de jornada en la app. Desde el iconito de la jornada se marca la
 * salida y el regreso de comida; el servidor dice a qué hora avisarle que termine su jornada (9 h después de entrar).
 * Datos sintéticos, reloj simulado.
 */
class JornadaComidaAppTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private int $colaboradorId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        config(['unificacion.interruptores.asistencia_app_servicio' => false, 'talento.jornada.aviso_fin_horas' => 9]);
        Carbon::setTestNow(Carbon::parse('2026-12-10 09:11:00'));
        $userId = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => 'Jornada', 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_jor_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->colaboradorId = DB::table('talento_colaboradores')->insertGetId([
            'user_id' => $userId, 'type' => 'interno', 'status' => 'active', 'department' => 'Planta externa',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        Sanctum::actingAs(User::find($userId));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_comida_y_aviso_de_fin_de_jornada(): void
    {
        // Sin día iniciado no hay comida.
        $this->postJson('/talento/api/asistencia/comida/inicio')->assertStatus(422)->assertJsonPath('code', 'DIA_NO_INICIADO');

        $this->postJson('/talento/api/asistencia/checkin', ['lat' => 19.73, 'lng' => -99.09])->assertCreated();
        $hoy = $this->getJson('/talento/api/asistencia/hoy')->assertOk();
        $this->assertNull($hoy->json('comida_inicio_at'));
        $this->assertSame('2026-12-10 18:11', Carbon::parse($hoy->json('aviso_fin_at'))->setTimezone(config('app.timezone'))->format('Y-m-d H:i'));
        $this->assertSame(10, $hoy->json('aviso_fin_repetir_min'));

        // Los recordatorios del teléfono traen la misma hora para programar el aviso.
        $avisos = $this->getJson('/talento/api/avisos')->assertOk();
        $this->assertSame('2026-12-10 18:11', Carbon::parse($avisos->json('asistencia.abierta.aviso_fin'))->setTimezone(config('app.timezone'))->format('Y-m-d H:i'));

        // Regresar sin haber salido, no.
        $this->postJson('/talento/api/asistencia/comida/fin')->assertStatus(422)->assertJsonPath('code', 'COMIDA_SIN_INICIO');

        Carbon::setTestNow(Carbon::parse('2026-12-10 14:00:00'));
        $this->postJson('/talento/api/asistencia/comida/inicio')->assertOk();
        $this->postJson('/talento/api/asistencia/comida/inicio')->assertStatus(422)->assertJsonPath('code', 'COMIDA_YA_REGISTRADA');
        Carbon::setTestNow(Carbon::parse('2026-12-10 14:50:00'));
        $this->postJson('/talento/api/asistencia/comida/fin')->assertOk();

        $fila = DB::table('talento_attendances')->where('colaborador_id', $this->colaboradorId)->first();
        $this->assertSame('2026-12-10 14:00:00', Carbon::parse($fila->comida_inicio_at)->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-10 14:50:00', Carbon::parse($fila->comida_fin_at)->format('Y-m-d H:i:s'));

        // Puede terminar antes de las 9 horas.
        Carbon::setTestNow(Carbon::parse('2026-12-10 17:00:00'));
        $this->postJson('/talento/api/asistencia/checkout', ['lat' => 19.73, 'lng' => -99.09])->assertOk();
        $this->postJson('/talento/api/asistencia/comida/inicio')->assertStatus(422)->assertJsonPath('code', 'DIA_NO_INICIADO');
    }

    public function test_si_termina_el_dia_en_comida_la_comida_cierra_a_esa_hora(): void
    {
        $this->postJson('/talento/api/asistencia/checkin', ['lat' => 19.73, 'lng' => -99.09])->assertCreated();
        Carbon::setTestNow(Carbon::parse('2026-12-10 15:00:00'));
        $this->postJson('/talento/api/asistencia/comida/inicio')->assertOk();
        Carbon::setTestNow(Carbon::parse('2026-12-10 15:30:00'));
        $this->postJson('/talento/api/asistencia/checkout', ['lat' => 19.73, 'lng' => -99.09])->assertOk();

        $fila = DB::table('talento_attendances')->where('colaborador_id', $this->colaboradorId)->first();
        $this->assertSame('2026-12-10 15:30:00', Carbon::parse($fila->comida_fin_at)->format('Y-m-d H:i:s'));
    }
}
