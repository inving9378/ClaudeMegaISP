<?php

namespace Tests\Feature\Embajadores;

use App\Models\Referrals\ClientReferralProfile;
use App\Models\Referrals\ReferralSetting;
use App\Models\User;
use App\Modules\Core\Clientes\Models\Client;
use App\Modules\Core\Clientes\Models\ClientMainInformation;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase as LaravelTestCase;
use Laravel\Sanctum\Sanctum;
use Tests\CreatesApplication;

/**
 * Validación del registro (activación) de un embajador:
 * POST /api/megafamilia/embajadores/activate  (EmbajadorApiController::activate).
 * Datos inventados con fábricas; todo se revierte al terminar cada prueba.
 */
class ValidacionEmbajadoresTest extends LaravelTestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const RUTA = '/api/megafamilia/embajadores/activate';

    private function clienteAutenticado(): Client
    {
        $user = User::factory()->create();
        $client = Client::factory()->create(['user_id' => $user->id]);
        ClientMainInformation::factory()->forClient($client)->create();
        Sanctum::actingAs($user);

        return $client;
    }

    private function programaActivo(): void
    {
        $setting = ReferralSetting::current();
        $setting->program_active = true;
        $setting->save();
    }

    public function test_sin_plan_type_responde_422_y_no_guarda(): void
    {
        $this->programaActivo();
        $this->clienteAutenticado();
        $antes = ClientReferralProfile::count();

        $this->postJson(self::RUTA, [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('plan_type');

        $this->assertSame($antes, ClientReferralProfile::count());
    }

    public function test_plan_type_vacio_responde_422_y_no_guarda(): void
    {
        $this->programaActivo();
        $this->clienteAutenticado();
        $antes = ClientReferralProfile::count();

        $this->postJson(self::RUTA, ['plan_type' => ''])
            ->assertStatus(422)
            ->assertJsonValidationErrors('plan_type');

        $this->assertSame($antes, ClientReferralProfile::count());
    }

    public function test_plan_type_con_formato_invalido_responde_422_y_no_guarda(): void
    {
        $this->programaActivo();
        $this->clienteAutenticado();
        $antes = ClientReferralProfile::count();

        foreach (['plan_inventado', 'MULTILEVEL', '<script>x</script>', '123'] as $basura) {
            $this->postJson(self::RUTA, ['plan_type' => $basura])
                ->assertStatus(422)
                ->assertJsonValidationErrors('plan_type');
        }

        $this->postJson(self::RUTA, ['plan_type' => ['multilevel']])
            ->assertStatus(422)
            ->assertJsonValidationErrors('plan_type');

        $this->assertSame($antes, ClientReferralProfile::count());
    }

    public function test_sin_autenticar_no_registra_nada(): void
    {
        $antes = ClientReferralProfile::count();

        $this->postJson(self::RUTA, ['plan_type' => 'multilevel'])->assertStatus(401);

        $this->assertSame($antes, ClientReferralProfile::count());
    }

    public function test_caso_valido_minimo_guarda_el_perfil(): void
    {
        $this->programaActivo();
        $client = $this->clienteAutenticado();

        $this->postJson(self::RUTA, ['plan_type' => 'single_reward'])
            ->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('plan_type', 'single_reward');

        $this->assertDatabaseHas('client_referral_profiles', [
            'client_id' => $client->id,
            'plan_type' => 'single_reward',
        ]);
    }

    public function test_registrar_dos_veces_responde_422_y_no_duplica(): void
    {
        $this->programaActivo();
        $client = $this->clienteAutenticado();

        $this->postJson(self::RUTA, ['plan_type' => 'multilevel'])->assertStatus(201);
        $this->postJson(self::RUTA, ['plan_type' => 'multilevel'])->assertStatus(422);

        $this->assertSame(1, ClientReferralProfile::where('client_id', $client->id)->count());
    }
}
