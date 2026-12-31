<?php

namespace Tests\Feature\MegaFamilia;

use App\Models\User;
use App\Modules\Addons\MegaFamilia\Services\FcmService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Tests\CreatesApplication;

/**
 * Item #3604: responder solo solicitudes pendientes, canjes solo en el portal y
 * sin «Marcar todas leídas». Correr por nombre:
 * php artisan test tests/Feature/MegaFamilia/RespuestaSolicitudesTest.php
 */
class RespuestaSolicitudesTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function crearSolicitud(string $type = 'time_extra', string $status = 'pending'): array
    {
        $uid = uniqid();
        $userId = DB::table('users')->insertGetId([
            'name' => 'Resp Test', 'login_user' => 'resp_' . $uid,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $base = DB::table('users')->min('id');
        $clientIspId = DB::table('clients')->insertGetId([
            'created_by' => $base, 'updated_by' => $base,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $planId = DB::table('parental_plans')->insertGetId([
            'name' => 'Plan ' . $uid, 'slug' => 'resp-' . $uid,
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
        $reqId = DB::table('parental_requests')->insertGetId([
            'client_isp_id' => $clientIspId, 'profile_id' => $profileId, 'type' => $type, 'status' => $status,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $user = User::find($userId);
        Permission::findOrCreate('megafamilia_support', 'web');
        $user->givePermissionTo('megafamilia_support');

        return [$user, $reqId];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->mock(FcmService::class)->shouldIgnoreMissing();
    }

    public function test_panel_no_responde_una_solicitud_ya_respondida(): void
    {
        [$user, $id] = $this->crearSolicitud('time_extra');
        $this->actingAs($user);

        $this->postJson("/megafamilia/solicitudes/{$id}/approve")->assertStatus(200);
        $this->postJson("/megafamilia/solicitudes/{$id}/reject")
            ->assertStatus(409)->assertJson(['success' => false, 'code' => 'ya_respondida']);
        $this->postJson("/megafamilia/solicitudes/{$id}/approve")->assertStatus(409);
        $this->assertSame('approved', DB::table('parental_requests')->where('id', $id)->value('status'));
    }

    public function test_panel_rechaza_canjes_con_422(): void
    {
        [$user, $id] = $this->crearSolicitud('redemption');
        $this->actingAs($user);

        $this->postJson("/megafamilia/solicitudes/{$id}/approve")
            ->assertStatus(422)->assertJson(['code' => 'canje_en_portal']);
        $this->postJson("/megafamilia/solicitudes/{$id}/reject")
            ->assertStatus(422)->assertJson(['code' => 'canje_en_portal']);
        $this->assertSame('pending', DB::table('parental_requests')->where('id', $id)->value('status'));
    }

    public function test_api_respond_solo_pendientes_y_sin_canjes(): void
    {
        [$user, $id] = $this->crearSolicitud('time_extra');
        $this->actingAs($user);
        $url = "/api/megafamilia/requests/{$id}/respond";

        $this->postJson($url, ['status' => 'approved'])->assertStatus(200);
        $this->postJson($url, ['status' => 'rejected'])
            ->assertStatus(409)->assertJson(['code' => 'ya_respondida']);

        [$user2, $id2] = $this->crearSolicitud('redemption');
        $this->actingAs($user2);
        $this->postJson("/api/megafamilia/requests/{$id2}/respond", ['status' => 'approved'])
            ->assertStatus(422)->assertJson(['code' => 'canje_en_portal']);
        $this->assertSame('pending', DB::table('parental_requests')->where('id', $id2)->value('status'));
    }

    public function test_ruta_bulk_read_ya_no_existe(): void
    {
        $this->assertNull(collect(Route::getRoutes()->getRoutes())
            ->first(fn ($r) => str_contains($r->uri(), 'solicitudes/bulk-read')));
    }
}
