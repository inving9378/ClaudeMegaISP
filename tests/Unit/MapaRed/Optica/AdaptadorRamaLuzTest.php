<?php

namespace Tests\Unit\MapaRed\Optica;

use App\Modules\Addons\MapaRed\Optica\AdaptadorRamaLuz;
use App\Modules\Addons\MapaRed\Optica\ErrorRutaOptica;
use PHPUnit\Framework\TestCase;

class AdaptadorRamaLuzTest extends TestCase
{
    private function nodos(?float $tramo = 500.0, $rel = '1:8'): array
    {
        return [
            ['id' => 'n1', 'tipo' => 'olt_pon', 'padre' => null],
            ['id' => 'n2', 'tipo' => 'odf', 'padre' => 'n1'],
            ['id' => 'n3', 'tipo' => 'tramo', 'padre' => 'n2', 'distancia' => ['ruta_total' => $tramo, 'tramo' => $tramo], 'sin_distancia' => $tramo === null],
            ['id' => 'n4', 'tipo' => 'empalme', 'padre' => 'n3', 'sin_dato' => true],
            ['id' => 'n5', 'tipo' => 'splitter', 'padre' => 'n4', 'nivel' => 'N1', 'relacion' => $rel],
            ['id' => 'n6', 'tipo' => 'puerto_cliente', 'padre' => 'n5'],
            ['id' => 'n7', 'tipo' => 'splitter', 'padre' => 'n4', 'nivel' => 'N1', 'relacion' => '1:4'],
        ];
    }

    public function test_rama_a_elementos_en_orden(): void
    {
        $r = (new AdaptadorRamaLuz())->adaptar($this->nodos(), 'n6');
        $this->assertSame([
            ['tipo' => 'olt'],
            ['tipo' => 'conector', 'pulido' => 'apc'],
            ['tipo' => 'fibra', 'metros' => 500.0],
            ['tipo' => 'fusion'],
            ['tipo' => 'splitter', 'razon' => 8],
            ['tipo' => 'conector', 'pulido' => 'apc'],
            ['tipo' => 'onu'],
        ], $r['elementos']);
        $this->assertFalse($r['sin_distancia']);
    }

    public function test_pulido_configurable_y_rama_hermana_excluida(): void
    {
        $r = (new AdaptadorRamaLuz([], 'upc'))->adaptar($this->nodos(), 'n7');
        $this->assertSame('upc', $r['elementos'][1]['pulido']);
        $this->assertSame(4, $r['elementos'][4]['razon']);
        $this->assertCount(6, $r['elementos']);
    }

    public function test_razon_la_mayor_mas_cercana_sin_exceder(): void
    {
        $a = new AdaptadorRamaLuz();
        $this->assertSame(16, $a->adaptar($this->nodos(100.0, '1:20'), 'n6')['elementos'][4]['razon']);
        $this->assertSame(2, $a->adaptar($this->nodos(100.0, '1:1'), 'n6')['elementos'][4]['razon']);
    }

    public function test_tramo_sin_distancia_es_rango_y_potencia_null(): void
    {
        $a = new AdaptadorRamaLuz();
        $ad = $a->adaptar($this->nodos(null), 'n6');
        $this->assertTrue($ad['sin_distancia']);
        $this->assertSame(0.0, $ad['elementos'][2]['metros']);
        $ev = $a->evaluar($this->nodos(null), 'n6');
        $this->assertFalse($ev['exacta']);
        $this->assertNull($ev['bajada']['potencia_dbm']);
        $this->assertNotNull($ev['bajada']['cota_maxima_dbm']);
        $ok = $a->evaluar($this->nodos(500.0), 'n6');
        $this->assertTrue($ok['exacta']);
        $this->assertEqualsWithDelta(5.0 - 0.3 - 0.28 * 0.5 - 0.1 - 10.5 - 0.3, $ok['bajada']['potencia_dbm'], 0.001);
        $this->assertLessThan($ev['bajada']['cota_maxima_dbm'], $ok['bajada']['potencia_dbm']);
    }

    public function test_splitter_sin_relacion_avisa_y_no_es_exacto(): void
    {
        $ev = (new AdaptadorRamaLuz())->evaluar($this->nodos(500.0, null), 'n6');
        $this->assertFalse($ev['exacta']);
        $this->assertNotEmpty($ev['avisos']);
    }

    public function test_hoja_inexistente_o_rama_sin_olt(): void
    {
        $this->expectException(ErrorRutaOptica::class);
        (new AdaptadorRamaLuz())->adaptar($this->nodos(), 'zzz');
    }

    public function test_rama_que_no_empieza_en_pon(): void
    {
        $this->expectException(ErrorRutaOptica::class);
        (new AdaptadorRamaLuz())->adaptar([['id' => 'a', 'tipo' => 'odf', 'padre' => null]], 'a');
    }
}
