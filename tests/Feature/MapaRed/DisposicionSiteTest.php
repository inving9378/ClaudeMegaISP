<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Models\MapaRedDevice;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * #1331 (Fase A de #1330) — PUT /mapa-red/api/layers/{site}/disposicion: guardar las U de los
 * equipos de los racks de un site. Datos sintéticos dentro de una transacción. Correr SOLO por
 * nombre de archivo (megaisp_test), nunca el directorio.
 */
class DisposicionSiteTest extends TestCase
{
    use DatabaseTransactions;

    private int $site = 0;
    private int $otroSite = 0;
    private int $rack = 0;
    private int $router = 0;
    private int $olt = 0;
    private int $odf = 0;
    private int $ajeno = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $now = now()->toDateTimeString();
        $proyecto = DB::table('mapared_proyects')->insertGetId([
            'name' => 'PRUEBA-DISPOSICION', 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->site = $this->layer($proyecto, 'site');
        $this->otroSite = $this->layer($proyecto, 'site');

        $this->rack = $this->equipo('rack', $this->site, null, 'PRUEBA-RACK');
        $this->router = $this->equipo('router', $this->site, $this->rack, 'PRUEBA-ROUTER');
        $this->olt = $this->equipo('olt', $this->site, $this->rack, 'PRUEBA-OLT');
        $this->odf = $this->equipo('organizer', $this->site, $this->rack, 'PRUEBA-ODF', ['rows' => 8, 'columns' => 12]);

        $rackAjeno = $this->equipo('rack', $this->otroSite, null, 'PRUEBA-RACK-AJENO');
        $this->ajeno = $this->equipo('switch', $this->otroSite, $rackAjeno, 'PRUEBA-SWITCH-AJENO');
    }

    private function layer(int $proyecto, string $dialog): int
    {
        $now = now()->toDateTimeString();

        return DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'dialog' => $dialog, 'icon' => '', 'label' => 'name',
            'project_id' => $proyecto, 'classification' => 'project', 'coords' => json_encode(['lat' => 19.4, 'lng' => -99.1]),
            'data' => json_encode(['name' => 'PRUEBA-' . $dialog]), 'text' => 'PRUEBA-' . $dialog, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    private function equipo(string $tipo, int $layer, ?int $padre, string $nombre, array $data = []): int
    {
        $now = now()->toDateTimeString();

        return DB::table('mapared_devices')->insertGetId([
            'name' => $nombre, 'type' => $tipo, 'layer_id' => $layer, 'parent_id' => $padre,
            'position_x' => 20, 'position_y' => 20, 'data' => json_encode($data), 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    private function usuario(array $permisos): User
    {
        static $n = 0;
        $n++;
        $usuario = User::forceCreate([
            'name' => 'Prueba disposicion rack',
            'login_user' => "prueba_disposicion_rack_{$n}",
            'email' => "prueba_disposicion_rack_{$n}@sistema.local",
            'estado' => 'activo',
        ]);
        foreach ($permisos as $permiso) {
            Permission::firstOrCreate(['name' => $permiso, 'guard_name' => 'web']);
        }
        $usuario->givePermissionTo($permisos);

        return $usuario;
    }

    private function editor(): User
    {
        return $this->usuario(['mapa_red_view', 'maps_site_edit']);
    }

    private function guardar(array $equipos, array $racks = [])
    {
        return $this->putJson("/mapa-red/api/layers/{$this->site}/disposicion", ['racks' => $racks, 'equipos' => $equipos]);
    }

    private function u(int $id): array
    {
        $d = MapaRedDevice::find($id);

        return [$d->rack_u, $d->alto_u];
    }

    public function test_guarda_la_disposicion_y_responde_corto(): void
    {
        $this->actingAs($this->editor());

        $resp = $this->guardar([
            ['id' => $this->router, 'rack_u' => 1, 'alto_u' => 1],
            ['id' => $this->olt, 'rack_u' => 2, 'alto_u' => 2],
            ['id' => $this->odf, 'rack_u' => 10, 'alto_u' => 4],
        ], [['id' => $this->rack, 'capacidad_u' => 42]])->assertOk();

        $this->assertSame([1, 1], $this->u($this->router));
        $this->assertSame([2, 2], $this->u($this->olt));
        $this->assertSame([10, 4], $this->u($this->odf));
        $this->assertSame(42, MapaRedDevice::find($this->rack)->capacidad_u);
        // Responde corto (arrastre directo): la pantalla ya tiene lo que movió.
        $this->assertTrue($resp->json('ok'));
    }

    public function test_traslape_se_rechaza_y_no_guarda_nada(): void
    {
        $this->actingAs($this->editor());

        $resp = $this->guardar([
            ['id' => $this->router, 'rack_u' => 3, 'alto_u' => 1],
            ['id' => $this->olt, 'rack_u' => 2, 'alto_u' => 2],
        ])->assertStatus(422);

        $this->assertStringContainsString('Se encima', $resp->json('errores.0.motivo'));
        $this->assertSame([null, null], $this->u($this->router));
        $this->assertSame([null, null], $this->u($this->olt));
    }

    public function test_un_equipo_que_no_cabe_se_rechaza(): void
    {
        $this->actingAs($this->editor());

        $this->guardar([['id' => $this->odf, 'rack_u' => 40, 'alto_u' => 4]])
            ->assertStatus(422)
            ->assertJsonPath('errores.0.id', $this->odf);
    }

    public function test_borde_un_equipo_en_la_u_42_con_alto_2_se_rechaza_por_no_caber(): void
    {
        $this->actingAs($this->editor());

        $resp = $this->guardar([['id' => $this->olt, 'rack_u' => 42, 'alto_u' => 2]])->assertStatus(422);
        $this->assertStringContainsString('No cabe', $resp->json('errores.0.motivo'));
        $this->assertSame([null, null], $this->u($this->olt));

        // De la U 41 a la 42 sí cabe.
        $this->guardar([['id' => $this->olt, 'rack_u' => 41, 'alto_u' => 2]])->assertOk();
        $this->assertSame([41, 2], $this->u($this->olt));
    }

    public function test_capacidad_editada_del_rack_manda(): void
    {
        $this->actingAs($this->editor());

        $this->guardar([['id' => $this->router, 'rack_u' => 24, 'alto_u' => 1]], [['id' => $this->rack, 'capacidad_u' => 24]])->assertOk();
        $this->guardar([['id' => $this->router, 'rack_u' => 24, 'alto_u' => 2]], [['id' => $this->rack, 'capacidad_u' => 24]])->assertStatus(422);
        $this->assertSame([24, 1], $this->u($this->router));
    }

    public function test_un_equipo_de_otro_site_se_rechaza(): void
    {
        $this->actingAs($this->editor());

        $this->guardar([['id' => $this->ajeno, 'rack_u' => 1, 'alto_u' => 1]])
            ->assertStatus(422)
            ->assertJsonPath('errores.0.id', $this->ajeno);
        $this->assertNull(MapaRedDevice::find($this->ajeno)->rack_u);
    }

    public function test_sin_permiso_de_edicion_no_entra(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view']));

        $this->guardar([['id' => $this->router, 'rack_u' => 1, 'alto_u' => 1]])->assertStatus(403);
        $this->assertSame([null, null], $this->u($this->router));
    }

    public function test_equipo_nuevo_nace_en_la_primera_u_libre_y_editarlo_no_mueve_sus_u(): void
    {
        $this->actingAs($this->editor());
        $this->guardar([
            ['id' => $this->router, 'rack_u' => 1, 'alto_u' => 1],
            ['id' => $this->olt, 'rack_u' => 2, 'alto_u' => 2],
            ['id' => $this->odf, 'rack_u' => 10, 'alto_u' => 4],
        ])->assertOk();

        $id = $this->postJson('/mapa-red/api/devices', [
            'name' => 'PRUEBA-SWITCH-NUEVO', 'type' => 'switch', 'layer_id' => $this->site, 'parent_id' => $this->rack,
            'rack_u' => 30, // lo que mande la pantalla no cuenta
            'data' => ['ports_eth' => 2, 'ports_1_gb' => 0, 'ports_10_gb' => 0, 'ports_100_gb' => 0, 'console_ports' => 0],
        ])->assertOk()->json('id');
        $this->assertSame([4, 1], $this->u($id));

        // #2407: editar un equipo responde con la configuración del lugar (equipos y troncales arriba), como la carga inicial.
        $this->putJson("/mapa-red/api/devices/{$this->olt}", ['name' => 'PRUEBA-OLT-EDITADA', 'rack_u' => 30, 'alto_u' => 9])->assertOk()
            ->assertJsonStructure(['devices', 'routes', 'connections'])->assertJsonMissingPath('original');
        $this->assertSame([2, 2], $this->u($this->olt));
        $this->assertSame('PRUEBA-OLT-EDITADA', MapaRedDevice::find($this->olt)->name);
    }

    /**
     * #1657 — ODF nuevo con la cuadrícula pedida (12 × 8, modo buffer): nace con las U que piden sus filas
     * (5U con el puerto mínimo de ODF grande, no 4U de «1U cada 24»), guarda la marca y el preset, y crea
     * 96 puertos por lado. Uno sin la marca conserva la regla de siempre.
     */
    public function test_odf_nuevo_con_cuadricula_pedida_nace_con_las_u_de_sus_filas(): void
    {
        $this->actingAs($this->editor());
        $this->guardar([
            ['id' => $this->router, 'rack_u' => 1, 'alto_u' => 1],
            ['id' => $this->olt, 'rack_u' => 2, 'alto_u' => 2],
            ['id' => $this->odf, 'rack_u' => 10, 'alto_u' => 4],
        ])->assertOk();

        $id = $this->postJson('/mapa-red/api/devices', [
            'name' => 'PRUEBA-ODF-96', 'type' => 'organizer', 'layer_id' => $this->site, 'parent_id' => $this->rack,
            'data' => ['rows' => 8, 'columns' => 12, 'cuadricula' => true, 'buffer12' => true, 'colores_hilo' => 'tia598_12'],
        ])->assertOk()->json('id');
        // #1663: en modo buffer cuentan los dos encabezados de colores de fibra: 12 × 8 nace con 6U (U4–U9).
        $this->assertSame([4, 6], $this->u($id), 'Primera U libre donde caben 6U (U4–U9)');
        $equipo = MapaRedDevice::find($id);
        $this->assertTrue((bool) $equipo->data['cuadricula']);
        $this->assertSame('tia598_12', $equipo->data['colores_hilo']);
        $this->assertSame(96, DB::table('mapared_devices_ports')->where('device_id', $id)->where('type', 'in')->count());
        $this->assertSame(96, DB::table('mapared_devices_ports')->where('device_id', $id)->where('type', 'out')->count());

        // #1672: con la franja de colores de abajo apagada, el mismo ODF 12 × 8 nace con 5U.
        $sinAbajo = $this->postJson('/mapa-red/api/devices', [
            'name' => 'PRUEBA-ODF-96B', 'type' => 'organizer', 'layer_id' => $this->site, 'parent_id' => $this->rack,
            'data' => ['rows' => 8, 'columns' => 12, 'cuadricula' => true, 'buffer12' => true, 'fibras_abajo' => false, 'colores_hilo' => 'tia598_12'],
        ])->assertOk()->json('id');
        $this->assertSame(5, $this->u($sinAbajo)[1]);
        $this->assertFalse(MapaRedDevice::find($sinAbajo)->data['fibras_abajo']);

        $legado = $this->postJson('/mapa-red/api/devices', [
            'name' => 'PRUEBA-ODF-LEGADO', 'type' => 'organizer', 'layer_id' => $this->site, 'parent_id' => $this->rack,
            'data' => ['rows' => 2, 'columns' => 12],
        ])->assertOk()->json('id');
        $this->assertSame(1, $this->u($legado)[1], 'Sin la marca: 1U cada 24 puertos, como siempre');
    }

    /**
     * #1663 — switch nuevo con su disposición de puertos: nace con las U que pide (2 filas → 2U), la disposición se
     * guarda normalizada por el gemelo PHP y editar otro dato no le cambia las U.
     */
    public function test_switch_con_dos_filas_nace_con_2u_y_la_disposicion_se_normaliza(): void
    {
        $this->actingAs($this->editor());
        $this->guardar([
            ['id' => $this->router, 'rack_u' => 1, 'alto_u' => 1],
            ['id' => $this->olt, 'rack_u' => 2, 'alto_u' => 2],
            ['id' => $this->odf, 'rack_u' => 10, 'alto_u' => 4],
        ])->assertOk();

        $id = $this->postJson('/mapa-red/api/devices', [
            'name' => 'PRUEBA-SWITCH-2F', 'type' => 'switch', 'layer_id' => $this->site, 'parent_id' => $this->rack,
            'data' => ['ports_eth' => 24, 'ports_1_gb' => 0, 'ports_10_gb' => 4, 'ports_100_gb' => 0, 'console_ports' => 1,
                'disposicion' => ['filas' => 2, 'origen' => 'x', 'orden' => 'por_filas']],
        ])->assertOk()->json('id');
        $this->assertSame([4, 2], $this->u($id), 'Primera U libre donde caben 2U');
        $this->assertEquals(['filas' => 2, 'origen' => 'izq', 'orden' => 'por_filas'], MapaRedDevice::find($id)->data['disposicion'], 'El orden de las claves lo decide MySQL');
        $this->assertSame(29, DB::table('mapared_devices_ports')->where('device_id', $id)->count(), '24 cobre + 4 SFP+ + 1 consola, sin cambios en los puertos');
    }
}
