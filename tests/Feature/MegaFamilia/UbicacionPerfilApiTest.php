<?php

namespace Tests\Feature\MegaFamilia;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\CreatesApplication;

/**
 * GET /api/megafamilia/profiles/{id}/location: último punto por dispositivo.
 * Datos inventados creados por la propia prueba (DatabaseTransactions, sin migrate:fresh).
 * Correr solo este archivo, por nombre, contra megaisp_test.
 */
class UbicacionPerfilApiTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function crearTenant(string $sufijo): object
    {
        $userId = DB::table('users')->insertGetId([
            'name'       => 'Ubic Test ' . $sufijo,
            'login_user' => 'ubic_' . $sufijo . '_' . uniqid(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // parental_accounts.client_isp_id es NOT NULL con FK a clients
        $usuarioBase = DB::table('users')->min('id');
        $clientIspId = DB::table('clients')->insertGetId([
            'created_by' => $usuarioBase, 'updated_by' => $usuarioBase,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // plan_id tiene FK a parental_plans: no se asume que exista el plan 1
        $planId = DB::table('parental_plans')->insertGetId([
            'name' => 'Plan Ubic ' . $sufijo, 'slug' => 'ubic-' . $sufijo . '-' . uniqid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $accountId = DB::table('parental_accounts')->insertGetId([
            'user_id'    => $userId,
            'client_isp_id' => $clientIspId,
            'plan_id'    => $planId,
            'status'     => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $profileId = DB::table('parental_profiles')->insertGetId([
            'client_isp_id' => $clientIspId,
            'account_id' => $accountId,
            'name'       => 'Hijo ' . $sufijo,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $deviceId = DB::table('parental_devices')->insertGetId([
            'client_isp_id' => $clientIspId,
            'profile_id' => $profileId,
            'account_id' => $accountId,
            'name'       => 'Telefono ' . $sufijo,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return (object) [
            'user'    => User::find($userId),
            'profile' => $profileId,
            'device'  => $deviceId,
            'account' => $accountId,
            'client'  => $clientIspId,
        ];
    }

    private function ubicacion(int $deviceId, int $cid, float $lat, string $hace): int
    {
        return DB::table('parental_locations')->insertGetId([
            'device_id' => $deviceId, 'client_isp_id' => $cid, 'lat' => $lat, 'lng' => -99.1,
            'recorded_at' => now()->sub($hace),
        ]);
    }

    public function test_devuelve_el_ultimo_punto_de_cada_dispositivo(): void
    {
        $a = $this->crearTenant('A');
        $dev2 = DB::table('parental_devices')->insertGetId([
            'client_isp_id' => $a->client, 'profile_id' => $a->profile, 'account_id' => $a->account,
            'name' => 'Tablet A', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->ubicacion($a->device, $a->client, 19.1, '3 minutes');
        $this->ubicacion($a->device, $a->client, 19.2, '2 minutes');
        $ultimo1 = $this->ubicacion($a->device, $a->client, 19.3, '1 minute');
        $ultimo2 = $this->ubicacion($dev2, $a->client, 20.0, '2 days');
        Sanctum::actingAs($a->user, ['*']);

        $r = $this->getJson("/api/megafamilia/profiles/{$a->profile}/location")->assertStatus(200);
        $r->assertJsonCount(2);
        $this->assertEqualsCanonicalizing([$ultimo1, $ultimo2], collect($r->json())->pluck('id')->all());
    }

    public function test_perfil_sin_dispositivos_devuelve_arreglo_vacio(): void
    {
        $a = $this->crearTenant('A');
        DB::table('parental_devices')->where('profile_id', $a->profile)->delete();
        Sanctum::actingAs($a->user, ['*']);

        $this->getJson("/api/megafamilia/profiles/{$a->profile}/location")->assertStatus(200)->assertExactJson([]);
    }

    public function test_perfil_ajeno_devuelve_404(): void
    {
        $a = $this->crearTenant('A');
        $b = $this->crearTenant('B');
        Sanctum::actingAs($a->user, ['*']);

        $this->getJson("/api/megafamilia/profiles/{$b->profile}/location")->assertStatus(404);
    }
}
