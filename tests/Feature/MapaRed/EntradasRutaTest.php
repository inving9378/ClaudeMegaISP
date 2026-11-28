<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** #1478 (M-S8 F2a) — entradas con cable/tubos/hilos y ruta por rejillas con largo. Datos sintéticos; correr SOLO por nombre de archivo. */
class EntradasRutaTest extends TestCase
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
        $this->conexion = DB::table('mapared_devices_ports_connections')->insertGetId(['from_type' => 'x', 'from_id' => 1, 'to_type' => 'x', 'to_id' => 1, 'from_element' => 'x', 'to_element' => 'x', 'layer_id' => $this->site, 'created_at' => $now, 'updated_at' => $now]);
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

    public function test_entradas_detalle_cuenta_tubos_asignados_e_instalados(): void
    {
        $this->postJson($this->api('asignaciones'), ['cable_id' => $this->cable, 'equipo_id' => $this->equipo, 'tubo' => 1, 'aplicar' => true])->assertOk();
        $this->postJson($this->api('asignaciones/marcar'), ['estado' => 'instalado', 'cable_id' => $this->cable, 'tubo' => 1])->assertOk();
        $r = $this->getJson($this->api('entradas-detalle'))->assertOk();
        $r->assertJsonPath('entradas.0.cable', 'CAB-E')->assertJsonPath('entradas.0.hilos', 4)->assertJsonPath('entradas.0.asignados', 2)
            ->assertJsonPath('entradas.0.instalados', 2)->assertJsonPath('entradas.0.tubos.1.asignados', 0);
        $this->assertNotEmpty($r->json('entradas.0.tubos.0.hex'));
    }

    public function test_proponer_no_escribe_y_guardar_deja_la_ruta_con_largo(): void
    {
        $rej = $this->postJson($this->api('rejillas'), ['nombre' => 'R1', 'puntos' => [['x' => 0, 'y' => 100], ['x' => 400, 'y' => 100]]])->assertCreated();
        $qs = '?equipo_id=' . $this->equipo . '&desde[x]=0&desde[y]=100&hasta[x]=300&hasta[y]=100';
        $r = $this->getJson($this->api("entradas-site/{$this->entrada}/ruta-propuesta") . $qs)->assertOk();
        $r->assertJsonCount(2, 'puertos_traseros')->assertJsonPath('puertos_traseros.0.libre', true)->assertJsonPath('ruta.largo_px', 300);
        $this->assertSame(0, DB::table('mapared_rutas_rejilla')->count());

        $body = ['connection_id' => $this->conexion, 'desde' => ['x' => 0, 'y' => 100], 'hasta' => ['x' => 300, 'y' => 100]];
        $this->postJson($this->api("entradas-site/{$this->entrada}/ruta"), $body)->assertOk()->assertJsonPath('guardada', true)->assertJsonPath('largo_px', 300);
        $this->assertSame($this->entrada, (int) DB::table('mapared_rutas_rejilla')->where('connection_id', $this->conexion)->value('entrada_id'));
        $this->getJson($this->api('entradas-detalle'))->assertJsonPath('entradas.0.rutas.0.largo_px', 300);
    }

    public function test_sin_rejillas_no_guarda_y_escribir_pide_permiso(): void
    {
        $body = ['connection_id' => $this->conexion, 'desde' => ['x' => 0, 'y' => 0], 'hasta' => ['x' => 5, 'y' => 5]];
        $this->postJson($this->api("entradas-site/{$this->entrada}/ruta"), $body)->assertOk()->assertJsonPath('guardada', false);
        $this->assertSame(0, DB::table('mapared_rutas_rejilla')->count());
        $this->actingAs(User::forceCreate(['name' => 'Solo ver', 'login_user' => 'prueba_ent_ver', 'email' => 'prueba_ent_ver@sistema.local', 'estado' => 'activo'])->givePermissionTo('mapa_red_view'));
        $this->postJson($this->api("entradas-site/{$this->entrada}/ruta"), $body)->assertForbidden();
    }
}
