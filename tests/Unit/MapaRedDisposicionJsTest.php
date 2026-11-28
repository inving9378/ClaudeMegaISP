<?php

namespace Tests\Unit;

use App\Modules\Addons\MapaRed\Support\DisposicionRack;
use PHPUnit\Framework\TestCase;

/**
 * #1331 — la copia JavaScript de las reglas de disposición (helper/disposicionRack.js, la que usa
 * «Editar disposición» para dibujar y avisar antes de guardar) da lo mismo que la copia PHP
 * (Support/DisposicionRack.php, la que valida al guardar). Corre el JS real en Node.
 */
class MapaRedDisposicionJsTest extends TestCase
{
    private static ?array $r = null;

    private function r(): array
    {
        if (self::$r !== null) {
            return self::$r;
        }
        $node = trim((string) shell_exec('command -v node 2>/dev/null'));
        if ($node === '') {
            $this->markTestSkipped('Node no está instalado: no se puede correr el JavaScript real.');
        }
        $cmd = escapeshellarg($node) . ' ' . escapeshellarg(__DIR__ . '/js/disposicionRack.harness.mjs') . ' '
            . escapeshellarg(dirname(__DIR__, 2)) . ' 2>&1';
        exec($cmd, $lineas, $codigo);
        $salida = implode("\n", $lineas);
        $this->assertSame(0, $codigo, "El arnés de Node falló:\n{$salida}");
        $datos = json_decode($salida, true);
        $this->assertIsArray($datos, "Salida inesperada del arnés:\n{$salida}");

        return self::$r = $datos;
    }

    public function test_alturas_por_defecto_iguales_a_php(): void
    {
        $altos = ['router' => 1, 'switch' => 1, 'splitter' => 1, 'olt' => 2];
        $esperado = [
            'router' => DisposicionRack::altoPorDefecto('router', null, $altos, 24),
            'olt' => DisposicionRack::altoPorDefecto('olt', null, $altos, 24),
            'splitter' => DisposicionRack::altoPorDefecto('splitter', ['ports' => 16], $altos, 24),
            'odf_1x12' => DisposicionRack::altoPorDefecto('organizer', ['rows' => 1, 'columns' => 12], $altos, 24),
            'odf_1x24' => DisposicionRack::altoPorDefecto('organizer', ['rows' => 1, 'columns' => 24], $altos, 24),
            'odf_4x12' => DisposicionRack::altoPorDefecto('organizer', ['rows' => 4, 'columns' => 12], $altos, 24),
            'odf_8x12' => DisposicionRack::altoPorDefecto('organizer', ['rows' => 8, 'columns' => 12], $altos, 24),
            'odf_12x12' => DisposicionRack::altoPorDefecto('organizer', ['rows' => 12, 'columns' => 12], $altos, 24),
            'odf_sin_datos' => DisposicionRack::altoPorDefecto('organizer', null, $altos, 24),
            'odf_8x12_cuadricula' => DisposicionRack::altoPorDefecto('organizer', ['rows' => 8, 'columns' => 12, 'cuadricula' => true], $altos, 24),
            'odf_2x12_cuadricula' => DisposicionRack::altoPorDefecto('organizer', ['rows' => 2, 'columns' => 12, 'cuadricula' => true], $altos, 24),
            'odf_1x12_cuadricula' => DisposicionRack::altoPorDefecto('organizer', ['rows' => 1, 'columns' => 12, 'cuadricula' => true], $altos, 24),
            'odf_12x12_cuadricula' => DisposicionRack::altoPorDefecto('organizer', ['rows' => 12, 'columns' => 12, 'cuadricula' => true], $altos, 24),
            'odf_8x12_buffer' => DisposicionRack::altoPorDefecto('organizer', ['rows' => 8, 'columns' => 12, 'cuadricula' => true, 'buffer12' => true], $altos, 24),
            'odf_8x12_buffer_sin_abajo' => DisposicionRack::altoPorDefecto('organizer', ['rows' => 8, 'columns' => 12, 'cuadricula' => true, 'buffer12' => true, 'fibras_abajo' => false], $altos, 24),
            'odf_8x10_buffer' => DisposicionRack::altoPorDefecto('organizer', ['rows' => 8, 'columns' => 10, 'cuadricula' => true, 'buffer12' => true], $altos, 24),
            'switch_2_filas' => DisposicionRack::altoPorDefecto('switch', ['disposicion' => ['filas' => 2]], $altos, 24),
            'router_2_filas' => DisposicionRack::altoPorDefecto('router', ['disposicion' => ['filas' => 2, 'origen' => 'der']], $altos, 24),
            'switch_1_fila' => DisposicionRack::altoPorDefecto('switch', ['disposicion' => ['filas' => 1]], $altos, 24),
        ];
        $this->assertSame($esperado, $this->r()['altos']);
    }

