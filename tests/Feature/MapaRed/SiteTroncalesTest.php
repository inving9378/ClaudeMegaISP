<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * #1400 (M-S4) — troncales del site: recorrido por rejillas, largo y cara. Datos sintéticos dentro de
 * una transacción. Correr SOLO por nombre de archivo (megaisp_test).
 */
class SiteTroncalesTest extends TestCase
{
    use DatabaseTransactions;

    private int $site = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $now = now()->toDateTimeString();
        $proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'PRUEBA-TRONCALES', 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->site = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto, 'classification' => 'project',
            'coords' => '[]', 'dialog' => 'site', 'data' => json_encode(['name' => 'PRUEBA-SITE']), 'text' => 'PRUEBA-SITE',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        static $n = 0;
        $n++;
        $u = User::forceCreate(['name' => 'Prueba troncales', 'login_user' => "prueba_tro_{$n}", 'email' => "prueba_tro_{$n}@sistema.local", 'estado' => 'activo']);
        foreach (['mapa_red_view', 'maps_site_edit'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u->givePermissionTo(['mapa_red_view', 'maps_site_edit']);
        $this->actingAs($u);
    }

    private function base(): string
    {
        return "/mapa-red/api/layers/{$this->site}";
    }

    public function test_troncal_con_tres_rejillas_muestra_recorrido_y_largo(): void
    {
        $now = now()->toDateTimeString();
        $rack = DB::table('mapared_devices')->insertGetId(['name' => 'Rack P', 'type' => 'rack', 'layer_id' => $this->site, 'created_at' => $now, 'updated_at' => $now]);
        $odf = DB::table('mapared_devices')->insertGetId(['name' => 'ODF P', 'type' => 'odf', 'layer_id' => $this->site, 'parent_id' => $rack, 'created_at' => $now, 'updated_at' => $now]);
        $puerto = DB::table('mapared_devices_ports')->insertGetId(['name' => 'P1', 'type' => 'in', 'device_id' => $odf, 'created_at' => $now, 'updated_at' => $now]);
        $conn = DB::table('mapared_devices_ports_connections')->insertGetId([
            'from_type' => 'x', 'from_id' => 1, 'from_element' => 'x', 'to_element' => 'x', 'to_type' => 'App\\Modules\\Addons\\MapaRed\\Models\\MapaRedDevicePort', 'to_id' => $puerto,
            'layer_id' => $this->site, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $entrada = $this->postJson($this->base() . '/entradas-site', ['nombre' => 'E-norte', 'lado' => 'izquierda', 'posicion' => 100])->json('entradas.0.id');
        $ids = [];
        foreach ([[0, 100, 300, 100], [300, 100, 300, 400], [300, 400, 700, 400]] as $i => [$x1, $y1, $x2, $y2]) {
            $ids[] = $this->postJson($this->base() . '/rejillas', ['nombre' => 'G' . ($i + 1), 'puntos' => [['x' => $x1, 'y' => $y1], ['x' => $x2, 'y' => $y2]]])->assertCreated()->json('rejillas.' . $i . '.id');
        }
        $this->postJson($this->base() . '/rutas-rejilla', ['cables' => [['connection_id' => $conn, 'desde' => ['x' => 0, 'y' => 100], 'hasta' => ['x' => 700, 'y' => 400]]]])->assertOk();

        // #1438: sin vincular a una entrada sale como «sin entrada» con aviso.
        $this->getJson($this->base() . '/troncales')->assertOk()->assertJsonCount(1, 'troncales')
            ->assertJsonPath('troncales.0.sin_entrada', true)->assertJsonPath('troncales.0.entrada', null);

        $this->postJson($this->base() . '/troncales/vincular', ['connection_id' => $conn, 'entrada_id' => $entrada])->assertOk();
        $r = $this->getJson($this->base() . '/troncales')->assertOk();
        $r->assertJsonCount(1, 'troncales')
            ->assertJsonPath('troncales.0.entrada.nombre', 'E-norte')
            ->assertJsonPath('troncales.0.rack.nombre', 'Rack P')
            ->assertJsonPath('troncales.0.equipo.nombre', 'ODF P')
            ->assertJsonPath('troncales.0.puerto.nombre', 'P1')
            ->assertJsonPath('troncales.0.largo_px', 1000)
            ->assertJsonCount(3, 'troncales.0.rejillas');
        $this->assertSame($ids, array_column($r->json('troncales.0.rejillas'), 'id'));

        // Cara: sin columna `vista` (o puerto de frente) es frente; «atras» no la incluye.
        $this->getJson($this->base() . '/troncales?cara=frente')->assertJsonCount(1, 'troncales');
        $this->getJson($this->base() . '/troncales?cara=atras')->assertJsonCount(0, 'troncales');
        $this->getJson($this->base() . '/troncales?cara=lado')->assertStatus(422);
    }

    public function test_site_sin_troncales_responde_vacio_y_vincular_pide_permiso(): void
    {
        $this->getJson($this->base() . '/troncales')->assertOk()->assertJsonPath('troncales', []);
        $this->actingAs(User::forceCreate(['name' => 'Solo ver', 'login_user' => 'prueba_tro_ver', 'email' => 'prueba_tro_ver@sistema.local', 'estado' => 'activo'])->givePermissionTo('mapa_red_view'));
        $this->postJson($this->base() . '/troncales/vincular', ['connection_id' => 1])->assertForbidden();
    }
}
