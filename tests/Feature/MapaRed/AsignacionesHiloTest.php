<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** #1438 (M-S8 F1) — asignación hilo→puerto. Datos sintéticos; correr SOLO por nombre de archivo (megaisp_test). */
class AsignacionesHiloTest extends TestCase
{
    use DatabaseTransactions;

    private int $site = 0;
    private int $cable = 0;
    private int $equipo = 0;
    private array $hilos = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $now = now()->toDateTimeString();
        $proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'PRUEBA-ASIG', 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->site = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto, 'classification' => 'project',
            'coords' => '[]', 'dialog' => 'site', 'data' => json_encode(['name' => 'PRUEBA-SITE']), 'text' => 'PRUEBA-SITE',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->cable = DB::table('mapared_cables')->insertGetId(['nombre' => 'CAB-P', 'numero_hilos' => 4, 'hilos_por_buffer' => 2, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('mapared_hilos')->where('cable_id', $this->cable)->delete();
        foreach ([[1, 1], [1, 2], [2, 1], [2, 2]] as [$b, $n]) {
            $this->hilos[] = DB::table('mapared_hilos')->insertGetId(['cable_id' => $this->cable, 'buffer' => $b, 'numero' => $n, 'created_at' => $now, 'updated_at' => $now]);
        }
        $this->equipo = DB::table('mapared_devices')->insertGetId(['name' => 'ODF P', 'type' => 'odf', 'layer_id' => $this->site, 'created_at' => $now, 'updated_at' => $now]);
        for ($i = 1; $i <= 3; $i++) {
            DB::table('mapared_devices_ports')->insert(['name' => "P$i", 'type' => 'in', 'vista' => 'atras', 'device_id' => $this->equipo, 'created_at' => $now, 'updated_at' => $now]);
        }
        static $n = 0;
        $n++;
        $u = User::forceCreate(['name' => 'Prueba asig', 'login_user' => "prueba_asig_{$n}", 'email' => "prueba_asig_{$n}@sistema.local", 'estado' => 'activo']);
        foreach (['mapa_red_view', 'maps_site_edit'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u->givePermissionTo(['mapa_red_view', 'maps_site_edit']);
        $this->actingAs($u);
    }

    private function base(): string
    {
        return "/mapa-red/api/layers/{$this->site}/asignaciones";
    }

    public function test_vista_previa_no_escribe_y_aplicar_asigna_en_orden(): void
    {
        $body = ['cable_id' => $this->cable, 'equipo_id' => $this->equipo, 'tubo' => 1];
        $this->postJson($this->base(), $body)->assertOk()->assertJsonCount(2, 'pares')->assertJsonPath('aplicado', false);
        $this->assertSame(0, DB::table('mapared_asignaciones_hilo')->count());
        $this->postJson($this->base(), $body + ['aplicar' => true])->assertOk()->assertJsonPath('aplicado', true);
        $this->assertSame(2, DB::table('mapared_asignaciones_hilo')->where('estado', 'planeado')->count());
        $this->assertSame(2, DB::table('mapared_asignaciones_hilo_historial')->where('accion', 'asignar')->count());
    }

    public function test_cable_completo_reporta_hilos_sin_puerto_y_no_repite_asignados(): void
    {
        $r = $this->postJson($this->base(), ['cable_id' => $this->cable, 'equipo_id' => $this->equipo, 'aplicar' => true])->assertOk();
        $r->assertJsonPath('sin_puerto', 1)->assertJsonCount(3, 'pares');
        $this->postJson($this->base(), ['cable_id' => $this->cable, 'equipo_id' => $this->equipo, 'aplicar' => true])
            ->assertJsonCount(0, 'pares')->assertJsonPath('ya_asignados', 3);
    }

    public function test_marcar_instalado_resumen_e_historial_y_desasignar(): void
    {
        $this->postJson($this->base(), ['cable_id' => $this->cable, 'equipo_id' => $this->equipo, 'tubo' => 1, 'aplicar' => true])->assertOk();
        $this->postJson($this->base() . '/marcar', ['estado' => 'instalado', 'cable_id' => $this->cable, 'tubo' => 1])->assertOk()->assertJsonPath('actualizados', 2);
        $this->getJson($this->base() . '/resumen')->assertOk()->assertJsonPath('total', 2)->assertJsonPath('instalados', 2);
        $this->getJson($this->base() . '?equipo_id=' . $this->equipo)->assertOk()->assertJsonCount(2, 'asignaciones');
        $this->getJson($this->base() . '/historial?hilo_id=' . $this->hilos[0])->assertOk()->assertJsonCount(2, 'historial');
        $this->postJson($this->base() . '/desasignar', ['hilo_ids' => [$this->hilos[0]]])->assertOk()->assertJsonPath('desasignados', 1);
        $this->assertSame(1, DB::table('mapared_asignaciones_hilo')->count());
    }

    public function test_deshacer_revierte_asignar_marcar_y_desasignar_una_sola_vez(): void
    {
        $r = $this->postJson($this->base(), ['cable_id' => $this->cable, 'equipo_id' => $this->equipo, 'tubo' => 1, 'aplicar' => true])->assertOk();
        $this->postJson($this->base() . '/deshacer', ['token' => $r->json('deshacer')])->assertOk()->assertJsonPath('revertidos', 2);
        $this->assertSame(0, DB::table('mapared_asignaciones_hilo')->where('layer_id', $this->site)->count());
        $this->postJson($this->base() . '/deshacer', ['token' => $r->json('deshacer')])->assertStatus(410);

        $this->postJson($this->base(), ['cable_id' => $this->cable, 'equipo_id' => $this->equipo, 'tubo' => 1, 'aplicar' => true])->assertOk();
        $m = $this->postJson($this->base() . '/marcar', ['estado' => 'instalado', 'cable_id' => $this->cable, 'tubo' => 1])->assertOk();
        $this->postJson($this->base() . '/deshacer', ['token' => $m->json('deshacer')])->assertOk()->assertJsonPath('revertidos', 2);
        $this->assertSame(0, DB::table('mapared_asignaciones_hilo')->where('layer_id', $this->site)->where('estado', 'instalado')->count());

        $d = $this->postJson($this->base() . '/desasignar', ['hilo_ids' => [$this->hilos[0]]])->assertOk();
        $this->postJson($this->base() . '/deshacer', ['token' => $d->json('deshacer')])->assertOk()->assertJsonPath('revertidos', 1);
        $this->assertSame(2, DB::table('mapared_asignaciones_hilo')->where('layer_id', $this->site)->count());
    }

    public function test_escribir_pide_permiso_de_edicion(): void
    {
        $this->actingAs(User::forceCreate(['name' => 'Solo ver', 'login_user' => 'prueba_asig_ver', 'email' => 'prueba_asig_ver@sistema.local', 'estado' => 'activo'])->givePermissionTo('mapa_red_view'));
        $this->getJson($this->base())->assertOk();
        $this->postJson($this->base(), ['cable_id' => $this->cable, 'equipo_id' => $this->equipo])->assertForbidden();
    }
}
