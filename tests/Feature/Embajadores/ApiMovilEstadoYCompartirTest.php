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
 * #3586: API móvil de Embajadores — terms, status y share-log.
 * Datos inventados. Correr SOLO por nombre de archivo (megaisp_test). No afirma montos.
 */
class ApiMovilEstadoYCompartirTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const BASE = '/api/megafamilia/embajadores';

    /** @return array{0: User, 1: Client} */
    private function cliente(?string $plan = null): array
    {
        $uid = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'emb_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $client = Client::factory()->create(['user_id' => $uid]);
        if ($plan) {
            ClientReferralProfile::create([
                'client_id' => $client->id,
                'referral_code' => 'T' . str_pad((string) $client->id, 7, '0', STR_PAD_LEFT),
                'plan_type' => $plan,
                'is_eligible' => true,
            ]);
        }

        return [User::find($uid), $client];
    }

    public function test_terms_devuelve_los_datos_del_programa(): void
    {
        $s = ReferralSetting::current();
        $s->update(['program_name' => 'Programa Sintético', 'program_active' => true, 'terms_conditions' => 'Términos de prueba']);

        $this->getJson(self::BASE . '/terms')->assertOk()->assertJson([
            'program_name' => 'Programa Sintético',
            'program_active' => true,
            'terms_text' => 'Términos de prueba',
        ]);
    }

    public function test_status_sin_perfil_no_esta_activo_y_can_join_sigue_al_programa(): void
    {
        foreach ([true, false] as $activo) {
            ReferralSetting::current()->update(['program_active' => $activo]);
            [$u] = $this->cliente();
            Sanctum::actingAs($u);

            $this->getJson(self::BASE . '/status')->assertOk()->assertJson([
                'active' => false,
                'program_active' => $activo,
                'can_join' => $activo,
            ]);
        }
    }

    public function test_status_con_perfil_esta_activo_con_codigo_y_etiqueta_de_plan(): void
    {
        foreach (['multilevel' => 'Multinivel', 'single_reward' => 'Mensualidad gratis'] as $plan => $etiqueta) {
            [$u, $c] = $this->cliente($plan);
            Sanctum::actingAs($u);

            $this->getJson(self::BASE . '/status')->assertOk()->assertJson([
                'active' => true,
                'referral_code' => 'T' . str_pad((string) $c->id, 7, '0', STR_PAD_LEFT),
                'plan_label' => $etiqueta,
            ]);
        }
    }

    public function test_share_log_valida_channel_y_contacts_count(): void
    {
        [$u] = $this->cliente('multilevel');
        Sanctum::actingAs($u);

        $this->postJson(self::BASE . '/share-log', [])->assertStatus(422);
        $this->postJson(self::BASE . '/share-log', ['channel' => 'whatsapp', 'contacts_count' => 0])->assertStatus(422);
        $this->postJson(self::BASE . '/share-log', ['channel' => 'whatsapp', 'contacts_count' => 501])->assertStatus(422);
    }

    public function test_share_log_sin_perfil_responde_404(): void
    {
        [$u] = $this->cliente();
        Sanctum::actingAs($u);

        $this->postJson(self::BASE . '/share-log', ['channel' => 'whatsapp'])->assertStatus(404);
    }

    public function test_share_log_valido_crea_una_fila_con_un_contacto(): void
    {
        [$u, $c] = $this->cliente('multilevel');
        Sanctum::actingAs($u);
        $antes = DB::table('referral_share_logs')->where('embajador_id', $c->id)->count();

        $this->postJson(self::BASE . '/share-log', ['channel' => 'whatsapp'])->assertOk()->assertJson(['success' => true]);

        $this->assertSame($antes + 1, DB::table('referral_share_logs')->where('embajador_id', $c->id)->count());
        $this->assertSame(1, (int) DB::table('referral_share_logs')->where('embajador_id', $c->id)->value('contacts_count'));
    }
}
