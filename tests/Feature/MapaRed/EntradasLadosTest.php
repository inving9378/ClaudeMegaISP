<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** #1983 — entradas como tubos por lado izquierdo/derecho; mover cables; borrar con cables. Datos sintéticos; correr SOLO por nombre (megaisp_test). */
class EntradasLadosTest extends TestCase
{
    use DatabaseTransactions;

    private int $site = 0;
    private array $cables = [];
    private array $hilos = [];
    private int $equipo = 0;
    private int $e1 = 0;
    private int $e2 = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $now = now()->toDateTimeString();
        $proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'PRUEBA-EL', 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->site = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto, 'classification' => 'project',
            'coords' => '[]', 'dialog' => 'site', 'data' => json_encode(['name' => 'PRUEBA-SITE']), 'text' => 'PRUEBA-SITE', 'created_at' => $now, 'updated_at' => $now,
        ]);
        foreach (['CAB-1', 'CAB-2'] as $nombre) {
            $c = DB::table('mapared_cables')->insertGetId(['nombre' => $nombre, 'numero_hilos' => 4, 'hilos_por_buffer' => 2, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('mapared_hilos')->where('cable_id', $c)->delete();
            foreach ([[1, 1], [1, 2], [2, 1], [2, 2]] as [$b, $n]) {
                $this->hilos[$c][] = DB::table('mapared_hilos')->insertGetId(['cable_id' => $c, 'buffer' => $b, 'numero' => $n, 'created_at' => $now, 'updated_at' => $now]);
            }
            $this->cables[] = $c;
        }
        $this->equipo = DB::table('mapared_devices')->insertGetId(['name' => 'ODF EL', 'type' => 'odf', 'layer_id' => $this->site, 'created_at' => $now, 'updated_at' => $now]);
        for ($i = 1; $i <= 4; $i++) {
            DB::table('mapared_devices_ports')->insert(['name' => "P$i", 'type' => 'in', 'vista' => 'atras', 'device_id' => $this->equipo, 'created_at' => $now, 'updated_at' => $now]);
        }
        $mk = fn ($n, $lado) => DB::table('mapared_site_entradas')->insertGetId(['layer_id' => $this->site, 'nombre' => $n, 'lado' => $lado, 'posicion' => 0, 'tipo' => 'troncal', 'created_at' => $now, 'updated_at' => $now]);
        $this->e1 = $mk('E1', 'izquierda');
        $this->e2 = $mk('E2', 'derecha');
        static $n = 0;
        $n++;
        $u = User::forceCreate(['name' => 'Prueba el', 'login_user' => "prueba_el_{$n}", 'email' => "prueba_el_{$n}@sistema.local", 'estado' => 'activo']);
        foreach (['mapa_red_view', 'maps_site_edit'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u->givePermissionTo(['mapa_red_view', 'maps_site_edit']);
        $this->actingAs($u);
        $this->postJson($this->url("/entradas-site/{$this->e1}/cables"), ['cable_id' => $this->cables[0]])->assertOk();
    }

    private function url(string $s = ''): string
    {
        return "/mapa-red/api/layers/{$this->site}$s";
    }

    private function conectar(int $cable, int $entrada, int $cuantos): void
    {
        $puertos = DB::table('mapared_devices_ports')->where('device_id', $this->equipo)->whereNotIn('id', DB::table('mapared_asignaciones_hilo')->pluck('device_port_id'))->orderBy('id')->pluck('id');
        foreach (array_slice($this->hilos[$cable], 0, $cuantos) as $i => $h) {
            DB::table('mapared_asignaciones_hilo')->insert(['layer_id' => $this->site, 'entrada_id' => $entrada, 'cable_id' => $cable, 'hilo_id' => $h,
                'device_port_id' => $puertos[$i], 'estado' => 'planeado', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function test_migracion_pasa_arriba_y_abajo_a_izquierda_y_guarda_el_lado(): void
    {
        $now = now()->toDateTimeString();
        $a = DB::table('mapared_site_entradas')->insertGetId(['layer_id' => $this->site, 'nombre' => 'EA', 'lado' => 'arriba', 'posicion' => 5, 'tipo' => 'troncal', 'created_at' => $now, 'updated_at' => $now]);
        $b = DB::table('mapared_site_entradas')->insertGetId(['layer_id' => $this->site, 'nombre' => 'EB', 'lado' => 'abajo', 'posicion' => 7, 'tipo' => 'troncal', 'created_at' => $now, 'updated_at' => $now]);
        $antes = [DB::table('mapared_site_entradas')->count(), DB::table('mapared_site_entrada_cables')->count(), DB::table('mapared_asignaciones_hilo')->count()];
        // El DDL haría commit implícito: la columna ya existe (migrada) y up() es idempotente; down() se verifica por existencia.
        $m = require base_path('app/Modules/Addons/MapaRed/migrations/2026_11_23_200000_add_lado_anterior_a_site_entradas.php');
        $m->up();
        $m->up();
        $this->assertTrue(Schema::hasColumn('mapared_site_entradas', 'lado_anterior'));
        $this->assertTrue(method_exists($m, 'down'));
        $this->assertSame(['izquierda', 'arriba', 5], [DB::table('mapared_site_entradas')->where('id', $a)->value('lado'), DB::table('mapared_site_entradas')->where('id', $a)->value('lado_anterior'), (int) DB::table('mapared_site_entradas')->where('id', $a)->value('posicion')]);
        $this->assertSame(['izquierda', 'abajo'], [DB::table('mapared_site_entradas')->where('id', $b)->value('lado'), DB::table('mapared_site_entradas')->where('id', $b)->value('lado_anterior')]);
        $this->assertNull(DB::table('mapared_site_entradas')->where('id', $this->e2)->value('lado_anterior'));
        $this->assertSame($antes, [DB::table('mapared_site_entradas')->count(), DB::table('mapared_site_entrada_cables')->count(), DB::table('mapared_asignaciones_hilo')->count()]);
    }

    public function test_solo_izquierda_y_derecha_y_el_cambio_de_lado(): void
    {
        $this->putJson($this->url("/entradas-site/{$this->e1}"), ['lado' => 'arriba'])->assertStatus(422);
        $this->putJson($this->url("/entradas-site/{$this->e1}"), ['lado' => 'abajo'])->assertStatus(422);
        $this->putJson($this->url("/entradas-site/{$this->e1}"), ['lado' => 'derecha'])->assertOk();
        $this->assertSame('derecha', DB::table('mapared_site_entradas')->where('id', $this->e1)->value('lado'));
        $this->postJson($this->url('/entradas-site'), ['nombre' => 'E3', 'lado' => 'arriba'])->assertStatus(422);
        $id = $this->postJson($this->url('/entradas-site'), ['nombre' => 'E3', 'lado' => 'izquierda'])->assertCreated()->json('entradas.2.id');
        $this->assertNotNull($id);
    }

    public function test_un_cable_no_puede_estar_en_dos_entradas(): void
    {
        $this->postJson($this->url("/entradas-site/{$this->e2}/cables"), ['cable_id' => $this->cables[0]])->assertStatus(422);
        $this->assertSame(1, DB::table('mapared_site_entrada_cables')->where('cable_id', $this->cables[0])->count());
    }

    public function test_agregar_quitar_y_mover_cables(): void
    {
        $this->postJson($this->url("/entradas-site/{$this->e1}/cables"), ['cable_id' => $this->cables[1]])->assertOk();
        $this->conectar($this->cables[0], $this->e1, 2);
        $r = $this->postJson($this->url("/entradas-site/{$this->e1}/cables/{$this->cables[0]}/mover"), ['destino_id' => $this->e2])->assertOk()->json();
        $this->assertSame([$this->cables[0]], array_column($r['destino']['cables'], 'cable_id'));
        $this->assertSame([$this->cables[1]], array_column($r['origen']['cables'], 'cable_id'));
        $this->assertSame(2, DB::table('mapared_asignaciones_hilo')->where('cable_id', $this->cables[0])->count(), 'mover no desconecta');
        $this->assertEquals($this->cables[0], DB::table('mapared_site_entradas')->where('id', $this->e2)->value('cable_id'));
        $this->assertEquals($this->cables[1], DB::table('mapared_site_entradas')->where('id', $this->e1)->value('cable_id'));
        $this->postJson($this->url("/entradas-site/{$this->e2}/cables/{$this->cables[0]}/mover"), ['destino_id' => $this->e2])->assertStatus(422);
        $this->deleteJson($this->url("/entradas-site/{$this->e2}/cables/{$this->cables[0]}"), ['confirmar' => true])->assertOk()->assertJsonPath('desconectados', 2);
        $this->assertSame(0, DB::table('mapared_site_entrada_cables')->where('cable_id', $this->cables[0])->count());
    }

    public function test_borrar_entrada_sin_cables(): void
    {
        $this->deleteJson($this->url("/entradas-site/{$this->e2}"))->assertOk();
        $this->assertDatabaseMissing('mapared_site_entradas', ['id' => $this->e2]);
    }

    public function test_borrar_entrada_con_cables_exige_decidir_y_avisa(): void
    {
        $this->conectar($this->cables[0], $this->e1, 3);
        $p = $this->getJson($this->url("/entradas-site/{$this->e1}/borrado"))->assertOk()->json();
        $this->assertSame(3, $p['total_hilos']);
        $this->assertStringContainsString('3 hilo', $p['resumen']);
        $this->deleteJson($this->url("/entradas-site/{$this->e1}"))->assertStatus(422);
        $this->assertDatabaseHas('mapared_site_entradas', ['id' => $this->e1]);
        $this->deleteJson($this->url("/entradas-site/{$this->e1}"), ['accion' => 'mover'])->assertStatus(422);
    }

    public function test_borrar_entrada_moviendo_los_cables(): void
    {
        $this->conectar($this->cables[0], $this->e1, 3);
        $this->deleteJson($this->url("/entradas-site/{$this->e1}"), ['accion' => 'mover', 'destino_id' => $this->e2])->assertOk()->assertJsonPath('desconectados', 0);
        $this->assertDatabaseMissing('mapared_site_entradas', ['id' => $this->e1]);
        $this->assertSame($this->e2, (int) DB::table('mapared_site_entrada_cables')->where('cable_id', $this->cables[0])->value('entrada_id'));
        $this->assertSame(3, DB::table('mapared_asignaciones_hilo')->where('cable_id', $this->cables[0])->count());
    }

    public function test_borrar_entrada_quitando_los_cables_desconecta_con_deshacer(): void
    {
        $this->conectar($this->cables[0], $this->e1, 3);
        $r = $this->deleteJson($this->url("/entradas-site/{$this->e1}"), ['accion' => 'quitar'])->assertOk()->assertJsonPath('desconectados', 3)->json();
        $this->assertNotEmpty($r['deshacer']);
        $this->assertSame(0, DB::table('mapared_asignaciones_hilo')->where('cable_id', $this->cables[0])->count());
        $this->assertSame(0, DB::table('mapared_site_entrada_cables')->where('cable_id', $this->cables[0])->count());
    }
}
