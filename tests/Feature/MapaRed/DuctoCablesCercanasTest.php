<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** #1990 — troncales cercanas a un ducto, agregar/quitar cable y entrada. Datos sintéticos; correr SOLO por nombre de archivo (megaisp_test). */
class DuctoCablesCercanasTest extends TestCase
{
    use DatabaseTransactions;

    private const M = 8.983e-6; // grados por metro en el ecuador

    private int $site = 0;
    private int $ducto = 0;
    private int $ducto2 = 0;
    private array $cable = [];
    private array $ruta = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $now = now()->toDateTimeString();
        $proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'PRUEBA-DC', 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->site = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto, 'classification' => 'project',
            'coords' => json_encode(['lat' => 0, 'lng' => 0]), 'dialog' => 'site', 'data' => json_encode(['name' => 'PRUEBA-SITE']), 'text' => 'PRUEBA-SITE', 'created_at' => $now, 'updated_at' => $now,
        ]);
        // Cuarto de 100 m x 60 m: la pared derecha queda a 50 m al este del centro.
        DB::table('mapared_cuartos')->insert(['layer_id' => $this->site, 'ancho_px' => 1000, 'alto_px' => 600, 'metros_por_px' => 0.1, 'holgura_m' => 1, 'created_at' => $now, 'updated_at' => $now]);
        // Troncal A: 100 m al este (a 50 m del ducto). Troncal B: 180 m al oeste (<200 m del centro, 230 m del ducto).
        // Troncal C: sin dibujar. Troncal D: lejos. #2060: las candidatas salen de las rutas DIBUJADAS.
        $this->ruta = ['A' => $this->ruta('Troncal A', 100), 'B' => $this->ruta('Troncal B', -180), 'D' => $this->ruta('Troncal D', 900)];
        $this->cable['A'] = $this->cable('Troncal A', $this->linea(100));
        $this->cable['B'] = $this->cable('Troncal B', $this->linea(-180));
        $this->cable['C'] = $this->cable('Troncal C', null);
        $this->cable['D'] = $this->cable('Troncal D', $this->linea(900));
        $mk = fn ($n, $lado) => DB::table('mapared_site_entradas')->insertGetId(['layer_id' => $this->site, 'nombre' => $n, 'lado' => $lado, 'posicion' => 300, 'tipo' => 'ducto', 'created_at' => $now, 'updated_at' => $now]);
        $this->ducto = $mk('Ducto 1', 'derecha');
        $this->ducto2 = $mk('Ducto 2', 'izquierda');
        static $n = 0;
        $n++;
        $u = User::forceCreate(['name' => 'Prueba dc', 'login_user' => "prueba_dc_{$n}", 'email' => "prueba_dc_{$n}@sistema.local", 'estado' => 'activo']);
        foreach (['mapa_red_view', 'maps_site_edit'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u->givePermissionTo(['mapa_red_view', 'maps_site_edit']);
        $this->actingAs($u);
    }

    private function linea(float $metrosEste): string
    {
        $lng = $metrosEste * self::M;

        return json_encode(['type' => 'LineString', 'coordinates' => [[$lng, -0.0005], [$lng, 0.0005]]]);
    }

    private function cable(string $nombre, ?string $geom): int
    {
        $now = now()->toDateTimeString();

        return DB::table('mapared_cables')->insertGetId(['nombre' => $nombre, 'codigo_tipo' => 'FO12', 'numero_hilos' => 12, 'hilos_por_buffer' => 12, 'geom_json' => $geom, 'created_at' => $now, 'updated_at' => $now]);
    }

    private function url(string $s = ''): string
    {
        return "/mapa-red/api/layers/{$this->site}/entradas-site$s";
    }

    private function ruta(string $nombre, float $metrosEste, int $hilos = 12): int
    {
        $now = now()->toDateTimeString();
        $lng = $metrosEste * self::M;
        $id = DB::table('mapared_layers')->insertGetId([
            'type' => 'polyline', 'route' => 'routes', 'icon' => '', 'label' => 'name', 'project_id' => DB::table('mapared_layers')->where('id', $this->site)->value('project_id'),
            'classification' => 'project', 'coords' => json_encode([['lat' => -0.0005, 'lng' => $lng], ['lat' => 0.0005, 'lng' => $lng]]),
            'dialog' => 'route', 'data' => json_encode(['name' => $nombre]), 'text' => '', 'created_at' => $now, 'updated_at' => $now,
        ]);
        for ($i = 0; $i < $hilos; $i++) {
            DB::table('mapared_fibers')->insert(['parent_buffer' => 1, 'buffer' => intdiv($i, 12) + 1, 'number' => $i % 12 + 1, 'color' => 'white', 'fiber_id' => $id, 'created_at' => $now, 'updated_at' => $now]);
        }

        return $id;
    }

    private function cercanas(string $query = ''): array
    {
        return $this->getJson($this->url("/{$this->ducto}/troncales-cercanas$query"))->assertOk()->json();
    }

    private function porNombre(array $r): array
    {
        return array_column($r['troncales'], null, 'nombre');
    }

    public function test_distancia_se_mide_desde_el_ducto_y_las_de_fuera_salen_marcadas(): void
    {
        $r = $this->cercanas();
        $this->assertSame('pared', $r['origen']);
        $this->assertSame(200, $r['radio_m']);
        $this->assertFalse($r['vacio']);
        $t = $this->porNombre($r);
        $this->assertSame(['Troncal A', 'Troncal B', 'Troncal D'], array_keys($t), 'Ordenadas por distancia; sin dibujar no aparece');
        $this->assertFalse($t['Troncal A']['fuera_de_rango']);
        $this->assertTrue($t['Troncal B']['fuera_de_rango'], 'B está a <200 m del centro pero a >200 m del ducto');
        $this->assertTrue($t['Troncal D']['fuera_de_rango']);
        $this->assertSame(['FO12', 12], [$t['Troncal A']['tipo'], $t['Troncal A']['hilos']]);
        $this->assertEqualsWithDelta(50, $t['Troncal A']['distancia_m'], 3);
        $this->assertFalse($this->porNombre($this->cercanas('?radio_m=500'))['Troncal B']['fuera_de_rango']);
        $this->assertSame(1000, $this->cercanas('?radio_m=9000')['radio_m']);
    }

    public function test_marca_las_que_ya_estan_en_un_ducto(): void
    {
        $this->postJson($this->url("/{$this->ducto2}/cables"), ['cable_id' => $this->cable['A']])->assertOk();
        $a = $this->porNombre($this->cercanas())['Troncal A'];
        $this->assertSame(['entrada_id' => $this->ducto2, 'nombre' => 'Ducto 2', 'este' => false], $a['en_ducto']);
        $this->assertSame($this->cable['A'], $a['cable_id']);
    }

    public function test_estado_vacio(): void
    {
        $r = $this->cercanas('?radio_m=10');
        $this->assertTrue($r['vacio']);
        $this->assertSame('No hay troncales a menos de 10 metros del ducto.', $r['mensaje_vacio']);
        $this->postJson($this->url("/{$this->ducto2}/cables"), ['cable_id' => $this->cable['A']])->assertOk();
        $this->assertSame('Las troncales a menos de 200 metros del ducto ya están en un ducto.', $this->cercanas()['mensaje_vacio']);
        DB::table('mapared_layers')->whereIn('id', $this->ruta)->delete();
        $r = $this->cercanas();
        $this->assertSame([], $r['troncales']);
        $this->assertSame('No hay troncales a menos de 200 metros del ducto.', $r['mensaje_vacio']);
    }

    public function test_busqueda_por_nombre_encuentra_las_lejanas(): void
    {
        $this->ruta('Troncal Lejana', 5000);
        $this->assertArrayNotHasKey('Troncal Lejana', $this->porNombre($this->cercanas()));
        $r = $this->cercanas('?q=lejána');
        $this->assertSame(['Troncal Lejana'], array_column($r['troncales'], 'nombre'));
        $this->assertTrue($r['troncales'][0]['fuera_de_rango']);
        $this->assertTrue($this->cercanas('?q=zzz')['vacio']);
    }

    public function test_ruta_sin_cable_aparece_y_al_agregarla_crea_su_cable_una_sola_vez(): void
    {
        $ruta = $this->ruta('Troncal Nueva', 70, 24);
        $t = $this->porNombre($this->cercanas())['Troncal Nueva'];
        $this->assertNull($t['cable_id']);
        $this->assertSame([$ruta, 24, 'FO24'], [$t['ruta_id'], $t['hilos'], $t['tipo']]);
        $antes = DB::table('mapared_cables')->count();
        $this->postJson($this->url("/{$this->ducto}/cables"), ['ruta_id' => $ruta])->assertOk();
        $cable = DB::table('mapared_cables')->where('ruta_layer_id', $ruta)->first();
        $this->assertSame(['Troncal Nueva', 24, 12], [$cable->nombre, $cable->numero_hilos, $cable->hilos_por_buffer]);
        $this->assertNotNull($cable->geom_json);
        $this->assertSame(24, DB::table('mapared_hilos')->where('cable_id', $cable->id)->count());
        $this->assertSame(2, (int) DB::table('mapared_hilos')->where('cable_id', $cable->id)->max('buffer'));
        // Repetir no duplica: ni en el mismo ducto, ni en otro, ni tras quitarlo y volverlo a agregar.
        $this->postJson($this->url("/{$this->ducto}/cables"), ['ruta_id' => $ruta])->assertStatus(422);
        $this->postJson($this->url("/{$this->ducto2}/cables"), ['ruta_id' => $ruta])->assertStatus(422);
        $this->deleteJson($this->url("/{$this->ducto}/cables/{$cable->id}"), ['confirmar' => true])->assertOk();
        $this->postJson($this->url("/{$this->ducto}/cables"), ['ruta_id' => $ruta])->assertOk();
        $this->assertSame($antes + 1, DB::table('mapared_cables')->count());
        $this->assertSame(24, DB::table('mapared_hilos')->where('cable_id', $cable->id)->count());
    }

    public function test_ruta_con_cable_del_mismo_nombre_lo_reutiliza_sin_cambiarlo(): void
    {
        $antes = (array) DB::table('mapared_cables')->find($this->cable['A']);
        $total = DB::table('mapared_cables')->count();
        $this->postJson($this->url("/{$this->ducto}/cables"), ['ruta_id' => $this->ruta['A']])->assertOk();
        $this->assertSame($total, DB::table('mapared_cables')->count());
        $this->assertSame($antes, (array) DB::table('mapared_cables')->find($this->cable['A']));
        $this->assertSame(1, DB::table('mapared_site_entrada_cables')->where('cable_id', $this->cable['A'])->count());
    }

    public function test_nombre_repetido_en_varias_rutas_no_identifica_un_cable(): void
    {
        $otra = $this->ruta('Troncal A', 60);
        $this->postJson($this->url("/{$this->ducto}/cables"), ['ruta_id' => $otra])->assertOk();
        $nuevo = DB::table('mapared_cables')->where('ruta_layer_id', $otra)->value('id');
        $this->assertNotNull($nuevo);
        $this->assertNotSame($this->cable['A'], (int) $nuevo);
    }

    public function test_agregar_ruta_invalida_no_crea_nada(): void
    {
        $sinHilos = $this->ruta('Sin hilos', 40, 0);
        $total = DB::table('mapared_cables')->count();
        $this->postJson($this->url("/{$this->ducto}/cables"), ['ruta_id' => $sinHilos])->assertStatus(422)->assertJsonValidationErrors('ruta_id');
        $this->postJson($this->url("/{$this->ducto}/cables"), ['ruta_id' => $this->site])->assertStatus(422);
        $this->postJson($this->url('/999999999/cables'), ['ruta_id' => $this->ruta['A']])->assertNotFound();
        $this->postJson($this->url("/{$this->ducto}/cables"), [])->assertStatus(422);
        $this->assertSame($total, DB::table('mapared_cables')->count());
    }

    public function test_sin_cuarto_usa_el_punto_del_site(): void
    {
        DB::table('mapared_cuartos')->where('layer_id', $this->site)->delete();
        $r = $this->cercanas();
        $this->assertSame('site', $r['origen']);
        $this->assertFalse($this->porNombre($r)['Troncal B']['fuera_de_rango']);
    }

    public function test_un_cable_en_un_solo_ducto(): void
    {
        $this->postJson($this->url("/{$this->ducto}/cables"), ['cable_id' => $this->cable['A']])->assertOk();
        $this->postJson($this->url("/{$this->ducto2}/cables"), ['cable_id' => $this->cable['A']])->assertStatus(422);
        $this->assertSame(1, DB::table('mapared_site_entrada_cables')->where('layer_id', $this->site)->where('cable_id', $this->cable['A'])->count());
    }

    public function test_quitar_cable_no_borra_la_troncal(): void
    {
        $this->postJson($this->url("/{$this->ducto}/cables"), ['cable_id' => $this->cable['A']])->assertOk();
        $this->deleteJson($this->url("/{$this->ducto}/cables/{$this->cable['A']}"), ['confirmar' => true])->assertOk();
        $this->assertTrue(DB::table('mapared_cables')->where('id', $this->cable['A'])->exists());
        $this->assertSame(0, DB::table('mapared_site_entrada_cables')->where('cable_id', $this->cable['A'])->count());
    }

    public function test_quitar_entrada_da_el_conteo_y_no_borra_troncales(): void
    {
        $this->postJson($this->url("/{$this->ducto}/cables"), ['cable_id' => $this->cable['A']])->assertOk();
        $this->postJson($this->url("/{$this->ducto}/cables"), ['cable_id' => $this->cable['B']])->assertOk();
        $p = $this->getJson($this->url("/{$this->ducto}/borrado"))->assertOk()->json();
        $this->assertSame(2, $p['cables_sin_ducto']);
        $this->assertSame(0, $p['troncales_borradas']);
        $this->deleteJson($this->url("/{$this->ducto}"), ['accion' => 'quitar', 'confirmar' => true])->assertOk();
        $this->assertSame(2, DB::table('mapared_cables')->whereIn('id', [$this->cable['A'], $this->cable['B']])->count());
        $this->assertSame(0, DB::table('mapared_site_entradas')->where('id', $this->ducto)->count());
    }
}
