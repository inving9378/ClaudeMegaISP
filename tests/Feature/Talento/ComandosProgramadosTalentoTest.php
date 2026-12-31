<?php

namespace Tests\Feature\Talento;

use App\Modules\Addons\Talento\Models\TalentoCredential;
use App\Modules\Addons\Talento\Models\TalentoEncuestaAtencion;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\CreatesApplication;

/**
 * Comandos programados de Talento: vencimiento de credenciales, encuestas de atención y cierre de encuestas
 * de instalación. Datos inventados; correo y notificaciones falsos. Correr SOLO por nombre (megaisp_test).
 */
class ComandosProgramadosTalentoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Notification::fake();
        config(['talento.encuesta_atencion.correo' => false]);
    }

    private function filaMinima(string $tabla, array $extra = []): int
    {
        $fila = [];
        foreach (Schema::getColumns($tabla) as $c) {
            if (! $c['nullable'] && $c['default'] === null && ! $c['auto_increment']) {
                $t = $c['type_name'];
                $fila[$c['name']] = str_contains($t, 'int') || str_contains($t, 'decimal') || str_contains($t, 'double')
                    ? 0 : (in_array($t, ['datetime', 'timestamp', 'date'], true) ? now() : 'x');
            }
        }
        Schema::disableForeignKeyConstraints();
        $id = DB::table($tabla)->insertGetId($extra + $fila);
        Schema::enableForeignKeyConstraints();

        return $id;
    }

    private function colaborador(): int
    {
        $uid = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('talento_colaboradores')->insertGetId([
            'user_id' => $uid, 'type' => 'interno', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function credencial(int $colaboradorId, int $diasParaVencer, int $semanasAviso = 4, string $estado = 'valid'): TalentoCredential
    {
        return TalentoCredential::create([
            'colaborador_id' => $colaboradorId, 'type' => 'driver_license', 'document_number' => 'SIN-' . Str::random(5),
            'expires_at' => now()->addDays($diasParaVencer)->toDateString(),
            'status' => $estado, 'alert_weeks_before' => $semanasAviso,
        ]);
    }

    // Nota: con menos de 7 días restantes el comando hoy marca «expired» (weeksUntilExpiry trunca a 0 semanas); registrado como sub-item.
    public function test_vencimiento_a_30_15_y_8_dias_marca_por_vencer_y_abre_fondo(): void
    {
        $c30 = $this->credencial($this->colaborador(), 30, 5);
        $c15 = $this->credencial($this->colaborador(), 15);
        $c7  = $this->credencial($this->colaborador(), 8);
        $lejos = $this->credencial($this->colaborador(), 120);

        Artisan::call('talento:check-credential-expirations');

        foreach ([$c30, $c15, $c7] as $c) {
            $this->assertSame('expiring', $c->fresh()->status, 'vence en ' . $c->daysUntilExpiry() . ' días');
            $this->assertSame(1, DB::table('talento_funds')->where('credential_id', $c->id)->where('status', 'accumulating')->count());
        }
        $this->assertSame('valid', $lejos->fresh()->status);
        $this->assertSame(0, DB::table('talento_funds')->where('credential_id', $lejos->id)->count());
    }

    public function test_credencial_vencida_pasa_a_expired_y_segunda_corrida_no_duplica_fondo(): void
    {
        $porVencer = $this->credencial($this->colaborador(), 8);
        $vencida = $this->credencial($this->colaborador(), -3);

        Artisan::call('talento:check-credential-expirations');
        Artisan::call('talento:check-credential-expirations');

        $this->assertSame('expired', $vencida->fresh()->status);
        $this->assertSame(0, DB::table('talento_funds')->where('credential_id', $vencida->id)->count());
        $this->assertSame(1, DB::table('talento_funds')->where('credential_id', $porVencer->id)->count());
    }

    public function test_cierre_de_encuestas_de_instalacion_respeta_los_dias_configurados(): void
    {
        DB::table('settings')->updateOrInsert(['key' => 'talento_survey_autoclose_days'], ['value' => '5']);
        $vieja = $this->filaMinima('talento_installation_surveys', ['created_at' => now()->subDays(6), 'submitted_at' => null, 'auto_closed' => 0, 'work_order_id' => null, 'tarea_id' => null]);
        $reciente = $this->filaMinima('talento_installation_surveys', ['created_at' => now()->subDays(2), 'submitted_at' => null, 'auto_closed' => 0, 'work_order_id' => null, 'tarea_id' => null]);

        Artisan::call('talento:cerrar-encuestas', ['--dry-run' => true]);
        $this->assertSame(0, (int) DB::table('talento_installation_surveys')->where('id', $vieja)->value('auto_closed'));

        Artisan::call('talento:cerrar-encuestas');
        $this->assertSame(1, (int) DB::table('talento_installation_surveys')->where('id', $vieja)->value('auto_closed'));
        $this->assertSame(0, (int) DB::table('talento_installation_surveys')->where('id', $reciente)->value('auto_closed'));
    }

    public function test_encuestas_de_atencion_cierra_vencidas_y_no_manda_correo(): void
    {
        $col = $this->colaborador();
        $vencida = TalentoEncuestaAtencion::create([
            'ticket_id' => random_int(900000000, 999999999), 'colaborador_id' => $col, 'client_id' => 0, 'canal' => 'llamada', 'token' => Str::random(48),
            'estado' => TalentoEncuestaAtencion::PENDIENTE,
        ]);
        DB::table('talento_encuestas_atencion')->where('id', $vencida->id)->update(['created_at' => now()->subDays(30)]);
        $vigente = TalentoEncuestaAtencion::create([
            'ticket_id' => random_int(900000000, 999999999), 'colaborador_id' => $col, 'client_id' => 0, 'canal' => 'llamada', 'token' => Str::random(48),
            'estado' => TalentoEncuestaAtencion::PENDIENTE,
        ]);

        $this->assertSame(0, Artisan::call('talento:encuestas-atencion'));

        $this->assertSame(TalentoEncuestaAtencion::SIN_RESPUESTA, $vencida->fresh()->estado);
        $this->assertSame(TalentoEncuestaAtencion::PENDIENTE, $vigente->fresh()->estado);
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }
}
