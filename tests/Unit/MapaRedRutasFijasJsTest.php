<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** #1898 — rutas fijas por puerto: corre el helper JS real (helper/rutasFijas.js). */
class MapaRedRutasFijasJsTest extends TestCase
{
    private static ?array $r = null;

    private function r(): array
    {
        if (self::$r !== null) {
            return self::$r;
        }
        $node = trim((string) shell_exec('command -v node 2>/dev/null'));
        if ($node === '') {
            $this->markTestSkipped('Node no está instalado.');
        }
        exec(escapeshellarg($node) . ' ' . escapeshellarg(__DIR__ . '/js/rutasFijas.harness.mjs') . ' ' . escapeshellarg(dirname(__DIR__, 2)) . ' 2>&1', $l, $c);
        $this->assertSame(0, $c, implode("\n", $l));

        return self::$r = json_decode(end($l), true);
    }

    public function test_encender_y_apagar(): void
    {
        $this->assertSame(['a'], $this->r()['enciende']);
        $this->assertSame(['a', 'b'], $this->r()['dos']);
        $this->assertSame(['b'], $this->r()['apagaA']);
    }

    public function test_cada_extremo_es_independiente(): void
    {
        $this->assertSame([1, 1, 0, 1], $this->r()['independiente']);
    }

    public function test_tope_de_12_con_aviso(): void
    {
        $this->assertSame(12, $this->r()['tope']);
        $this->assertStringContainsString('hasta 12 rutas encendidas', $this->r()['aviso']);
        $this->assertSame(11, $this->r()['apagaConTope']);
    }

    public function test_persistencia_por_usuario_y_site_y_tolerancia_a_fallos(): void
    {
        $this->assertSame(['x'], $this->r()['persiste']);
        $this->assertSame([], $this->r()['otroUsuario']);
        $this->assertSame([], $this->r()['otroSite']);
        $this->assertSame([[], false], $this->r()['roto']);
        $this->assertSame([], $this->r()['corrupto']);
        $this->assertSame(['1 ruta encendida', '2 rutas encendidas'], $this->r()['contador']);
    }

    public function test_la_lista_distingue_puerto_hilo_buffer_zona_y_caja(): void
    {
        $this->assertSame([
            ['puerto', '123'], ['hilo', '77'], ['hilo', '88'], ['hilos', '5,9'], ['zona', '41'], ['caja', '6'],
        ], $this->r()['refs']);
        $this->assertSame('/mapa-red/api/rutas-encendidas/zona/41', $this->r()['urlZona']);
        $this->assertSame(['hilos-5.9', 'hilo-5', null], $this->r()['idHilos']);
        $mezcla = ['splitter-port-in-123', 'hilo-77', 'hilos-5.9', 'zona-41'];
        $this->assertSame($mezcla, $this->r()['guardadaMezclada']);
        $this->assertSame(['Hilo #77', 'Zona Z7 · OLT A PON 3', '2 encendidas (máx. 12)'], $this->r()['etiquetas']);
    }

    public function test_avisa_antes_de_encender_un_puerto_sin_ruta(): void
    {
        $this->assertSame([
            'Este puerto no lleva fibra a una OLT: no hay ruta que encender.', 'sin camino', null,
        ], $this->r()['motivos']);
    }

    public function test_el_hover_no_altera_las_fijas(): void
    {
        $this->assertTrue($this->r()['hoverNoAltera']);
    }
}
