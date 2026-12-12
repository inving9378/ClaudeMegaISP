<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** #2779 (F1b de #2766) — endpoints de la bandeja de llegada. Datos sintéticos; correr SOLO por nombre de archivo (megaisp_test). */
class BandejaLlegadaF1bTest extends TestCase
{
    use DatabaseTransactions;

    private int $site = 0;
    private int $equipo = 0;
    private array $puertos = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        config(['mapared.bandeja_llegada_habilitada' => true]);
        $now = now()->toDateTimeString();
        $proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'PRUEBA-BLL', 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->site = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto, 'classification' => 'project',
            'coords' => '[]', 'dialog' => 'site', 'data' => json_encode(['name' => 'PRUEBA-SITE']), 'text' => 'PRUEBA-SITE', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->equipo = DB::table('mapared_devices')->insertGetId(['name' => 'ODF P', 'type' => 'odf', 'layer_id' => $this->site, 'created_at' => $now, 'updated_at' => $now]);
        for ($i = 1; $i <= 48; $i++) {
            $this->puertos[$i] = DB::table('mapared_devices_ports')->insertGetId(['name' => "P$i", 'type' => 'in', 'vista' => 'atras', 'device_id' => $this->equipo, 'created_at' => $now, 'updated_at' => $now]);
        }
        static $n = 0;
        $n++;
        $u = User::forceCreate(['name' => 'Prueba bll', 'login_user' => "prueba_bll_{$n}", 'email' => "prueba_bll_{$n}@sistema.local", 'estado' => 'activo']);
        foreach (['mapa_red_view', 'mapa_red_trazar', 'maps_site_edit'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u->givePermissionTo(['mapa_red_view', 'mapa_red_trazar', 'maps_site_edit']);
        $this->actingAs($u);
    }

    /** @return array{0:int,1:array<int,int>} */
    private function cable(int $hilos = 24, int $porBuffer = 12): array
    {
        $now = now()->toDateTimeString();
        $c = DB::table('mapared_cables')->insertGetId(['nombre' => 'CAB-B', 'numero_hilos' => $hilos, 'hilos_por_buffer' => $porBuffer, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('mapared_hilos')->where('cable_id', $c)->delete();
        $ids = [];
        for ($i = 0; $i < $hilos; $i++) {
            $ids[] = DB::table('mapared_hilos')->insertGetId(['cable_id' => $c, 'buffer' => intdiv($i, $porBuffer) + 1, 'numero' => ($i % $porBuffer) + 1, 'created_at' => $now, 'updated_at' => $now]);
        }

        return [$c, $ids];
    }

    private function url(string $s): string
    {
        return "/mapa-red/api/layers/{$this->site}/bandeja-llegada/{$s}";
    }

    private function perdidas(array $hilos): array
    {
        return DB::table('mapared_asignaciones_hilo')->whereIn('hilo_id', $hilos)->pluck('perdida_fusion_db')->map(fn ($v) => $v === null ? null : (float) $v)->all();
    }

    public function test_llave_apagada_da_404(): void
    {
        config(['mapared.bandeja_llegada_habilitada' => false]);
        [$c] = $this->cable();
        $this->postJson($this->url('conectar-buffer'), ['cable_id' => $c, 'tubo' => 1, 'equipo_id' => $this->equipo])->assertStatus(404);
    }

    public function test_buffer_completo_conecta_doce_con_perdida_por_omision(): void
    {
        [$c, $h] = $this->cable();
        $this->postJson($this->url('conectar-buffer'), ['cable_id' => $c, 'tubo' => 1, 'equipo_id' => $this->equipo])
            ->assertOk()->assertJsonPath('conectados', 12)->assertJsonPath('perdida_db', 0.1);
        $this->assertSame(12, DB::table('mapared_asignaciones_hilo')->where('cable_id', $c)->count());
        $this->assertSame(array_fill(0, 12, 0.1), $this->perdidas(array_slice($h, 0, 12)));
    }

    public function test_buffer_con_puerto_ocupado_rechaza_y_lista_cuales(): void
    {
        [$c] = $this->cable();
        [$c2, $h2] = $this->cable(12);
        DB::table('mapared_asignaciones_hilo')->insert(['layer_id' => $this->site, 'cable_id' => $c2, 'hilo_id' => $h2[0], 'device_port_id' => $this->puertos[3], 'estado' => 'planeado', 'created_at' => now(), 'updated_at' => now()]);
        $this->postJson($this->url('conectar-buffer'), ['cable_id' => $c, 'tubo' => 1, 'equipo_id' => $this->equipo, 'puerto_inicial_id' => $this->puertos[1]])
            ->assertStatus(422)->assertJsonPath('ocupados.0.nombre', 'P3');
        $this->assertSame(1, DB::table('mapared_asignaciones_hilo')->count());
    }

    public function test_un_hilo_a_cualquier_puerto_libre(): void
    {
        [$c, $h] = $this->cable();
        $this->postJson($this->url('conectar-hilo'), ['hilo_id' => $h[5], 'equipo_id' => $this->equipo, 'puerto_id' => $this->puertos[20]])->assertOk()->assertJsonPath('conectados', 1);
        $this->assertSame($this->puertos[20], (int) DB::table('mapared_asignaciones_hilo')->where('hilo_id', $h[5])->value('device_port_id'));
        $this->assertSame([0.1], $this->perdidas([$h[5]]));
        $this->postJson($this->url('conectar-hilo'), ['hilo_id' => $h[6], 'equipo_id' => $this->equipo, 'puerto_id' => $this->puertos[20]])->assertStatus(422);
    }

    public function test_desconectar_libera_sin_borrar_el_hilo(): void
    {
        [$c, $h] = $this->cable();
        $this->postJson($this->url('conectar-buffer'), ['cable_id' => $c, 'tubo' => 1, 'equipo_id' => $this->equipo])->assertOk();
        $this->postJson($this->url('desconectar'), ['hilo_ids' => array_slice($h, 0, 12)])->assertOk()->assertJsonPath('desconectados', 12);
        $this->assertSame(0, DB::table('mapared_asignaciones_hilo')->where('cable_id', $c)->count());
        $this->assertSame(24, DB::table('mapared_hilos')->where('cable_id', $c)->count());
    }

    public function test_perdida_editada_y_sin_medir(): void
    {
        [$c, $h] = $this->cable();
        $this->postJson($this->url('conectar-buffer'), ['cable_id' => $c, 'tubo' => 1, 'equipo_id' => $this->equipo])->assertOk();
        $doce = array_slice($h, 0, 12);
        $this->putJson($this->url('perdida'), ['hilo_ids' => $doce, 'perdida_db' => 0.25])->assertOk()->assertJsonPath('actualizados', 12);
        $this->assertSame(array_fill(0, 12, 0.25), $this->perdidas($doce));
        $this->putJson($this->url('perdida'), ['hilo_ids' => [$h[0]], 'perdida_db' => null])->assertOk();
        $this->assertSame([null], $this->perdidas([$h[0]]));
        $this->putJson($this->url('perdida'), ['hilo_ids' => [$h[0]], 'perdida_db' => -1])->assertStatus(422);
    }

    public function test_sin_permiso_trazar_da_403(): void
    {
        $u = User::forceCreate(['name' => 'Sin trazar', 'login_user' => 'prueba_bll_sin', 'email' => 'prueba_bll_sin@sistema.local', 'estado' => 'activo']);
        $u->givePermissionTo(['mapa_red_view']);
        $this->actingAs($u);
        [$c] = $this->cable();
        $this->postJson($this->url('conectar-buffer'), ['cable_id' => $c, 'tubo' => 1, 'equipo_id' => $this->equipo])->assertStatus(403);
    }
}
