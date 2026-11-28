<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** #1953 (2/3) — conexión trasera consecutiva al soltar la punta. Datos sintéticos; correr SOLO por nombre de archivo (megaisp_test). */
class ConexionTraseraEntradaTest extends TestCase
{
    use DatabaseTransactions;

    private int $site = 0;
    private int $equipo = 0;
    private array $puertos = [];
    private array $cable96 = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $now = now()->toDateTimeString();
        $proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'PRUEBA-CTE', 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->site = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto, 'classification' => 'project',
            'coords' => '[]', 'dialog' => 'site', 'data' => json_encode(['name' => 'PRUEBA-SITE']), 'text' => 'PRUEBA-SITE', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->equipo = DB::table('mapared_devices')->insertGetId(['name' => 'ODF P', 'type' => 'odf', 'layer_id' => $this->site, 'created_at' => $now, 'updated_at' => $now]);
        for ($i = 1; $i <= 100; $i++) {
            $this->puertos[$i] = DB::table('mapared_devices_ports')->insertGetId(['name' => "P$i", 'type' => 'in', 'vista' => 'atras', 'device_id' => $this->equipo, 'created_at' => $now, 'updated_at' => $now]);
        }
        static $n = 0;
        $n++;
        $u = User::forceCreate(['name' => 'Prueba cte', 'login_user' => "prueba_cte_{$n}", 'email' => "prueba_cte_{$n}@sistema.local", 'estado' => 'activo']);
        foreach (['mapa_red_view', 'maps_site_edit'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u->givePermissionTo(['mapa_red_view', 'maps_site_edit']);
        $this->actingAs($u);
    }

    /** @return array{0:int,1:array<int,int>} cable y sus ids de hilo en orden */
    private function cable(int $hilos, int $porBuffer): array
    {
        $now = now()->toDateTimeString();
        $c = DB::table('mapared_cables')->insertGetId(['nombre' => 'CAB-P', 'numero_hilos' => $hilos, 'hilos_por_buffer' => $porBuffer, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('mapared_hilos')->where('cable_id', $c)->delete();
        $ids = [];
        for ($i = 0; $i < $hilos; $i++) {
            $ids[] = DB::table('mapared_hilos')->insertGetId(['cable_id' => $c, 'buffer' => intdiv($i, $porBuffer) + 1, 'numero' => ($i % $porBuffer) + 1, 'created_at' => $now, 'updated_at' => $now]);
        }

        return [$c, $ids];
    }

    private function url(string $s = ''): string
    {
        return "/mapa-red/api/layers/{$this->site}/conexion-trasera{$s}";
    }

    private function cuerpo(int $cable, int $desde, array $extra = []): array
    {
        return ['cable_id' => $cable, 'equipo_id' => $this->equipo, 'puerto_inicial_id' => $this->puertos[$desde]] + $extra;
    }

    private function equipoSinVista(string $tipo, int $in, int $out): array
    {
        $now = now()->toDateTimeString();
        $e = DB::table('mapared_devices')->insertGetId(['name' => "EQ $tipo", 'type' => $tipo, 'layer_id' => $this->site, 'created_at' => $now, 'updated_at' => $now]);
        $ins = [];
        for ($i = 1; $i <= $in; $i++) {
            $ins[$i] = DB::table('mapared_devices_ports')->insertGetId(['name' => "I$i", 'type' => 'in', 'device_id' => $e, 'created_at' => $now, 'updated_at' => $now]);
        }
        for ($i = 1; $i <= $out; $i++) {
            DB::table('mapared_devices_ports')->insertGetId(['name' => "O$i", 'type' => 'out', 'device_id' => $e, 'created_at' => $now, 'updated_at' => $now]);
        }

        return [$e, $ins];
    }

    // #2067: el lado trasero de un organizador sin `vista` es `out` (donde el mapa viejo conecta los cables).
    public function test_organizador_con_vista_nula_usa_su_lado_out_como_trasero(): void
    {
        [$c] = $this->cable(12, 12);
        [$e] = $this->equipoSinVista('organizer', 24, 24);
        $salidas = DB::table('mapared_devices_ports')->where('device_id', $e)->where('type', 'out')->orderBy('id')->pluck('id');
        $this->postJson($this->url(), ['cable_id' => $c, 'equipo_id' => $e, 'puerto_inicial_id' => $salidas[0], 'tubo' => 1])->assertOk()->assertJsonPath('conectados', 12);
        $this->assertSame($salidas->take(12)->all(), DB::table('mapared_asignaciones_hilo')->where('cable_id', $c)->orderBy('id')->pluck('device_port_id')->map(fn ($v) => (int) $v)->all());
    }

    public function test_un_puerto_frontal_se_rechaza_con_mensaje_claro_y_sin_escribir(): void
    {
        [$c] = $this->cable(12, 12);
        [$e, $frente] = $this->equipoSinVista('organizer', 24, 24);
        $this->postJson($this->url(), ['cable_id' => $c, 'equipo_id' => $e, 'puerto_inicial_id' => $frente[1]])
            ->assertStatus(422)->assertJsonPath('message', \App\Modules\Addons\MapaRed\Support\CaraPuerto::AVISO_FRENTE);
        $this->postJson("/mapa-red/api/layers/{$this->site}/asignaciones", ['cable_id' => $c, 'equipo_id' => $e, 'puerto_inicial_id' => $frente[1], 'aplicar' => true])->assertStatus(422);
        $this->assertSame(0, DB::table('mapared_asignaciones_hilo')->count());
    }

    public function test_un_equipo_activo_se_rechaza_aunque_tenga_puertos_marcados_atras(): void
    {
        [$c] = $this->cable(12, 12);
        [$e, $ins] = $this->equipoSinVista('olt', 4, 16);
        DB::table('mapared_devices_ports')->where('device_id', $e)->update(['vista' => 'atras']);
        $this->postJson($this->url(), ['cable_id' => $c, 'equipo_id' => $e, 'puerto_inicial_id' => $ins[1]])
            ->assertStatus(422)->assertJsonPath('message', \App\Modules\Addons\MapaRed\Support\CaraPuerto::AVISO_EQUIPO);
        $this->postJson("/mapa-red/api/layers/{$this->site}/asignaciones", ['cable_id' => $c, 'equipo_id' => $e, 'aplicar' => true])->assertStatus(422);
        $this->assertSame(0, DB::table('mapared_asignaciones_hilo')->count());
    }

    public function test_equipo_sin_cara_trasera_da_mensaje_claro(): void
    {
        [$c] = $this->cable(12, 12);
        [$e] = $this->equipoSinVista('switch', 8, 0);
        $p = \App\Modules\Addons\MapaRed\Support\ConexionEntradaSite::previsualizar($c, $e, null, null, null);
        $this->assertFalse($p['cabe']);
        $this->assertStringContainsString('no recibe troncales por atrás', $p['mensaje']);
    }

    public function test_troncal_completa_un_buffer_y_un_hilo_se_conectan_y_persisten(): void
    {
        [$c, $ids] = $this->cable(24, 12);
        $this->postJson($this->url(), $this->cuerpo($c, 1, ['tubo' => 1]))->assertOk()->assertJsonPath('conectados', 12);
        $this->postJson($this->url(), $this->cuerpo($c, 13, ['hilo_id' => $ids[12]]))->assertOk()->assertJsonPath('conectados', 1);
        $this->postJson($this->url(), $this->cuerpo($c, 20))->assertOk()->assertJsonPath('conectados', 11); // el resto del cable, solo los libres
        $this->assertSame(24, DB::table('mapared_asignaciones_hilo')->where('cable_id', $c)->count());
        $a = DB::table('mapared_asignaciones_hilo')->where('hilo_id', $ids[3])->first();
        $this->assertSame($this->puertos[4], (int) $a->device_port_id); // consecutivo en orden de hilo
        $this->assertSame(3, DB::table('mapared_historial')->where('entidad_id', $this->site)->where('campo', 'conexion_entrada')->count());
    }

    public function test_entradas_detalle_expone_los_hilos_asignados_igual_que_el_conteo(): void
    {
        [$c, $ids] = $this->cable(24, 12);
        $now = now()->toDateTimeString();
        DB::table('mapared_site_entradas')->insert(['layer_id' => $this->site, 'nombre' => 'E1', 'lado' => 'izquierda', 'posicion' => 0, 'tipo' => 'fibra', 'cable_id' => $c, 'created_at' => $now, 'updated_at' => $now]);
        $d = $this->getJson("/mapa-red/api/layers/{$this->site}/entradas-detalle")->assertOk()->json('entradas.0');
        $this->assertSame(0, $d['asignados']);
        $this->assertSame([], $d['tubos'][0]['hilos_asignados']);
        $this->postJson($this->url(), $this->cuerpo($c, 1, ['hilo_id' => $ids[2]]))->assertOk();
        $d = $this->getJson("/mapa-red/api/layers/{$this->site}/entradas-detalle")->json('entradas.0');
        $this->assertSame(1, $d['asignados']);
        $this->assertSame([3], $d['tubos'][0]['hilos_asignados']);
        $this->assertSame([], $d['tubos'][1]['hilos_asignados']);
    }

    public function test_soltar_sobre_el_cuerpo_del_equipo_empieza_en_el_primer_puerto_libre(): void
    {
        [$c, $ids] = $this->cable(12, 12);
        $this->postJson($this->url(), $this->cuerpo($c, 1, ['hilo_id' => $ids[0]]))->assertOk(); // ocupa P1
        [$c2] = $this->cable(4, 4);
        $sin = ['cable_id' => $c2, 'equipo_id' => $this->equipo]; // sin puerto: cuerpo del equipo
        $this->postJson($this->url('/previsualizar'), $sin)->assertOk()->assertJsonPath('cabe', true)->assertJsonPath('puertos.0.id', $this->puertos[2]);
        $this->postJson($this->url(), $sin)->assertOk()->assertJsonPath('conectados', 4);
        $this->assertSame($this->puertos[2], (int) DB::table('mapared_asignaciones_hilo')->where('cable_id', $c2)->orderBy('id')->value('device_port_id'));
    }

    public function test_lo_que_no_cabe_se_rechaza_sin_cambios_y_avisa_en_llano(): void
    {
        [$c] = $this->cable(24, 12);
        $this->postJson($this->url(), $this->cuerpo($c, 95))->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'No cabe'));
        $this->assertSame(0, DB::table('mapared_asignaciones_hilo')->count());
        // un puerto ocupado en medio del tramo también rechaza todo
        [$otro, $oids] = $this->cable(2, 2);
        $this->postJson($this->url(), $this->cuerpo($otro, 5))->assertOk();
        $this->postJson($this->url(), $this->cuerpo($c, 20, ['tubo' => 1]))->assertOk(); // ocupa P20..P31
        [$c2] = $this->cable(12, 12);
        $antes = DB::table('mapared_asignaciones_hilo')->count();
        $this->postJson($this->url(), $this->cuerpo($c2, 28))->assertStatus(422);
        $this->assertSame($antes, DB::table('mapared_asignaciones_hilo')->count());
    }

    public function test_la_vista_previa_marca_libres_y_ocupados_sin_escribir(): void
    {
        [$c] = $this->cable(4, 4);
        [$o] = $this->cable(1, 1);
        $this->postJson($this->url(), $this->cuerpo($o, 3))->assertOk();
        $r = $this->postJson($this->url('/previsualizar'), $this->cuerpo($c, 2))->assertOk()->assertJsonPath('cabe', false);
        $this->assertSame(['libre', 'ocupado', 'libre', 'libre'], array_column($r->json('puertos'), 'estado'));
        $this->assertSame(1, DB::table('mapared_asignaciones_hilo')->count());
        $this->postJson($this->url('/previsualizar'), $this->cuerpo($c, 10))->assertOk()->assertJsonPath('cabe', true);
    }

    public function test_un_puerto_de_equipo_rechaza_un_segundo_hilo(): void
    {
        [$c, $ids] = $this->cable(2, 2);
        $this->postJson($this->url(), $this->cuerpo($c, 7, ['hilo_id' => $ids[0]]))->assertOk();
        $this->postJson($this->url(), $this->cuerpo($c, 7, ['hilo_id' => $ids[1]]))->assertStatus(422);
        $this->assertSame(1, DB::table('mapared_asignaciones_hilo')->where('device_port_id', $this->puertos[7])->count());
    }

    public function test_deshacer_revierte_la_ultima_conexion_y_queda_en_el_historial(): void
    {
        [$c] = $this->cable(4, 2);
        $this->postJson($this->url(), $this->cuerpo($c, 1, ['tubo' => 1]))->assertOk();
        $this->postJson($this->url(), $this->cuerpo($c, 10, ['tubo' => 2]))->assertOk();
        $this->postJson($this->url('/deshacer'))->assertOk()->assertJsonPath('revertidos', 2);
        $this->assertSame(2, DB::table('mapared_asignaciones_hilo')->count());
        $this->assertSame(1, DB::table('mapared_historial')->where('entidad_id', $this->site)->where('campo', 'conexion_entrada_deshecha')->count());
        $this->postJson($this->url('/deshacer'))->assertOk()->assertJsonPath('revertidos', 2); // la anterior
        $this->postJson($this->url('/deshacer'))->assertStatus(404);
        $this->assertSame(0, DB::table('mapared_asignaciones_hilo')->count());
    }

    // #2175: buffer completo en una fila de doce, todo o nada.
    public function test_fila_completa_coloca_el_buffer_en_orden_y_se_deshace_por_lote(): void
    {
        [$c, $ids] = $this->cable(24, 12);
        $this->postJson($this->url(), $this->cuerpo($c, 13, ['tubo' => 2, 'fila_completa' => true]))->assertOk()->assertJsonPath('conectados', 12);
        $filas = DB::table('mapared_asignaciones_hilo')->where('cable_id', $c)->orderBy('device_port_id')->get(['hilo_id', 'device_port_id']);
        $this->assertSame(array_slice($ids, 12, 12), $filas->pluck('hilo_id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(array_values(array_slice($this->puertos, 12, 12)), $filas->pluck('device_port_id')->map(fn ($v) => (int) $v)->all());
        $this->postJson("/mapa-red/api/layers/{$this->site}/asignaciones/desasignar", ['hilo_ids' => array_slice($ids, 12, 12)])->assertOk()->assertJsonPath('desasignados', 12);
        $this->assertSame(0, DB::table('mapared_asignaciones_hilo')->where('cable_id', $c)->count());
    }

    public function test_fila_completa_no_coloca_a_medias(): void
    {
        [$c, $ids] = $this->cable(24, 12);
        [$otro, $otros] = $this->cable(12, 12);
        $this->postJson($this->url(), $this->cuerpo($otro, 24, ['hilo_id' => $otros[0]]))->assertOk();
        $this->postJson($this->url(), $this->cuerpo($c, 40, ['hilo_id' => $ids[12]]))->assertOk();
        $fila = fn (int $desde, int $tubo) => $this->postJson($this->url(), $this->cuerpo($c, $desde, ['tubo' => $tubo, 'fila_completa' => true]))->assertStatus(422)->json('message');
        $this->assertStringContainsString('No cabe', $fila(13, 1)); // fila con un puerto ocupado
        $this->assertStringContainsString('ya tiene hilos colocados', $fila(49, 2));
        $this->assertSame('Ese puerto no es el primero de una fila.', $fila(50, 1));
        $this->assertStringContainsString('No cabe', $fila(97, 1)); // última fila: solo 4 puertos
        $this->assertSame(2, DB::table('mapared_asignaciones_hilo')->count());
    }

    // #2178: pérdida de fusión por hilo (estimada hasta capturarla).
    public function test_fusion_por_hilo_se_captura_se_valida_y_llega_a_ducto_lineas(): void
    {
        [$c, $ids] = $this->cable(12, 12);
        $entrada = DB::table('mapared_site_entradas')->insertGetId(['layer_id' => $this->site, 'nombre' => 'E1', 'lado' => 'izquierda', 'posicion' => 10]);
        DB::table('mapared_site_entrada_cables')->insert(['layer_id' => $this->site, 'entrada_id' => $entrada, 'cable_id' => $c, 'orden' => 1]);
        $this->postJson($this->url(), $this->cuerpo($c, 1, ['hilo_id' => $ids[0]]))->assertOk();
        $ruta = "/mapa-red/api/layers/{$this->site}/asignaciones/fusion";
        $leer = fn () => collect($this->getJson("/mapa-red/api/layers/{$this->site}/ducto-lineas")->assertOk()->json('cables'))->firstWhere('cable_id', $c)['conexiones'][0];
        $this->assertEquals([0.1, true], [$leer()['fusion_db'], $leer()['fusion_estimada']]);

        $this->postJson($ruta, ['hilo_id' => $ids[0], 'perdida_db' => 0.256])->assertOk()->assertJsonPath('perdida_db', 0.26);
        $this->assertEquals([0.26, false], [$leer()['fusion_db'], $leer()['fusion_estimada']]);

        $this->postJson($ruta, ['hilo_id' => $ids[0], 'perdida_db' => -0.1])->assertStatus(422);
        $this->postJson($ruta, ['hilo_id' => $ids[0]])->assertStatus(422);
        $this->postJson($ruta, ['hilo_id' => $ids[1], 'perdida_db' => 0.2])->assertStatus(404); // sin colocar

        $this->postJson($ruta, ['hilo_id' => $ids[0], 'perdida_db' => null])->assertOk();
        $this->assertEquals([0.1, true], [$leer()['fusion_db'], $leer()['fusion_estimada']]);
        $this->assertSame(2, DB::table('mapared_asignaciones_hilo_historial')->where('hilo_id', $ids[0])->where('accion', 'fusion')->count());
    }

    public function test_troncal_de_96_hilos_mide_tiempo_y_consultas(): void
    {
        [$c] = $this->cable(96, 12);
        DB::enableQueryLog();
        $t = microtime(true);
        $this->postJson($this->url(), $this->cuerpo($c, 1))->assertOk()->assertJsonPath('conectados', 96);
        $ms = (microtime(true) - $t) * 1000;
        $q = count(DB::getQueryLog());
        fwrite(STDERR, sprintf("\n[#1953] conectar 96 hilos: %.0f ms, %d consultas\n", $ms, $q));
        $this->assertLessThan(60, $q, 'Las consultas no deben crecer con los hilos');
        $this->assertLessThan(3000, $ms);
    }
}
