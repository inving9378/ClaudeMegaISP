<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use App\Modules\Addons\MapaRed\Models\MapaRedFiber;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** #2067 — tramos ducto → puerto (lienzo y mapa viejo) y arrastre con deshacer. Datos sintéticos; correr SOLO por nombre. */
class LineasDuctoTest extends TestCase
{
    use DatabaseTransactions;

    private int $site = 0;

    private int $entrada = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $proyecto = $this->fila('mapared_proyects', ['name' => 'PRUEBA-LD', 'classification' => 'project', 'level' => 1]);
        $this->site = $this->capa('PRUEBA-SITE', 'site', $proyecto);
        $this->entrada = $this->fila('mapared_site_entradas', ['layer_id' => $this->site, 'nombre' => 'E1', 'lado' => 'izquierda', 'posicion' => 10]);
        $u = User::forceCreate(['name' => 'Prueba ld', 'login_user' => 'prueba_ld', 'email' => 'prueba_ld@sistema.local', 'estado' => 'activo']);
        foreach (['mapa_red_view', 'maps_site_edit'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u->givePermissionTo(['mapa_red_view', 'maps_site_edit']);
        $this->actingAs($u);
    }

    private function fila(string $tabla, array $d): int
    {
        return DB::table($tabla)->insertGetId($d + ['created_at' => now(), 'updated_at' => now()]);
    }

    private function capa(string $nombre, ?string $dialogo = null, ?int $proyecto = null): int
    {
        return $this->fila('mapared_layers', [
            'type' => $dialogo ? 'marker' : 'polyline', 'route' => '', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto, 'classification' => 'project',
            'coords' => '[]', 'dialog' => $dialogo ?? '', 'data' => json_encode(['name' => $nombre]), 'text' => $nombre,
        ]);
    }

    /** @return array{0:int,1:array<string,array<int,int>>} equipo y puertos por tipo, sin `vista` (como los datos reales). */
    private function equipo(string $tipo, string $nombre, int $n = 12): array
    {
        $e = $this->fila('mapared_devices', ['name' => $nombre, 'type' => $tipo, 'layer_id' => $this->site]);
        $p = [];
        foreach (['in', 'out'] as $lado) {
            for ($i = 1; $i <= $n; $i++) {
                $p[$lado][$i] = $this->fila('mapared_devices_ports', ['name' => "$i", 'type' => $lado, 'device_id' => $e]);
            }
        }

        return [$e, $p];
    }

    /** Cable que llega por el ducto, con su ruta del mapa viejo del mismo nombre. */
    private function cable(string $nombre, int $hilos = 12): array
    {
        $capa = $this->capa($nombre);
        $this->fila('mapared_layers_routes', ['route_id' => $capa, 'layer_id' => $this->site]);
        $cable = $this->fila('mapared_cables', ['nombre' => $nombre, 'numero_hilos' => $hilos, 'hilos_por_buffer' => 12]);
        DB::table('mapared_hilos')->where('cable_id', $cable)->delete();
        $fibras = $ids = [];
        for ($i = 1; $i <= $hilos; $i++) {
            $fibras[$i] = $this->fila('mapared_fibers', ['fiber_id' => $capa, 'buffer' => 1, 'number' => $i, 'color' => 'x']);
            $ids[$i] = $this->fila('mapared_hilos', ['cable_id' => $cable, 'buffer' => 1, 'numero' => $i]);
        }
        $this->fila('mapared_site_entrada_cables', ['layer_id' => $this->site, 'entrada_id' => $this->entrada, 'cable_id' => $cable, 'orden' => 1]);

        return ['cable' => $cable, 'fibras' => $fibras, 'hilos' => $ids];
    }

    private function viejo(int $fibra, int $puerto, bool $invertida = false): void
    {
        $a = [MapaRedFiber::class, $fibra];
        $b = [MapaRedDevicePort::class, $puerto];
        [$de, $a2] = $invertida ? [$b, $a] : [$a, $b];
        $this->fila('mapared_devices_ports_connections', [
            'from_type' => $de[0], 'from_id' => $de[1], 'to_type' => $a2[0], 'to_id' => $a2[1],
            'from_element' => "prueba-{$de[1]}", 'to_element' => "prueba-{$a2[1]}", 'layer_id' => $this->site,
        ]);
    }

    private function lineas(): array
    {
        return collect($this->getJson("/mapa-red/api/layers/{$this->site}/ducto-lineas")->assertOk()->json('cables'))->keyBy('cable_id')->all();
    }

    public function test_dibuja_las_conexiones_del_mapa_viejo_en_el_lado_trasero_sin_escribir(): void
    {
        [$org, $p] = $this->equipo('organizer', 'Panel');
        $c = $this->cable('CABLE-A');
        $this->viejo($c['fibras'][1], $p['out'][1]);
        $this->viejo($c['fibras'][2], $p['out'][2], true);
        $antes = DB::table('mapared_asignaciones_hilo')->count();

        $d = $this->lineas()[$c['cable']];

        $this->assertTrue($d['ligado']);
        $this->assertSame($this->entrada, $d['entrada_id']);
        $this->assertSame([$p['out'][1], $p['out'][2]], array_column($d['conexiones'], 'puerto_id'));
        $this->assertSame([null, null], array_column($d['conexiones'], 'aviso'));
        $this->assertSame([$c['hilos'][1], $c['hilos'][2]], array_column($d['conexiones'], 'hilo_id'));
        $this->assertSame($antes, DB::table('mapared_asignaciones_hilo')->count());
    }

    public function test_frente_y_equipo_activo_salen_con_aviso_y_el_cable_sin_ligar(): void
    {
        [, $p] = $this->equipo('organizer', 'Panel');
        [, $olt] = $this->equipo('olt', 'Equipo activo');
        $c = $this->cable('CABLE-B');
        $this->viejo($c['fibras'][1], $p['in'][1]);
        $this->viejo($c['fibras'][2], $olt['out'][3]);

        $d = $this->lineas()[$c['cable']];

        $this->assertFalse($d['ligado']);
        $this->assertStringContainsString('al frente', $d['conexiones'][0]['aviso']);
        $this->assertStringContainsString('equipo activo', $d['conexiones'][1]['aviso']);
        $this->assertSame(2, DB::table('mapared_devices_ports_connections')->whereIn('to_id', [$p['in'][1], $olt['out'][3]])->count(), 'No borra nada');
    }

    public function test_cable_sin_conexion_queda_sin_ligar_y_al_conectar_y_deshacer_cambia(): void
    {
        [$org, $p] = $this->equipo('organizer', 'Panel');
        $c = $this->cable('CABLE-C', 4);
        $this->assertSame([false, []], [$this->lineas()[$c['cable']]['ligado'], $this->lineas()[$c['cable']]['conexiones']]);

        $base = "/mapa-red/api/layers/{$this->site}/conexion-trasera";
        $this->postJson($base, ['cable_id' => $c['cable'], 'equipo_id' => $org, 'puerto_inicial_id' => $p['out'][3], 'entrada_id' => $this->entrada])->assertOk();
        $d = $this->lineas()[$c['cable']];
        $this->assertTrue($d['ligado']);
        $this->assertSame(['lienzo'], array_values(array_unique(array_column($d['conexiones'], 'origen'))));
        $this->assertSame([$p['out'][3], $p['out'][4], $p['out'][5], $p['out'][6]], array_column($d['conexiones'], 'puerto_id'));

        $this->postJson("$base/deshacer")->assertOk();
        $this->assertFalse($this->lineas()[$c['cable']]['ligado']);
    }
}
