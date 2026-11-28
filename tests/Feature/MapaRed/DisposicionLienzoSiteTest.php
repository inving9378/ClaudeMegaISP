<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use App\Modules\Addons\MapaRed\Models\MapaRedCuarto;
use App\Modules\Addons\MapaRed\Models\MapaRedDevice;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * #1332 (Fase B de #1330) — arrastre directo en el lienzo del site: PUT .../disposicion con racks,
 * entradas, cuarto y «movidas». Datos sintéticos dentro de una transacción. Correr SOLO por nombre
 * de archivo (megaisp_test), nunca el directorio.
 */
class DisposicionLienzoSiteTest extends TestCase
{
    use DatabaseTransactions;

    private int $site = 0;
    private int $rack1 = 0;
    private int $rack2 = 0;
    private int $entrada = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $now = now()->toDateTimeString();
        $proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'PRUEBA-LIENZO', 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $capa = fn (array $extra) => DB::table('mapared_layers')->insertGetId($extra + [
            'type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'project_id' => $proyecto,
            'classification' => 'project', 'coords' => '[]', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->site = $capa(['dialog' => 'site', 'data' => json_encode(['name' => 'PRUEBA-SITE']), 'text' => 'PRUEBA-SITE']);
        $troncal = $capa(['type' => 'polyline', 'dialog' => 'route', 'data' => json_encode(['name' => 'PRUEBA-TRONCAL']), 'text' => 'PRUEBA-TRONCAL']);
        $rack = fn (int $x) => DB::table('mapared_devices')->insertGetId([
            'name' => 'Rack', 'type' => 'rack', 'layer_id' => $this->site, 'position_x' => $x, 'position_y' => 20,
            'data' => '[]', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->rack1 = $rack(20);
        $this->rack2 = $rack(600);
        $this->entrada = DB::table('mapared_layers_routes')->insertGetId([
            'route_id' => $troncal, 'layer_id' => $this->site, 'position_x' => 1200, 'position_y' => 20, 'direction' => 'left', 'input' => 1,
            'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    private function usuario(array $permisos): User
    {
        static $n = 0;
        $n++;
        $u = User::forceCreate(['name' => 'Prueba lienzo', 'login_user' => "prueba_lienzo_{$n}", 'email' => "prueba_lienzo_{$n}@sistema.local", 'estado' => 'activo']);
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u->givePermissionTo($permisos);

        return $u;
    }

    /** Envío como lo arma la pantalla: todo el lienzo como obstáculo y solo lo movido se guarda. */
    private function mover(string $movida, int $x1, int $x2, int $xEntrada = 1200, array $extra = [])
    {
        return $this->putJson("/mapa-red/api/layers/{$this->site}/disposicion", [
            'racks' => [
                ['id' => $this->rack1, 'position_x' => $x1, 'position_y' => 20, 'ancho_px' => 200, 'alto_px' => 300],
                ['id' => $this->rack2, 'position_x' => $x2, 'position_y' => 20, 'ancho_px' => 200, 'alto_px' => 300],
            ],
            'entradas' => [['id' => $this->entrada, 'position_x' => $xEntrada, 'position_y' => 20, 'ancho_px' => 150, 'alto_px' => 100]],
            'movidas' => [$movida],
        ] + $extra);
    }

    private function x(int $rack): int
    {
        return (int) MapaRedDevice::find($rack)->position_x;
    }

    public function test_mover_un_rack_guarda_solo_ese_rack(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view', 'maps_site_edit']));

        // El rack 1 llega en otra posición (la pantalla lo separó), pero solo se movió el 2.
        $this->mover("rack-{$this->rack2}", 40, 400)->assertOk()->assertJsonPath('ok', true);
        $this->assertSame(400, $this->x($this->rack2));
        $this->assertSame(20, $this->x($this->rack1));
    }

    public function test_encimado_o_sin_pasillo_se_rechaza_y_no_guarda(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view', 'maps_site_edit']));

        $this->mover("rack-{$this->rack2}", 20, 100)->assertStatus(422)->assertJsonPath('errores.0.id', $this->rack2);
        // Rack 1 termina en 220: a 79 px falta pasillo; a 80 px sí.
        $this->assertStringContainsString('pasillo', $this->mover("rack-{$this->rack2}", 20, 299)->assertStatus(422)->json('errores.0.motivo'));
        $this->assertSame(600, $this->x($this->rack2));
        $this->mover("rack-{$this->rack2}", 20, 300)->assertOk();
        $this->assertSame(300, $this->x($this->rack2));
    }

    public function test_la_entrada_se_mueve_libre_fuera_del_cuarto(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view', 'maps_site_edit']));
        MapaRedCuarto::create(['layer_id' => $this->site, 'ancho_px' => 900, 'alto_px' => 500]);

        $this->mover("entrada-{$this->entrada}", 20, 600, 1500)->assertOk();
        $this->assertSame(1500, (int) DB::table('mapared_layers_routes')->where('id', $this->entrada)->value('position_x'));
    }

    public function test_crear_el_cuarto_pide_los_metros_y_calcula_la_escala(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view', 'maps_site_edit']));

        $this->mover('cuarto', 20, 600, 1200, ['cuarto' => ['ancho_px' => 900, 'alto_px' => 500]])
            ->assertStatus(422)->assertJsonPath('errores.0.motivo', 'Para crear el cuarto falta su ancho real en metros.');
        $this->assertNull(MapaRedCuarto::where('layer_id', $this->site)->first());

        $this->mover('cuarto', 20, 600, 1200, ['cuarto' => ['ancho_px' => 900, 'alto_px' => 500, 'metros' => 9, 'holgura_m' => 1.5]])->assertOk();
        $c = MapaRedCuarto::where('layer_id', $this->site)->first();
        $this->assertSame(0.01, $c->metros_por_px);
        $this->assertSame(1.5, $c->holgura_m);
    }

    public function test_un_rack_no_sale_del_cuarto_ni_el_cuarto_deja_fuera_a_un_rack(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view', 'maps_site_edit']));
        MapaRedCuarto::create(['layer_id' => $this->site, 'ancho_px' => 900, 'alto_px' => 500, 'metros_por_px' => 0.01]);

        $this->assertStringContainsString('Se sale del cuarto', $this->mover("rack-{$this->rack2}", 20, 750)->assertStatus(422)->json('errores.0.motivo'));
        $this->assertStringContainsString('dejaría fuera', $this->mover('cuarto', 20, 600, 1200, ['cuarto' => ['ancho_px' => 700, 'alto_px' => 500]])->assertStatus(422)->json('errores.0.motivo'));
        $this->assertSame(900, MapaRedCuarto::where('layer_id', $this->site)->value('ancho_px'));
    }

    public function test_sin_permiso_de_edicion_no_se_mueve_nada(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view']));

        $this->mover("rack-{$this->rack2}", 20, 400)->assertStatus(403);
        $this->assertSame(600, $this->x($this->rack2));
    }
}
