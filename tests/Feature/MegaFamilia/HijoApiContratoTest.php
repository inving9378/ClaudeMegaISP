<?php

namespace Tests\Feature\MegaFamilia;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\CreatesApplication;

/**
 * Contrato de los endpoints /hijo/* de MegaFamilia (los consume la app, useHijoStore.ts):
 * aislamiento entre familias y forma del JSON. Familias de un solo hijo.
 *
 *   php artisan test tests/Feature/MegaFamilia/HijoApiContratoTest.php
 */
class HijoApiContratoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function crearFamilia(string $s): object
    {
        $userId = DB::table('users')->insertGetId([
            'name' => 'Hijo Test ' . $s, 'login_user' => 'hijo_' . $s . '_' . uniqid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $base = DB::table('users')->min('id');
        $ispId = DB::table('clients')->insertGetId([
            'created_by' => $base, 'updated_by' => $base, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $planId = DB::table('parental_plans')->insertGetId([
            'name' => 'Plan ' . $s, 'slug' => 'hijo-' . $s . '-' . uniqid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $accountId = DB::table('parental_accounts')->insertGetId([
            'user_id' => $userId, 'client_isp_id' => $ispId, 'plan_id' => $planId,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $profileId = DB::table('parental_profiles')->insertGetId([
            'client_isp_id' => $ispId, 'account_id' => $accountId, 'name' => 'Hijo ' . $s,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $deviceId = DB::table('parental_devices')->insertGetId([
            'client_isp_id' => $ispId, 'profile_id' => $profileId, 'account_id' => $accountId,
            'name' => 'Tel ' . $s, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $taskId = DB::table('parental_tasks')->insertGetId([
            'client_isp_id' => $ispId, 'profile_id' => $profileId, 'title' => 'Tarea ' . $s,
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $rewardId = DB::table('parental_rewards')->insertGetId([
            'client_isp_id' => $ispId, 'profile_id' => $profileId, 'type' => 'points', 'value' => 15,
            'detail' => 'Logro ' . $s, 'granted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $bloqueadaId = DB::table('parental_app_blocks')->insertGetId([
            'client_isp_id' => $ispId, 'profile_id' => $profileId, 'package_name' => 'com.test.' . $s . '.juego',
            'app_name' => 'Juego ' . $s, 'category' => 'games', 'blocked' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('parental_app_blocks')->insert([
            'client_isp_id' => $ispId, 'profile_id' => $profileId, 'package_name' => 'com.test.' . $s . '.libre',
            'app_name' => 'Libre ' . $s, 'category' => 'edu', 'blocked' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return (object) [
            'user' => User::find($userId), 'profile' => $profileId, 'device' => $deviceId,
            'task' => $taskId, 'reward' => $rewardId, 'block' => $bloqueadaId, 's' => $s,
        ];
    }

    private function comoHijo(object $f): void
    {
        Sanctum::actingAs($f->user, ['hijo', 'device:' . $f->device]);
    }

    public function test_tareas_solo_de_la_familia_a_con_su_forma(): void
    {
        $a = $this->crearFamilia('A');
        $b = $this->crearFamilia('B');
        $this->comoHijo($a);

        $r = $this->getJson('/api/megafamilia/hijo/tareas')->assertOk();
        $this->assertSame([$a->task], collect($r->json())->pluck('id')->all());
        $this->assertEqualsCanonicalizing(
            ['id', 'title', 'description', 'reward_type', 'reward_value', 'reward_detail', 'points', 'status'],
            array_keys($r->json()[0])
        );
        $this->assertNotContains($b->task, collect($r->json())->pluck('id')->all());
    }

    public function test_logros_solo_de_la_familia_a_con_su_forma(): void
    {
        $a = $this->crearFamilia('A');
        $this->crearFamilia('B');
        $this->comoHijo($a);

        $r = $this->getJson('/api/megafamilia/hijo/logros')->assertOk();
        $this->assertCount(1, $r->json());
        $this->assertSame([$a->reward], collect($r->json())->pluck('id')->all());
        $this->assertEqualsCanonicalizing(
            ['id', 'name', 'description', 'pointsGranted', 'obtainedAt'], array_keys($r->json()[0])
        );
        $this->assertSame('Logro A', $r->json()[0]['name']);
        $this->assertSame(15, $r->json()[0]['pointsGranted']);
    }

    public function test_apps_permitidas_solo_bloqueadas_de_la_familia_a(): void
    {
        $a = $this->crearFamilia('A');
        $this->crearFamilia('B');
        $this->comoHijo($a);

        $r = $this->getJson('/api/megafamilia/hijo/apps-permitidas')->assertOk();
        $this->assertCount(1, $r->json());
        $this->assertEqualsCanonicalizing(['id', 'name', 'packageName', 'category'], array_keys($r->json()[0]));
        $this->assertSame($a->block, $r->json()[0]['id']);
        $this->assertSame('com.test.A.juego', $r->json()[0]['packageName']);
    }

    public function test_solicitud_crea_pending_en_el_perfil_de_a(): void
    {
        $a = $this->crearFamilia('A');
        $b = $this->crearFamilia('B');
        $this->comoHijo($a);

        $this->postJson('/api/megafamilia/hijo/solicitudes', ['type' => 'time_extra', 'message' => 'Un rato más'])
            ->assertStatus(201)
            ->assertJsonPath('status', 'pending')
            ->assertJsonPath('profile_id', $a->profile);

        $this->assertSame(1, DB::table('parental_requests')->where('profile_id', $a->profile)->where('status', 'pending')->count());
        $this->assertSame(0, DB::table('parental_requests')->where('profile_id', $b->profile)->count());
    }

    public function test_usuario_sin_cuenta_recibe_vacio_y_404(): void
    {
        $userId = DB::table('users')->insertGetId([
            'name' => 'Sin cuenta', 'login_user' => 'sincuenta_' . uniqid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        Sanctum::actingAs(User::find($userId), ['hijo']);

        foreach (['tareas', 'logros', 'apps-permitidas'] as $ruta) {
            $this->getJson("/api/megafamilia/hijo/$ruta")->assertOk()->assertExactJson([]);
        }
        $this->postJson('/api/megafamilia/hijo/solicitudes', ['type' => 'time_extra'])->assertStatus(404);
    }
}
