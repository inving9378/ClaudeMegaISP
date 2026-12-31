<?php

namespace Tests\Feature\Embajadores;

use App\Models\Referrals\ClientReferralProfile;
use App\Models\Referrals\ReferralSetting;
use App\Modules\Core\Clientes\Models\Client;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Tests\CreatesApplication;

/**
 * #3584: landing pública /registro de Embajadores. Datos inventados.
 * Correr SOLO por nombre de archivo (megaisp_test).
 */
class LandingRegistroTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function programa(bool $activo): void
    {
        $s = ReferralSetting::current();
        $s->program_active = $activo;
        $s->save();
    }

    private function codigo(bool $elegible = true): string
    {
        $client = Client::factory()->create();
        $codigo = 'L' . str_pad((string) $client->id, 7, '0', STR_PAD_LEFT);
        ClientReferralProfile::create([
            'client_id' => $client->id, 'referral_code' => $codigo,
            'plan_type' => 'multilevel', 'is_eligible' => $elegible,
        ]);
        return $codigo;
    }

    public function test_sin_ref_muestra_texto_general(): void
    {
        $this->programa(true);
        $this->get('/registro')->assertOk()
            ->assertSee('Programa Embajadores Meganet')->assertDontSee('Código válido');
    }

    public function test_ref_elegible_muestra_codigo_valido(): void
    {
        $this->programa(true);
        $c = $this->codigo();
        $this->get('/registro?ref=' . $c)->assertOk()
            ->assertSee('Código válido')->assertSee($c);
    }

    public function test_ref_inexistente_o_no_elegible_no_encontrado(): void
    {
        $this->programa(true);
        $this->get('/registro?ref=NOEXISTE1')->assertOk()->assertSee('Código no encontrado');
        $c = $this->codigo(false);
        $this->get('/registro?ref=' . $c)->assertOk()
            ->assertSee('Código no encontrado')->assertDontSee('Código válido');
    }

    public function test_programa_apagado_avisa_sin_codigo(): void
    {
        $this->programa(false);
        $c = $this->codigo();
        $this->get('/registro?ref=' . $c)->assertOk()
            ->assertSee('El programa Embajadores Meganet no está activo por ahora.')
            ->assertDontSee('Código válido')->assertDontSee($c);
    }
}
