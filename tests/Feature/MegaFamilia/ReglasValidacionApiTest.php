<?php

namespace Tests\Feature\MegaFamilia;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\CreatesApplication;

/** Validación de PUT /api/megafamilia/devices/{id}/rules y horas HH:MM de ida y vuelta. */
class ReglasValidacionApiTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function dispositivo(): int
    {
        $userId = DB::table('users')->insertGetId([
            'name' => 'Reglas Test', 'login_user' => 'reglas_' . uniqid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $base = DB::table('users')->min('id');
        $clientId = DB::table('clients')->insertGetId([
            'created_by' => $base, 'updated_by' => $base,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $planId = DB::table('parental_plans')->insertGetId([
            'name' => 'Plan Reglas', 'slug' => 'reglas-' . uniqid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $accountId = DB::table('parental_accounts')->insertGetId([
            'user_id' => $userId, 'client_isp_id' => $clientId, 'plan_id' => $planId,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $profileId = DB::table('parental_profiles')->insertGetId([
            'client_isp_id' => $clientId, 'account_id' => $accountId, 'name' => 'Hijo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $deviceId = DB::table('parental_devices')->insertGetId([
            'client_isp_id' => $clientId, 'profile_id' => $profileId, 'account_id' => $accountId,
            'name' => 'Tel', 'created_at' => now(), 'updated_at' => now(),
        ]);
        Sanctum::actingAs(User::find($userId), ['*']);
        return $deviceId;
    }

    public function test_valores_invalidos_dan_422(): void
    {
        $d = $this->dispositivo();
        foreach ([
            ['daily_limit_minutes' => -1],
            ['daily_limit_minutes' => 1441],
            ['weekend_limit_minutes' => 'abc'],
            ['bedtime_start' => '25:00'],
            ['school_end' => '9:5'],
            ['internet_paused' => 'quizas'],
        ] as $payload) {
            $this->putJson("/api/megafamilia/devices/{$d}/rules", $payload)->assertStatus(422);
        }
    }

    public function test_null_es_aceptado(): void
    {
        $d = $this->dispositivo();
        $this->putJson("/api/megafamilia/devices/{$d}/rules", ['daily_limit_minutes' => null, 'bedtime_start' => null])
            ->assertStatus(200);
    }

    public function test_ida_y_vuelta_de_hora_en_hh_mm(): void
    {
        $d = $this->dispositivo();
        $this->putJson("/api/megafamilia/devices/{$d}/rules", ['bedtime_start' => '21:30:00', 'school_start' => '07:15'])
            ->assertStatus(200)
            ->assertJsonPath('rules.bedtime_start', '21:30')
            ->assertJsonPath('rules.school_start', '07:15');
        $this->getJson("/api/megafamilia/devices/{$d}/rules")
            ->assertStatus(200)
            ->assertJsonPath('bedtime_start', '21:30');
    }
}