    public function test_borde_u42_alto2_y_traslape_iguales_a_php(): void
    {
        $this->assertCount(1, $this->r()['borde_u42_alto2']);
        $this->assertStringContainsString('No cabe', $this->r()['borde_u42_alto2'][0]['motivo']);
        $this->assertSame([], $this->r()['borde_u41_alto2']);

        $php = DisposicionRack::validar([
            ['id' => 1, 'nombre' => 'OLT', 'rack_u' => 3, 'alto_u' => 2],
            ['id' => 2, 'nombre' => 'Router', 'rack_u' => 4, 'alto_u' => 1],
            ['id' => 3, 'rack_u' => 0, 'alto_u' => 1],
            ['id' => 4, 'rack_u' => 10, 'alto_u' => 0],
        ], 42);
        $this->assertEqualsCanonicalizing($php, $this->r()['traslape']);
    }

    public function test_hueco_libre_y_layout_iguales_a_php(): void
    {
        $this->assertSame([
            DisposicionRack::primerHuecoLibre([], 1, 42),
            DisposicionRack::primerHuecoLibre([[1, 2]], 1, 42),
            DisposicionRack::primerHuecoLibre([[1, 1], [4, 2]], 2, 42),
            DisposicionRack::primerHuecoLibre([[1, 1], [4, 2]], 3, 42),
            DisposicionRack::primerHuecoLibre([[1, 2]], 1, 2),
            DisposicionRack::primerHuecoLibre([], 3, 2),
        ], $this->r()['huecos']);

        $casos = [
            'sin_guardar' => [[
                ['id' => 1, 'type' => 'organizer', 'rack_u' => null, 'alto_u' => 4],
                ['id' => 2, 'type' => 'router', 'rack_u' => null, 'alto_u' => 1],
                ['id' => 3, 'type' => 'olt', 'rack_u' => null, 'alto_u' => 2],
            ], 42],
            'con_guardado' => [[
                ['id' => 2, 'type' => 'router', 'rack_u' => 10, 'alto_u' => 1],
                ['id' => 1, 'type' => 'organizer', 'rack_u' => null, 'alto_u' => 4],
                ['id' => 4, 'type' => 'switch', 'rack_u' => null, 'alto_u' => 1],
            ], 42],
            'lleno' => [[
                ['id' => 1, 'type' => 'olt', 'rack_u' => 1, 'alto_u' => 2],
                ['id' => 2, 'type' => 'router', 'rack_u' => null, 'alto_u' => 1],
            ], 2],
        ];
        foreach ($casos as $clave => [$equipos, $capacidad]) {
            $php = DisposicionRack::layoutEfectivo($equipos, $capacidad);
            $js = $this->r()[$clave];
            ksort($php);
            ksort($js);
            $this->assertEquals($php, $js, $clave);
        }
    }

    public function test_la_vista_normal_ordena_por_u(): void
    {
        // OLT en U1-2, switch sin lugar → primera U libre (3), router guardado en U7.
        $this->assertSame([5, 7, 6], $this->r()['orden_vista']);
    }

    /** #1669 — ninguna combinación de filas, origen, orden y tamaño encima dos puertos, repite o saca un número. */
    public function test_ninguna_disposicion_encima_ni_repite_puertos(): void
    {
        $this->assertSame([], $this->r()['invariante']);
    }

    /** #1663 — el motor único de disposición da lo mismo en JS y en PHP (los 6 casos de 24 puertos de Irving). */
    public function test_motor_de_disposicion_igual_a_php(): void
    {
        $m = $this->r()['motor'];
        $this->assertSame(DisposicionRack::posicionesPuertos(24, ['filas' => 1, 'origen' => 'izq']), $m['izq']);
        $this->assertSame(DisposicionRack::posicionesPuertos(24, ['filas' => 1, 'origen' => 'der']), $m['der']);
        $this->assertSame(DisposicionRack::posicionesPuertos(24, ['filas' => 2, 'orden' => 'impares_arriba']), $m['impares']);
        $this->assertSame(DisposicionRack::posicionesPuertos(24, ['filas' => 2, 'orden' => 'pares_arriba']), $m['pares']);
        $this->assertSame(DisposicionRack::posicionesPuertos(24, ['filas' => 2, 'orden' => 'por_filas']), $m['porFilas']);
        $this->assertSame(DisposicionRack::posicionesPuertos(28, ['filas' => 1, 'origen' => 'der']), $m['sfpDer']);
        $this->assertSame([
            DisposicionRack::etiquetaRegla(['filas' => 1, 'origen' => 'izq'], 1, 24),
            DisposicionRack::etiquetaRegla(['filas' => 1, 'origen' => 'der'], 1, 24),
            DisposicionRack::etiquetaRegla(['filas' => 2, 'orden' => 'impares_arriba'], 1, 24),
            DisposicionRack::etiquetaRegla(['filas' => 2, 'orden' => 'pares_arriba'], 1, 24),
            DisposicionRack::etiquetaRegla(['filas' => 2, 'orden' => 'por_filas'], 1, 24),
            DisposicionRack::etiquetaRegla(['origen' => 'der'], 0, 15),
        ], $m['etiquetas']);
        $this->assertSame(DisposicionRack::normalizarDisposicion(['filas' => '2', 'origen' => 'x', 'orden' => 'y']), $m['normalizar']);
        $this->assertSame(DisposicionRack::posicionesPuertos(0, []), $m['vacio']);
    }
}
