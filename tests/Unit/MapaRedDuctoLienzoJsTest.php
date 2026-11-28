<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** #1989 — geometría del ducto dibujado en el lienzo: corre el helper JS real (rejillasSite.js). */
class MapaRedDuctoLienzoJsTest extends TestCase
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
        exec(escapeshellarg($node) . ' ' . escapeshellarg(__DIR__ . '/js/ductoLienzo.harness.mjs') . ' ' . escapeshellarg(dirname(__DIR__, 2)) . ' 2>&1', $l, $c);
        $this->assertSame(0, $c, implode("\n", $l));

        return self::$r = json_decode(end($l), true);
    }

    public function test_ducto_izquierdo_abre_hacia_la_derecha_desde_la_pared(): void
    {
        $g = $this->r()['izq'];
        $this->assertSame(1, $g['dentro']);
        $this->assertSame(['x' => 0, 'y' => 200], $g['pared']);
        $this->assertSame(0, $g['tubo']['x']);
        $this->assertSame(40, $g['ancla']['x']);
        $this->assertCount(2, $g['lineas']);
        foreach ($g['lineas'] as $l) {
            $this->assertSame(40, $l['x1']);
            $this->assertSame(160, $l['x2']);
        }
    }

    public function test_ducto_derecho_abre_hacia_la_izquierda_y_reutiliza_punto_de_entrada(): void
    {
        $r = $this->r();
        $this->assertSame($r['pared'], $r['der']['pared']);
        $this->assertSame(-1, $r['der']['dentro']);
        $this->assertSame(960, $r['der']['tubo']['x']);
        $this->assertSame(960, $r['der']['lineas'][0]['x1']);
        $this->assertSame(840, $r['der']['lineas'][0]['x2']);
    }

    public function test_una_linea_por_cable_separadas_y_dentro_del_tubo(): void
    {
        $g = $this->r()['izq'];
        $this->assertNotSame($g['lineas'][0]['y1'], $g['lineas'][1]['y1']);
        foreach ($g['lineas'] as $l) {
            $this->assertGreaterThanOrEqual($g['tubo']['y'], $l['y1']);
            $this->assertLessThanOrEqual($g['tubo']['y'] + $g['tubo']['alto'], $l['y1']);
        }
        $this->assertSame([], $this->r()['vacio']['lineas']);
    }

    public function test_etiqueta_y_aviso_de_seleccion(): void
    {
        $r = $this->r();
        $this->assertSame(['Ducto 1 · 1 cable', 'Ducto 2 · 3 cables'], $r['etiquetas']);
        $this->assertNotNull($r['avisos'][0]);
        $this->assertNull($r['avisos'][1]);
        $this->assertNull($r['avisos'][2]);
    }
}
