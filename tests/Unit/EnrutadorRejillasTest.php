<?php

namespace Tests\Unit;

use App\Modules\Addons\MapaRed\Support\EnrutadorRejillas;
use PHPUnit\Framework\TestCase;

/** #1398 (M-S2) — enrutado puro de cables por rejillas. Sin Laravel ni base. */
class EnrutadorRejillasTest extends TestCase
{
    private function rej(int $id, array $pts): array
    {
        return ['id' => $id, 'puntos' => array_map(fn ($p) => ['x' => $p[0], 'y' => $p[1]], $pts)];
    }

    public function test_sin_rejillas_no_hay_ruta(): void
    {
        $this->assertNull(EnrutadorRejillas::ruta(['x' => 0, 'y' => 0], ['x' => 100, 'y' => 0], []));
    }

    public function test_una_rejilla_recta_lleva_el_cable_de_un_extremo_a_otro(): void
    {
        $r = EnrutadorRejillas::ruta(['x' => 100, 'y' => 50], ['x' => 500, 'y' => 60], [$this->rej(1, [[0, 200], [600, 200]])]);
        $this->assertSame([1], $r['rejillas']);
        $this->assertSame(['x' => 100, 'y' => 50], $r['puntos'][0]);
        $this->assertSame(['x' => 500, 'y' => 60], end($r['puntos']));
        // baja 150 + corre 400 + sube 140
        $this->assertSame(150 + 400 + 140, $r['largo_px']);
    }

    public function test_cambia_de_rejilla_en_el_cruce(): void
    {
        $r = EnrutadorRejillas::ruta(
            ['x' => 100, 'y' => 0],
            ['x' => 400, 'y' => 500],
            [$this->rej(1, [[0, 100], [300, 100]]), $this->rej(2, [[300, 0], [300, 600]])]
        );
        $this->assertSame([1, 2], $r['rejillas']);
    }

    public function test_rejillas_sin_conexion_no_sirven(): void
    {
        $r = EnrutadorRejillas::ruta(['x' => 0, 'y' => 0], ['x' => 1000, 'y' => 1000],
            [$this->rej(1, [[0, 100], [200, 100]]), $this->rej(2, [[800, 900], [1000, 900]])]);
        $this->assertNull($r);
    }

    public function test_largo_y_ortogonalidad(): void
    {
        $p = [['x' => 0, 'y' => 0], ['x' => 100, 'y' => 0], ['x' => 100, 'y' => 50]];
        $this->assertSame(150, EnrutadorRejillas::largo($p));
        $this->assertTrue(EnrutadorRejillas::esOrtogonal($p));
        $this->assertFalse(EnrutadorRejillas::esOrtogonal([['x' => 0, 'y' => 0], ['x' => 10, 'y' => 10]]));
    }
}
