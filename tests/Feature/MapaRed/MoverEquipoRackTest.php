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
 * #2182 — POST /mapa-red/api/layers/{site}/equipos/{device}/mover-rack. Datos sintéticos dentro de una
 * transacción. Correr SOLO por nombre de archivo (megaisp_test), nunca el directorio.
 */
class MoverEquipoRackTest extends TestCase
{
    use DatabaseTransactions;

    private int $site = 0;
    private int $origen = 0;
    private int $destino = 0;
    private int $router = 0;
    private int $olt = 0;
    private int $switch = 0;
    private int $rackAjeno = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $now = now()->toDateTimeString();
        $proyecto = DB::table('mapared_proyects')->insertGetId([
            'name' => 'PRUEBA-MOVER', 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->site = $this->layer($proyecto);
        $this->origen = $this->equipo('rack', $this->site, null, 'PRUEBA-RACK-A', 10);
        $this->destino = $this->equipo('rack', $this->site, null, 'PRUEBA-RACK-B', 6);
        // Racks nunca acomodados: origen = router U1, OLT U2-3; destino = switch U1.
        $this->router = $this->equipo('router', $this->site, $this->origen, 'PRUEBA-ROUTER');
        $this->olt = $this->equipo('olt', $this->site, $this->origen, 'PRUEBA-OLT');
        $this->switch = $this->equipo('switch', $this->site, $this->destino, 'PRUEBA-SWITCH');
        $this->rackAjeno = $this->equipo('rack', $this->layer($proyecto), null, 'PRUEBA-RACK-AJENO');
    }

    private function layer(int $proyecto): int
    {
        $now = now()->toDateTimeString();

        return DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'dialog' => 'site', 'icon' => '', 'label' => 'name',
            'project_id' => $proyecto, 'classification' => 'project', 'coords' => json_encode(['lat' => 19.4, 'lng' => -99.1]),
            'data' => json_encode(['name' => 'PRUEBA-SITE']), 'text' => 'PRUEBA-SITE', 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    private function equipo(string $tipo, int $layer, ?int $padre, string $nombre, ?int $capacidad = null): int
    {
        $now = now()->toDateTimeString();

        return DB::table('mapared_devices')->insertGetId([
            'name' => $nombre, 'type' => $tipo, 'layer_id' => $layer, 'parent_id' => $padre, 'capacidad_u' => $capacidad,
            'position_x' => 20, 'position_y' => 20, 'data' => json_encode([]), 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    private function usuario(array $permisos): User
    {
        static $n = 0;
        $n++;
        $usuario = User::forceCreate([
            'name' => 'Prueba mover equipo', 'login_user' => "prueba_mover_equipo_{$n}",
            'email' => "prueba_mover_equipo_{$n}@sistema.local", 'estado' => 'activo',
        ]);
        foreach ($permisos as $permiso) {
            Permission::firstOrCreate(['name' => $permiso, 'guard_name' => 'web']);
        }
        $usuario->givePermissionTo($permisos);

        return $usuario;
    }

    private function mover(int $equipo, int $rack, int $u)
    {
        return $this->postJson("/mapa-red/api/layers/{$this->site}/equipos/{$equipo}/mover-rack", ['rack_id' => $rack, 'rack_u' => $u]);
    }

    private function lugar(int $id): array
    {
        $d = MapaRedDevice::find($id);

        return [$d->parent_id, $d->rack_u, $d->alto_u];
    }

    private function conexionDeLaOlt(): array
    {
        $now = now()->toDateTimeString();
        $puerto = fn (int $equipo) => DB::table('mapared_devices_ports')->insertGetId([
            'name' => '01', 'type' => 'in', 'device_id' => $equipo, 'created_at' => $now, 'updated_at' => $now,
        ]);
        [$a, $b] = [$puerto($this->olt), $puerto($this->router)];
        $id = DB::table('mapared_devices_ports_connections')->insertGetId([
            'from_type' => \App\Modules\Addons\MapaRed\Models\MapaRedDevicePort::class, 'from_id' => $a,
            'to_type' => \App\Modules\Addons\MapaRed\Models\MapaRedDevicePort::class, 'to_id' => $b,
            'from_element' => "port-{$a}", 'to_element' => "port-{$b}", 'layer_id' => $this->site,
            'created_at' => $now, 'updated_at' => $now,
        ]);

        return [(array) DB::table('mapared_devices_ports_connections')->find($id), DB::table('mapared_devices_ports')->whereIn('id', [$a, $b])->orderBy('id')->get()->toJson()];
    }

    public function test_mover_conserva_conexiones_fija_las_u_y_se_puede_deshacer(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view', 'maps_site_edit']));
        [$conexion, $puertos] = $this->conexionDeLaOlt();

        $r = $this->mover($this->olt, $this->destino, 2)->assertOk();
        $r->assertJsonPath('antes', ['rack_id' => $this->origen, 'rack_u' => 2]);

        $this->assertSame([$this->destino, 2, 2], $this->lugar($this->olt));
        $this->assertSame([$this->origen, 1, 1], $this->lugar($this->router));
        $this->assertSame([$this->destino, 1, 1], $this->lugar($this->switch));
        $this->assertSame($conexion, (array) DB::table('mapared_devices_ports_connections')->find($conexion['id']));
        $this->assertSame($puertos, DB::table('mapared_devices_ports')->whereIn('device_id', [$this->olt, $this->router])->orderBy('id')->get()->toJson());
        $historial = DB::table('mapared_historial')->where('campo', 'rack_posicion')->where('entidad_id', $this->olt)->first();
        $this->assertSame($this->origen, json_decode($historial->valor_anterior, true)['parent_id']);
        $this->assertSame($this->destino, json_decode($historial->valor_nuevo, true)['parent_id']);
        $this->assertNotNull($historial->usuario_id);

        // Deshacer = mover de regreso a lo que devolvió «antes».
        $this->mover($this->olt, $r->json('antes.rack_id'), $r->json('antes.rack_u'))->assertOk();
        $this->assertSame([$this->origen, 2, 2], $this->lugar($this->olt));
    }

    public function test_reordenar_en_el_mismo_rack_no_empuja_a_los_demas(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view', 'maps_site_edit']));

        $this->mover($this->router, $this->origen, 8)->assertOk();
        $this->assertSame([$this->origen, 8, 1], $this->lugar($this->router));
        $this->assertSame([$this->origen, 2, 2], $this->lugar($this->olt));
        // Bajar una U encimándose consigo misma sí se vale.
        $this->mover($this->olt, $this->origen, 3)->assertOk();
        $this->assertSame([$this->origen, 3, 2], $this->lugar($this->olt));
    }

    public function test_si_no_cabe_no_mueve_ni_guarda_nada(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view', 'maps_site_edit']));

        // Pasándose de las 6U, y rack de otro site.
        $this->mover($this->olt, $this->destino, 6)->assertStatus(422);
        $this->mover($this->olt, $this->rackAjeno, 1)->assertStatus(422);

        $this->assertSame([$this->origen, null, null], $this->lugar($this->olt));
        $this->assertSame([$this->destino, null, null], $this->lugar($this->switch));
        $this->assertSame(0, DB::table('mapared_historial')->where('campo', 'rack_posicion')->count());
    }

    public function test_encimar_empuja_en_cascada_y_la_vista_previa_no_escribe(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view', 'maps_site_edit']));
        $url = "/mapa-red/api/layers/{$this->site}/equipos/{$this->olt}/mover-rack/vista-previa";

        $this->postJson($url, ['rack_id' => $this->destino, 'rack_u' => 1])->assertOk()
            ->assertJsonPath('ok', true)->assertJsonPath('empujados.0.id', $this->switch)->assertJsonPath('empujados.0.rack_u', 3);
        $this->assertSame([$this->destino, null, null], $this->lugar($this->switch));
        $this->assertSame([$this->origen, null, null], $this->lugar($this->olt));

        $this->mover($this->olt, $this->destino, 1)->assertOk()->assertJsonPath('empujados.0.id', $this->switch);
        $this->assertSame([$this->destino, 1, 2], $this->lugar($this->olt));
        $this->assertSame([$this->destino, 3, 1], $this->lugar($this->switch));
    }

    public function test_sin_permiso_no_mueve_y_editar_no_cambia_de_rack(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view']));
        $this->mover($this->olt, $this->destino, 2)->assertForbidden();

        $this->actingAs($this->usuario(['mapa_red_view', 'maps_site_edit']));
        $this->putJson("/mapa-red/api/devices/{$this->olt}", ['name' => 'PRUEBA-OLT-2', 'type' => 'olt', 'parent_id' => $this->destino])->assertOk();
        $this->assertSame([$this->origen, null, null], $this->lugar($this->olt));
    }
}
