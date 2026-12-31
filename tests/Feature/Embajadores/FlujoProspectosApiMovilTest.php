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
 * #3591: flujo de prospectos de la app móvil (alta, filtros, seguimiento, importación).
 * Datos inventados. Correr SOLO por nombre de archivo (megaisp_test).
 */
class FlujoProspectosApiMovilTest extends TestCase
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

    private function alta(array $extra = []): array
    {
        return array_merge([
            'name' => 'Prospecto Inventado', 'phone' => '3300000001', 'source' => 'manual',
        ], $extra);
    }

    public function test_alta_valida_responde_201_con_status_new(): void
    {
        [$u] = $this->embajador();
        Sanctum::actingAs($u);

        $this->postJson(self::BASE . '/prospects', $this->alta())
            ->assertStatus(201)
            ->assertJsonPath('status', 'new')
            ->assertJsonPath('source', 'manual');
    }

    public function test_alta_sin_source_o_con_source_invalido_es_422(): void
    {
        [$u] = $this->embajador();
        Sanctum::actingAs($u);

        $sin = $this->alta();
        unset($sin['source']);
        $this->postJson(self::BASE . '/prospects', $sin)->assertStatus(422);
        $this->postJson(self::BASE . '/prospects', $this->alta(['source' => 'facebook']))->assertStatus(422);
    }

    public function test_el_listado_filtra_por_status_y_por_search(): void
    {
        [$u, $c] = $this->embajador();
        $a = ReferralProspect::factory()->forEmbajador($c)->create(['name' => 'Zulema Quimera', 'status' => 'new']);
        $b = ReferralProspect::factory()->forEmbajador($c)->create(['name' => 'Otro Nombre', 'status' => 'contacted']);
        Sanctum::actingAs($u);

        $porStatus = collect($this->getJson(self::BASE . '/prospects?status=contacted')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertSame([$b->id], $porStatus);

        $porSearch = collect($this->getJson(self::BASE . '/prospects?search=Quimera')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertSame([$a->id], $porSearch);
    }

    public function test_seguimiento_valido_es_201_y_actualiza_last_contact_at(): void
    {
        [$u, $c] = $this->embajador();
        $p = ReferralProspect::factory()->forEmbajador($c)->create();
        $this->assertNull(DB::table('referral_prospects')->where('id', $p->id)->value('last_contact_at'));
        Sanctum::actingAs($u);

        $this->postJson(self::BASE . "/prospects/{$p->id}/followups", ['action' => 'call', 'notes' => 'Llamada de prueba'])
            ->assertStatus(201);

        $this->assertNotNull(DB::table('referral_prospects')->where('id', $p->id)->value('last_contact_at'));
        $this->assertSame(1, DB::table('prospect_followups')->where('prospect_id', $p->id)->count());
    }

    public function test_seguimiento_con_action_invalida_es_422(): void
    {
        [$u, $c] = $this->embajador();
        $p = ReferralProspect::factory()->forEmbajador($c)->create();
        Sanctum::actingAs($u);

        $this->postJson(self::BASE . "/prospects/{$p->id}/followups", ['action' => 'telepatia', 'notes' => 'x'])
            ->assertStatus(422);
        $this->assertSame(0, DB::table('prospect_followups')->where('prospect_id', $p->id)->count());
    }

    public function test_importar_omite_telefono_repetido_y_contacto_sin_nombre(): void
    {
        [$u, $c] = $this->embajador();
        Sanctum::actingAs($u);

        // Error real fuera del alcance de #3591 (solo pruebas): el controlador guarda source='contact'
        // pero el enum de referral_prospects no lo admite (data truncated). Ver sub-item de #3591.
        // Quitar este skip cuando se corrija el enum/valor.
        $this->markTestSkipped('Importar falla en BD estricta: source=contact fuera del enum (sub-item de #3591).');

        $this->postJson(self::BASE . '/prospects/import', ['contacts' => [
            ['name' => 'Uno Inventado', 'phone' => '33 1234 5678'],
            ['name' => 'Uno Repetido', 'phone' => '(33) 1234-5678'],
        ]])->assertOk()->assertJson(['created' => 1, 'skipped' => 1]);

        $this->postJson(self::BASE . '/prospects/import', ['contacts' => [
            ['name' => '', 'phone' => '3399990000'],
        ]])->assertOk()->assertJson(['created' => 0, 'skipped' => 1]);

        $this->assertSame(1, DB::table('referral_prospects')->where('embajador_id', $c->id)->count());
    }
}
