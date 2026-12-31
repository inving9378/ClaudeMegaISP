<?php

namespace Tests\Feature\MegaFamilia;

use App\Models\User;
use App\Modules\Addons\PortalCliente\Support\MegaFamiliaBalance;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\CreatesApplication;

/**
 * Item #3601: tareas del portal (asignaciones) visibles y completables por perfil desde la API.
 *   php artisan test tests/Feature/MegaFamilia/TareasAsignadasApiTest.php
 */
class TareasAsignadasApiTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function familia(string $s, int $hijos = 2): array
    {
        $userId = DB::table('users')->insertGetId([
            'name' => 'Asig ' . $s, 'login_user' => 'asig_' . $s . '_' . uniqid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $base = DB::table('users')->min('id');
        $ispId = DB::table('clients')->insertGetId([
            'created_by' => $base, 'updated_by' => $base, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $planId = DB::table('parental_plans')->insertGetId([
            'name' => 'Plan ' . $s, 'slug' => 'asig-' . $s . '-' . uniqid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $accountId = DB::table('parental_accounts')->insertGetId([
            'user_id' => $userId, 'client_isp_id' => $ispId, 'plan_id' => $planId,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $perfiles = [];
        for ($i = 1; $i <= $hijos; $i++) {
            $perfiles[] = DB::table('parental_profiles')->insertGetId([
                'client_isp_id' => $ispId, 'account_id' => $accountId, 'name' => "Hijo $s$i",
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        return ['user' => User::find($userId), 'account' => $accountId, 'isp' => $ispId, 'perfiles' => $perfiles];
    }

    private function tareaCadaUno(array $f, int $puntos = 10): array
    {
        $taskId = DB::table('parental_tasks')->insertGetId([
            'client_isp_id' => $f['isp'], 'account_id' => $f['account'], 'profile_id' => $f['perfiles'][0],
            'title' => 'Tarea portal', 'points' => $puntos, 'assignment_type' => 'cada_uno',
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($f['perfiles'] as $pid) {
            DB::table('parental_task_assignments')->insert([
                'task_id' => $taskId, 'profile_id' => $pid, 'account_id' => $f['account'],
                'client_isp_id' => $f['isp'], 'status' => 'pending',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        return [$taskId];
    }

    public function test_cada_hijo_ve_la_tarea_y_completa_la_suya(): void
    {
        $f = $this->familia('A');
        [$taskId] = $this->tareaCadaUno($f, 10);
        [$h1, $h2] = $f['perfiles'];
        Sanctum::actingAs($f['user']);

        $r = $this->getJson("/api/megafamilia/profiles/$h2/tasks")->assertOk();
        $this->assertSame([$taskId], collect($r->json())->pluck('id')->all());
        $this->assertSame('pending', $r->json()[0]['status']);
        $this->assertNotNull($r->json()[0]['assignment_id']);
        $this->assertSame(10, $r->json()[0]['rewardPoints']);

        // Sin profile_id con 2 pendientes → 422.
        $this->postJson("/api/megafamilia/tasks/$taskId/complete")
            ->assertStatus(422)->assertJson(['code' => 'profile_id_requerido']);

        $this->postJson("/api/megafamilia/tasks/$taskId/complete", ['profile_id' => $h2])->assertOk();
        $this->assertSame(10, MegaFamiliaBalance::forProfile($h2));
        $this->assertSame(0, MegaFamiliaBalance::forProfile($h1));
        $this->assertSame('pending', DB::table('parental_tasks')->where('id', $taskId)->value('status'));
        $this->assertSame('completed', $this->getJson("/api/megafamilia/profiles/$h2/tasks")->json()[0]['status']);
        $this->assertSame('pending', $this->getJson("/api/megafamilia/profiles/$h1/tasks")->json()[0]['status']);

        $this->postJson("/api/megafamilia/tasks/$taskId/complete", ['profile_id' => $h1])->assertOk();
        $this->assertSame('completed', DB::table('parental_tasks')->where('id', $taskId)->value('status'));
    }

    public function test_perfil_sin_asignacion_o_ajeno_da_404(): void
    {
        $f = $this->familia('B', 2);
        $otra = $this->familia('C', 1);
        [$taskId] = $this->tareaCadaUno(['perfiles' => [$f['perfiles'][0]]] + $f);
        Sanctum::actingAs($f['user']);

        $this->postJson("/api/megafamilia/tasks/$taskId/complete", ['profile_id' => $f['perfiles'][1]])->assertNotFound();
        $this->postJson("/api/megafamilia/tasks/$taskId/complete", ['profile_id' => $otra['perfiles'][0]])->assertNotFound();
        $this->getJson('/api/megafamilia/profiles/' . $otra['perfiles'][0] . '/tasks')->assertNotFound();

        // Una sola pendiente: sin profile_id completa esa.
        $this->postJson("/api/megafamilia/tasks/$taskId/complete")->assertOk();
        $this->assertSame(10, MegaFamiliaBalance::forProfile($f['perfiles'][0]));
    }

    public function test_tarea_legacy_sigue_igual(): void
    {
        $f = $this->familia('D', 1);
        $taskId = DB::table('parental_tasks')->insertGetId([
            'client_isp_id' => $f['isp'], 'profile_id' => $f['perfiles'][0], 'title' => 'Legacy',
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        Sanctum::actingAs($f['user']);

        $this->assertSame([$taskId], collect($this->getJson('/api/megafamilia/profiles/' . $f['perfiles'][0] . '/tasks')->json())->pluck('id')->all());
        $this->postJson("/api/megafamilia/tasks/$taskId/complete")->assertOk();
        $this->assertSame('completed', DB::table('parental_tasks')->where('id', $taskId)->value('status'));
    }
}
