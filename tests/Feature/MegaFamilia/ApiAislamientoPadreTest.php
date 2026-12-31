<?php

namespace Tests\Feature\MegaFamilia;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\CreatesApplication;

/**
 * Aislamiento entre familias de la API del padre (/api/megafamilia/*) en los
 * endpoints que ApiIdorTest no cubre: perfiles, dispositivos, tareas, ubicación,
 * geocercas, invitación, FCM y solicitudes pendientes. Un id ajeno da 404; el
 * dueño recibe 200/201. Datos inventados, revertidos por DatabaseTransactions.
 *
 *   php artisan test tests/Feature/MegaFamilia/ApiAislamientoPadreTest.php
 */
class ApiAislamientoPadreTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function crearTenant(string $sufijo): object
    {
        $userId = DB::table('users')->insertGetId([
            'name'       => 'Aislamiento Test ' . $sufijo,
            'login_user' => 'aisl_' . $sufijo . '_' . uniqid(),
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
            'name' => 'Plan Aisl ' . $sufijo, 'slug' => 'aisl-' . $sufijo . '-' . uniqid(),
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

        $taskId = DB::table('parental_tasks')->insertGetId([
            'client_isp_id' => $clientIspId,
            'profile_id' => $profileId,
            'title'      => 'Tarea ' . $sufijo,
            'status'     => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $requestId = DB::table('parental_requests')->insertGetId([
            'client_isp_id' => $clientIspId,
            'profile_id' => $profileId,
            'type'       => 'time_extra',
            'status'     => 'pending',
            'expires_at' => now()->addHour(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $geofenceId = DB::table('parental_geofences')->insertGetId([
            'profile_id' => $profileId,
            'client_isp_id' => $clientIspId,
            'name'       => 'Casa ' . $sufijo,
            'lat'        => 19.4326,
            'lng'        => -99.1332,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return (object) [
            'geofence' => $geofenceId,
            'user'    => User::find($userId),
            'profile' => $profileId,
            'device'  => $deviceId,
            'task'    => $taskId,
            'request' => $requestId,
        ];
    }

    private function actuarComo(object $t): void
    {
        Sanctum::actingAs($t->user, ['*']);
    }

    /** @return array{0: object, 1: object} */
    private function familias(): array
    {
        $a = $this->crearTenant('A');
        $b = $this->crearTenant('B');
        $this->actuarComo($a);
        return [$a, $b];
    }

    public function test_listado_de_perfiles_solo_trae_los_propios(): void
    {
        [$a, $b] = $this->familias();
        $res = $this->getJson('/api/megafamilia/profiles')->assertOk();
        $ids = collect($res->json())->pluck('id')->all();
        $this->assertContains($a->profile, $ids);
        $this->assertNotContains($b->profile, $ids);
    }

    public function test_lecturas_de_perfil_ajeno_dan_404(): void
    {
        [, $b] = $this->familias();
        foreach (['', '/devices', '/tasks', '/location', '/geofences'] as $sufijo) {
            $this->getJson("/api/megafamilia/profiles/{$b->profile}{$sufijo}")->assertNotFound();
        }
    }

    public function test_dueno_lee_su_perfil(): void
    {
        [$a] = $this->familias();
        foreach (['', '/devices', '/tasks', '/geofences'] as $sufijo) {
            $this->getJson("/api/megafamilia/profiles/{$a->profile}{$sufijo}")->assertOk();
        }
    }

    public function test_geocercas_ajenas_no_se_crean_ni_editan_ni_borran(): void
    {
        [, $b] = $this->familias();
        $datos = ['name' => 'X', 'lat' => 19.4, 'lng' => -99.1, 'radius_meters' => 100];

        $this->postJson("/api/megafamilia/profiles/{$b->profile}/geofences", $datos)->assertNotFound();
        $this->putJson("/api/megafamilia/geofences/{$b->geofence}", ['name' => 'Hackeada'])->assertNotFound();
        $this->deleteJson("/api/megafamilia/geofences/{$b->geofence}")->assertNotFound();

        $this->assertSame(1, DB::table('parental_geofences')->where('profile_id', $b->profile)->count());
        $this->assertSame('Casa B', DB::table('parental_geofences')->where('id', $b->geofence)->value('name'));
    }

    public function test_dueno_crea_edita_y_borra_su_geocerca(): void
    {
        [$a] = $this->familias();
        $datos = ['name' => 'Escuela', 'lat' => 19.4, 'lng' => -99.1, 'radius_meters' => 100];

        $this->postJson("/api/megafamilia/profiles/{$a->profile}/geofences", $datos)->assertCreated();
        $this->putJson("/api/megafamilia/geofences/{$a->geofence}", ['name' => 'Nueva'])->assertOk();
        $this->deleteJson("/api/megafamilia/geofences/{$a->geofence}")->assertOk();
    }

    public function test_invitar_dispositivo_a_perfil_ajeno_da_404_y_no_crea_nada(): void
    {
        [$a, $b] = $this->familias();
        $antes = DB::table('parental_devices')->count();

        $this->postJson("/api/megafamilia/profiles/{$b->profile}/invite")->assertNotFound();
        $this->assertSame($antes, DB::table('parental_devices')->count());

        $this->postJson("/api/megafamilia/profiles/{$a->profile}/invite")->assertCreated();
        $this->assertSame($antes + 1, DB::table('parental_devices')->count());
    }

    public function test_fcm_de_dispositivo_ajeno_da_404_y_el_dueno_si_puede(): void
    {
        [$a, $b] = $this->familias();

        $this->putJson("/api/megafamilia/devices/{$b->device}/fcm-token", ['fcm_token' => 'tok-ajeno'])->assertNotFound();
        $this->assertNull(DB::table('parental_devices')->where('id', $b->device)->value('fcm_token'));

        $this->putJson("/api/megafamilia/devices/{$a->device}/fcm-token", ['fcm_token' => 'tok-propio'])->assertOk();
        $this->assertSame('tok-propio', DB::table('parental_devices')->where('id', $a->device)->value('fcm_token'));
    }

    public function test_solicitudes_pendientes_no_incluyen_las_de_otra_familia(): void
    {
        [$a, $b] = $this->familias();
        $ids = collect($this->getJson('/api/megafamilia/requests/pending')->assertOk()->json())->pluck('id')->all();
        $this->assertContains($a->request, $ids);
        $this->assertNotContains($b->request, $ids);
    }
}
