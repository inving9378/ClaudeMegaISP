<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** #1976 — entradas con varios cables (tabla puente). Datos sintéticos; correr SOLO por nombre de archivo (megaisp_test). */
class EntradasCablesTest extends TestCase
{
    use DatabaseTransactions;

    private int $site = 0;
    private int $entrada = 0;
    private int $entrada2 = 0;
    private array $cables = [];
    private array $hilos = [];
    private int $equipo = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $now = now()->toDateTimeString();
        $proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'PRUEBA-EC', 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->site = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto, 'classification' => 'project',
            'coords' => '[]', 'dialog' => 'site', 'data' => json_encode(['name' => 'PRUEBA-SITE']), 'text' => 'PRUEBA-SITE', 'created_at' => $now, 'updated_at' => $now,
        ]);
        foreach (['CAB-1', 'CAB-2', 'CAB-3'] as $nombre) {
            $c = DB::table('mapared_cables')->insertGetId(['nombre' => $nombre, 'numero_hilos' => 4, 'hilos_por_buffer' => 2, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('mapared_hilos')->where('cable_id', $c)->delete();
            foreach ([[1, 1], [1, 2], [2, 1], [2, 2]] as [$b, $n]) {
                $this->hilos[$c][] = DB::table('mapared_hilos')->insertGetId(['cable_id' => $c, 'buffer' => $b, 'numero' => $n, 'created_at' => $now, 'updated_at' => $now]);
            }
            $this->cables[] = $c;
        }
        $this->equipo = DB::table('mapared_devices')->insertGetId(['name' => 'ODF EC', 'type' => 'odf', 'layer_id' => $this->site, 'created_at' => $now, 'updated_at' => $now]);
        for ($i = 1; $i <= 6; $i++) {
            DB::table('mapared_devices_ports')->insert(['name' => "P$i", 'type' => 'in', 'vista' => 'atras', 'device_id' => $this->equipo, 'created_at' => $now, 'updated_at' => $now]);
        }
        $mk = fn ($n, $cable) => DB::table('mapared_site_entradas')->insertGetId(['layer_id' => $this->site, 'nombre' => $n, 'lado' => 'izquierda', 'posicion' => 0, 'tipo' => 'troncal', 'cable_id' => $cable, 'created_at' => $now, 'updated_at' => $now]);
        $this->entrada = $mk('E1', $this->cables[0]);
        $this->entrada2 = $mk('E2', null);
        static $n = 0;
        $n++;
        $u = User::forceCreate(['name' => 'Prueba ec', 'login_user' => "prueba_ec_{$n}", 'email' => "prueba_ec_{$n}@sistema.local", 'estado' => 'activo']);
        foreach (['mapa_red_view', 'maps_site_edit'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u->givePermissionTo(['mapa_red_view', 'maps_site_edit']);
        $this->actingAs($u);
    }

    private function url(string $s = ''): string
    {
        return "/mapa-red/api/layers/{$this->site}$s";
    }

    private function backfill(bool $aplicar = true): void
    {
        $this->artisan('mapared:entradas-cables-backfill', $aplicar ? ['--aplicar' => true] : [])->assertExitCode(0);
    }

    private function conectar(int $cable, ?int $entrada, int $cuantos): void
    {
        $puertos = DB::table('mapared_devices_ports')->where('device_id', $this->equipo)->whereNotIn('id', DB::table('mapared_asignaciones_hilo')->pluck('device_port_id'))->orderBy('id')->pluck('id');
        foreach (array_slice($this->hilos[$cable], 0, $cuantos) as $i => $h) {
            DB::table('mapared_asignaciones_hilo')->insert(['layer_id' => $this->site, 'entrada_id' => $entrada, 'cable_id' => $cable, 'hilo_id' => $h,
                'device_port_id' => $puertos[$i], 'estado' => 'planeado', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function test_migracion_up_y_down(): void
    {
        $this->assertTrue(Schema::hasTable('mapared_site_entrada_cables'));
        // El DDL hace commit implícito y rompería la transacción de la prueba: no se tira la tabla, solo se verifica que up() es idempotente y down() existe.
        $m = require base_path('app/Modules/Addons/MapaRed/migrations/2026_11_23_170000_create_mapared_site_entrada_cables_table.php');
        $m->up();
        $this->assertTrue(Schema::hasColumns('mapared_site_entrada_cables', ['entrada_id', 'cable_id', 'layer_id', 'orden']));
        $this->assertTrue(method_exists($m, 'down'));
    }

    public function test_una_entrada_con_varias_troncales(): void
    {
        $this->conectar($this->cables[0], $this->entrada, 2);
        $this->postJson($this->url("/entradas-site/{$this->entrada}/cables"), ['cable_id' => $this->cables[1]])->assertOk();
        DB::table('mapared_rutas_rejilla')->insert(['layer_id' => $this->site, 'connection_id' => 9001, 'entrada_id' => $this->entrada, 'desde' => json_encode(['x' => 0, 'y' => 0]), 'hasta' => json_encode(['x' => 10, 'y' => 0]), 'largo_px' => 100, 'created_at' => now(), 'updated_at' => now()]);
        $this->backfill();
        $r = $this->getJson($this->url('/entradas-cables'))->assertOk()->json();
        $e = collect($r['entradas'])->firstWhere('id', $this->entrada);
        $this->assertCount(2, $e['cables']);
        $this->assertSame(8, $e['hilos']);
        $this->assertSame(2, $e['conectados']);
        $this->assertCount(1, $e['troncales']);
        $this->assertSame([], $r['sin_entrada']['troncales']); // la ruta sí tiene entrada
    }

    public function test_backfill_no_pierde_nada_y_es_idempotente(): void
    {
        $this->conectar($this->cables[2], $this->entrada2, 3); // cable que solo existe por asignaciones
        $this->conectar($this->cables[1], null, 1);             // sin entrada: se queda sin asignar
        $antes = DB::table('mapared_asignaciones_hilo')->count();
        $this->backfill(false);
        $cnt = fn () => DB::table('mapared_site_entrada_cables')->where('layer_id', $this->site)->count();
        $this->assertSame(0, $cnt(), 'simulación no escribe');
        $this->backfill();
        $n = $cnt();
        $this->assertSame(2, $n); // cable_id de E1 + cable de las asignaciones de E2
        $this->backfill();
        $this->assertSame($n, $cnt());
        $this->assertSame($antes, DB::table('mapared_asignaciones_hilo')->count());
        $r = $this->getJson($this->url('/entradas-cables'))->json();
        $this->assertSame([$this->cables[1]], array_column($r['sin_entrada']['cables'], 'cable_id'));
    }

    public function test_agregar_cable_y_rechazar_el_que_ya_esta_en_otra_entrada(): void
    {
        $this->postJson($this->url("/entradas-site/{$this->entrada2}/cables"), ['cable_id' => $this->cables[1]])->assertOk()
            ->assertJsonPath('entrada.cables.0.cable_id', $this->cables[1]);
        $this->assertSame($this->cables[1], (int) DB::table('mapared_site_entradas')->where('id', $this->entrada2)->value('cable_id'));
        $this->postJson($this->url("/entradas-site/{$this->entrada}/cables"), ['cable_id' => $this->cables[1]])->assertStatus(422)->assertJsonValidationErrors('cable_id');
        $this->postJson($this->url("/entradas-site/{$this->entrada2}/cables"), ['cable_id' => $this->cables[1]])->assertStatus(422);
        $this->postJson($this->url("/entradas-site/{$this->entrada2}/cables"), ['cable_id' => 99999999])->assertStatus(422);
        $this->assertSame(1, DB::table('mapared_site_entrada_cables')->count());
    }

    public function test_vista_previa_de_la_desconexion(): void
    {
        $this->backfill();
        $this->conectar($this->cables[0], $this->entrada, 3);
        $antes = DB::table('mapared_asignaciones_hilo')->count();
        $r = $this->getJson($this->url("/entradas-site/{$this->entrada}/cables/{$this->cables[0]}/desconexion"))->assertOk()->json();
        $this->assertSame(3, $r['total_hilos']);
        $this->assertSame([['buffer' => 1, 'hilos' => 2], ['buffer' => 2, 'hilos' => 1]], $r['buffers']);
        $this->assertSame('ODF EC', $r['hilos'][0]['equipo']);
        $this->assertStringContainsString('desconecta 3 hilos', $r['resumen']);
        $this->assertSame($antes, DB::table('mapared_asignaciones_hilo')->count(), 'solo lectura');
        $this->getJson($this->url("/entradas-site/{$this->entrada2}/cables/{$this->cables[0]}/desconexion"))->assertNotFound();
    }

    public function test_quitar_cable_con_hilos_conectados_sin_huerfanos_y_con_historial(): void
    {
        $this->backfill();
        $this->postJson($this->url("/entradas-site/{$this->entrada}/cables"), ['cable_id' => $this->cables[1]])->assertOk();
        $this->conectar($this->cables[0], $this->entrada, 3);
        $this->conectar($this->cables[1], $this->entrada, 1);
        $url = $this->url("/entradas-site/{$this->entrada}/cables/{$this->cables[0]}");
        $this->deleteJson($url)->assertStatus(422); // sin confirmar no cambia nada
        $this->assertSame(4, DB::table('mapared_asignaciones_hilo')->count());
        $this->deleteJson($url, ['confirmar' => true])->assertOk()->assertJsonPath('desconectados', 3);
        $this->assertSame(0, DB::table('mapared_asignaciones_hilo')->where('cable_id', $this->cables[0])->count());
        $this->assertSame(1, DB::table('mapared_asignaciones_hilo')->where('cable_id', $this->cables[1])->count(), 'el otro cable no se toca');
        $this->assertSame(0, DB::table('mapared_site_entrada_cables')->where('cable_id', $this->cables[0])->count());
        $this->assertSame($this->cables[1], (int) DB::table('mapared_site_entradas')->where('id', $this->entrada)->value('cable_id'));
        $this->assertSame(3, DB::table('mapared_asignaciones_hilo_historial')->where('accion', 'desasignar')->count());
        $this->assertSame(1, DB::table('mapared_historial')->where('entidad_tipo', 'site_entrada')->where('entidad_id', $this->entrada)->where('valor_nuevo', 'like', '-cable%')->count());
        // el cable quedó libre: se puede poner en otra entrada
        $this->postJson($this->url("/entradas-site/{$this->entrada2}/cables"), ['cable_id' => $this->cables[0]])->assertOk();
    }

    public function test_quitar_cable_sin_hilos(): void
    {
        $this->backfill();
        $this->deleteJson($this->url("/entradas-site/{$this->entrada}/cables/{$this->cables[0]}"), ['confirmar' => true])
            ->assertOk()->assertJsonPath('desconectados', 0)->assertJsonPath('entrada.cables', []);
        $this->assertNull(DB::table('mapared_site_entradas')->where('id', $this->entrada)->value('cable_id'));
        $this->deleteJson($this->url("/entradas-site/{$this->entrada}/cables/{$this->cables[0]}"), ['confirmar' => true])->assertNotFound();
    }
}
