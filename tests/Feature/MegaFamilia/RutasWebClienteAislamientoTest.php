<?php

namespace Tests\Feature\MegaFamilia;

use App\Models\User;
use App\Modules\Addons\MegaFamilia\Services\FcmService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Tests\CreatesApplication;

/**
 * Aislamiento entre familias de las rutas web «solo auth» de /megafamilia
 * (perfiles, tareas y reportes). Un usuario con cuenta A no toca lo de B, y un
 * usuario de personal sin cuenta ni megafamilia_admin recibe 403. Datos
 * inventados, revertidos por DatabaseTransactions.
 *
 *   php artisan test tests/Feature/MegaFamilia/RutasWebClienteAislamientoTest.php
 */
class RutasWebClienteAislamientoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        // Que ningún push salga a la red.
        $this->mock(FcmService::class)->shouldIgnoreMissing();
    }

    private function crearUsuario(string $sufijo): User
    {
        $id = DB::table('users')->insertGetId([
            'name'       => 'Web Aisl ' . $sufijo,
            'login_user' => 'webaisl_' . $sufijo . '_' . uniqid(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        return User::find($id);
    }

    private function crearTenant(string $sufijo): object
    {
        $user = $this->crearUsuario($sufijo);

        $usuarioBase = DB::table('users')->min('id');
        $clientIspId = DB::table('clients')->insertGetId([
            'created_by' => $usuarioBase, 'updated_by' => $usuarioBase,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $planId = DB::table('parental_plans')->insertGetId([
            'name' => 'Plan WebAisl ' . $sufijo, 'slug' => 'webaisl-' . $sufijo . '-' . uniqid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $accountId = DB::table('parental_accounts')->insertGetId([
            'user_id' => $user->id, 'client_isp_id' => $clientIspId, 'plan_id' => $planId,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $profileId = DB::table('parental_profiles')->insertGetId([
            'client_isp_id' => $clientIspId, 'account_id' => $accountId,
            'name' => 'Hijo ' . $sufijo, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $taskId = DB::table('parental_tasks')->insertGetId([
            'client_isp_id' => $clientIspId, 'profile_id' => $profileId,
            'title' => 'Tarea ' . $sufijo, 'status' => 'pending',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return (object) ['user' => $user, 'profile' => $profileId, 'task' => $taskId];
    }

    /** @return array{0: object, 1: object} */
    private function familias(): array
    {
        $a = $this->crearTenant('A');
        $b = $this->crearTenant('B');
        $this->actingAs($a->user);
        return [$a, $b];
    }

    public function test_perfil_ajeno_da_403_y_queda_intacto(): void
    {
        [, $b] = $this->familias();

        $this->getJson("/megafamilia/perfiles/{$b->profile}")->assertForbidden();
        $this->putJson("/megafamilia/perfiles/{$b->profile}", ['name' => 'Hackeado'])->assertForbidden();
        $this->deleteJson("/megafamilia/perfiles/{$b->profile}")->assertForbidden();

        $fila = DB::table('parental_profiles')->where('id', $b->profile)->first();
        $this->assertNotNull($fila);
        $this->assertSame('Hijo B', $fila->name);
        $this->assertNull($fila->deleted_at ?? null);
    }

    public function test_listado_de_perfiles_solo_trae_los_propios(): void
    {
        [$a, $b] = $this->familias();
        $ids = collect($this->getJson('/megafamilia/perfiles/data')->assertOk()->json('profiles'))->pluck('id')->all();
        $this->assertContains($a->profile, $ids);
        $this->assertNotContains($b->profile, $ids);
    }

    public function test_tareas_y_reportes_de_perfil_ajeno_dan_403(): void
    {
        [, $b] = $this->familias();
        $this->getJson("/megafamilia/tareas/data?profile_id={$b->profile}")->assertForbidden();
        $this->getJson("/megafamilia/reportes/data?profile_id={$b->profile}")->assertForbidden();
    }

    public function test_aprobar_tarea_ajena_da_403_sin_crear_recompensa(): void
    {
        [, $b] = $this->familias();
        $this->postJson("/megafamilia/tareas/{$b->task}/approve")->assertForbidden();

        $this->assertSame(0, DB::table('parental_rewards')->where('source_task_id', $b->task)->count());
        $this->assertSame('pending', DB::table('parental_tasks')->where('id', $b->task)->value('status'));
    }

    public function test_personal_sin_cuenta_ni_admin_recibe_403(): void
    {
        $this->crearTenant('B');
        $this->actingAs($this->crearUsuario('staff'));

        $this->getJson('/megafamilia/perfiles/data')->assertForbidden();
        $this->getJson('/megafamilia/tareas/data')->assertForbidden();
    }
}
