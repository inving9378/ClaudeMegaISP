<?php

namespace Tests\Feature\MegaFamilia;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\CreatesApplication;

/**
 * La app móvil lee camelCase; la API conserva además las llaves snake_case originales.
 *
 *   php artisan test tests/Feature/MegaFamilia/ContratoAppCamelCaseTest.php
 */
class ContratoAppCamelCaseTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function familia(): array
    {
        $userId = DB::table('users')->insertGetId([
            'name' => 'Padre Camel', 'login_user' => 'camel_' . uniqid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $base = DB::table('users')->min('id');
        $ispId = DB::table('clients')->insertGetId([
            'user_id' => $userId, 'created_by' => $base, 'updated_by' => $base,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $planId = DB::table('parental_plans')->insertGetId([
            'name' => 'Plan Camel', 'slug' => 'camel-' . uniqid(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $accountId = DB::table('parental_accounts')->insertGetId([
            'user_id' => $userId, 'client_isp_id' => $ispId, 'plan_id' => $planId,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $profileId = DB::table('parental_profiles')->insertGetId([
            'client_isp_id' => $ispId, 'account_id' => $accountId, 'name' => 'Hijo Camel',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('parental_devices')->insert([
            'client_isp_id' => $ispId, 'profile_id' => $profileId, 'account_id' => $accountId,
            'name' => 'Tel Camel', 'os' => 'android', 'status' => 'online', 'last_seen_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        Sanctum::actingAs(User::find($userId), ['*']);
        return [$profileId, $ispId];
    }

    public function test_profiles_trae_camel_y_snake(): void
    {
        $this->familia();
        $p = $this->getJson('/api/megafamilia/profiles')->assertOk()->json()[0];
        foreach (['school_level', 'profile_type', 'devices_count', 'schoolLevel', 'profileType', 'devicesCount'] as $k) {
            $this->assertArrayHasKey($k, $p);
        }
        $this->assertSame(1, $p['devicesCount']);
        $this->assertSame($p['devices_count'], $p['devicesCount']);
    }

    public function test_dispositivos_trae_camel_y_columnas_originales(): void
    {
        [$profileId] = $this->familia();
        $d = $this->getJson("/api/megafamilia/profiles/{$profileId}/devices")->assertOk()->json()[0];
        foreach (['os', 'status', 'last_seen_at', 'profile_id', 'profileId', 'platform', 'isOnline', 'lastSeen'] as $k) {
            $this->assertArrayHasKey($k, $d);
        }
        $this->assertSame('android', $d['platform']);
        $this->assertTrue($d['isOnline']);
        $this->assertSame($profileId, $d['profileId']);
        $this->assertNotNull($d['lastSeen']);
    }

    public function test_servicio_con_cliente_trae_camel_y_snake(): void
    {
        $this->familia();
        $s = $this->getJson('/api/megafamilia/servicio')->assertOk()->json();
        foreach ([['plan_name', 'planName'], ['contract_number', 'contractNumber'], ['next_payment_date', 'nextPaymentDate'],
                  ['consumo_gb', 'consumoGb'], ['consumo_limite', 'consumoLimite']] as [$snake, $camel]) {
            $this->assertArrayHasKey($snake, $s);
            $this->assertArrayHasKey($camel, $s);
            $this->assertSame($s[$snake], $s[$camel]);
        }
        $this->assertStringStartsWith('MGI-', $s['contractNumber']);
    }

    public function test_servicio_sin_cliente_trae_camel_y_snake(): void
    {
        $userId = DB::table('users')->insertGetId([
            'name' => 'Sin Cliente', 'login_user' => 'camel_sc_' . uniqid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        Sanctum::actingAs(User::find($userId), ['*']);
        $s = $this->getJson('/api/megafamilia/servicio')->assertOk()->json();
        $this->assertSame('Sin servicio activo', $s['planName']);
        $this->assertSame($s['plan_name'], $s['planName']);
        foreach (['contractNumber', 'nextPaymentDate', 'consumoGb', 'consumoLimite', 'contract_number'] as $k) {
            $this->assertArrayHasKey($k, $s);
        }
    }
}
