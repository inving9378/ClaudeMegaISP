<?php

namespace Tests\Feature\Portal;

use Illuminate\Support\Facades\DB;

/**
 * Marketplace del portal (/portal/servicios): carga, interés en servicios gateados
 * y aviso «contacta a soporte» de MegaFamilia sin fila en users.
 * Datos inventados; rollback por transacción.
 */
class MarketplaceTest extends PortalTestCase
{
    private function cliente()
    {
        if (! DB::table('users')->exists()) {
            DB::table('users')->insert([
                'name' => 'Base prueba', 'login_user' => 'base' . uniqid(),
                'email' => 'base' . uniqid() . '@example.test', 'password' => 'x',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $this->crearClientePortal(['user' => 'sinusers' . uniqid()]);
    }

    private function interes(int $clientId, string $servicio): int
    {
        return DB::table('client_logs')->where('client_id', $clientId)
            ->where('description', '[Portal] Interés registrado en: ' . $servicio)->count();
    }

    public function test_servicios_carga_y_marca_flotas_y_voip_en_preparacion(): void
    {
        $cmi = $this->cliente();

        $r = $this->actingAs($cmi, 'cliente')->get('/portal/servicios');

        $r->assertOk();
        $r->assertSee('MegaFlotas');
        $r->assertSee('MegaVoz (VoIP)');
        $this->assertSame(2, substr_count($r->getContent(), 'En preparación'));
    }

    public function test_interes_se_registra_una_sola_vez_por_servicio(): void
    {
        $cmi = $this->cliente();
        $this->actingAs($cmi, 'cliente');

        $this->post('/portal/servicios/interes', ['servicio' => 'MegaFlotas'])->assertRedirect();
        $this->post('/portal/servicios/interes', ['servicio' => 'MegaFlotas'])->assertRedirect();
        $this->post('/portal/servicios/interes', ['servicio' => 'MegaVoz'])->assertRedirect();

        $this->assertSame(1, $this->interes($cmi->client_id, 'MegaFlotas'));
        $this->assertSame(1, $this->interes($cmi->client_id, 'MegaVoz'));
    }

    public function test_activar_y_desactivar_megafamilia_sin_users_avisa_contacta_a_soporte(): void
    {
        $cmi = $this->cliente();
        $this->actingAs($cmi, 'cliente');

        $this->get('/portal/servicios')->assertSee('equipo de soporte');

        $this->from('/portal/servicios')->post('/portal/servicios/megafamilia/activar')
            ->assertSessionHasErrors('error');
        $this->assertStringContainsString('contacta a soporte',
            session('errors')->first('error'));
        $this->assertSame(1, DB::table('client_logs')->where('client_id', $cmi->client_id)
            ->where('description', 'like', '[Portal] MegaFamilia: no se encontró%')->count());

        $this->post('/portal/servicios/megafamilia/desactivar')
            ->assertRedirect(route('portal.marketplace'));
        $this->assertSame(0, DB::table('parental_accounts')->where('client_isp_id', $cmi->client_id)->count());
    }
}
