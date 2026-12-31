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
 * #3590: ClientesController::porClienteIsp (pestaña «Embajador» de la ficha). Cliente sin perfil -> profile null;
 * con perfil -> client_id, referral_code y red_size (directos + nietos, sin ajenos). No afirma comisiones.
 * Datos sintéticos. Correr SOLO por nombre de archivo, contra megaisp_test.
 */
class PestanaFichaEmbajadorTest extends TestCase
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

        return Referral::create([
            'embajador_id' => $embajadorId,
            'referred_client_id' => $c->id,
            'chain_path' => $chainPath,
            'chain_depth' => $depth,
            'status' => 'active',
        ]);
    }

    public function test_cliente_sin_perfil_devuelve_profile_null(): void
    {
        $cliente = Client::factory()->create();

        $this->actingAs($this->usuario())
            ->getJson("/embajadores/clientes/por-cliente-isp/{$cliente->id}")
            ->assertOk()
            ->assertExactJson(['profile' => null]);
    }

    public function test_perfil_con_directos_y_nietos_cuenta_la_red_sin_el_ajeno(): void
    {
        $emb = Client::factory()->create();
        $codigo = 'T' . str_pad((string) $emb->id, 7, '0', STR_PAD_LEFT);
        ClientReferralProfile::create([
            'client_id' => $emb->id, 'referral_code' => $codigo, 'plan_type' => 'multilevel', 'is_eligible' => true,
        ]);

        $d1 = $this->referido($emb->id, "/{$emb->id}/", 1);
        $this->referido($emb->id, "/{$emb->id}/", 1);
        // nieto: cuelga de d1
        $this->referido($emb->id, "/{$emb->id}/{$d1->referred_client_id}/", 2);
        // ajeno: otra cadena que no pasa por el embajador
        $otro = Client::factory()->create();
        $this->referido($otro->id, "/{$otro->id}/", 1);

        $r = $this->actingAs($this->usuario())
            ->getJson("/embajadores/clientes/por-cliente-isp/{$emb->id}")
            ->assertOk();

        $this->assertSame($emb->id, $r->json('profile.client_id'));
        $this->assertSame($codigo, $r->json('profile.referral_code'));
        $this->assertSame(3, $r->json('red_size'));
    }
}
