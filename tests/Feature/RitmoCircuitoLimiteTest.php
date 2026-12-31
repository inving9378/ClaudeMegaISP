<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Services\RitmoCircuitoService;
use App\Notifications\StandardNotification;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\CreatesApplication;

class RitmoCircuitoLimiteTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private string $archivo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->archivo = sys_get_temp_dir() . '/cuota-plan-test-' . getmypid() . '.json';
        @unlink($this->archivo);
        // El umbral se fija aquí: el .env del 80 puede traer otro (CIRCUITO_RITMO_UMBRAL_SEMANA) y las pruebas lo leen.
        config(['circuito.cuota_plan.archivo' => $this->archivo, 'circuito.paralelismo' => 6, 'circuito.ritmo.umbral_semana' => 80]);
        DB::table('settings')->whereIn('key', [RitmoCircuitoService::SETTING_TEMPORAL, RitmoCircuitoService::SETTING_AVISADO])->delete();
    }

    protected function tearDown(): void
    {
        @unlink($this->archivo);
        parent::tearDown();
    }

    private function medir(int $haceMinutos, float $pctSemana): void
    {
        file_put_contents($this->archivo, json_encode([
            'medido_at'   => now()->subMinutes($haceMinutos)->timestamp,
            'rate_limits' => ['seven_day' => ['used_percentage' => $pctSemana, 'resets_at' => now()->addDays(3)->timestamp]],
        ]));
    }

    public function test_medicion_vieja_pero_menor_a_24h_se_usa(): void
    {
        $this->medir(5 * 60, 30);
        $l = app(RitmoCircuitoService::class)->limite();
        $this->assertSame('normal', $l['motivo']);
        $this->assertSame(6, $l['max']);
        $this->assertSame(30, $l['semana']);
    }

    public function test_medicion_vieja_de_mas_de_24h_cae_a_sin_medicion(): void
    {
        $this->medir(25 * 60, 30);
        $l = app(RitmoCircuitoService::class)->limite();
        $this->assertSame('sin_medicion', $l['motivo']);
        $this->assertSame(4, $l['max']);
    }

    public function test_sin_medicion_son_4_terminales(): void
    {
        $l = app(RitmoCircuitoService::class)->limite();
        $this->assertSame('sin_medicion', $l['motivo']);
        $this->assertSame(RitmoCircuitoService::SIN_MEDICION, $l['max']);
    }

    public function test_cuota_mayor_a_80_da_cero_terminales_aunque_la_medicion_sea_vieja(): void
    {
        $this->medir(3 * 60, 85);
        $l = app(RitmoCircuitoService::class)->limite();
        $this->assertSame('cuota_alta', $l['motivo']);
        $this->assertSame(0, $l['max']);
    }

    /** #3077: regla fija. La configuración puede bajar el tope, nunca subirlo arriba de 80. */
    public function test_el_tope_es_80_aunque_la_configuracion_pida_88(): void
    {
        config(['circuito.ritmo.umbral_semana' => 88]);
        $this->assertSame(80, app(RitmoCircuitoService::class)->umbralSemana());
        $this->medir(5, 85);
        $l = app(RitmoCircuitoService::class)->limite();
        $this->assertSame('cuota_alta', $l['motivo']);
        $this->assertSame(0, $l['max']);

        config(['circuito.ritmo.umbral_semana' => 70]);
        $this->assertSame(70, app(RitmoCircuitoService::class)->umbralSemana());
    }

    public function test_el_tope_temporal_vale_solo_hasta_el_reinicio_de_la_semana(): void
    {
        $this->medir(5, 85);
        $r = app(RitmoCircuitoService::class);
        $t = $r->autorizarTopeTemporal(88, 'prueba', 'terminar el trabajo de la noche');
        $this->assertSame(88, $r->umbralSemana());
        $l = $r->limite();
        $this->assertSame('normal', $l['motivo']);
        $this->assertSame(6, $l['max']);
        $this->assertTrue($l['en_tope'], 'El aviso es al llegar a 80 aunque el tope temporal deje seguir.');
        $this->assertSame(88, $l['tope_temporal']['valor']);

        $this->travelTo(\Illuminate\Support\Carbon::parse($t['hasta'])->addMinute());
        $this->assertSame(80, $r->umbralSemana(), 'Al reiniciarse la semana el tope vuelve solo a 80.');
        $this->assertFalse(DB::table('settings')->where('key', RitmoCircuitoService::SETTING_TEMPORAL)->exists());
    }

    public function test_el_tope_temporal_no_pasa_de_88_ni_se_fija_sin_medicion(): void
    {
        $r = app(RitmoCircuitoService::class);
        foreach ([[88, false], [90, true], [80, true]] as [$valor, $conMedicion]) {
            $conMedicion ? $this->medir(5, 50) : @unlink($this->archivo);
            try {
                $r->autorizarTopeTemporal($valor, 'prueba', 'motivo');
                $this->fail("Se aceptó {$valor} %" . ($conMedicion ? '' : ' sin medición'));
            } catch (RuntimeException) {
                $this->assertSame(80, $r->umbralSemana());
            }
        }
    }

    public function test_al_reactivarse_el_freno_el_tope_temporal_se_gasta(): void
    {
        Notification::fake();
        $this->medir(5, 85);
        $r = app(RitmoCircuitoService::class);
        $r->autorizarTopeTemporal(88, 'prueba', 'motivo');
        $this->medir(5, 89);
        $l = $r->evaluar();
        $this->assertSame('cuota_alta', $l['motivo']);
        $this->assertNull($l['tope_temporal']);
        $this->assertSame(80, $l['umbral']);
        $this->assertSame(80, $r->umbralSemana());
    }

    /** #3078: el aviso de pausa manda al comando del tope temporal, no a la variable del .env (que ya no sube). */
    public function test_el_aviso_de_pausa_indica_el_comando_del_tope_temporal(): void
    {
        Notification::fake();
        RoadmapItem::query()->where('title', 'like', RitmoCircuitoService::AVISO_TITULO . '%')->delete();
        $this->medir(5, 85);
        app(RitmoCircuitoService::class)->evaluar();
        $texto = RoadmapItem::query()->where('title', 'like', RitmoCircuitoService::AVISO_TITULO . '%')->firstOrFail()->description;
        $this->assertStringContainsString('php artisan circuito:tope-cuota <porcentaje> --motivo=', $texto);
        $this->assertStringNotContainsString('CIRCUITO_RITMO_UMBRAL_SEMANA', $texto);
    }

    public function test_al_llegar_a_80_avisa_en_la_campana_una_vez_por_semana_sin_frenar(): void
    {
        Notification::fake();
        $u = User::query()->firstOrFail();
        $u->assignRole(Role::findOrCreate('super-administrator', 'web'));
        $r = app(RitmoCircuitoService::class);

        $this->medir(5, 79);
        $this->assertFalse($r->evaluar()['en_tope']);
        Notification::assertNothingSent();

        $this->medir(5, 80);
        $l = $r->evaluar();
        $this->assertTrue($l['en_tope']);
        $this->assertSame('normal', $l['motivo'], 'El aviso no detiene el trabajo: en 80 se sigue trabajando.');
        $this->assertSame(6, $l['max']);
        Notification::assertSentTo($u, StandardNotification::class);
        $this->assertSame(1, DB::table('general_notifications')->where('code', 'circuito_cuota_tope')->where('created_at', '>=', now()->subMinute())->count());

        $this->medir(5, 81);
        $r->evaluar();
        Notification::assertSentToTimes($u, StandardNotification::class, 1);
    }
}
