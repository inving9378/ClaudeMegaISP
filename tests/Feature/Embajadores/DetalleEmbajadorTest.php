<?php

namespace Tests\Feature\Embajadores;

use App\Models\Referrals\ClientReferralProfile;
use App\Models\Referrals\Referral;
use App\Models\User;
use App\Modules\Core\Clientes\Models\Client;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #3589: ClientesController::show. Referidos directos con nombre, máximo 20, sin N+1.
 * Datos sintéticos. Correr SOLO por nombre de archivo, contra megaisp_test.
 */
class DetalleEmbajadorTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private ?string $appJsProvisional = null;

    protected function setUp(): void
    {
        parent::setUp();
        $js = public_path('js/app.js');
        if (! file_exists($js)) {
            if (! is_dir(dirname($js))) {
                mkdir(dirname($js), 0775, true);
            }
            file_put_contents($js, '');
            $this->appJsProvisional = $js;
        }
    }

    protected function tearDown(): void
    {
        if ($this->appJsProvisional && file_exists($this->appJsProvisional)) {
            @unlink($this->appJsProvisional);
        }
        parent::tearDown();
    }

    private function usuario(): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        Permission::firstOrCreate(['name' => 'embajadores.view', 'guard_name' => 'web']);
        $u->givePermissionTo('embajadores.view');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u->fresh();
    }

    private function referido(int $embajadorId, string $chainPath, int $depth): Referral
    {
        $c = Client::factory()->create();
        DB::table('client_main_information')->updateOrInsert(
            ['client_id' => $c->id],
            ['name' => 'Sintético ' . $c->id, 'father_last_name' => 'Prueba']
        );

        return Referral::create([
            'embajador_id' => $embajadorId,
            'referred_client_id' => $c->id,
            'chain_path' => $chainPath,
            'chain_depth' => $depth,
            'status' => 'active',
        ]);
    }

    private function embajador(int $directos): ClientReferralProfile
    {
        $emb = Client::factory()->create();
        $p = ClientReferralProfile::create([
            'client_id' => $emb->id, 'referral_code' => 'T' . str_pad((string) $emb->id, 7, '0', STR_PAD_LEFT),
            'plan_type' => 'multilevel', 'is_eligible' => true,
        ]);
        for ($i = 0; $i < $directos; $i++) {
            $this->referido($emb->id, "/{$emb->id}/", 1);
        }

        return $p;
    }

    private function consultas(int $id): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson("/embajadores/clientes/{$id}")->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    }

    public function test_referidos_directos_traen_nombre_y_maximo_20(): void
    {
        $p = $this->embajador(25);
        $this->actingAs($this->usuario());

        $r = $this->getJson("/embajadores/clientes/{$p->id}")->assertOk();

        $this->assertCount(20, $r->json('profile.referred_clients'));
        $this->assertNotNull($r->json('profile.referred_clients.0.referred_client.client_main_information.name'));
    }

    public function test_mismas_consultas_con_2_que_con_15_referidos(): void
    {
        $a = $this->embajador(2);
        $b = $this->embajador(15);
        $this->actingAs($this->usuario());

        $this->consultas($a->id); // calienta cachés de permisos
        $this->assertSame($this->consultas($a->id), $this->consultas($b->id));
    }
}
