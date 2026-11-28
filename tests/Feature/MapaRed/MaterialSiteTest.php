<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use App\Modules\Addons\MapaRed\Services\MaterialSiteService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * #1402 (M-S6) — material del site: cálculo, precios y ajustes. Datos sintéticos en transacción.
 * Correr SOLO por nombre de archivo (megaisp_test).
 */
class MaterialSiteTest extends TestCase
{
    use DatabaseTransactions;

    private int $site = 0;
    private int $puertoA = 0;
    private int $puertoB = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $now = now()->toDateTimeString();
        $proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'PRUEBA-MATERIAL', 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->site = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto, 'classification' => 'project',
            'coords' => '[]', 'dialog' => 'site', 'data' => json_encode(['name' => 'PRUEBA-SITE']), 'text' => 'PRUEBA-SITE', 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('mapared_cuartos')->insert(['layer_id' => $this->site, 'ancho_px' => 2000, 'alto_px' => 800, 'metros_por_px' => 0.01, 'holgura_m' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $equipo = fn (string $tipo, int $x, ?int $padre = null) => DB::table('mapared_devices')->insertGetId([
            'name' => "PRUEBA-$tipo-$x", 'type' => $tipo, 'layer_id' => $this->site, 'parent_id' => $padre, 'position_x' => $x, 'position_y' => 0,
            'data' => '[]', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $rack1 = $equipo('rack', 0);
        $rack2 = $equipo('rack', 1000);
        $sw1 = $equipo('switch', 0, $rack1);
        $sw2 = $equipo('switch', 0, $rack2);
        $equipo('organizer', 0, $rack1);
        $puerto = fn (int $dev, string $conector, ?string $trx) => DB::table('mapared_devices_ports')->insertGetId([
            'name' => 'p', 'type' => 'in', 'device_id' => $dev, 'conector_tipo' => $conector, 'transceiver' => $trx, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->puertoA = $puerto($sw1, 'SC/APC', 'SFP');
        $this->puertoB = $puerto($sw2, 'LC/UPC', null);
        DB::table('mapared_devices_ports_connections')->insert([
            'from_type' => MapaRedDevicePort::class, 'from_id' => $this->puertoA, 'to_type' => MapaRedDevicePort::class, 'to_id' => $this->puertoB,
            'connection_type' => 'port-to-port', 'layer_id' => $this->site, 'created_at' => $now, 'updated_at' => $now,
            'from_element' => "prueba-port-{$this->puertoA}", 'to_element' => "prueba-port-{$this->puertoB}",
        ]);
        foreach (['latiguillo' => 100, 'conector_sc_apc' => 10, 'conector_lc_upc' => 20, 'cable_m' => 5, 'transceiver' => 200, 'organizador' => 50] as $clave => $precio) {
            DB::table('mapared_material_precios')->where('clave', $clave)->update(['precio_unitario' => $precio]);
        }
        DB::table('mapared_material_precios')->whereNotIn('clave', ['latiguillo', 'conector_sc_apc', 'conector_lc_upc', 'cable_m', 'transceiver', 'organizador'])->update(['precio_unitario' => null]);
        DB::table('mapared_material_ajustes')->update(['iva_pct' => 16, 'merma_pct' => 5]);
    }

    private function usuario(array $permisos): User
    {
        static $n = 0;
        $n++;
        $u = User::forceCreate(['name' => 'Prueba material', 'login_user' => "prueba_material_{$n}", 'email' => "prueba_material_{$n}@sistema.local", 'estado' => 'activo']);
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u->givePermissionTo($permisos);

        return $u;
    }

    /** #2044 — la línea «rejilla por metro» solo existe con las rejillas visibles. */
    public function test_rejillas_ocultas_sin_linea_de_rejilla_por_metro(): void
    {
        DB::table('mapared_material_precios')->where('clave', 'rejilla_m')->update(['precio_unitario' => 7]);

        config(['mapared.rejillas_visibles' => false]);
        $oculto = app(MaterialSiteService::class)->calcular($this->site);
        $this->assertNotContains('rejilla_m', array_column($oculto['lineas'], 'clave'));
        $this->assertEqualsWithDelta(437.75, $oculto['subtotal'], 0.001);
        $this->assertEqualsWithDelta(437.75, collect($oculto['por_rack'])->sum('costo'), 0.001);
        $this->assertSame(0, $oculto['avisos']['conceptos_sin_precio']);

        config(['mapared.rejillas_visibles' => true]);
        $visible = app(MaterialSiteService::class)->calcular($this->site);
        $this->assertEquals(11.55, collect($visible['lineas'])->keyBy('clave')['rejilla_m']['cantidad']);
        $this->assertEqualsWithDelta(437.75 + 11.55 * 7, $visible['subtotal'], 0.001);
    }

    public function test_el_total_coincide_con_la_suma_manual(): void
    {
        config(['mapared.rejillas_visibles' => true]);
        $m = app(MaterialSiteService::class)->calcular($this->site);

        // 10 m de ruta (1000 px × 0.01) + 1 m de holgura, +5 % de merma = 11.55 m.
        $this->assertSame(1, $m['kpis']['conexiones']);
        $this->assertEqualsWithDelta(11.55, $m['kpis']['metros'], 0.001);
        $this->assertSame(2, $m['kpis']['conectores']);
        // 1 latiguillo 100 + SC/APC 10 + LC/UPC 20 + cable 11.55×5 + transceiver 200 + organizador 50 = 437.75
        $this->assertEqualsWithDelta(437.75, $m['subtotal'], 0.001);
        $this->assertEqualsWithDelta(70.04, $m['iva'], 0.001);
        $this->assertEqualsWithDelta(507.79, $m['kpis']['total_con_iva'], 0.001);
        $this->assertSame(1, $m['conectores_por_tipo']['SC/APC']);
        // Los conceptos con cantidad pero sin precio (rejilla) se avisan y no suman.
        $this->assertSame(1, $m['avisos']['conceptos_sin_precio']);
    }

    public function test_un_empalme_y_un_pigtail_por_hilo_terminado_sin_duplicar(): void
    {
        $now = now()->toDateTimeString();
        foreach ([1, 2] as $n) {
            DB::table('mapared_asignaciones_hilo')->insert([
                'layer_id' => $this->site, 'cable_id' => 900 + $n, 'hilo_id' => 9000 + $n, 'device_port_id' => $n === 1 ? $this->puertoA : $this->puertoB,
                'largo_px' => 1000, 'estado' => 'planeado', 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        $m = app(MaterialSiteService::class)->calcular($this->site);
        $t = $m['terminaciones_odf'];
        $this->assertSame(2, $t['hilos']);
        $this->assertSame(2, $t['empalmes']);
        $this->assertSame(2, $t['pigtails']);
        // (1000 px × 0.01 + 1 m holgura) × 1.05 = 11.55 m por hilo.
        $this->assertEqualsWithDelta(23.1, $t['metros_ruta'], 0.001);
        $lineas = collect($m['lineas'])->keyBy('clave');
        $this->assertEquals(2, $lineas['pigtail']['cantidad']);
        $this->assertEquals(2, $lineas['empalme']['cantidad']);
        // Sin precios: el cálculo no inventa importes para pigtail/empalme.
        $this->assertTrue($lineas['pigtail']['sin_precio']);
    }

    public function test_sin_rutas_ni_precios_no_falla(): void
    {
        DB::table('mapared_cuartos')->where('layer_id', $this->site)->delete();
        DB::table('mapared_material_precios')->update(['precio_unitario' => null]);
        $m = app(MaterialSiteService::class)->calcular($this->site);

        $this->assertSame(1, $m['avisos']['conexiones_sin_largo']);
        $this->assertTrue($m['avisos']['sin_escala_cuarto']);
        $this->assertEquals(0, $m['total']);
    }

    public function test_cambiar_un_precio_recalcula_y_exporta(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view', 'maps_site_edit']));

        $this->putJson("/mapa-red/api/layers/{$this->site}/material", ['precios' => [['clave' => 'latiguillo', 'precio_unitario' => 300]], 'ajustes' => ['iva_pct' => 0]])
            ->assertOk()->assertJsonPath('subtotal', 637.75)->assertJsonPath('total', 637.75);
        $this->get("/mapa-red/api/layers/{$this->site}/material/excel")->assertOk();
        $this->get("/mapa-red/api/layers/{$this->site}/material/pdf")->assertOk();
    }

    public function test_solo_con_ver_no_puede_guardar_precios(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view']));
        $this->getJson("/mapa-red/api/layers/{$this->site}/material")->assertOk();
        $this->putJson("/mapa-red/api/layers/{$this->site}/material", ['precios' => [['clave' => 'latiguillo', 'precio_unitario' => 1]]])->assertForbidden();
    }
}
