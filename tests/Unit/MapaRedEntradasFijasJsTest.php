<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** #3277 — entradas fijas en las charolas: huecos libres, estados y colores (corre el helper JS real). */
class MapaRedEntradasFijasJsTest extends TestCase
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
        exec(escapeshellarg($node).' '.escapeshellarg(__DIR__.'/js/entradasFijas.harness.mjs').' '.escapeshellarg(dirname(__DIR__, 2)).' 2>&1', $l, $c);
        $this->assertSame(0, $c, implode("\n", $l));

        return self::$r = json_decode(end($l), true);
    }

    public function test_nones_a_la_izquierda_pares_a_la_derecha_y_los_libres_en_su_lugar(): void
    {
        $this->assertSame([4, 6, 7, 8], $this->r()['libres']);
        $this->assertSame(['E1', 'E3', 'E5', 'libre 7'], $this->r()['nones']);
        $this->assertSame(['E2', 'libre 4', 'libre 6', 'libre 8'], $this->r()['pares']);
        $this->assertSame(['E2', 'libre 1', 'libre 3', 'libre 5'], $this->r()['movida']);
    }

    public function test_estado_de_cada_entrada_segun_la_charola_abierta(): void
    {
        $resumen = fn (array $e) => [$e['tipo'], $e['subtitulo'], $e['color']];
        $this->assertSame([
            ['otra', 'hilos en charola 2', null],
            ['aqui', 'azul y naranja', '#1E88E5'],
            ['aqui', 'azul y naranja', '#1E88E5'],
            ['aqui', 'sin fusionar', '#1E88E5'],
        ], array_map($resumen, $this->r()['charola100']));
        $this->assertSame([
            ['aqui', 'buffer azul', '#1e88e5'],
            ['otra', 'hilos en charola 1', null],
            ['otra', 'hilos en charola 1', null],
            ['aqui', 'sin fusionar', '#1E88E5'],
        ], array_map($resumen, $this->r()['charola200']));
    }

    public function test_las_fusiones_de_otra_charola_no_se_dibujan_y_cada_extremo_lleva_el_color_de_su_buffer(): void
    {
        $this->assertSame(4, $this->r()['lineas100']);
        $this->assertSame([9, null], $this->r()['lineas200']);
        $this->assertSame([['a' => '#1e88e5', 'b' => '#fb8c00'], ['a' => null, 'b' => '#1e88e5']], $this->r()['colores']);
    }

    public function test_la_vista_fija_es_solo_para_charolas_nuevas(): void
    {
        $this->assertSame([false, true, true], $this->r()['fijas']);
    }
}
