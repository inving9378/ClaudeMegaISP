<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** #1680 (E3) — plan de entradas al ODF (entrada + troncal + hilos + desfase). Datos sintéticos; correr SOLO por nombre de archivo. */
class EntradasOdfPlanTest extends TestCase
{
    use DatabaseTransactions;

    private int $site = 0;
    private int $odf = 0;
    private int $troncal = 0;
    private array $entradas = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $now = now()->toDateTimeString();
        $proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'PRUEBA-EOP', 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $capa = fn (string $dialog) => DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto, 'classification' => 'project',
            'coords' => '[]', 'dialog' => $dialog, 'data' => json_encode(['name' => 'PRUEBA']), 'text' => 'PRUEBA', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->site = $capa('site');
        $this->troncal = $capa('cable');
        for ($i = 1; $i <= 48; $i++) {
            DB::table('mapared_fibers')->insert(['buffer' => (int) ceil($i / 12), 'number' => (($i - 1) % 12) + 1, 'color' => 'azul', 'fiber_id' => $this->troncal, 'created_at' => $now, 'updated_at' => $now]);
        }
        $this->odf = DB::table('mapared_devices')->insertGetId(['name' => 'ODF PRUEBA', 'type' => 'organizer', 'layer_id' => $this->site, 'created_at' => $now, 'updated_at' => $now]);
        for ($i = 1; $i <= 72; $i++) {
            DB::table('mapared_devices_ports')->insert(['name' => "P$i", 'type' => 'in', 'device_id' => $this->odf, 'created_at' => $now, 'updated_at' => $now]);
        }
        foreach (['A', 'B', 'C'] as $k) {
            $this->entradas[$k] = DB::table('mapared_site_entradas')->insertGetId(['layer_id' => $this->site, 'nombre' => "Entrada $k", 'lado' => 'izquierda', 'posicion' => 0, 'tipo' => 'troncal', 'created_at' => $now, 'updated_at' => $now]);
        }
        static $n = 0;
        $n++;
        $u = User::forceCreate(['name' => 'Prueba eop', 'login_user' => "prueba_eop_{$n}", 'email' => "prueba_eop_{$n}@sistema.local", 'estado' => 'activo']);
        foreach (['mapa_red_view', 'maps_site_edit'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u->givePermissionTo(['mapa_red_view', 'maps_site_edit']);
        $this->actingAs($u);
    }

    private function url(): string
    {
        return "/mapa-red/api/layers/{$this->site}/equipos/{$this->odf}/entradas-odf";
    }

    private function item(string $k, int $hilos, int $desfase, ?int $troncal = null): array
    {
        return ['entrada_id' => $this->entradas[$k], 'troncal_layer_id' => $troncal, 'etiqueta' => "Troncal $k", 'hilos' => $hilos, 'desfase' => $desfase];
    }

    public function test_guarda_el_caso_base_y_lo_lee_con_sus_rangos(): void
    {
        $this->putJson($this->url(), ['entradas' => [$this->item('A', 48, 0, $this->troncal), $this->item('B', 24, 48)]])
            ->assertOk()->assertJsonPath('total_puertos', 72)->assertJsonPath('rangos.0.hasta', 48)->assertJsonPath('rangos.1.desde', 49)->assertJsonPath('rangos.1.hasta', 72);
        $this->getJson($this->url())->assertOk()->assertJsonCount(2, 'plan')->assertJsonPath('plan.0.troncal_layer_id', $this->troncal);
        $data = json_decode(DB::table('mapared_devices')->where('id', $this->odf)->value('data'), true);
        $this->assertCount(2, $data['entradas_odf']);
        $this->assertSame(1, DB::table('mapared_historial')->where('entidad_id', $this->odf)->where('campo', 'data.entradas_odf')->count());
    }

    public function test_choque_de_puertos_da_409_y_no_guarda(): void
    {
        $this->putJson($this->url(), ['entradas' => [$this->item('A', 48, 0), $this->item('B', 12, 40)]])->assertStatus(409);
        $this->getJson($this->url())->assertJsonCount(0, 'plan');
    }

    public function test_rango_que_excede_el_odf_da_422(): void
    {
        $this->putJson($this->url(), ['entradas' => [$this->item('A', 24, 60)]])->assertStatus(422);
    }

    public function test_troncal_con_menos_hilos_que_los_pedidos_da_422(): void
    {
        $this->putJson($this->url(), ['entradas' => [$this->item('A', 49, 0, $this->troncal)]])->assertStatus(422);
    }

    public function test_entrada_ajena_o_repetida_y_datos_invalidos_dan_422(): void
    {
        $this->putJson($this->url(), ['entradas' => [['entrada_id' => 999999, 'hilos' => 12, 'desfase' => 0]]])->assertStatus(422);
        $this->putJson($this->url(), ['entradas' => [$this->item('A', 12, 0), $this->item('A', 12, 12)]])->assertStatus(422);
        $this->putJson($this->url(), ['entradas' => [$this->item('A', 0, 0)]])->assertStatus(422);
        $this->putJson($this->url(), ['entradas' => [$this->item('A', 12, -1)]])->assertStatus(422);
    }

    public function test_desfase_a_media_fila_se_permite(): void
    {
        $this->putJson($this->url(), ['entradas' => [$this->item('C', 24, 6)]])->assertOk()->assertJsonPath('rangos.0.desde', 7);
    }

    public function test_sin_permiso_de_escritura_se_rechaza_pero_leer_si(): void
    {
        $u = User::forceCreate(['name' => 'Solo ver', 'login_user' => 'prueba_eop_ro', 'email' => 'prueba_eop_ro@sistema.local', 'estado' => 'activo']);
        $u->givePermissionTo(['mapa_red_view']);
        $this->actingAs($u);
        $this->getJson($this->url())->assertOk();
        $this->putJson($this->url(), ['entradas' => []])->assertForbidden();
    }

    /** #1687 — un buffer incompleto ocupa su propia fila de 12 puertos. */
    public function test_buffer_incompleto_ocupa_su_fila(): void
    {
        $f = [];
        foreach (range(1, 8) as $n) { $f[] = ['buffer' => 1, 'number' => $n]; }
        foreach (range(1, 12) as $n) { $f[] = ['buffer' => 2, 'number' => $n]; }
        $r = \App\Modules\Addons\MapaRed\Support\EntradasOdfPlan::puertosPorBuffer($f, 0);
        $this->assertTrue($r['incompleto']);
        $this->assertSame(24, $r['hasta']);
        $this->assertSame(13, $r['puertos'][8]['puerto']);
    }
}
