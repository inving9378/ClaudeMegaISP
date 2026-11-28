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
 * #2183 — crear, redimensionar y quitar unidades libres, y qué les pasa al entrar un equipo. Datos sintéticos
 * dentro de una transacción. Correr SOLO por nombre de archivo (megaisp_test), nunca el directorio.
 */
class UnidadesLibresPantallaTest extends TestCase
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
            'name' => 'PRUEBA-LIBRES', 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now,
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
            'name' => 'Prueba mover equipo', 'login_user' => "prueba_unidades_libres_{$n}",
            'email' => "prueba_unidades_libres_{$n}@sistema.local", 'estado' => 'activo',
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

    private function url(?int $id = null): string
    {
        return "/mapa-red/api/layers/{$this->site}/unidades-libres" . ($id ? "/{$id}" : '');
    }

    private function bloques(int $rack): array
    {
        return DB::table('mapared_rack_unidades_libres')->where('rack_id', $rack)->orderBy('unidad_inicial')->get()
            ->map(fn ($b) => [(int) $b->unidad_inicial, (int) $b->cantidad, $b->etiqueta])->all();
    }

    public function test_crear_redimensionar_y_quitar(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view', 'maps_site_edit']));
        $equipos = DB::table('mapared_devices')->count();

        $r = $this->postJson($this->url(), ['rack_id' => $this->origen, 'unidad_inicial' => 5, 'cantidad' => 2, 'etiqueta' => ' Ventilación '])->assertOk();
        $id = $r->json('unidades.0.id');
        $this->assertSame([[5, 2, 'Ventilación']], $this->bloques($this->origen));
        // No es un equipo, y los del rack quedan guardados donde se veían.
        $this->assertSame($equipos, DB::table('mapared_devices')->count());
        $this->assertSame([$this->origen, 2, 2], $this->lugar($this->olt));

        $this->putJson($this->url($id), ['unidad_inicial' => 4, 'cantidad' => 4])->assertOk();
        $this->assertSame([[4, 4, null]], $this->bloques($this->origen));
        $this->getJson($this->url())->assertOk()->assertJsonPath('unidades.0.cantidad', 4);

        // Encima de un equipo, fuera del rack, rack de otro site.
        $this->putJson($this->url($id), ['unidad_inicial' => 3, 'cantidad' => 2])->assertStatus(422);
        $this->putJson($this->url($id), ['unidad_inicial' => 9, 'cantidad' => 3])->assertStatus(422);
        $this->postJson($this->url(), ['rack_id' => $this->rackAjeno, 'unidad_inicial' => 1, 'cantidad' => 1])->assertStatus(422);
        $this->assertSame([[4, 4, null]], $this->bloques($this->origen));

        $this->deleteJson($this->url($id))->assertOk()->assertJsonPath('unidades', []);
        $this->assertSame(1, DB::table('mapared_historial')->where('accion', 'eliminar')->where('entidad_id', $id)->count());
    }

    public function test_un_equipo_entra_en_el_hueco_y_deshacer_lo_devuelve(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view', 'maps_site_edit']));
        $this->postJson($this->url(), ['rack_id' => $this->destino, 'unidad_inicial' => 2, 'cantidad' => 5, 'etiqueta' => 'Reservada'])->assertOk();

        // En medio: el bloque se parte en dos.
        $r = $this->mover($this->olt, $this->destino, 3)->assertOk();
        $this->assertSame([[2, 1, 'Reservada'], [5, 2, 'Reservada']], $this->bloques($this->destino));

        $this->postJson("/mapa-red/api/layers/{$this->site}/equipos/{$this->olt}/mover-rack", $r->json('antes') + ['restaurar_libres' => $r->json('libres_recortadas')])->assertOk();
        $this->assertSame([$this->origen, 2, 2], $this->lugar($this->olt));
        $this->assertSame([[2, 5, 'Reservada']], $this->bloques($this->destino));

        // Un hueco justo desaparece.
        $this->postJson($this->url(), ['rack_id' => $this->origen, 'unidad_inicial' => 4, 'cantidad' => 1])->assertOk();
        $this->mover($this->router, $this->origen, 4)->assertOk();
        $this->assertSame([], $this->bloques($this->origen));
    }

    public function test_equipo_nuevo_evita_las_libres_y_la_capacidad_no_las_corta(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view', 'maps_site_edit']));
        $this->postJson($this->url(), ['rack_id' => $this->destino, 'unidad_inicial' => 2, 'cantidad' => 2])->assertOk();

        $nuevo = MapaRedDevice::find($this->equipo('router', $this->site, $this->destino, 'PRUEBA-NUEVO'));
        \App\Modules\Addons\MapaRed\Support\DisposicionRack::ubicarNuevo($nuevo);
        $this->assertSame([$this->destino, 4, 1], $this->lugar($nuevo->id));

        $this->postJson($this->url(), ['rack_id' => $this->destino, 'unidad_inicial' => 6, 'cantidad' => 1])->assertOk();
        $this->putJson("/mapa-red/api/layers/{$this->site}/disposicion", ['racks' => [['id' => $this->destino, 'capacidad_u' => 5]]])->assertStatus(422);
    }

    public function test_sin_permiso_no_escribe(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view']));
        $this->postJson($this->url(), ['rack_id' => $this->origen, 'unidad_inicial' => 5, 'cantidad' => 1])->assertForbidden();
        $this->assertSame([], $this->bloques($this->origen));
    }
}
