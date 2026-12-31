<?php

namespace Tests\Feature\MapaRed;

use App\Modules\Addons\MapaRed\Services\SnapService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Item #4048 (fase 1 de #3800) — snap a la caja más cercana. Correr por nombre de archivo, solo sobre BD de pruebas. */
class SnapServiceTest extends TestCase
{
    use DatabaseTransactions;

    // Coordenadas inventadas. 0.0001° de latitud ≈ 11.1 m.
    private const LAT = 10.0000;
    private const LNG = 20.0000;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
    }

    private function punto(string $dialog, string $texto, float $lat, float $lng): int
    {
        return DB::table('mapared_layers')->insertGetId([
            'type' => 'marker', 'dialog' => $dialog, 'text' => $texto, 'route' => '', 'icon' => '', 'label' => '',
            'coords' => json_encode(['lat' => $lat, 'lng' => $lng]), 'data' => '{}', 'lat' => $lat, 'lng' => $lng,
        ]);
    }

    private function cable(string $nombre, array $lineaLngLat): int
    {
        return DB::table('mapared_cables')->insertGetId([
            'nombre' => $nombre, 'codigo_tipo' => 'FO', 'numero_hilos' => 12,
            'geom_json' => json_encode(['type' => 'LineString', 'coordinates' => $lineaLngLat]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_elemento_dentro_del_radio_se_encuentra(): void
    {
        $id = $this->punto('nap', 'caja cerca', self::LAT + 0.0000450, self::LNG); // ≈5 m

        $r = SnapService::elementoMasCercano(self::LAT, self::LNG, 15);

        $this->assertNotNull($r);
        $this->assertSame($id, $r['id']);
        $this->assertLessThan(15, $r['distancia_metros']);
    }

    public function test_elemento_fuera_del_radio_no_se_encuentra(): void
    {
        $this->punto('nap', 'caja lejos', self::LAT + 0.0003, self::LNG); // ≈33 m

        $this->assertNull(SnapService::elementoMasCercano(self::LAT, self::LNG, 15));
    }

    public function test_elige_el_mas_cercano_y_excluye_regiones(): void
    {
        $this->punto('nap', 'mas lejos', self::LAT + 0.00010, self::LNG);        // ≈11 m
        $cercano = $this->punto('nap', 'mas cerca', self::LAT + 0.00003, self::LNG); // ≈3 m
        $this->punto('region', 'zona', self::LAT, self::LNG);                    // 0 m pero es región

        $r = SnapService::elementoMasCercano(self::LAT, self::LNG, 15);

        $this->assertSame($cercano, $r['id']);
    }

    public function test_cable_dentro_del_radio_se_encuentra(): void
    {
        // Línea este-oeste a ≈5 m al norte del punto; coordenadas en [lng, lat].
        $id = $this->cable('cable cerca', [[self::LNG - 0.001, self::LAT + 0.000045], [self::LNG + 0.001, self::LAT + 0.000045]]);

        $r = SnapService::cableMasCercano(self::LAT, self::LNG, 15);

        $this->assertNotNull($r);
        $this->assertSame($id, $r['id']);
        $this->assertEqualsWithDelta(5, $r['distancia_metros'], 0.5);
    }

    public function test_cable_fuera_del_radio_no_se_encuentra(): void
    {
        $this->cable('cable lejos', [[self::LNG - 0.001, self::LAT + 0.0003], [self::LNG + 0.001, self::LAT + 0.0003]]); // ≈33 m

        $this->assertNull(SnapService::cableMasCercano(self::LAT, self::LNG, 15));
    }
}
