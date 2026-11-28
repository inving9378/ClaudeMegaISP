<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** #1903 — troncales cercanas a un site. Datos sintéticos en transacción. Correr SOLO por nombre de archivo (megaisp_test). */
class TroncalesCercanasTest extends TestCase
{
    use DatabaseTransactions;

    private int $site = 0;
    private int $proyecto = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $now = now()->toDateTimeString();
        $this->proyecto = DB::table('mapared_proyects')->insertGetId(['name' => 'PRUEBA-TC', 'classification' => 'project', 'level' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->site = $this->capa('site', '{"lat": 19.0, "lng": -99.0}', 'PRUEBA-SITE', 19.0, -99.0);
        Permission::firstOrCreate(['name' => 'mapa_red_view', 'guard_name' => 'web']);
        $u = User::forceCreate(['name' => 'Prueba tc', 'login_user' => 'prueba_tc_1', 'email' => 'prueba_tc_1@sistema.local', 'estado' => 'activo']);
        $u->givePermissionTo('mapa_red_view');
        $this->actingAs($u);
    }

    private function capa(string $dialog, string $coords, string $nombre, ?float $lat = null, ?float $lng = null): int
    {
        $now = now()->toDateTimeString();

        return DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'icon' => '', 'label' => 'name', 'project_id' => $this->proyecto, 'classification' => 'project',
            'coords' => $coords, 'dialog' => $dialog, 'data' => json_encode(['name' => $nombre]), 'text' => $nombre,
            'lat' => $lat, 'lng' => $lng, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    public function test_devuelve_solo_troncales_en_el_radio_con_hilos(): void
    {
        // ~111 m al norte del site (0.001° lat) → cerca; ~1.1 km → lejos.
        $cerca = $this->capa('route', '[{"lat": 19.001, "lng": -99.01}, {"lat": 19.001, "lng": -98.99}]', 'TRONCAL-CERCA');
        $this->capa('route', '[{"lat": 19.01, "lng": -99.01}, {"lat": 19.01, "lng": -98.99}]', 'TRONCAL-LEJOS');
        $this->capa('route', '"basura"', 'TRONCAL-ROTA');
        $now = now()->toDateTimeString();
        $ids = [];
        foreach ([1, 2, 3] as $n) {
            $ids[] = DB::table('mapared_fibers')->insertGetId(['parent_buffer' => 1, 'buffer' => 1, 'number' => $n, 'color' => 'x', 'fiber_id' => $cerca, 'created_at' => $now, 'updated_at' => $now]);
        }
        DB::table('mapared_fibers_cut')->insert(['fiber_id' => $ids[0], 'layer_id' => $cerca, 'state' => 'close', 'current_input' => 0, 'created_at' => $now, 'updated_at' => $now]);

        $r = $this->getJson("/mapa-red/api/layers/{$this->site}/troncales-cercanas")->assertOk();
        $t = collect($r->json('troncales'))->firstWhere('id', $cerca);
        $this->assertSame(200, $r->json('radio_m'));
        $this->assertCount(1, collect($r->json('troncales'))->where('nombre', 'TRONCAL-CERCA'));
        $this->assertEmpty(collect($r->json('troncales'))->whereIn('nombre', ['TRONCAL-LEJOS', 'TRONCAL-ROTA']));
        $this->assertEqualsWithDelta(111.2, $t['distancia_m'], 1.0);
        $this->assertSame(3, $t['hilos_total']);
        $this->assertSame(2, $t['hilos_libres']);

        $this->getJson("/mapa-red/api/layers/{$this->site}/troncales-cercanas?radio_m=5000")->assertOk()->assertJsonPath('radio_m', 1000);
    }

    public function test_site_sin_coordenadas_o_no_site_falla(): void
    {
        $sin = $this->capa('site', '[]', 'SIN-COORD');
        $this->getJson("/mapa-red/api/layers/{$sin}/troncales-cercanas")->assertStatus(422);
        $ruta = $this->capa('route', '[]', 'R');
        $this->getJson("/mapa-red/api/layers/{$ruta}/troncales-cercanas")->assertNotFound();
    }
}
