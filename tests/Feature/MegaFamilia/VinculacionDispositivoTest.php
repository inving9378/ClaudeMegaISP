<?php

namespace Tests\Feature\MegaFamilia;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\CreatesApplication;

/**
 * Flujo invitar → vincular dispositivo del hijo: invitación de un solo uso,
 * caducidad a 15 min y perfil ajeno. Datos inventados, revertidos por
 * DatabaseTransactions.
 *
 *   php artisan test tests/Feature/MegaFamilia/VinculacionDispositivoTest.php
 */
class VinculacionDispositivoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function crearTenant(string $sufijo): object
    {
        $userId = DB::table('users')->insertGetId([
            'name' => 'Vinc Test ' . $sufijo,
            'login_user' => 'vinc_' . $sufijo . '_' . uniqid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $usuarioBase = DB::table('users')->min('id');
        $clientIspId = DB::table('clients')->insertGetId([
            'created_by' => $usuarioBase, 'updated_by' => $usuarioBase,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $planId = DB::table('parental_plans')->insertGetId([
            'name' => 'Plan Vinc ' . $sufijo, 'slug' => 'vinc-' . $sufijo . '-' . uniqid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $accountId = DB::table('parental_accounts')->insertGetId([
            'user_id' => $userId, 'client_isp_id' => $clientIspId, 'plan_id' => $planId,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $profileId = DB::table('parental_profiles')->insertGetId([
            'client_isp_id' => $clientIspId, 'account_id' => $accountId,
            'name' => 'Hijo ' . $sufijo, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return (object) ['user' => User::find($userId), 'profile' => $profileId];
    }

    public function test_invitar_y_vincular_emite_sesion_de_hijo(): void
    {
        $a = $this->crearTenant('A');
        Sanctum::actingAs($a->user, ['*']);

        $inv = $this->postJson("/api/megafamilia/profiles/{$a->profile}/invite")
            ->assertCreated()
            ->assertJsonStructure(['device_id', 'token', 'expires_at', 'qr_payload']);

        $token = $inv->json('token');
        $this->assertSame(64, strlen($token));
        $this->assertStringStartsWith('megafamilia://link/', $inv->json('qr_payload'));
        $this->assertEqualsWithDelta(15 * 60, now()->diffInSeconds($inv->json('expires_at'), false), 5);

        $res = $this->postJson('/api/megafamilia/devices/link', ['token' => $token, 'name' => 'Telefono prueba'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('role', 'hijo');

        $this->assertNotEmpty($res->json('token'));
        $abilities = DB::table('personal_access_tokens')
            ->where('tokenable_id', $a->user->id)
            ->where('name', 'hijo:' . $inv->json('device_id'))
            ->value('abilities');
        $this->assertEqualsCanonicalizing(['hijo', 'device:' . $inv->json('device_id')], json_decode($abilities, true));
    }

    public function test_reusar_la_invitacion_da_410(): void
    {
        $a = $this->crearTenant('A');
        Sanctum::actingAs($a->user, ['*']);
        $token = $this->postJson("/api/megafamilia/profiles/{$a->profile}/invite")->json('token');

        $this->postJson('/api/megafamilia/devices/link', ['token' => $token])->assertOk();
        $this->postJson('/api/megafamilia/devices/link', ['token' => $token])->assertStatus(410);
    }

    public function test_invitacion_caducada_a_los_16_minutos_da_410(): void
    {
        $a = $this->crearTenant('A');
        Sanctum::actingAs($a->user, ['*']);
        $token = $this->postJson("/api/megafamilia/profiles/{$a->profile}/invite")->json('token');

        $this->travel(16)->minutes();
        $this->postJson('/api/megafamilia/devices/link', ['token' => $token])->assertStatus(410);
    }

    public function test_invitar_sobre_perfil_de_otra_familia_da_404(): void
    {
        $a = $this->crearTenant('A');
        $b = $this->crearTenant('B');
        Sanctum::actingAs($a->user, ['*']);

        $this->postJson("/api/megafamilia/profiles/{$b->profile}/invite")->assertNotFound();
    }
}
