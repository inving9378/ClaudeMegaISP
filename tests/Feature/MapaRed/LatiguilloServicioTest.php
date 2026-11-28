<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** #1499 (M-S9 F4b) — largo, conectores con aviso y estado del latiguillo. Datos sintéticos; correr SOLO por nombre de archivo. */
class LatiguilloServicioTest extends TestCase
{
    use DatabaseTransactions;

    private int $site = 0;
    private int $cable = 0;
    private int $equipo = 0;
    private int $entrada = 0;
    private int $conexion = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $now = now()->toDateTimeString();
        $proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'PRUEBA-ENT', 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->site = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto, 'classification' => 'project',
            'coords' => '[]', 'dialog' => 'site', 'data' => json_encode(['name' => 'PRUEBA-SITE']), 'text' => 'PRUEBA-SITE',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->cable = DB::table('mapared_cables')->insertGetId(['nombre' => 'CAB-E', 'numero_hilos' => 4, 'hilos_por_buffer' => 2, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('mapared_hilos')->where('cable_id', $this->cable)->delete();
        foreach ([[1, 1], [1, 2], [2, 1], [2, 2]] as [$b, $n]) {
            DB::table('mapared_hilos')->insert(['cable_id' => $this->cable, 'buffer' => $b, 'numero' => $n, 'created_at' => $now, 'updated_at' => $now]);
        }
        $this->equipo = DB::table('mapared_devices')->insertGetId(['name' => 'ODF E', 'type' => 'odf', 'layer_id' => $this->site, 'created_at' => $now, 'updated_at' => $now]);
        for ($i = 1; $i <= 2; $i++) {
            DB::table('mapared_devices_ports')->insert(['name' => "P$i", 'type' => 'in', 'vista' => 'atras', 'device_id' => $this->equipo, 'created_at' => $now, 'updated_at' => $now]);
        }
        $this->entrada = DB::table('mapared_site_entradas')->insertGetId(['layer_id' => $this->site, 'nombre' => 'E1', 'lado' => 'izquierda', 'posicion' => 0, 'tipo' => 'troncal', 'cable_id' => $this->cable, 'created_at' => $now, 'updated_at' => $now]);
        $this->conexion = DB::table('mapared_devices_ports_connections')->insertGetId(['from_type' => \App\Modules\Addons\MapaRed\Models\MapaRedDevicePort::class, 'from_id' => DB::table('mapared_devices_ports')->where('device_id', $this->equipo)->min('id'), 'to_type' => \App\Modules\Addons\MapaRed\Models\MapaRedDevicePort::class, 'to_id' => DB::table('mapared_devices_ports')->where('device_id', $this->equipo)->max('id'), 'from_element' => 'x', 'to_element' => 'x', 'layer_id' => $this->site, 'created_at' => $now, 'updated_at' => $now]);
        static $n = 0;
        $n++;
        $u = User::forceCreate(['name' => 'Prueba ent', 'login_user' => "prueba_ent_{$n}", 'email' => "prueba_ent_{$n}@sistema.local", 'estado' => 'activo']);
        foreach (['mapa_red_view', 'maps_site_edit'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u->givePermissionTo(['mapa_red_view', 'maps_site_edit']);
        $this->actingAs($u);
    }

    private function api(string $p = ''): string
    {
        return "/mapa-red/api/layers/{$this->site}/" . $p;
    }

    /** #2044 — rejillas ocultas: el largo sale del trazo por pasillos (px) × escala; sin trazo queda el manual. */
    public function test_sin_rejillas_el_largo_sale_del_trazo_y_el_manual_es_respaldo(): void
    {
        config(['mapared.rejillas_visibles' => false]);
        DB::table('mapared_cuartos')->insert(['layer_id' => $this->site, 'ancho_px' => 800, 'alto_px' => 600, 'metros_por_px' => 0.01, 'holgura_m' => 1, 'created_at' => now(), 'updated_at' => now()]);
        // Una ruta por rejillas que quedó guardada ya no cuenta.
        DB::table('mapared_rutas_rejilla')->insert(['layer_id' => $this->site, 'connection_id' => $this->conexion, 'desde' => '{"x":0,"y":0}', 'hasta' => '{"x":1,"y":1}', 'largo_px' => 900, 'created_at' => now(), 'updated_at' => now()]);
        $url = $this->api("latiguillos/{$this->conexion}");

        $this->getJson($url)->assertOk()->assertJsonPath('largo_calculado_m', null)->assertJsonPath('largo_m', null);
        $this->getJson($url . '?trazo_px=500')->assertOk()->assertJsonPath('largo_calculado_m', 6)->assertJsonPath('largo_m', 6);
        // La lectura no guarda lo que manda el navegador.
        $this->assertNull(DB::table('mapared_devices_ports_connections')->where('id', $this->conexion)->value('largo_calculado_m'));
        $this->putJson($url, ['holgura_m' => 2, 'trazo_px' => 500])->assertOk()->assertJsonPath('largo_calculado_m', 7);
        $this->putJson($url, ['largo_manual_m' => 3.5])->assertOk()->assertJsonPath('largo_calculado_m', null)->assertJsonPath('largo_m', 3.5);
        $this->getJson($url . '?trazo_px=-1')->assertStatus(422);
    }

    public function test_largo_desde_ruta_mas_holgura_y_manual_manda(): void
    {
        config(['mapared.rejillas_visibles' => true]);
        DB::table('mapared_cuartos')->insert(['layer_id' => $this->site, 'ancho_px' => 800, 'alto_px' => 600, 'metros_por_px' => 0.01, 'holgura_m' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->postJson($this->api('rejillas'), ['nombre' => 'R1', 'puntos' => [['x' => 0, 'y' => 100], ['x' => 400, 'y' => 100]]])->assertCreated();
        $this->postJson($this->api("entradas-site/{$this->entrada}/ruta"), ['connection_id' => $this->conexion, 'desde' => ['x' => 0, 'y' => 100], 'hasta' => ['x' => 300, 'y' => 100]])->assertOk();
        $this->getJson($this->api("latiguillos/{$this->conexion}"))->assertOk()->assertJsonPath('largo_calculado_m', 4)->assertJsonPath('largo_m', 4);
        $this->putJson($this->api("latiguillos/{$this->conexion}"), ['holgura_m' => 2])->assertOk()->assertJsonPath('largo_calculado_m', 5);
        $this->putJson($this->api("latiguillos/{$this->conexion}"), ['largo_manual_m' => 7.5, 'etiqueta' => 'LAT-1', 'nota' => 'x'])->assertOk()
            ->assertJsonPath('largo_m', 7.5)->assertJsonPath('largo_calculado_m', 5)->assertJsonPath('etiqueta', 'LAT-1');
    }

    public function test_aviso_apc_con_upc_y_conector_invalido(): void
    {
        $this->putJson($this->api("latiguillos/{$this->conexion}"), ['conector_a' => 'SC/APC', 'conector_b' => 'SC/UPC'])->assertOk()->assertJsonPath('conector_a', 'SC/APC');
        $this->assertNotNull($this->getJson($this->api("latiguillos/{$this->conexion}"))->json('aviso'));
        $this->putJson($this->api("latiguillos/{$this->conexion}"), ['conector_b' => 'SC/APC'])->assertOk()->assertJsonPath('aviso', null);
        $this->putJson($this->api("latiguillos/{$this->conexion}"), ['conector_a' => 'XX'])->assertStatus(422);
    }

    public function test_estado_instalado_guarda_quien_y_cuando_y_otro_site_da_404(): void
    {
        $this->postJson($this->api("latiguillos/{$this->conexion}/estado"), ['estado' => 'instalado'])->assertOk()->assertJsonPath('estado', 'instalado')->assertJsonPath('instalado_por', auth()->id());
        $this->assertNotNull(DB::table('mapared_devices_ports_connections')->where('id', $this->conexion)->value('instalado_at'));
        $this->postJson($this->api("latiguillos/{$this->conexion}/estado"), ['estado' => 'planeado'])->assertOk()->assertJsonPath('instalado_por', null);
        $this->getJson("/mapa-red/api/layers/999999/latiguillos/{$this->conexion}")->assertNotFound();
    }
}
