<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Models\MapaRedSiteInfo;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * #1397 (M-S1) — GET/PUT /mapa-red/api/layers/{site}/info. Datos sintéticos en transacción.
 * Correr SOLO por nombre de archivo (megaisp_test).
 */
class SiteInfoTest extends TestCase
{
    use DatabaseTransactions;

    private int $site = 0;
    private int $rack = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $now = now()->toDateTimeString();
        $proyecto = DB::table('mapared_proyects')->insertGetId([
            'name' => 'PRUEBA-INFO', 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->site = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'dialog' => 'site', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto,
            'classification' => 'project', 'coords' => json_encode(['lat' => 19.4, 'lng' => -99.1]),
            'data' => json_encode(['name' => 'PRUEBA-SITE']), 'text' => 'PRUEBA-SITE', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->rack = DB::table('mapared_devices')->insertGetId([
            'name' => 'PRUEBA-RACK', 'type' => 'rack', 'layer_id' => $this->site, 'position_x' => 0, 'position_y' => 0,
            'data' => '{}', 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('mapared_devices')->insert([
            'name' => 'PRUEBA-OLT', 'type' => 'olt', 'layer_id' => $this->site, 'parent_id' => $this->rack, 'rack_u' => 1,
            'alto_u' => 2, 'position_x' => 0, 'position_y' => 0, 'data' => '{}', 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    private function usuario(array $permisos): User
    {
        static $n = 0;
        $n++;
        $u = User::forceCreate(['name' => 'Prueba info site', 'login_user' => "prueba_info_site_{$n}",
            'email' => "prueba_info_site_{$n}@sistema.local", 'estado' => 'activo']);
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u->givePermissionTo($permisos);

        return $u;
    }

    private function cuerpo(array $extra = []): array
    {
        return array_merge(['name' => 'Nuevo nombre', 'description' => 'Desc', 'estado' => 'en_construccion',
            'direccion' => 'Calle 1', 'lat' => 20.5, 'lng' => -100.2, 'largo_m' => 6, 'ancho_m' => 4, 'holgura_m' => 1.5], $extra);
    }

    public function test_site_sin_ficha_abre_con_valores_por_defecto_y_ocupacion(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view']));
        $r = $this->getJson("/mapa-red/api/layers/{$this->site}/info")->assertOk();
        $this->assertSame('activo', $r->json('estado'));
        $this->assertEquals(1, $r->json('holgura_m'));
        $this->assertSame(2, $r->json('racks.0.usadas_u'));
        $this->assertSame(42, $r->json('racks.0.total_u'));
        $this->assertGreaterThanOrEqual(5, count($r->json('tipos')));
        $this->assertSame(0, MapaRedSiteInfo::count() - MapaRedSiteInfo::where('layer_id', '!=', $this->site)->count());
    }

    /** #2184: un rack nunca acomodado (sin rack_u ni alto_u) cuenta el alto calculado de sus equipos. */
    public function test_rack_nunca_acomodado_suma_el_alto_calculado(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view']));
        $fila = ['layer_id' => $this->site, 'parent_id' => $this->rack, 'position_x' => 0, 'position_y' => 0,
            'created_at' => now()->toDateTimeString(), 'updated_at' => now()->toDateTimeString()];
        DB::table('mapared_devices')->where('parent_id', $this->rack)->update(['rack_u' => null, 'alto_u' => null]);
        DB::table('mapared_devices')->insert($fila + ['name' => 'PRUEBA-SW', 'type' => 'switch', 'data' => '{}']);
        DB::table('mapared_devices')->insert($fila + ['name' => 'PRUEBA-ODF', 'type' => 'organizer',
            'data' => json_encode(['rows' => 2, 'columns' => 24])]);

        // OLT 2 U + switch 1 U + organizador de 48 puertos por lado a 24 por U = 2 U.
        $this->assertSame(5, $this->getJson("/mapa-red/api/layers/{$this->site}/info")->assertOk()->json('racks.0.usadas_u'));
    }

    /** #1397 bug de la vista previa: la pestaña abre igual con la lista de tipos cargada… */
    public function test_abre_la_pestana_con_tipos_cargados(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view']));
        $tipos = $this->getJson("/mapa-red/api/layers/{$this->site}/info")->assertOk()->json('tipos');
        $this->assertNotEmpty($tipos);
        $this->assertSame(['id', 'nombre'], array_keys($tipos[0]));
    }

    /** …y sin ningún tipo activo: responde la ficha con la lista vacía, no un error. */
    public function test_abre_la_pestana_sin_tipos_cargados(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view']));
        DB::table('mapared_tipos_site')->update(['activo' => false]);
        $r = $this->getJson("/mapa-red/api/layers/{$this->site}/info")->assertOk();
        $this->assertSame([], $r->json('tipos'));
        $this->assertSame('activo', $r->json('estado'));
        $this->assertNotNull($r->json('racks'));
    }

    public function test_guarda_ficha_y_mueve_el_marcador(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view', 'maps_site_edit']));
        $tipo = DB::table('mapared_tipos_site')->value('id');
        $this->putJson("/mapa-red/api/layers/{$this->site}/info", $this->cuerpo(['tipo_id' => $tipo]))->assertOk()
            ->assertJsonPath('estado', 'en_construccion')->assertJsonPath('name', 'Nuevo nombre');
        $l = DB::table('mapared_layers')->find($this->site);
        $this->assertSame(['lat' => 20.5, 'lng' => -100.2], json_decode($l->coords, true));
        $this->assertSame('Nuevo nombre', json_decode($l->data, true)['name']);
        $this->assertSame($tipo, MapaRedSiteInfo::where('layer_id', $this->site)->value('tipo_id'));
    }

    /** Ajuste de «Apariencia en el mapa»: cambiar un color, guardar y volver a abrir lo trae igual. */
    public function test_el_color_elegido_se_guarda_y_vuelve_al_abrir(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view', 'maps_site_edit']));
        $this->putJson("/mapa-red/api/layers/{$this->site}/info", $this->cuerpo(['color' => '#d9423e', 'icon_color' => '#ffffff']))->assertOk();
        $r = $this->getJson("/mapa-red/api/layers/{$this->site}/info")->assertOk();
        $this->assertSame('#d9423e', $r->json('color'));
        $this->assertSame('#ffffff', $r->json('icon_color'));
        // Un color fuera de las muestras (paleta completa) también se guarda tal cual.
        $this->putJson("/mapa-red/api/layers/{$this->site}/info", $this->cuerpo(['color' => '#123abc']))->assertOk();
        $this->assertSame('#123abc', $this->getJson("/mapa-red/api/layers/{$this->site}/info")->json('color'));
    }

    public function test_valida_rangos_de_coordenadas_y_estado(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view', 'maps_site_edit']));
        $this->putJson("/mapa-red/api/layers/{$this->site}/info", $this->cuerpo(['lat' => 95]))->assertStatus(422);
        $this->putJson("/mapa-red/api/layers/{$this->site}/info", $this->cuerpo(['lng' => -200]))->assertStatus(422);
        $this->putJson("/mapa-red/api/layers/{$this->site}/info", $this->cuerpo(['estado' => 'raro']))->assertStatus(422);
    }

    public function test_sin_permiso_de_edicion_no_guarda(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view']));
        $this->putJson("/mapa-red/api/layers/{$this->site}/info", $this->cuerpo())->assertForbidden();
        $this->assertSame(0, MapaRedSiteInfo::where('layer_id', $this->site)->count());
    }
}
