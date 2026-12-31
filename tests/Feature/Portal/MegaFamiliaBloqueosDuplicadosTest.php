<?php

namespace Tests\Feature\Portal;

use Illuminate\Support\Facades\DB;

/**
 * Bloqueo de apps sin paquete: se guarda 'manual.'+slug (no choca con unique(profile_id, package_name))
 * y una app repetida no se duplica. Datos inventados, rollback por transacción.
 */
class MegaFamiliaBloqueosDuplicadosTest extends PortalTestCase
{
    private function perfil(): array
    {
        $cmi = $this->crearClientePortal();
        $plan = DB::table('parental_plans')->min('id') ?? DB::table('parental_plans')->insertGetId([
            'name' => 'Plan prueba', 'slug' => 'plan-prueba-' . uniqid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $cuenta = DB::table('parental_accounts')->insertGetId([
            'user_id' => DB::table('users')->min('id'), 'client_isp_id' => $cmi->client_id,
            'plan_id' => $plan, 'status' => 'active', 'licensed_at' => now(),
            'terms_accepted_at' => now(), 'terms_ip' => '127.0.0.1', 'terms_version_accepted' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $perfil = DB::table('parental_profiles')->insertGetId([
            'account_id' => $cuenta, 'client_isp_id' => $cmi->client_id,
            'name' => 'Hijo ' . $cuenta, 'age' => 10, 'active' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$cmi, $perfil];
    }

    public function test_apps_sin_paquete_no_chocan_y_repetida_no_duplica(): void
    {
        [$cmi, $perfil] = $this->perfil();
        $this->actingAs($cmi, 'cliente');
        $url = "/portal/megafamilia/perfiles/{$perfil}/app-blocks";

        $this->post($url, ['app_name' => 'TikTok'])->assertStatus(302);
        $this->post($url, ['app_name' => 'Roblox'])->assertStatus(302);
        $this->assertSame(2, DB::table('parental_app_blocks')->where('profile_id', $perfil)->count());
        $this->assertTrue(DB::table('parental_app_blocks')->where('profile_id', $perfil)->where('package_name', 'manual.tiktok')->exists());

        $this->post($url, ['app_name' => 'TikTok'])->assertStatus(302)->assertSessionHas('info');
        $this->assertSame(2, DB::table('parental_app_blocks')->where('profile_id', $perfil)->count());
    }

    public function test_sitio_repetido_no_truena_y_no_duplica(): void
    {
        [$cmi, $perfil] = $this->perfil();
        $this->actingAs($cmi, 'cliente');
        $url = "/portal/megafamilia/perfiles/{$perfil}/web-blocks";

        $this->post($url, ['url' => 'ejemplo.test'])->assertStatus(302)->assertSessionHas('success');
        $this->post($url, ['url' => 'https://ejemplo.test/x'])->assertStatus(302)->assertSessionHas('info');
        $this->assertSame(1, DB::table('parental_web_blocks')->where('profile_id', $perfil)->count());
    }
}
