<?php

namespace Tests\Feature\MegaFamilia;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\CreatesApplication;

/**
 * GET/PUT /api/megafamilia/profiles/{id}/apps (item #703). Datos inventados,
 * DatabaseTransactions. Correr solo este archivo, por nombre, contra megaisp_test.
 */
class AppsPermitidasPadreApiTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function crearTenant(string $sufijo): object
    {
        $userId = DB::table('users')->insertGetId([
            'name' => 'Apps Test ' . $sufijo, 'login_user' => 'apps_' . $sufijo . '_' . uniqid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $base = DB::table('users')->min('id');
        $cid = DB::table('clients')->insertGetId([
            'created_by' => $base, 'updated_by' => $base, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $planId = DB::table('parental_plans')->insertGetId([
            'name' => 'Plan Apps ' . $sufijo, 'slug' => 'apps-' . $sufijo . '-' . uniqid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $accountId = DB::table('parental_accounts')->insertGetId([
            'user_id' => $userId, 'client_isp_id' => $cid, 'plan_id' => $planId,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $profileId = DB::table('parental_profiles')->insertGetId([
            'client_isp_id' => $cid, 'account_id' => $accountId, 'name' => 'Hijo ' . $sufijo,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return (object) ['user' => User::find($userId), 'profile' => $profileId];
    }

    public function test_guarda_y_lista_apps_permitidas(): void
    {
        $a = $this->crearTenant('A');
        Sanctum::actingAs($a->user, ['*']);
        $url = "/api/megafamilia/profiles/{$a->profile}/apps";

        $this->putJson($url, ['apps' => [
            ['name' => 'Juego Uno', 'package_name' => 'com.demo.uno', 'allowed' => true],
            ['name' => 'Red Dos', 'package_name' => 'com.demo.dos', 'allowed' => false],
        ]])->assertStatus(200)->assertJsonCount(2);

        // actualizar, sin duplicar
        $this->putJson($url, ['apps' => [
            ['name' => 'Red Dos', 'package_name' => 'com.demo.dos', 'allowed' => true],
        ]])->assertStatus(200)->assertJsonCount(2);

        $r = collect($this->getJson($url)->assertStatus(200)->json())->keyBy('packageName');
        $this->assertTrue($r['com.demo.dos']['allowed']);
        $this->assertTrue($r['com.demo.uno']['allowed']);
    }

    public function test_validacion_exige_package_name(): void
    {
        $a = $this->crearTenant('A');
        Sanctum::actingAs($a->user, ['*']);
        $this->putJson("/api/megafamilia/profiles/{$a->profile}/apps", ['apps' => [['name' => 'X', 'allowed' => true]]])
            ->assertStatus(422);
    }

    public function test_padre_no_ve_ni_cambia_hijos_ajenos(): void
    {
        $a = $this->crearTenant('A');
        $b = $this->crearTenant('B');
        Sanctum::actingAs($a->user, ['*']);

        $this->getJson("/api/megafamilia/profiles/{$b->profile}/apps")->assertStatus(404);
        $this->putJson("/api/megafamilia/profiles/{$b->profile}/apps", ['apps' => [
            ['name' => 'X', 'package_name' => 'com.x', 'allowed' => true],
        ]])->assertStatus(404);
        $this->assertSame(0, DB::table('parental_app_blocks')->where('profile_id', $b->profile)->count());
    }
}
