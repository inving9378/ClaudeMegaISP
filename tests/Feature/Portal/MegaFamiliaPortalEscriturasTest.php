<?php

namespace Tests\Feature\Portal;

use Illuminate\Support\Facades\DB;

/**
 * Aislamiento de las ESCRITURAS de MegaFamilia en el portal (perfiles, dispositivos,
 * bloqueos de apps/webs y horarios). Con ids del cliente B: 403 y la fila de B intacta;
 * el dueño: 302 y la fila creada o cambiada. Datos inventados, rollback por transacción.
 */
class MegaFamiliaPortalEscriturasTest extends PortalTestCase
{
    private function planPrueba(): int
    {
        return DB::table('parental_plans')->min('id') ?? DB::table('parental_plans')->insertGetId([
            'name' => 'Plan prueba', 'slug' => 'plan-prueba-' . uniqid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function crearCuenta(int $clientId): int
    {
        return DB::table('parental_accounts')->insertGetId([
            'user_id'                => DB::table('users')->min('id'),
            'client_isp_id'          => $clientId,
            'plan_id'                => $this->planPrueba(),
            'status'                 => 'active',
            'licensed_at'            => now(),
            'terms_accepted_at'      => now(),
            'terms_ip'               => '127.0.0.1',
            'terms_version_accepted' => 1,
            'created_at'             => now(),
            'updated_at'             => now(),
        ]);
    }

    /** Cliente con cuenta, perfil, dispositivo, bloqueos y horario propios. */
    private function escenario(): array
    {
        $cmi    = $this->crearClientePortal();
        $cuenta = $this->crearCuenta($cmi->client_id);
        $perfil = DB::table('parental_profiles')->insertGetId([
            'account_id' => $cuenta, 'client_isp_id' => $cmi->client_id,
            'name' => 'Hijo ' . $cuenta, 'age' => 10, 'active' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $disp = DB::table('parental_devices')->insertGetId([
            'profile_id' => $perfil, 'account_id' => $cuenta, 'client_isp_id' => $cmi->client_id,
            'name' => 'Tablet ' . $cuenta, 'status' => 'offline',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $app = DB::table('parental_app_blocks')->insertGetId([
            'profile_id' => $perfil, 'client_isp_id' => $cmi->client_id,
            'app_name' => 'Juego ' . $cuenta, 'package_name' => 'com.ejemplo.' . $cuenta, 'blocked' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $web = DB::table('parental_web_blocks')->insertGetId([
            'profile_id' => $perfil, 'client_isp_id' => $cmi->client_id,
            'domain' => "sitio{$cuenta}.example", 'blocked' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $hor = DB::table('parental_schedules')->insertGetId([
            'profile_id' => $perfil, 'client_isp_id' => $cmi->client_id,
            'name' => 'Noche ' . $cuenta, 'days' => json_encode([1, 2]),
            'start_time' => '22:00:00', 'end_time' => '23:00:00', 'action' => 'block', 'active' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return compact('cmi', 'cuenta', 'perfil', 'disp', 'app', 'web', 'hor');
    }

    private function datosHorario(): array
    {
        return ['nombre' => 'Nuevo', 'days' => [3], 'hora_inicio' => '20:00', 'hora_fin' => '21:00', 'action' => 'block'];
    }

    // ── Perfiles ────────────────────────────────────────────────────────

    public function test_perfiles_ajenos_dan_403_y_no_cambian(): void
    {
        $a = $this->escenario();
        $b = $this->escenario();
        $this->actingAs($a['cmi'], 'cliente');

        $this->get("/portal/megafamilia/perfiles/{$b['perfil']}/edit")->assertStatus(403);
        $this->put("/portal/megafamilia/perfiles/{$b['perfil']}", ['nombre' => 'Hack'])->assertStatus(403);
        $this->delete("/portal/megafamilia/perfiles/{$b['perfil']}")->assertStatus(403);
        $this->post('/portal/megafamilia/perfiles', ['account_id' => $b['cuenta'], 'nombre' => 'Intruso'])->assertStatus(403);

        $this->assertSame('Hijo ' . $b['cuenta'], DB::table('parental_profiles')->where('id', $b['perfil'])->value('name'));
        $this->assertSame(0, DB::table('parental_profiles')->where('name', 'Intruso')->count());
    }

    public function test_perfiles_del_dueno_crean_editan_y_borran(): void
    {
        $a = $this->escenario();
        $this->actingAs($a['cmi'], 'cliente');

        $this->post('/portal/megafamilia/perfiles', ['account_id' => $a['cuenta'], 'nombre' => 'Nuevo hijo'])->assertStatus(302);
        $this->assertSame(1, DB::table('parental_profiles')->where('account_id', $a['cuenta'])->where('name', 'Nuevo hijo')->count());

        $this->put("/portal/megafamilia/perfiles/{$a['perfil']}", ['nombre' => 'Renombrado'])->assertStatus(302);
        $this->assertSame('Renombrado', DB::table('parental_profiles')->where('id', $a['perfil'])->value('name'));

        $this->delete("/portal/megafamilia/perfiles/{$a['perfil']}")->assertStatus(302);
        $this->assertFalse(DB::table('parental_profiles')->where('id', $a['perfil'])->exists());
    }

    // ── Dispositivos ────────────────────────────────────────────────────

    public function test_dispositivos_ajenos_dan_403_y_no_cambian(): void
    {
        $a = $this->escenario();
        $b = $this->escenario();
        $this->actingAs($a['cmi'], 'cliente');

        $this->post('/portal/megafamilia/dispositivos', ['profile_id' => $b['perfil'], 'nombre' => 'Intruso'])->assertStatus(403);
        $this->get("/portal/megafamilia/dispositivos/{$b['disp']}/edit")->assertStatus(403);
        $this->put("/portal/megafamilia/dispositivos/{$b['disp']}", ['profile_id' => $a['perfil'], 'nombre' => 'Hack'])->assertStatus(403);
        // Mover un dispositivo propio al perfil de B tampoco se permite.
        $this->put("/portal/megafamilia/dispositivos/{$a['disp']}", ['profile_id' => $b['perfil'], 'nombre' => 'Mover'])->assertStatus(403);
        $this->delete("/portal/megafamilia/dispositivos/{$b['disp']}")->assertStatus(403);

        $this->assertSame('Tablet ' . $b['cuenta'], DB::table('parental_devices')->where('id', $b['disp'])->value('name'));
        $this->assertSame($a['perfil'], (int) DB::table('parental_devices')->where('id', $a['disp'])->value('profile_id'));
        $this->assertSame(0, DB::table('parental_devices')->where('name', 'Intruso')->count());
    }

    public function test_dispositivos_del_dueno_crean_editan_y_borran(): void
    {
        $a = $this->escenario();
        $this->actingAs($a['cmi'], 'cliente');

        $this->post('/portal/megafamilia/dispositivos', ['profile_id' => $a['perfil'], 'nombre' => 'Celular'])->assertStatus(302);
        $this->assertSame(1, DB::table('parental_devices')->where('account_id', $a['cuenta'])->where('name', 'Celular')->count());

        $this->put("/portal/megafamilia/dispositivos/{$a['disp']}", ['profile_id' => $a['perfil'], 'nombre' => 'Tablet 2'])->assertStatus(302);
        $this->assertSame('Tablet 2', DB::table('parental_devices')->where('id', $a['disp'])->value('name'));

        $this->delete("/portal/megafamilia/dispositivos/{$a['disp']}")->assertStatus(302);
        $this->assertFalse(DB::table('parental_devices')->where('id', $a['disp'])->exists());
    }

    // ── Bloqueos ────────────────────────────────────────────────────────

    public function test_bloqueos_ajenos_dan_403_y_no_cambian(): void
    {
        $a = $this->escenario();
        $b = $this->escenario();
        $this->actingAs($a['cmi'], 'cliente');

        $this->post("/portal/megafamilia/perfiles/{$b['perfil']}/app-blocks", ['app_name' => 'Intruso'])->assertStatus(403);
        $this->post("/portal/megafamilia/perfiles/{$b['perfil']}/web-blocks", ['url' => 'intruso.example'])->assertStatus(403);
        $this->delete("/portal/megafamilia/perfiles/{$b['perfil']}/app-blocks/{$b['app']}")->assertStatus(403);
        $this->delete("/portal/megafamilia/perfiles/{$b['perfil']}/web-blocks/{$b['web']}")->assertStatus(403);
        // Perfil propio en la URL con el id de un bloqueo de B.
        $this->delete("/portal/megafamilia/perfiles/{$a['perfil']}/app-blocks/{$b['app']}")->assertStatus(403);
        $this->delete("/portal/megafamilia/perfiles/{$a['perfil']}/web-blocks/{$b['web']}")->assertStatus(403);

        $this->assertTrue(DB::table('parental_app_blocks')->where('id', $b['app'])->exists());
        $this->assertTrue(DB::table('parental_web_blocks')->where('id', $b['web'])->exists());
        $this->assertSame(0, DB::table('parental_app_blocks')->where('app_name', 'Intruso')->count());
        $this->assertSame(0, DB::table('parental_web_blocks')->where('domain', 'intruso.example')->count());
    }

    public function test_bloqueos_del_dueno_crean_y_borran(): void
    {
        $a = $this->escenario();
        $this->actingAs($a['cmi'], 'cliente');

        $this->post("/portal/megafamilia/perfiles/{$a['perfil']}/app-blocks", ['app_name' => 'Otro juego'])->assertStatus(302);
        $this->assertSame(1, DB::table('parental_app_blocks')->where('profile_id', $a['perfil'])->where('app_name', 'Otro juego')->count());
        $this->post("/portal/megafamilia/perfiles/{$a['perfil']}/web-blocks", ['url' => 'https://www.otro.example/x'])->assertStatus(302);
        $this->assertSame(1, DB::table('parental_web_blocks')->where('profile_id', $a['perfil'])->where('domain', 'www.otro.example')->count());

        $this->delete("/portal/megafamilia/perfiles/{$a['perfil']}/app-blocks/{$a['app']}")->assertStatus(302);
        $this->delete("/portal/megafamilia/perfiles/{$a['perfil']}/web-blocks/{$a['web']}")->assertStatus(302);
        $this->assertFalse(DB::table('parental_app_blocks')->where('id', $a['app'])->exists());
        $this->assertFalse(DB::table('parental_web_blocks')->where('id', $a['web'])->exists());
    }

    // ── Horarios ────────────────────────────────────────────────────────

    public function test_horarios_ajenos_dan_403_y_no_cambian(): void
    {
        $a = $this->escenario();
        $b = $this->escenario();
        $this->actingAs($a['cmi'], 'cliente');

        $this->post("/portal/megafamilia/perfiles/{$b['perfil']}/horarios", $this->datosHorario())->assertStatus(403);
        $this->get("/portal/megafamilia/perfiles/{$b['perfil']}/horarios/{$b['hor']}/edit")->assertStatus(403);
        $this->put("/portal/megafamilia/perfiles/{$b['perfil']}/horarios/{$b['hor']}", $this->datosHorario())->assertStatus(403);
        $this->delete("/portal/megafamilia/perfiles/{$b['perfil']}/horarios/{$b['hor']}")->assertStatus(403);
        // Perfil propio en la URL con el id de un horario de B.
        $this->put("/portal/megafamilia/perfiles/{$a['perfil']}/horarios/{$b['hor']}", $this->datosHorario())->assertStatus(403);
        $this->delete("/portal/megafamilia/perfiles/{$a['perfil']}/horarios/{$b['hor']}")->assertStatus(403);

        $this->assertSame('Noche ' . $b['cuenta'], DB::table('parental_schedules')->where('id', $b['hor'])->value('name'));
        $this->assertSame(0, DB::table('parental_schedules')->where('name', 'Nuevo')->count());
    }

    public function test_horarios_del_dueno_crean_editan_y_borran(): void
    {
        $a = $this->escenario();
        $this->actingAs($a['cmi'], 'cliente');

        $this->post("/portal/megafamilia/perfiles/{$a['perfil']}/horarios", $this->datosHorario())->assertStatus(302);
        $this->assertSame(1, DB::table('parental_schedules')->where('profile_id', $a['perfil'])->where('name', 'Nuevo')->count());

        $this->put("/portal/megafamilia/perfiles/{$a['perfil']}/horarios/{$a['hor']}", ['nombre' => 'Editado'] + $this->datosHorario())->assertStatus(302);
        $this->assertSame('Editado', DB::table('parental_schedules')->where('id', $a['hor'])->value('name'));

        $this->delete("/portal/megafamilia/perfiles/{$a['perfil']}/horarios/{$a['hor']}")->assertStatus(302);
        $this->assertFalse(DB::table('parental_schedules')->where('id', $a['hor'])->exists());
    }
}
