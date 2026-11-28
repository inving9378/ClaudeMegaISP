<?php

namespace Tests\Unit\MapaRed\Optica;

use App\Modules\Addons\MapaRed\Services\PotenciaRutaService;
use App\Modules\Addons\MapaRed\Services\RutaLuzService;
use PHPUnit\Framework\TestCase;

/**
 * #1641 (luz F4) — potencia esperada por nodo sobre un árbol sintético de RutaLuzService, usando la
 * conversión única de AdaptadorRamaLuz (#1634). Sin BD. Valores verificados a mano con el catálogo
 * por defecto: OLT 5 dBm, conector 0.3 dB, fibra 0.28 dB/km (1490) y 0.35 dB/km (1310), splitter 1:8
 * 10.5 dB, sensibilidad ONU −27 dBm, OLT −28 dBm, potencia ONU 2 dBm.
 */
class PotenciaRutaServiceTest extends TestCase
{
    private function arbol(): array
    {
        $n = fn (string $id, string $tipo, ?string $padre, array $extra = []) => ['id' => $id, 'tipo' => $tipo, 'padre' => $padre, 'etiqueta' => null, 'caja_id' => null] + $extra;

        return ['puerto_id' => 1, 'nodos' => [
            $n('n1', 'olt_pon', null),
            $n('n2', 'odf', 'n1'),
            $n('n3', 'tramo', 'n2', ['distancia' => ['tramo' => 1000]]),
            $n('n4', 'splitter', 'n3', ['relacion' => '1:8', 'nivel' => 'N1']),
            $n('n5', 'tramo', 'n4', ['distancia' => null, 'sin_distancia' => true]),
            $n('n6', 'puerto_cliente', 'n5'),
            $n('n7', 'odf', 'nX'), // padre desconocido: no se inventa
        ]];
    }

    private function porId(array $r): array
    {
        return array_column($r['nodos'], null, 'id');
    }

    public function test_potencia_exacta_hasta_el_splitter_y_cota_despues_de_un_tramo_sin_distancia(): void
    {
        $r = $this->porId((new PotenciaRutaService(new RutaLuzService()))->calcular($this->arbol()));

        $this->assertEqualsWithDelta(5.0, $r['n1']['bajada']['potencia_dbm'], 0.001);
        $this->assertEqualsWithDelta(4.7, $r['n2']['bajada']['potencia_dbm'], 0.001);
        $this->assertEqualsWithDelta(4.42, $r['n3']['bajada']['potencia_dbm'], 0.001);
        $this->assertEqualsWithDelta(-6.08, $r['n4']['bajada']['potencia_dbm'], 0.001);
        $this->assertEqualsWithDelta(20.92, $r['n4']['bajada']['margen_db'], 0.001);
        $this->assertSame('ok', $r['n4']['bajada']['estado']);
        $this->assertEqualsWithDelta(-9.15, $r['n4']['subida']['potencia_dbm'], 0.001);
        $this->assertEqualsWithDelta(18.85, $r['n4']['subida']['margen_db'], 0.001);
        $this->assertTrue($r['n4']['exacta']);

        // Tramo sin distancia: no se inventa; potencia null y cota (0 m) aparte, también aguas abajo.
        $this->assertFalse($r['n5']['exacta']);
        $this->assertNull($r['n5']['bajada']['potencia_dbm']);
        $this->assertEqualsWithDelta(-6.08, $r['n5']['bajada']['potencia_max_dbm'], 0.001);
        $this->assertFalse($r['n6']['exacta']);
        $this->assertEqualsWithDelta(-6.38, $r['n6']['bajada']['potencia_max_dbm'], 0.001);
        $this->assertNotEmpty($r['n6']['supuestos']);

        $this->assertArrayNotHasKey('n7', $r, 'Un nodo con padre desconocido no se calcula');
    }

    public function test_splitter_sin_relacion_no_es_exacto_y_el_catalogo_se_puede_sobrescribir(): void
    {
        $a = $this->arbol();
        $a['nodos'][3]['relacion'] = null;
        $r = $this->porId((new PotenciaRutaService(new RutaLuzService()))->calcular($a));
        $this->assertFalse($r['n4']['exacta']);
        $this->assertNull($r['n4']['bajada']['potencia_dbm']);

        $r = $this->porId((new PotenciaRutaService(new RutaLuzService()))->calcular($this->arbol(), ['conector_db' => ['upc' => 0.5]], 'upc'));
        $this->assertEqualsWithDelta(4.5, $r['n2']['bajada']['potencia_dbm'], 0.001);
    }
}
