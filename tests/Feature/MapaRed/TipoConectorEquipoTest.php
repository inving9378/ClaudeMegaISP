<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** #2220 — elegir APC o UPC al crear o editar un equipo, y aviso de mezcla. Datos sintéticos; correr SOLO por nombre de archivo. */
class TipoConectorEquipoTest extends TestCase
{
    use DatabaseTransactions;

    private int $site = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $now = now()->toDateTimeString();
        $proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'PRUEBA-CON', 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->site = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto, 'classification' => 'project',
            'coords' => '[]', 'dialog' => 'site', 'data' => json_encode(['name' => 'PRUEBA-SITE']), 'text' => 'PRUEBA-SITE',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        static $n = 0;
        $n++;
        $u = User::forceCreate(['name' => 'Prueba con', 'login_user' => "prueba_con_{$n}", 'email' => "prueba_con_{$n}@sistema.local", 'estado' => 'activo']);
        foreach (['mapa_red_view', 'maps_site_edit'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u->givePermissionTo(['mapa_red_view', 'maps_site_edit']);
        $this->actingAs($u);
    }

    private function alta(array $extra = []): int
    {
        return $this->postJson('/mapa-red/api/devices', $extra + [
            'name' => 'ODF prueba', 'type' => 'organizer', 'layer_id' => $this->site, 'position_x' => 1, 'position_y' => 1,
            'data' => ['rows' => 1, 'columns' => 2],
        ])->assertOk()->json('id');
    }

    private function tipos(int $equipo): array
    {
        return DB::table('mapared_devices_ports')->where('device_id', $equipo)->orderBy('id')->pluck('conector_tipo')->all();
    }

    public function test_alta_con_upc_lo_pone_en_todos_sus_puertos_y_sin_elegir_no_escribe(): void
    {
        $this->assertSame(array_fill(0, 4, 'sc_upc'), $this->tipos($this->alta(['tipo_conector' => 'upc'])));
        $this->assertSame(array_fill(0, 4, null), $this->tipos($this->alta()));
    }

    public function test_editar_sin_elegir_respeta_lo_elegido_por_puerto_y_al_elegir_conserva_la_forma(): void
    {
        $id = $this->alta();
        $primero = DB::table('mapared_devices_ports')->where('device_id', $id)->min('id');
        DB::table('mapared_devices_ports')->where('id', $primero)->update(['conector_tipo' => 'lc_apc']);
        $datos = ['name' => 'ODF renombrado', 'type' => 'organizer', 'layer_id' => $this->site, 'data' => ['rows' => 1, 'columns' => 2]];

        $this->putJson("/mapa-red/api/devices/{$id}", $datos)->assertOk();
        $this->assertSame(['lc_apc', null, null, null], $this->tipos($id));

        $this->putJson("/mapa-red/api/devices/{$id}", $datos + ['tipo_conector' => 'upc'])->assertOk();
        $this->assertSame(['lc_upc', 'sc_upc', 'sc_upc', 'sc_upc'], $this->tipos($id));
    }

    public function test_tipo_invalido_se_rechaza_sin_crear_el_equipo(): void
    {
        $this->postJson('/mapa-red/api/devices', ['name' => 'X', 'type' => 'organizer', 'layer_id' => $this->site, 'data' => ['rows' => 1, 'columns' => 2], 'tipo_conector' => 'verde'])->assertStatus(422);
        $this->assertSame(0, DB::table('mapared_devices')->where('layer_id', $this->site)->count());
    }

    public function test_latiguillo_avisa_cuando_los_puertos_no_combinan(): void
    {
        $a = DB::table('mapared_devices_ports')->where('device_id', $this->alta())->min('id');
        $b = DB::table('mapared_devices_ports')->where('device_id', $this->alta(['tipo_conector' => 'upc']))->min('id');
        $tipo = \App\Modules\Addons\MapaRed\Models\MapaRedDevicePort::class;
        $id = DB::table('mapared_devices_ports_connections')->insertGetId(['from_type' => $tipo, 'from_id' => $a, 'to_type' => $tipo, 'to_id' => $b, 'from_element' => 'x', 'to_element' => 'x', 'layer_id' => $this->site, 'created_at' => now(), 'updated_at' => now()]);
        $url = "/mapa-red/api/layers/{$this->site}/latiguillos/{$id}";

        // El puerto sin dato cuenta como APC en el aviso, sin guardarse como si alguien lo hubiera capturado.
        $this->getJson($url)->assertOk()->assertJsonPath('conector_a', null)->assertJsonPath('conector_b', 'SC/UPC');
        $this->assertNotNull($this->getJson($url)->json('aviso'));
        DB::table('mapared_devices_ports')->where('id', $b)->update(['conector_tipo' => 'sc_apc']);
        $this->getJson($url)->assertOk()->assertJsonPath('aviso', null);
    }
}
