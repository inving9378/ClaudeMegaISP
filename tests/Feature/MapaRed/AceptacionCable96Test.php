<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * #1535 (M-S8 F4c) — aceptación y carga de la integración M-S8: cable de 96 hilos (8 tubos × 12) y
 * ODF de 96 puertos. Datos sintéticos, solo megaisp_test. Correr SOLO por nombre de archivo.
 */
class AceptacionCable96Test extends TestCase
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
        $proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'PRUEBA-96', 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->site = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto, 'classification' => 'project',
            'coords' => '[]', 'dialog' => 'site', 'data' => json_encode(['name' => 'PRUEBA-SITE-96']), 'text' => 'PRUEBA-SITE-96',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->cable = DB::table('mapared_cables')->insertGetId(['nombre' => 'CAB-96', 'numero_hilos' => 96, 'hilos_por_buffer' => 12, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('mapared_hilos')->where('cable_id', $this->cable)->delete();
        $filas = [];
        for ($i = 0; $i < 96; $i++) {
            $filas[] = ['cable_id' => $this->cable, 'buffer' => intdiv($i, 12) + 1, 'numero' => $i % 12 + 1, 'created_at' => $now, 'updated_at' => $now];
        }
        DB::table('mapared_hilos')->insert($filas);
        $this->hilos = DB::table('mapared_hilos')->where('cable_id', $this->cable)->orderBy('buffer')->orderBy('numero')->pluck('id')->all();
        $this->equipo = DB::table('mapared_devices')->insertGetId(['name' => 'ODF 96', 'type' => 'odf', 'layer_id' => $this->site, 'created_at' => $now, 'updated_at' => $now]);
        $puertos = [];
        for ($i = 1; $i <= 96; $i++) {
            $puertos[] = ['name' => sprintf('%02d', $i), 'type' => 'in', 'vista' => 'atras', 'device_id' => $this->equipo, 'created_at' => $now, 'updated_at' => $now];
        }
        DB::table('mapared_devices_ports')->insert($puertos);

        static $n = 0;
        $n++;
        $u = User::forceCreate(['name' => 'Prueba 96', 'login_user' => "prueba_96_{$n}", 'email' => "prueba_96_{$n}@sistema.local", 'estado' => 'activo']);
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

    private function body(array $extra = []): array
    {
        return ['cable_id' => $this->cable, 'equipo_id' => $this->equipo] + $extra;
    }

    /** @return array{0:\Illuminate\Testing\TestResponse,1:int,2:int} respuesta, consultas, ms */
    private function medir(string $etiqueta, callable $f): array
    {
        $n = 0;
        DB::listen(function () use (&$n) { $n++; });
        $t = microtime(true);
        $r = $f();
        $ms = (int) round((microtime(true) - $t) * 1000);
        Log::info("AceptacionCable96 {$etiqueta}: {$n} consultas, {$ms} ms");
        fwrite(STDERR, "\n[carga96] {$etiqueta}: {$n} consultas, {$ms} ms\n");

        return [$r, $n, $ms];
    }

    public function test_auto_asignar_96_en_un_paso_y_la_vista_previa_coincide(): void
    {
        $previa = $this->postJson($this->base(), $this->body())->assertOk()->assertJsonPath('aplicado', false)->assertJsonCount(96, 'pares');
        $this->assertSame(0, DB::table('mapared_asignaciones_hilo')->count(), 'La vista previa no escribe');

        [$real, $consultas] = $this->medir('asignar_96', fn () => $this->postJson($this->base(), $this->body(['aplicar' => true])));
        $real->assertOk()->assertJsonPath('aplicado', true)->assertJsonCount(96, 'pares')->assertJsonPath('sin_puerto', 0);
        $this->assertSame($previa->json('pares'), $real->json('pares'), 'La vista previa coincide con lo aplicado');
        $this->assertLessThan(20, $consultas, 'En bloque (#1539): medido 13 para 96 hilos; antes ~230 (2 por hilo)');

        $this->assertSame(96, DB::table('mapared_asignaciones_hilo')->count());
        $this->assertSame(96, DB::table('mapared_asignaciones_hilo_historial')->where('accion', 'asignar')->count());
    }

    public function test_sin_duplicados_ni_hilo_ni_puerto_repetido(): void
    {
        $this->postJson($this->base(), $this->body(['aplicar' => true]))->assertOk();
        $this->postJson($this->base(), $this->body(['aplicar' => true]))->assertOk()->assertJsonCount(0, 'pares')->assertJsonPath('ya_asignados', 96);
        $filas = DB::table('mapared_asignaciones_hilo')->get();
        $this->assertCount(96, $filas);
        $this->assertCount(96, $filas->pluck('hilo_id')->unique());
        $this->assertCount(96, $filas->pluck('device_port_id')->unique());
    }

    public function test_deshacer_revierte_las_96(): void
    {
        $r = $this->postJson($this->base(), $this->body(['aplicar' => true]))->assertOk();
        [$d, $consultas] = $this->medir('deshacer_96', fn () => $this->postJson($this->base() . '/deshacer', ['token' => $r->json('deshacer')]));
        $d->assertOk()->assertJsonPath('revertidos', 96);
        $this->assertLessThan(20, $consultas, 'Deshacer en bloque (#1539)');
        $this->assertSame(0, DB::table('mapared_asignaciones_hilo')->where('layer_id', $this->site)->count());
        $this->postJson($this->base() . '/deshacer', ['token' => $r->json('deshacer')])->assertStatus(410);
    }

    public function test_resumen_x_de_y(): void
    {
        $this->postJson($this->base(), $this->body(['aplicar' => true]))->assertOk();
        $this->getJson($this->base() . '/resumen')->assertOk()->assertJsonPath('total', 96)->assertJsonPath('instalados', 0);
        [$m, $consultas] = $this->medir('marcar_tubo', fn () => $this->postJson($this->base() . '/marcar', ['estado' => 'instalado', 'cable_id' => $this->cable, 'tubo' => 1]));
        $m->assertOk()->assertJsonPath('actualizados', 12);
        $this->assertLessThan(20, $consultas, 'Marcar en bloque (#1539): medido 6');
        $this->getJson($this->base() . '/resumen')->assertOk()->assertJsonPath('total', 96)->assertJsonPath('instalados', 12);
    }

    public function test_listado_de_las_96_asignaciones_es_barato(): void
    {
        $this->postJson($this->base(), $this->body(['aplicar' => true]))->assertOk();
        [$r, $consultas] = $this->medir('listar_96', fn () => $this->getJson($this->base() . '?equipo_id=' . $this->equipo));
        $r->assertOk()->assertJsonCount(96, 'asignaciones');
        $this->assertLessThan(15, $consultas);
        $this->assertLessThan(200, strlen($r->getContent()) / 1024, 'Respuesta en KB');
    }
}
