<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Models\MapaRedFiber;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * #2063 — charola con dos cables de 96 hilos: se fusionan por la API (la misma que usa la pantalla), se lee la
 * configuración de la caja y el helper real del diagrama debe dar una línea gruesa, tres delgadas y dos punteadas,
 * sin cruces. Datos genéricos. Correr SOLO por nombre de archivo (megaisp_test).
 */
class CajaEmpalmeDiagramaTest extends TestCase
{
    use DatabaseTransactions;

    private int $caja;
    private array $entradas = [];
    private array $hilos = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $now = now()->toDateTimeString();
        $mk = fn (string $dialog, string $t) => DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'dialog' => $dialog, 'icon' => '', 'label' => 'name', 'classification' => 'project',
            'coords' => '[]', 'data' => json_encode(['name' => $t]), 'text' => $t, 'created_at' => $now, 'updated_at' => $now]);
        $this->caja = $mk('junction_box', 'Caja de empalme A');
        foreach ([1, 2] as $input) {
            $cable = $mk('route', "Cable $input");
            for ($i = 0; $i < 96; $i++) {
                $this->hilos[$input][] = DB::table('mapared_fibers')->insertGetId(['fiber_id' => $cable, 'buffer' => intdiv($i, 24) + 1,
                    'number' => $i % 24 + 1, 'color' => 'blue', 'created_at' => $now, 'updated_at' => $now]);
            }
            $this->entradas[$input] = DB::table('mapared_layers_routes')->insertGetId(['route_id' => $cable, 'layer_id' => $this->caja,
                'input' => $input, 'direction' => $input === 1 ? 'right' : 'left', 'position_x' => 20, 'position_y' => 20, 'created_at' => $now, 'updated_at' => $now]);
        }
        $permisos = ['mapa_red_view', 'maps_junction_box_edit'];
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u = User::forceCreate(['name' => 'Prueba diagrama', 'login_user' => 'prueba_diagrama_caja', 'email' => 'prueba_diagrama_caja@sistema.local', 'estado' => 'activo']);
        $u->givePermissionTo($permisos);
        $this->actingAs($u);
    }

    private function conexion(int $i): array
    {
        $a = $this->hilos[1][$i];
        $b = $this->hilos[2][$i];

        return ['layer_id' => $this->caja, 'from_id' => $a, 'from_type' => MapaRedFiber::class, 'from_route_id' => $this->entradas[1], 'from_input' => 1,
            'from_element' => "polyline-port-$a-{$this->entradas[1]}", 'to_id' => $b, 'to_type' => MapaRedFiber::class, 'to_route_id' => $this->entradas[2],
            'to_input' => 2, 'to_element' => "polyline-port-$b-{$this->entradas[2]}", 'connection_type' => 'fiber-to-fiber',
            'data' => json_encode(['type' => 'fusion', 'loss_insertion_db' => null, 'loss_reflexion_db' => null])];
    }

    /** Corre el helper real sobre la respuesta del servidor y cuenta las líneas por nivel. */
    private function dibujo(array $config): array
    {
        $node = trim((string) shell_exec('command -v node 2>/dev/null'));
        if ($node === '') {
            $this->markTestSkipped('Node no está instalado.');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'caja');
        file_put_contents($tmp, json_encode($config));
        exec(escapeshellarg($node).' '.escapeshellarg(base_path('tests/Unit/js/fusionesCajaConfig.harness.mjs')).' '.escapeshellarg(base_path()).' '.escapeshellarg($tmp).' 2>&1', $l, $c);
        unlink($tmp);
        $this->assertSame(0, $c, implode("\n", $l));

        return json_decode(end($l), true);
    }

    public function test_un_buffer_completo_tres_hilos_y_dos_buffers_sin_fusionar(): void
    {
        // Buffer 1 completo (hilos 0–23) y tres hilos del buffer 2, uno a uno.
        $this->postJson("/mapa-red/api/connections-multiple/{$this->caja}", ['connections' => array_map(fn ($i) => $this->conexion($i), range(0, 23))])->assertOk();
        foreach ([24, 25, 26] as $i) {
            $this->postJson("/mapa-red/api/connections-multiple/{$this->caja}", ['connections' => [$this->conexion($i)]])->assertOk();
        }
        $config = $this->postJson("/mapa-red/api/layers/configuration/{$this->caja}")->assertOk()->json();
        $this->assertCount(27, $config['connections']);

        $d = $this->dibujo($config);
        $this->assertEquals(['buffer' => 1, 'hilo' => 3, 'libre' => 2], $d['niveles']);
        $this->assertSame(0, $d['cruces']);

        // «Deshacer» de la fusión del buffer: quedan solo las tres delgadas.
        $ids = array_column(array_slice($config['connections'], 0, 24), 'id');
        $despues = $this->postJson("/mapa-red/api/layers/{$this->caja}/connections/quitar-varias", ['ids' => $ids])->assertOk()->json();
        // #2452 — la respuesta es un delta (`removed`), no la capa completa: se aplica como la pantalla.
        $this->assertTrue($despues['delta']);
        $this->assertEqualsCanonicalizing($ids, $despues['removed']);
        $config['connections'] = array_values(array_filter($config['connections'], fn ($c) => !in_array($c['id'], $despues['removed'])));
        $this->assertEquals(['hilo' => 3, 'libre' => 3], $this->dibujo($config)['niveles']);
    }
}
