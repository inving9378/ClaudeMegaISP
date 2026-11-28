<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** #2036 — conectar el cable completo de una vez. Datos sintéticos; correr SOLO por nombre de archivo (megaisp_test). */
class ConexionCableCompletoTest extends TestCase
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
        $u = User::forceCreate(['name' => 'Prueba cte', 'login_user' => "prueba_ccc_{$n}", 'email' => "prueba_ccc_{$n}@sistema.local", 'estado' => 'activo']);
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
            $ins[$i] = DB::table('mapared_devices_ports')->insertGetId(['name' => "I$i", 'type' => 'out', 'device_id' => $e, 'created_at' => $now, 'updated_at' => $now]);
        }
        for ($i = 1; $i <= $out; $i++) {
            DB::table('mapared_devices_ports')->insertGetId(['name' => "O$i", 'type' => 'in', 'device_id' => $e, 'created_at' => $now, 'updated_at' => $now]);
        }

        return [$e, $ins];
    }

    private function cuerpoCable(int $cable, array $extra = []): array
    {
        return ['cable_id' => $cable, 'equipo_id' => $this->equipo] + $extra;
    }

    private function ocupar(int $cable, int $hilo, int $puerto): void
    {
        DB::table('mapared_asignaciones_hilo')->insert(['layer_id' => $this->site, 'cable_id' => $cable, 'hilo_id' => $hilo, 'device_port_id' => $puerto, 'estado' => 'planeado', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function total(): int
    {
        return DB::table('mapared_asignaciones_hilo')->where('layer_id', $this->site)->count();
    }

    public function test_cable_completo_se_conecta_en_orden_saltando_los_ya_conectados(): void
    {
        [$c, $ids] = $this->cable(36, 12);
        $this->ocupar($c, $ids[0], $this->puertos[100]);
        $this->ocupar($c, $ids[13], $this->puertos[99]);

        $p = $this->postJson($this->url('/previsualizar'), $this->cuerpoCable($c))->assertOk()->json();
        $this->assertTrue($p['cabe']);
        $this->assertSame([34, 2], [$p['hilos'], $p['omitidos']]);
        $this->assertSame(['buffer' => 1, 'hilos' => 11, 'hilo_desde' => 2, 'hilo_hasta' => 12, 'puerto_desde' => 'P1', 'puerto_hasta' => 'P11'], $p['buffers'][0]);
        $this->assertSame(2, $this->total(), 'La previsualización no escribe');

        $this->postJson($this->url(), $this->cuerpoCable($c))->assertOk()->assertJsonPath('conectados', 34);
        $libres = array_values(array_diff($ids, [$ids[0], $ids[13]]));
        $puertoDe = DB::table('mapared_asignaciones_hilo')->where('cable_id', $c)->pluck('device_port_id', 'hilo_id');
        foreach ($libres as $i => $h) {
            $this->assertSame($this->puertos[$i + 1], (int) $puertoDe[$h]);
        }
    }

    public function test_cable_ya_conectado_completo_dice_a_que_equipo_y_donde(): void
    {
        [$c] = $this->cable(12, 12);
        $this->postJson($this->url(), $this->cuerpoCable($c))->assertOk()->assertJsonPath('conectados', 12);

        $p = $this->postJson($this->url('/previsualizar'), $this->cuerpoCable($c))->assertOk()->json();
        $this->assertFalse($p['cabe']);
        $this->assertTrue($p['ya_conectado']);
        $this->assertSame('Este cable ya está conectado completo (12 de 12 hilos) a ODF P.', $p['mensaje']);
        $this->assertSame([['equipo_id' => $this->equipo, 'equipo' => 'ODF P', 'puerto_ids' => array_values(array_slice($this->puertos, 0, 12))]], $p['donde']);
        $this->postJson($this->url(), $this->cuerpoCable($c))->assertStatus(422);
        $this->assertSame(12, $this->total());

        // Un tubo que no existe no se confunde con uno ya conectado.
        $this->postJson($this->url('/previsualizar'), $this->cuerpoCable($c, ['tubo' => 7]))->assertOk()->assertJsonPath('mensaje', 'Esos hilos no existen en ese cable.');
    }

    public function test_si_no_cabe_dice_cuantos_y_no_cambia_nada(): void
    {
        [$c] = $this->cable(120, 12);
        $p = $this->postJson($this->url('/previsualizar'), $this->cuerpoCable($c))->assertOk()->json();
        $this->assertFalse($p['cabe']);
        $this->assertSame([100, 20], [$p['caben'], $p['faltan']]);
        $this->assertSame(['buffers' => 8, 'total_buffers' => 10, 'hilos' => 96], $p['completos']);

        $this->postJson($this->url(), $this->cuerpoCable($c))->assertStatus(422);
        $this->assertSame(0, $this->total());
    }

    public function test_solo_buffers_completos_no_parte_ninguno_y_deshacer_revierte_el_lote(): void
    {
        [$c, $ids] = $this->cable(120, 12);
        $this->postJson($this->url(), $this->cuerpoCable($c, ['solo_completos' => true]))->assertOk()->assertJsonPath('conectados', 96);
        $this->assertSame(range(1, 8), DB::table('mapared_asignaciones_hilo as a')->join('mapared_hilos as h', 'h.id', '=', 'a.hilo_id')
            ->where('a.layer_id', $this->site)->distinct()->orderBy('h.buffer')->pluck('h.buffer')->map(fn ($b) => (int) $b)->all());

        $this->postJson($this->url('/deshacer'))->assertOk()->assertJsonPath('revertidos', 96);
        $this->assertSame(0, $this->total());
    }

    public function test_solo_completos_sin_lugar_para_un_buffer_no_conecta(): void
    {
        [$c] = $this->cable(24, 12);
        $this->postJson($this->url(), $this->cuerpo($c, 95, ['solo_completos' => true]))->assertStatus(422);
        $this->assertSame(0, $this->total());
    }

    public function test_organizador_de_un_buffer_por_fila_pone_cada_buffer_en_su_fila(): void
    {
        [$c, $ids] = $this->cable(36, 12);
        [$e, $ins] = $this->equipoSinVista('organizer', 36, 0);
        DB::table('mapared_devices')->where('id', $e)->update(['data' => json_encode(['cuadricula' => true, 'columns' => 12, 'rows' => 3, 'buffer12' => true])]);
        $this->ocupar($c, $ids[0], $this->puertos[1]); // el hilo 1 del buffer 1 ya está conectado

        $this->postJson($this->url(), ['cable_id' => $c, 'equipo_id' => $e])->assertOk()->assertJsonPath('conectados', 35);
        $puertoDe = DB::table('mapared_asignaciones_hilo')->where('cable_id', $c)->pluck('device_port_id', 'hilo_id');
        $this->assertSame($ins[2], (int) $puertoDe[$ids[1]]);
        $this->assertSame($ins[13], (int) $puertoDe[$ids[12]]);
        $this->assertSame($ins[25], (int) $puertoDe[$ids[24]]);
    }
}
