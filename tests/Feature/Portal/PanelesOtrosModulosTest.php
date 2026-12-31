<?php

namespace Tests\Feature\Portal;

use Illuminate\Support\Facades\DB;

/**
 * Aislamiento de los paneles de Embajadores y Flotas dentro del Portal Cliente (#3883).
 * Datos inventados; DatabaseTransactions revierte todo al terminar.
 */
class PanelesOtrosModulosTest extends PortalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // public/mix-manifest.json está en .gitignore: no existe en el worktree del merge-runner.
        $this->withoutMix();
    }

    private function perfilEmbajador(int $clientId, string $codigo): void
    {
        DB::table('client_referral_profiles')->insert([
            'client_id'     => $clientId,
            'referral_code' => $codigo,
            'plan_type'     => 'multilevel',
            'created_at'    => now(),
            'updated_at'    => now(),
        ]);
    }

    private function suscripcionFlotas(int $clientId): void
    {
        DB::table('fleet_subscriptions')->insert([
            'client_id'  => $clientId,
            'plan'       => 'gestion_plus',
            'status'     => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function vehiculo(int $clientId, string $placas): int
    {
        return DB::table('fleet_vehicles')->insertGetId([
            'client_id'  => $clientId,
            'plates'     => $placas,
            'brand'      => 'MarcaX',
            'model'      => 'ModeloX',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_embajadores_cada_cliente_ve_solo_su_codigo(): void
    {
        $a = $this->crearClientePortal();
        $b = $this->crearClientePortal();
        $this->perfilEmbajador($a->client_id, 'EMBAAAA111');
        $this->perfilEmbajador($b->client_id, 'EMBBBBB222');

        $this->actingAs($a, 'cliente')->get('/portal/embajadores')
            ->assertOk()->assertSee('EMBAAAA111')->assertDontSee('EMBBBBB222');

        $this->actingAs($b, 'cliente')->get('/portal/embajadores')
            ->assertOk()->assertSee('EMBBBBB222')->assertDontSee('EMBAAAA111');
    }

    public function test_embajadores_cliente_sin_perfil_no_ve_el_de_otro(): void
    {
        $a = $this->crearClientePortal();
        $b = $this->crearClientePortal();
        $this->perfilEmbajador($b->client_id, 'EMBBBBB222');

        $this->actingAs($a, 'cliente')->get('/portal/embajadores')
            ->assertOk()->assertDontSee('EMBBBBB222');
    }

    public function test_flotas_cada_cliente_ve_solo_lo_suyo(): void
    {
        $a = $this->crearClientePortal();
        $b = $this->crearClientePortal();
        $this->suscripcionFlotas($a->client_id);
        $this->suscripcionFlotas($b->client_id);
        $this->vehiculo($a->client_id, 'AAA-111');
        $this->vehiculo($b->client_id, 'BBB-222');

        $this->actingAs($a, 'cliente')->get('/portal/flotas')
            ->assertOk()->assertDontSee('BBB-222');
        $this->actingAs($b, 'cliente')->get('/portal/flotas')
            ->assertOk()->assertDontSee('AAA-111');
    }

    public function test_flotas_sin_suscripcion_no_expone_vehiculos_ajenos(): void
    {
        $a = $this->crearClientePortal();
        $b = $this->crearClientePortal();
        $this->suscripcionFlotas($b->client_id);
        $this->vehiculo($b->client_id, 'BBB-222');

        $this->actingAs($a, 'cliente')->get('/portal/flotas')
            ->assertOk()->assertDontSee('BBB-222');
    }

    public function test_ficha_de_vehiculo_ajeno_da_404_y_la_propia_abre(): void
    {
        $a = $this->crearClientePortal();
        $b = $this->crearClientePortal();
        $this->suscripcionFlotas($a->client_id);
        $this->suscripcionFlotas($b->client_id);
        $propio = $this->vehiculo($a->client_id, 'AAA-111');
        $ajeno  = $this->vehiculo($b->client_id, 'BBB-222');

        $this->actingAs($a, 'cliente')->get("/portal/flotas/{$ajeno}")->assertNotFound();
        $this->actingAs($a, 'cliente')->get("/portal/flotas/{$propio}")->assertOk();
    }

    public function test_ficha_de_vehiculo_sin_suscripcion_se_niega(): void
    {
        $a = $this->crearClientePortal();
        $b = $this->crearClientePortal();
        $ajeno = $this->vehiculo($b->client_id, 'BBB-222');

        $this->actingAs($a, 'cliente')->get("/portal/flotas/{$ajeno}")->assertForbidden();
    }
}
