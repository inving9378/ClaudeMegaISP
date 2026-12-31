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
 * #3548: un embajador no ve la ficha (prospecto y seguimientos) de otro embajador.
 * Datos inventados con fábricas / inserts de prueba. Correr SOLO por nombre de archivo (megaisp_test).
 */
class FichaAjenaEmbajadoresTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const BASE = '/api/megafamilia/embajadores';

    /** @return array{0: User, 1: Client} */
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

    private function datos(): array
    {
        [$uA, $cA] = $this->embajador();
        [$uB, $cB] = $this->embajador();
        $pA = ReferralProspect::factory()->forEmbajador($cA)->create();
        $pB = ReferralProspect::factory()->forEmbajador($cB)->create();

        return [$uA, $pA, $uB, $pB];
    }

    public function test_el_dueno_ve_su_prospecto_y_sus_seguimientos(): void
    {
        [$uA, $pA] = $this->datos();
        Sanctum::actingAs($uA);

        $this->getJson(self::BASE . "/prospects/{$pA->id}")->assertOk();
        $this->getJson(self::BASE . "/prospects/{$pA->id}/followups")->assertOk();
    }

    public function test_un_embajador_no_ve_el_prospecto_de_otro(): void
    {
        [$uA, $pA, , $pB] = $this->datos();
        Sanctum::actingAs($uA);

        $this->assertContains($this->getJson(self::BASE . "/prospects/{$pB->id}")->getStatusCode(), [403, 404]);
        $this->assertContains($this->getJson(self::BASE . "/prospects/{$pB->id}/followups")->getStatusCode(), [403, 404]);
    }

    public function test_un_embajador_no_modifica_ni_agrega_seguimientos_al_prospecto_de_otro(): void
    {
        [$uA, , , $pB] = $this->datos();
        Sanctum::actingAs($uA);

        $this->assertContains(
            $this->putJson(self::BASE . "/prospects/{$pB->id}", ['status' => 'contacted'])->getStatusCode(),
            [403, 404, 422]
        );
        $this->assertContains($this->deleteJson(self::BASE . "/prospects/{$pB->id}")->getStatusCode(), [403, 404]);
        $this->assertContains(
            $this->postJson(self::BASE . "/prospects/{$pB->id}/followups", ['action' => 'call', 'notes' => 'x'])->getStatusCode(),
            [403, 404, 422]
        );

        $this->assertSame('new', $pB->fresh()->status);
        $this->assertSame(0, DB::table('prospect_followups')->where('prospect_id', $pB->id)->count());
    }

    public function test_el_listado_propio_no_incluye_prospectos_ajenos(): void
    {
        [$uA, $pA, , $pB] = $this->datos();
        Sanctum::actingAs($uA);

        $ids = collect($this->getJson(self::BASE . '/prospects')->assertOk()->json('data'))->pluck('id')->all();

        $this->assertContains($pA->id, $ids);
        $this->assertNotContains($pB->id, $ids);
    }
}
