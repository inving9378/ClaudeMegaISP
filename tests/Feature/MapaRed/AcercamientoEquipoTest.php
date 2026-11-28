<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * #1401 (M-S5) — GET .../equipos/{id}/acercamiento: equipo, vecinos del rack, puertos y conexiones
 * en una sola petición. Datos sintéticos en transacción; correr SOLO por nombre de archivo.
 */
class AcercamientoEquipoTest extends TestCase
{
    use DatabaseTransactions;

    private int $site;
    private int $a;
    private int $b;
    private int $pa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $now = now()->toDateTimeString();
        $proy = DB::table('mapared_proyects')->insertGetId(['name' => 'PRUEBA-ACERCA', 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->site = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'project_id' => $proy, 'classification' => 'project',
            'coords' => '[]', 'dialog' => 'site', 'data' => json_encode(['name' => 'S']), 'text' => 'S', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $dev = fn (array $x) => DB::table('mapared_devices')->insertGetId($x + ['layer_id' => $this->site, 'data' => '[]', 'created_at' => $now, 'updated_at' => $now]);
        $rack = $dev(['name' => 'Rack', 'type' => 'rack']);
        $this->a = $dev(['name' => 'Eq A', 'type' => 'switch', 'parent_id' => $rack, 'rack_u' => 1, 'alto_u' => 1]);
        $this->b = $dev(['name' => 'Eq B', 'type' => 'switch', 'parent_id' => $rack, 'rack_u' => 2, 'alto_u' => 1]);
        $port = fn (int $d, string $n) => DB::table('mapared_devices_ports')->insertGetId([
            'name' => $n, 'type' => 'out', 'device_id' => $d, 'conector_tipo' => 'sc_apc', 'transceiver' => 'SFP+', 'vista' => 'frente', 'pos_x' => 10, 'pos_y' => 20, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->pa = $port($this->a, '01');
        $pb = $port($this->b, '07');
        $conn = DB::table('mapared_devices_ports_connections')->insertGetId([
            'from_id' => $this->pa, 'to_id' => $pb, 'from_type' => 'App\\Modules\\Addons\\MapaRed\\Models\\MapaRedDevicePort',
            'to_type' => 'App\\Modules\\Addons\\MapaRed\\Models\\MapaRedDevicePort', 'layer_id' => $this->site,
            'from_element' => 'a', 'to_element' => 'b', 'connection_type' => 'port-to-port', 'color' => '#ff0000', 'data' => json_encode([]), 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('mapared_cuartos')->insert(['layer_id' => $this->site, 'ancho_px' => 100, 'alto_px' => 100, 'metros_por_px' => 0.05, 'holgura_m' => 1, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('mapared_rutas_rejilla')->insert(['layer_id' => $this->site, 'connection_id' => $conn, 'desde' => '{"x":0,"y":0}', 'hasta' => '{"x":1,"y":1}', 'largo_px' => 50, 'created_at' => $now, 'updated_at' => $now]);
        static $n = 0;
        $n++;
        $u = User::forceCreate(['name' => 'Prueba acerca', 'login_user' => "prueba_acerca_{$n}", 'email' => "prueba_acerca_{$n}@sistema.local", 'estado' => 'activo']);
        Permission::firstOrCreate(['name' => 'mapa_red_view', 'guard_name' => 'web']);
        $u->givePermissionTo('mapa_red_view');
        $this->actingAs($u);
    }

    /** #2044 — rejillas ocultas: no usa la ruta por rejillas; manda escala y holgura para calcular desde el trazo. */
    public function test_sin_rejillas_entrega_escala_y_holgura_para_el_trazo(): void
    {
        config(['mapared.rejillas_visibles' => false]);
        $url = "/mapa-red/api/layers/{$this->site}/equipos/{$this->a}/acercamiento";
        $r = $this->getJson($url)->assertOk()->assertJsonPath('conexiones.0.largo_m', null);
        $this->assertEquals(0.05, $r->json('escala_trazo_m_px'));
        $this->assertEquals(1, $r->json('conexiones.0.holgura_m'));
        DB::table('mapared_devices_ports_connections')->where('layer_id', $this->site)->update(['largo_manual_m' => 4]);
        $r = $this->getJson($url)->assertOk();
        $this->assertEquals(4, $r->json('conexiones.0.largo_m'));
        $this->assertEquals(4, $r->json('material.metros'));
    }

    public function test_devuelve_equipo_vecinos_puertos_y_conexion_con_destino(): void
    {
        config(['mapared.rejillas_visibles' => true]);
        $r = $this->getJson("/mapa-red/api/layers/{$this->site}/equipos/{$this->a}/acercamiento")->assertOk();
        $r->assertJsonPath('equipo.name', 'Eq A')->assertJsonPath('rack.name', 'Rack');
        $this->assertSame([$this->a, $this->b], array_column($r->json('vecinos'), 'id'));
        $this->assertCount(1, $r->json('puertos'));
        $this->assertSame('sc_apc', $r->json('puertos.0.conector'));
        $this->assertSame('SFP+', $r->json('puertos.0.transceiver'));
        $r->assertJsonPath('conexiones.0.conector', 'sc_apc');
        $r->assertJsonPath('material.metros', 2.5);
        $r->assertJsonPath('conexiones.0.destino', 'Eq B · 07')->assertJsonPath('conexiones.0.puerto_id', $this->pa);
        $this->assertEquals(2.5, $r->json('conexiones.0.largo_m'));
    }

    public function test_puerto_con_hilo_asignado_trae_tubo_hilo_entrada_y_estado(): void
    {
        $now = now()->toDateTimeString();
        $cable = DB::table('mapared_cables')->insertGetId(['nombre' => 'Cable T', 'numero_hilos' => 12, 'created_at' => $now, 'updated_at' => $now]);
        $hilo = DB::table('mapared_hilos')->insertGetId(['cable_id' => $cable, 'buffer' => 2, 'numero' => 5, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('mapared_asignaciones_hilo')->insert(['layer_id' => $this->site, 'cable_id' => $cable, 'hilo_id' => $hilo, 'device_port_id' => $this->pa, 'estado' => 'instalado', 'created_at' => $now, 'updated_at' => $now]);
        $r = $this->getJson("/mapa-red/api/layers/{$this->site}/equipos/{$this->a}/acercamiento")->assertOk();
        $r->assertJsonPath('puertos.0.asignacion.tubo', 2)->assertJsonPath('puertos.0.asignacion.hilo', 5)
            ->assertJsonPath('puertos.0.asignacion.estado', 'instalado')->assertJsonPath('puertos.0.asignacion.cable', 'Cable T');
    }

    public function test_equipo_de_otro_site_da_404(): void
    {
        $this->getJson('/mapa-red/api/layers/999999/equipos/' . $this->a . '/acercamiento')->assertNotFound();
    }

    public function test_pocas_consultas(): void
    {
        DB::enableQueryLog();
        $this->getJson("/mapa-red/api/layers/{$this->site}/equipos/{$this->a}/acercamiento")->assertOk();
        $this->assertLessThan(25, count(DB::getQueryLog()));
    }
}
