<?php

namespace Tests\Unit\MapaRed\Optica;

use App\Modules\Addons\MapaRed\Optica\CalculadorPerdidas;
use App\Modules\Addons\MapaRed\Optica\ErrorRutaOptica;
use PHPUnit\Framework\TestCase;

class CalculadorPerdidasTest extends TestCase
{
    private function ruta(array $medio): array
    {
        return array_merge([['tipo' => 'olt']], $medio, [['tipo' => 'onu']]);
    }

    public function test_suma_por_tipo(): void
    {
        $r = (new CalculadorPerdidas())->calcular($this->ruta([
            ['tipo' => 'conector', 'pulido' => 'apc'],
            ['tipo' => 'conector', 'pulido' => 'upc'],
            ['tipo' => 'fusion'],
            ['tipo' => 'fusion'],
            ['tipo' => 'splitter', 'razon' => 4],
        ]));
        $this->assertEqualsWithDelta(0.3 + 0.3 + 0.1 + 0.1 + 7.2, $r['bajada']['perdida_total_db'], 0.001);
        $this->assertEqualsWithDelta(5 - 8.0, $r['bajada']['potencia_final_dbm'], 0.001);
        $this->assertSame($r['bajada']['perdida_total_db'], $r['subida']['perdida_total_db']);
        $this->assertCount(7, $r['bajada']['pasos']);
        $this->assertEqualsWithDelta(4.7, $r['bajada']['pasos'][1]['potencia_dbm'], 0.001);
        $this->assertSame('ok', $r['bajada']['estado']);
    }

    public function test_splitters_encadenados_y_fibra_en_km(): void
    {
        $r = (new CalculadorPerdidas())->calcular($this->ruta([
            ['tipo' => 'fibra', 'metros' => 2000],
            ['tipo' => 'splitter', 'razon' => 8],
            ['tipo' => 'splitter', 'razon' => 8],
        ]));
        $this->assertEqualsWithDelta(2 * 0.28 + 21.0, $r['bajada']['perdida_total_db'], 0.001);
        $this->assertEqualsWithDelta(2 * 0.35 + 21.0, $r['subida']['perdida_total_db'], 0.001);
        $this->assertSame(1490, $r['bajada']['longitud_onda_nm']);
        $this->assertSame(1310, $r['subida']['longitud_onda_nm']);
    }

    public function test_margen_negativo_justo_y_sobrecarga(): void
    {
        $calc = new CalculadorPerdidas();
        $mala = $calc->calcular($this->ruta([['tipo' => 'splitter', 'razon' => 64], ['tipo' => 'splitter', 'razon' => 32]]));
        $this->assertLessThan(0, $mala['bajada']['margen_db']);
        $this->assertSame('insuficiente', $mala['bajada']['estado']);

        $justa = $calc->calcular($this->ruta([['tipo' => 'splitter', 'razon' => 64], ['tipo' => 'fibra', 'metros' => 32000]]));
        $this->assertSame('justo', $justa['bajada']['estado']);

        $directa = $calc->calcular($this->ruta([]));
        $this->assertTrue($directa['bajada']['sobrecarga']);
    }

    public function test_catalogo_sobrescrito(): void
    {
        $calc = new CalculadorPerdidas([
            'splitter_db' => [8 => 9.0],
            'olt_potencia_dbm' => 3.0,
            'fibra_db_km' => [1490 => 0.5],
        ]);
        $r = $calc->calcular($this->ruta([['tipo' => 'splitter', 'razon' => 8], ['tipo' => 'fibra', 'metros' => 1000]]));
        $this->assertEqualsWithDelta(9.5, $r['bajada']['perdida_total_db'], 0.001);
        $this->assertEqualsWithDelta(3 - 9.5, $r['bajada']['potencia_final_dbm'], 0.001);
        // lo no sobrescrito conserva su defecto
        $this->assertEqualsWithDelta(9.0 + 0.35, $r['subida']['perdida_total_db'], 0.001);
    }

    /** @dataProvider entradasInvalidas */
    public function test_entrada_invalida(array $ruta): void
    {
        $this->expectException(ErrorRutaOptica::class);
        (new CalculadorPerdidas())->calcular($ruta);
    }

    public static function entradasInvalidas(): array
    {
        return [
            'vacia' => [[]],
            'sin olt' => [[['tipo' => 'fusion'], ['tipo' => 'onu']]],
            'sin onu' => [[['tipo' => 'olt'], ['tipo' => 'fusion']]],
            'tipo desconocido' => [[['tipo' => 'olt'], ['tipo' => 'xx'], ['tipo' => 'onu']]],
            'pulido malo' => [[['tipo' => 'olt'], ['tipo' => 'conector', 'pulido' => 'pc'], ['tipo' => 'onu']]],
            'metros negativos' => [[['tipo' => 'olt'], ['tipo' => 'fibra', 'metros' => -1], ['tipo' => 'onu']]],
            'splitter raro' => [[['tipo' => 'olt'], ['tipo' => 'splitter', 'razon' => 3], ['tipo' => 'onu']]],
            'olt en medio' => [[['tipo' => 'olt'], ['tipo' => 'olt'], ['tipo' => 'onu']]],
        ];
    }

    public function test_catalogo_invalido(): void
    {
        $this->expectException(ErrorRutaOptica::class);
        new CalculadorPerdidas(['fusion_db' => -1]);
    }
}
