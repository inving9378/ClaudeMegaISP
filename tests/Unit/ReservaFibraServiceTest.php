<?php

namespace Tests\Unit;

use App\Modules\Addons\MapaRed\Services\ReservaFibraService;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/** #2786: reglas de distancia con raquetas. Sin BD, datos sintéticos. */
class ReservaFibraServiceTest extends TestCase
{
    private function raq(): array
    {
        return [['posicion' => 1500, 'largo' => 30], ['posicion' => 1700, 'largo' => 30], ['posicion' => 1900, 'largo' => 30]];
    }

    public function test_distancias_con_tres_raquetas()
    {
        $s = new ReservaFibraService();
        $this->assertEquals(1400, $s->distancia(1400, 2500, $this->raq()));
        $this->assertEquals(1630, $s->distancia(1600, 2500, $this->raq()));
        $this->assertEquals(2090, $s->distancia(2000, 2500, $this->raq()));
    }

    public function test_total_e_inversa()
    {
        $s = new ReservaFibraService();
        $this->assertEquals(2590, $s->total(2500, $this->raq()));
        $this->assertEquals(2590 - 2090, $s->distanciaInversa(2000, 2500, $this->raq()));
        $this->assertEquals(2590, $s->distanciaInversa(0, 2500, $this->raq()));
    }

    public function test_sin_raquetas_es_geometria()
    {
        $s = new ReservaFibraService();
        $this->assertEquals(700, $s->distancia(700, 2500, []));
        $this->assertEquals(2500, $s->total(2500, []));
    }

    public function test_misma_posicion_suma_y_la_raqueta_en_x_no_cuenta()
    {
        $s = new ReservaFibraService();
        $r = [['posicion' => 100, 'largo' => 10], ['posicion' => 100, 'largo' => 20]];
        $this->assertEquals(100, $s->distancia(100, 500, $r));
        $this->assertEquals(131, $s->distancia(101, 500, $r));
    }

    public function test_editar_y_borrar_cambian_el_resultado()
    {
        $s = new ReservaFibraService();
        $r = $this->raq();
        $r[0]['largo'] = 50;
        $this->assertEquals(1650, $s->distancia(1600, 2500, $r));
        array_shift($r);
        $this->assertEquals(1600, $s->distancia(1600, 2500, $r));
    }

    public function test_validaciones()
    {
        $s = new ReservaFibraService();
        $this->expectException(InvalidArgumentException::class);
        $s->total(100, [['posicion' => 101, 'largo' => 5]]);
    }

    public function test_largo_no_positivo()
    {
        $s = new ReservaFibraService();
        $this->expectException(InvalidArgumentException::class);
        $s->total(100, [['posicion' => 10, 'largo' => 0]]);
    }
}
