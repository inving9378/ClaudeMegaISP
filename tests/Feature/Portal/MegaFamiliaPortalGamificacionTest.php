<?php

namespace Tests\Feature\Portal;

use Illuminate\Support\Facades\DB;

/**
 * Aislamiento de las ESCRITURAS de gamificación de MegaFamilia en el portal (geocercas,
 * tareas y asignaciones). Con ids del cliente B: 403 y la fila de B intacta; el dueño: 302
 * y la fila creada o cambiada. Datos inventados, rollback por transacción.
 */
class MegaFamiliaPortalGamificacionTest extends PortalTestCase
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

    /** Cliente con cuenta, perfil, geocerca, tarea y asignación propias. */
    private function escenario(): array
    {
        $cmi    = $this->crearClientePortal();
        $cuenta = $this->crearCuenta($cmi->client_id);
        $perfil = DB::table('parental_profiles')->insertGetId([
            'account_id' => $cuenta, 'client_isp_id' => $cmi->client_id,
            'name' => 'Hijo ' . $cuenta, 'age' => 10, 'active' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $geo = DB::table('parental_geofences')->insertGetId([
            'profile_id' => $perfil, 'client_isp_id' => $cmi->client_id, 'name' => 'Casa ' . $cuenta, 'type' => 'circle',
            'lat' => 19.4326, 'lng' => -99.1332, 'radius_meters' => 100,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $tarea = DB::table('parental_tasks')->insertGetId([
            'account_id' => $cuenta, 'client_isp_id' => $cmi->client_id, 'profile_id' => $perfil, 'title' => 'Tarea ' . $cuenta,
            'points' => 5, 'assignment_type' => 'cada_uno', 'status' => 'pending',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $asig = DB::table('parental_task_assignments')->insertGetId([
            'task_id' => $tarea, 'profile_id' => $perfil, 'account_id' => $cuenta, 'client_isp_id' => $cmi->client_id, 'status' => 'pending',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return compact('cmi', 'cuenta', 'perfil', 'geo', 'tarea', 'asig');
    }

    private function datosGeocerca(int $perfil, string $nombre = 'Nueva'): array
    {
        return [
            'profile_id' => $perfil, 'nombre' => $nombre, 'tipo' => 'circle',
            'latitud' => 19.5, 'longitud' => -99.2, 'radio_metros' => 200,
        ];
    }

    public function test_geocercas_ajenas_dan_403_y_no_cambian(): void
    {
        $a = $this->escenario();
        $b = $this->escenario();
        $this->actingAs($a['cmi'], 'cliente');

        $this->post('/portal/megafamilia/geocercas', $this->datosGeocerca($b['perfil'], 'Intruso'))->assertStatus(403);
        $this->get("/portal/megafamilia/geocercas/{$b['geo']}/edit")->assertStatus(403);
        $this->put("/portal/megafamilia/geocercas/{$b['geo']}", $this->datosGeocerca($a['perfil'], 'Hack'))->assertStatus(403);
        // Mover una geocerca propia al perfil de B tampoco se permite.
        $this->put("/portal/megafamilia/geocercas/{$a['geo']}", $this->datosGeocerca($b['perfil'], 'Mover'))->assertStatus(403);
        $this->delete("/portal/megafamilia/geocercas/{$b['geo']}")->assertStatus(403);

        $this->assertSame('Casa ' . $b['cuenta'], DB::table('parental_geofences')->where('id', $b['geo'])->value('name'));
        $this->assertSame($a['perfil'], (int) DB::table('parental_geofences')->where('id', $a['geo'])->value('profile_id'));
        $this->assertSame(0, DB::table('parental_geofences')->whereIn('name', ['Intruso', 'Hack', 'Mover'])->count());
    }

    public function test_geocercas_del_dueno_crean_editan_y_borran(): void
    {
        $a = $this->escenario();
        $this->actingAs($a['cmi'], 'cliente');

        $this->post('/portal/megafamilia/geocercas', $this->datosGeocerca($a['perfil']))->assertStatus(302);
        $this->assertSame(1, DB::table('parental_geofences')->where('profile_id', $a['perfil'])->where('name', 'Nueva')->count());

        $this->put("/portal/megafamilia/geocercas/{$a['geo']}", $this->datosGeocerca($a['perfil'], 'Editada'))->assertStatus(302);
        $this->assertSame('Editada', DB::table('parental_geofences')->where('id', $a['geo'])->value('name'));

        $this->delete("/portal/megafamilia/geocercas/{$a['geo']}")->assertStatus(302);
        $this->assertFalse(DB::table('parental_geofences')->where('id', $a['geo'])->exists());
    }

    public function test_tareas_ajenas_dan_403_y_no_cambian(): void
    {
        $a = $this->escenario();
        $b = $this->escenario();
        $this->actingAs($a['cmi'], 'cliente');

        $datos = ['titulo' => 'Intruso', 'assignment_type' => 'cada_uno'];
        $this->post('/portal/megafamilia/tareas', $datos + ['profiles' => [$b['perfil']]])->assertStatus(403);
        // Perfil propio mezclado con uno de B.
        $this->post('/portal/megafamilia/tareas', $datos + ['profiles' => [$a['perfil'], $b['perfil']]])->assertStatus(403);
        $this->delete("/portal/megafamilia/tareas/{$b['tarea']}")->assertStatus(403);
        $this->post("/portal/megafamilia/asignaciones/{$b['asig']}/completar")->assertStatus(403);

        $this->assertSame(0, DB::table('parental_tasks')->where('title', 'Intruso')->count());
        $this->assertTrue(DB::table('parental_tasks')->where('id', $b['tarea'])->exists());
        $this->assertSame('pending', DB::table('parental_task_assignments')->where('id', $b['asig'])->value('status'));
    }

    public function test_tareas_del_dueno_crean_completan_y_borran(): void
    {
        $a = $this->escenario();
        $this->actingAs($a['cmi'], 'cliente');

        $this->post('/portal/megafamilia/tareas', [
            'titulo' => 'Ordenar cuarto', 'assignment_type' => 'cada_uno', 'profiles' => [$a['perfil']],
        ])->assertStatus(302);
        $this->assertSame(1, DB::table('parental_tasks')->where('account_id', $a['cuenta'])->where('title', 'Ordenar cuarto')->count());

        $this->post("/portal/megafamilia/asignaciones/{$a['asig']}/completar")->assertStatus(302);
        $this->assertSame('completed', DB::table('parental_task_assignments')->where('id', $a['asig'])->value('status'));

        $this->delete("/portal/megafamilia/tareas/{$a['tarea']}")->assertStatus(302);
        $this->assertFalse(DB::table('parental_tasks')->where('id', $a['tarea'])->exists());
    }

    public function test_vista_previa_del_dueno_dice_canjear_desde_el_portal(): void
    {
        $a = $this->escenario();
        $this->actingAs($a['cmi'], 'cliente');
        DB::table('parental_rewards')->insert([
            'profile_id' => $a['perfil'], 'client_isp_id' => $a['cmi']->client_id, 'type' => 'points', 'detail' => 'Helado', 'value' => 10,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $r = $this->get("/portal/hijo-megafamilia/{$a['perfil']}");
        $r->assertStatus(200);
        $r->assertSee('Canjear (desde el portal)');
        $r->assertDontSee('Canjear (en app)');
    }
}
