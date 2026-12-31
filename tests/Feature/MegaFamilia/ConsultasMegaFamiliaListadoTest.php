<?php

namespace Tests\Feature\MegaFamilia;

use App\Models\User;
use App\Modules\Addons\MegaFamilia\Controllers\PerfilesController;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\CreatesApplication;

/**
 * #4485: el listado de perfiles de MegaFamilia (API del padre y `PerfilesController::data`)
 * no debe hacer más consultas cuando hay más perfiles (sin N+1). Datos inventados,
 * revertidos por DatabaseTransactions.
 *
 *   php artisan test tests/Feature/MegaFamilia/ConsultasMegaFamiliaListadoTest.php
 */
class ConsultasMegaFamiliaListadoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private int $accountId;
    private int $clientIspId;
    private int $perfiles = 0;

    private function crearFamilia(): User
    {
        $sufijo = uniqid();
        $userId = DB::table('users')->insertGetId([
            'name' => 'Consultas Test ' . $sufijo, 'login_user' => 'cons_' . $sufijo,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $usuarioBase = DB::table('users')->min('id');
        $this->clientIspId = DB::table('clients')->insertGetId([
            'created_by' => $usuarioBase, 'updated_by' => $usuarioBase,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $planId = DB::table('parental_plans')->insertGetId([
            'name' => 'Plan Cons ' . $sufijo, 'slug' => 'cons-' . $sufijo,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->accountId = DB::table('parental_accounts')->insertGetId([
            'user_id' => $userId, 'client_isp_id' => $this->clientIspId, 'plan_id' => $planId,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::find($userId);
    }

    private function agregarPerfiles(int $n): void
    {
        for ($i = 0; $i < $n; $i++) {
            $pid = DB::table('parental_profiles')->insertGetId([
                'client_isp_id' => $this->clientIspId, 'account_id' => $this->accountId,
                'name' => 'Hijo ' . (++$this->perfiles), 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('parental_devices')->insert([
                'client_isp_id' => $this->clientIspId, 'profile_id' => $pid, 'account_id' => $this->accountId,
                'name' => 'Tel ' . $this->perfiles, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function medir(callable $fn): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $fn();
        $q = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $q;
    }

    public function test_listado_api_no_crece_en_consultas_con_los_perfiles(): void
    {
        $user = $this->crearFamilia();
        Sanctum::actingAs($user, ['*']);

        $this->agregarPerfiles(1);
        $this->getJson('/api/megafamilia/profiles')->assertOk(); // calienta cachés
        $qUno = $this->medir(fn () => $this->getJson('/api/megafamilia/profiles')->assertOk());

        $this->agregarPerfiles(29);
        $qTreinta = $this->medir(function () {
            $res = $this->getJson('/api/megafamilia/profiles')->assertOk();
            $this->assertCount(30, $res->json());
        });

        fwrite(STDERR, "\n[#4485] API /profiles: 1 perfil={$qUno} consultas, 30 perfiles={$qTreinta}\n");
        $this->assertLessThanOrEqual($qUno + 2, $qTreinta, "N+1: $qUno consultas con 1 perfil, $qTreinta con 30");
    }

    public function test_data_de_perfiles_no_crece_en_consultas_con_los_perfiles(): void
    {
        $user = $this->crearFamilia();
        $this->actingAs($user);
        $ctrl = app(PerfilesController::class);

        $this->agregarPerfiles(1);
        $ctrl->data();
        $qUno = $this->medir(fn () => $ctrl->data());

        $this->agregarPerfiles(29);
        $qTreinta = $this->medir(function () use ($ctrl) {
            $this->assertCount(30, $ctrl->data()->getData(true)['profiles']);
        });

        fwrite(STDERR, "\n[#4485] PerfilesController::data: 1 perfil={$qUno} consultas, 30 perfiles={$qTreinta}\n");
        $this->assertLessThanOrEqual($qUno + 2, $qTreinta, "N+1: $qUno consultas con 1 perfil, $qTreinta con 30");
    }
}
