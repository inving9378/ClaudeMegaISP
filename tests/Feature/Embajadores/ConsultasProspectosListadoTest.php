<?php

namespace Tests\Feature\Embajadores;

use App\Models\Referrals\ClientReferralProfile;
use App\Models\Referrals\ReferralProspect;
use App\Models\User;
use App\Modules\Core\Clientes\Models\Client;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\CreatesApplication;

/**
 * #4486: el listado de prospectos de la app de embajadores no debe hacer consultas por fila.
 * Datos inventados. Correr SOLO por nombre de archivo (megaisp_test).
 */
class ConsultasProspectosListadoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function embajador(): array
    {
        $uid = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'emb_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $client = Client::factory()->create(['user_id' => $uid]);
        ClientReferralProfile::create([
            'client_id' => $client->id,
            'referral_code' => 'T' . str_pad((string) $client->id, 7, '0', STR_PAD_LEFT),
            'plan_type' => 'multilevel',
            'is_eligible' => true,
        ]);

        return [User::find($uid), $client];
    }

    /** @return array{0:int,1:int} filas devueltas, consultas */
    private function consultas(): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $resp = $this->getJson('/api/megafamilia/embajadores/prospects?per_page=100')->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [count($resp->json('data')), $n];
    }

    public function test_el_listado_de_prospectos_no_hace_consultas_por_fila(): void
    {
        [$u, $client] = $this->embajador();
        Sanctum::actingAs($u);

        ReferralProspect::factory()->forEmbajador($client)->create();
        $this->consultas(); // calienta cachés (permisos, configuración)
        [$filas1, $n1] = $this->consultas();

        ReferralProspect::factory()->forEmbajador($client)->count(29)->create();
        [$filas30, $n30] = $this->consultas();

        fwrite(STDERR, "\n[#4486] prospectos: 1 fila={$n1} consultas; 30 filas={$n30} consultas\n");

        $this->assertSame(1, $filas1);
        $this->assertSame(30, $filas30);
        $this->assertLessThanOrEqual($n1 + 2, $n30);
    }
}
