<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * #3298 — potencia de llegada por hilo en caja de empalme. Datos ficticios. Correr SOLO por nombre de archivo.
 */
class PotenciaHiloApiTest extends TestCase
{
    use DatabaseTransactions;

    private int $caja;

    private int $ruta;

    /** @var int[] hilos del cable conectado a la caja */
    private array $hilos = [];

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->caja = $this->capa('junction_box');
        $this->ruta = $this->capa('route');
        DB::table('mapared_layers_routes')->insert(['layer_id' => $this->caja, 'route_id' => $this->ruta]);
        $this->hilos = [$this->hilo($this->ruta, 1, 1), $this->hilo($this->ruta, 1, 2), $this->hilo($this->ruta, 2, 1)];

        $this->usuario = $this->usuario(['mapa_red_view', 'maps_junction_box_edit'], 'editor');
        $this->actingAs($this->usuario);
    }

    private function capa(string $dialog): int
    {
        return DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => '', 'dialog' => $dialog, 'icon' => '', 'label' => 'name', 'classification' => 'project',
            'coords' => '[]', 'data' => json_encode(['name' => 'Ficticio']), 'text' => 'Ficticio', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function hilo(int $ruta, int $buffer, int $numero): int
    {
        return DB::table('mapared_fibers')->insertGetId(['fiber_id' => $ruta, 'buffer' => $buffer, 'number' => $numero,
            'color' => '#1E88E5', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function usuario(array $permisos, string $sufijo): User
    {
        $u = User::forceCreate(['name' => "Prueba potencia {$sufijo}", 'login_user' => "prueba_potencia_hilo_{$sufijo}",
            'email' => "prueba_potencia_hilo_{$sufijo}@sistema.local", 'estado' => 'activo']);
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u->givePermissionTo($permisos);

        return $u;
    }

    private function url(?int $caja = null, string $s = ''): string
    {
        return '/mapa-red/api/layers/'.($caja ?? $this->caja).'/potencia-hilos'.$s;
    }

    private function total(): int
    {
        return DB::table('mapared_fiber_power_readings')->count();
    }

    public function test_guarda_en_lote_omite_vacios_y_comparte_fecha_y_medidor(): void
    {
        [$a, $b, $c] = $this->hilos;
        $medidor = $this->usuario(['mapa_red_view'], 'medidor');

        $r = $this->postJson($this->url(), ['medido_por' => $medidor->id, 'nota' => 'Ronda de prueba', 'hilos' => [
            ['fiber_id' => $a, 'dbm' => -18.25], ['fiber_id' => $b, 'dbm' => ''], ['fiber_id' => $c, 'dbm' => 3],
        ]])->assertStatus(201)->assertJsonPath('guardadas', 2);

        $this->assertSame([$a, $c], array_column($r->json('lecturas'), 'fiber_id'));
        $this->assertSame(2, $r->json('lecturas.1.buffer'));
        $this->assertSame([$medidor->id], DB::table('mapared_fiber_power_readings')->distinct()->pluck('medido_por')->map(fn ($v) => (int) $v)->all());
        $this->assertSame([$this->usuario->id], DB::table('mapared_fiber_power_readings')->distinct()->pluck('user_id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(1, DB::table('mapared_fiber_power_readings')->distinct()->count('medido_at'));
    }

    public function test_cada_guardado_es_un_registro_nuevo_ultima_e_historial(): void
    {
        [$a, $b] = $this->hilos;
        $guardar = fn (int $hilo, float $dbm, string $cuando) => $this->postJson($this->url(), [
            'medido_at' => $cuando, 'hilos' => [['fiber_id' => $hilo, 'dbm' => $dbm]]])->assertStatus(201);

        $guardar($a, -20, '2026-01-10 10:00:00');
        $guardar($a, -21, '2026-02-10 10:00:00');
        $guardar($a, -19, '2026-01-05 10:00:00'); // capturada después, pero medida antes: no es la última
        $guardar($b, -17, '2026-01-10 10:00:00');
        $guardar($b, -16, '2026-01-10 10:00:00'); // misma fecha: gana la capturada al final

        $this->assertSame(5, $this->total());
        $ultimas = collect($this->getJson($this->url())->assertOk()->json('lecturas'))->pluck('dbm', 'fiber_id')->all();
        $this->assertEquals([$a => -21, $b => -16], $ultimas);
        $this->assertEquals([-21, -20, -19], array_column($this->getJson($this->url(null, "/{$a}/historial"))->assertOk()->json('lecturas'), 'dbm'));
    }

    public function test_la_ultima_de_todos_los_hilos_sale_de_una_sola_consulta(): void
    {
        $this->postJson($this->url(), ['hilos' => array_map(fn ($h) => ['fiber_id' => $h, 'dbm' => -15], $this->hilos)])->assertStatus(201);

        DB::enableQueryLog();
        $this->assertCount(3, app(\App\Modules\Addons\MapaRed\Services\PotenciaHiloService::class)->ultimas($this->caja));
        $this->assertCount(1, DB::getQueryLog());
        DB::disableQueryLog();
    }

    public function test_rechaza_fuera_de_rango_o_con_mas_decimales_sin_guardar_nada(): void
    {
        [$a, $b] = $this->hilos;
        foreach ([-40.01, 20.01, -18.123, 'abc'] as $malo) {
            $r = $this->postJson($this->url(), ['hilos' => [['fiber_id' => $a, 'dbm' => -18], ['fiber_id' => $b, 'dbm' => $malo]]])
                ->assertStatus(422);
            $this->assertStringContainsString('entre -40 y +20 dBm', json_encode($r->json('errors'), JSON_UNESCAPED_UNICODE));
        }
        $this->postJson($this->url(), ['hilos' => [['fiber_id' => $a, 'dbm' => '']]])->assertStatus(422);
        $this->postJson($this->url(), ['hilos' => [['fiber_id' => $a, 'dbm' => -1], ['fiber_id' => $a, 'dbm' => -2]]])->assertStatus(422);
        $this->postJson($this->url(), ['medido_at' => now()->addDay()->toDateTimeString(), 'hilos' => [['fiber_id' => $a, 'dbm' => -1]]])->assertStatus(422);
        $this->assertSame(0, $this->total());

        $this->postJson($this->url(), ['hilos' => [['fiber_id' => $a, 'dbm' => -40], ['fiber_id' => $b, 'dbm' => 20]]])->assertStatus(201);
    }

    public function test_rechaza_hilo_de_otro_cable_y_elemento_que_no_es_caja_de_empalme(): void
    {
        $ajeno = $this->hilo($this->capa('route'), 1, 1);
        $this->postJson($this->url(), ['hilos' => [['fiber_id' => $this->hilos[0], 'dbm' => -10], ['fiber_id' => $ajeno, 'dbm' => -10]]])
            ->assertStatus(422)->assertJsonValidationErrors('hilos');
        $this->assertSame(0, $this->total());

        $servicio = $this->capa('service_box');
        DB::table('mapared_layers_routes')->insert(['layer_id' => $servicio, 'route_id' => $this->ruta]);
        $this->postJson($this->url($servicio), ['hilos' => [['fiber_id' => $this->hilos[0], 'dbm' => -10]]])->assertStatus(404);
        $this->getJson($this->url($servicio))->assertStatus(404);
        $this->getJson($this->url($servicio, "/{$this->hilos[0]}/historial"))->assertStatus(404);
    }

    public function test_quien_solo_ve_el_mapa_lee_pero_no_guarda(): void
    {
        $this->actingAs($this->usuario(['mapa_red_view'], 'lector'));
        $this->getJson($this->url())->assertOk();
        $this->getJson($this->url(null, "/{$this->hilos[0]}/historial"))->assertOk();
        $this->postJson($this->url(), ['hilos' => [['fiber_id' => $this->hilos[0], 'dbm' => -10]]])->assertStatus(403);
        $this->assertSame(0, $this->total());
    }

    public function test_la_lista_de_medidores_solo_llega_a_quien_puede_registrar(): void
    {
        $this->getJson($this->url())->assertOk()->assertJsonPath('puede_registrar', true)
            ->assertJsonFragment(['id' => $this->usuario->id]);

        $this->actingAs($this->usuario(['mapa_red_view'], 'lector'));
        $this->getJson($this->url())->assertOk()->assertJsonPath('puede_registrar', false)->assertJsonPath('medidores', []);
    }

    public function test_la_lectura_guarda_la_entrada_y_cada_extremo_tiene_su_ultima(): void
    {
        [$a] = $this->hilos;
        // El mismo cable entra dos veces: un hilo tiene dos extremos en la caja.
        DB::table('mapared_layers_routes')->insert(['layer_id' => $this->caja, 'route_id' => $this->ruta]);
        [$e1, $e2] = DB::table('mapared_layers_routes')->where('layer_id', $this->caja)->orderBy('id')->pluck('id')->all();
        $guardar = fn (?int $entrada, float $dbm) => $this->postJson($this->url(),
            ['entrada_id' => $entrada, 'hilos' => [['fiber_id' => $a, 'dbm' => $dbm]]]);

        $guardar($e1, -12.5)->assertStatus(201);
        $guardar($e2, -13.2)->assertStatus(201);
        $guardar($e1, -12.6)->assertStatus(201);
        $r = $this->getJson($this->url())->assertOk();
        $this->assertEquals([$e1 => -12.6, $e2 => -13.2], collect($r->json('lecturas'))->pluck('dbm', 'entrada_id')->all());

        // Una entrada que no es de esta caja no se acepta.
        $otra = $this->capa('junction_box');
        DB::table('mapared_layers_routes')->insert(['layer_id' => $otra, 'route_id' => $this->ruta]);
        $guardar((int) DB::table('mapared_layers_routes')->where('layer_id', $otra)->value('id'), -10)
            ->assertStatus(422)->assertJsonValidationErrors('hilos');
        $this->assertSame(3, $this->total());
    }
}
