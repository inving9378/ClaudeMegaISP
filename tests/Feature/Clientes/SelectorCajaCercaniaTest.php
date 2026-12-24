<?php

namespace Tests\Feature\Clientes;

use App\Modules\Core\Clientes\Services\BuscadorNomenclaturaService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** #3383 — el buscador que usa NomenclaturaCajaSelect ordena por cercanía y trae distancia_m y zona. Datos inventados. */
class SelectorCajaCercaniaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        DB::table('nomenclatures')->delete();
        DB::table('mapared_layers')->delete();
    }

    protected function tearDown(): void
    {
        DB::table('nomenclatures')->delete();
        DB::table('mapared_layers')->delete();
        parent::tearDown();
    }

    private function caja(string $nombre, float $lat, float $lng): void
    {
        $id = DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'route' => 'x', 'text' => $nombre, 'icon' => 'x', 'label' => 'x', 'coords' => '[]',
            'dialog' => 'service_box', 'classification' => 'network', 'inputs' => 8, 'lat' => $lat, 'lng' => $lng,
            'data' => json_encode(['name' => $nombre]),
        ]);
        DB::table('nomenclatures')->insert(['name' => $nombre . ':1', 'client_id' => null, 'mapared_layer_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_cajas_ordenadas_por_cercania_con_distancia_y_zona(): void
    {
        $u = (int) (DB::table('users')->value('id') ?: \App\Models\User::factory()->create()->id);
        $c = DB::table('clients')->insertGetId(['created_by' => $u, 'updated_by' => $u, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('client_main_information')->insert(['client_id' => $c, 'name' => 'Cliente de prueba', 'geo_data' => '19.7000,-99.1000']);

        $this->caja('D1Z2C30', 19.7100, -99.1000); // ~1.1 km
        $this->caja('D1Z1C10', 19.7010, -99.1000); // ~110 m
        $this->caja('D2Z5C20', 19.7300, -99.1000); // ~3.3 km

        $r = app(BuscadorNomenclaturaService::class)->buscar(null, 1, 20, $c);

        $this->assertSame(['D1Z1C10', 'D1Z2C30', 'D2Z5C20'], array_column($r['data'], 'nomenclatura'));
        $this->assertEqualsWithDelta(111, $r['data'][0]['distancia_m'], 5);
        $this->assertGreaterThan($r['data'][0]['distancia_m'], $r['data'][1]['distancia_m']);
        $this->assertSame('Distrito 1 · Zona 1', $r['data'][0]['zona']);
    }

    public function test_sin_coordenadas_no_hay_distancia_y_orden_por_zona(): void
    {
        $this->caja('D1Z2C30', 19.7100, -99.1000);
        $this->caja('D1Z1C10', 19.7010, -99.1000);

        $r = app(BuscadorNomenclaturaService::class)->buscar(null, 1, 20, null);

        $this->assertSame(['D1Z1C10', 'D1Z2C30'], array_column($r['data'], 'nomenclatura'));
        $this->assertNull($r['data'][0]['distancia_m']);
    }
}
