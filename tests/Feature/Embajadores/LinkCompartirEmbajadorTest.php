<?php

namespace Tests\Feature\Embajadores;

use App\Models\Referrals\ClientReferralProfile;
use App\Models\Referrals\ReferralSetting;
use App\Models\User;
use App\Modules\Core\Clientes\Models\Client;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\CreatesApplication;

/**
 * #3585: la plantilla para compartir reemplaza {code}, {referral_link} y {url}.
 * Datos inventados. Correr SOLO por nombre de archivo (megaisp_test).
 */
class LinkCompartirEmbajadorTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const URL = '/api/megafamilia/embajadores/link';

    private function usuario(bool $conPerfil): array
    {
        $uid = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'emb_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $client = Client::factory()->create(['user_id' => $uid]);
        $codigo = 'T' . str_pad((string) $client->id, 7, '0', STR_PAD_LEFT);
        if ($conPerfil) {
            ClientReferralProfile::create([
                'client_id' => $client->id, 'referral_code' => $codigo,
                'plan_type' => 'multilevel', 'is_eligible' => true,
            ]);
        }

        return [User::find($uid), $codigo];
    }

    private function plantilla(?string $texto): void
    {
        $s = ReferralSetting::current();
        $s->share_template_default = $texto;
        $s->save();
    }

    public function test_plantilla_con_marcadores_se_reemplaza(): void
    {
        [$u, $codigo] = $this->usuario(true);
        $this->plantilla('Código {code}, entra a {referral_link} o {url}');
        Sanctum::actingAs($u);

        $r = $this->getJson(self::URL)->assertOk();
        $texto = $r->json('share_text');
        $this->assertStringContainsString($codigo, $texto);
        $this->assertStringContainsString($r->json('share_url'), $texto);
        $this->assertStringNotContainsString('{', $texto);
    }

    public function test_sin_plantilla_usa_texto_por_defecto(): void
    {
        [$u, $codigo] = $this->usuario(true);
        $this->plantilla(null);
        Sanctum::actingAs($u);

        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('share_text', fn ($t) => str_contains($t, $codigo) && ! str_contains($t, '{'));
    }

    public function test_sin_perfil_da_404(): void
    {
        [$u] = $this->usuario(false);
        Sanctum::actingAs($u);

        $this->getJson(self::URL)->assertStatus(404);
    }
}
