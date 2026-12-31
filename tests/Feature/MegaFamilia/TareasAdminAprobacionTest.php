<?php

namespace Tests\Feature\MegaFamilia;

use App\Models\User;
use App\Modules\Addons\MegaFamilia\Services\FcmService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Tests\CreatesApplication;

/**
 * Item #3605: aprobar/rechazar una tarea solo desde pending|completed;
 * una segunda resolución devuelve 409 sin duplicar recompensa.
 * Correr por nombre: php artisan test tests/Feature/MegaFamilia/TareasAdminAprobacionTest.php
 */
class TareasAdminAprobacionTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function crearTarea(string $status = 'pending'): array
    {
        $uid = uniqid();
        $userId = DB::table('users')->insertGetId([
            'name' => 'Aprob Test', 'login_user' => 'aprob_' . $uid,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $base = DB::table('users')->min('id');
        $clientIspId = DB::table('clients')->insertGetId([
            'created_by' => $base, 'updated_by' => $base,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $planId = DB::table('parental_plans')->insertGetId([
            'name' => 'Plan ' . $uid, 'slug' => 'aprob-' . $uid,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $accountId = DB::table('parental_accounts')->insertGetId([
            'user_id' => $userId, 'client_isp_id' => $clientIspId, 'plan_id' => $planId,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $profileId = DB::table('parental_profiles')->insertGetId([
            'client_isp_id' => $clientIspId, 'account_id' => $accountId,
            'name' => 'Hijo ' . $uid, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $taskId = DB::table('parental_tasks')->insertGetId([
            'client_isp_id' => $clientIspId, 'profile_id' => $profileId,
            'title' => 'Tarea ' . $uid, 'status' => $status,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return [User::find($userId), $taskId];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->mock(FcmService::class);
    }

    public function test_segunda_aprobacion_devuelve_409_y_una_sola_recompensa(): void
    {
        [$user, $taskId] = $this->crearTarea('completed');
        $this->actingAs($user);

        $this->postJson("/megafamilia/tareas/{$taskId}/approve")->assertStatus(200)->assertJson(['success' => true]);
        $this->postJson("/megafamilia/tareas/{$taskId}/approve")
            ->assertStatus(409)
            ->assertJson(['success' => false, 'message' => 'La tarea ya fue aprobada o rechazada.']);

        $this->assertSame(1, DB::table('parental_rewards')->where('source_task_id', $taskId)->count());
    }

    public function test_rechazar_tarea_aprobada_devuelve_409(): void
    {
        [$user, $taskId] = $this->crearTarea('pending');
        $this->actingAs($user);

        $this->postJson("/megafamilia/tareas/{$taskId}/approve")->assertStatus(200);
        $this->postJson("/megafamilia/tareas/{$taskId}/reject", ['reason' => 'x'])->assertStatus(409);

        $this->assertSame('approved', DB::table('parental_tasks')->where('id', $taskId)->value('status'));
    }

    public function test_flujo_normal_de_rechazo_y_no_se_puede_aprobar_despues(): void
    {
        [$user, $taskId] = $this->crearTarea('pending');
        $this->actingAs($user);

        $this->postJson("/megafamilia/tareas/{$taskId}/reject", ['reason' => 'falta'])->assertStatus(200);
        $this->postJson("/megafamilia/tareas/{$taskId}/approve")->assertStatus(409);

        $this->assertSame(0, DB::table('parental_rewards')->where('source_task_id', $taskId)->count());
    }
}
