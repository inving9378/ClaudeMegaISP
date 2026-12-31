<?php

namespace Tests\Unit\Suscripciones;

use App\Modules\Addons\Suscripciones\Services\PrecioEscalonadoService;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class PrecioEscalonadoServiceTest extends TestCase
{
    private function plan(int $desde, int $hasta, float $precio, ?float $adicional = null, bool $activo = true): object
    {
        return (object) ['desde' => $desde, 'hasta' => $hasta, 'precio' => $precio, 'activo' => $activo, 'precio_unidad_adicional' => $adicional];
    }

    private function modulo(?float $adicional = 30): object
    {
        return (object) ['planes' => [$this->plan(2, 3, 99, $adicional), $this->plan(1, 1, 60)]];
    }

    public function test_rango_exacto_y_borde(): void
    {
        $s = new PrecioEscalonadoService();
        $this->assertSame(60.0, $s->precioPara($this->modulo(), 1));
        $this->assertSame(99.0, $s->precioPara($this->modulo(), 2));
        $this->assertSame(99.0, $s->precioPara($this->modulo(), 3));
    }

    public function test_excedente_usa_unidad_adicional(): void
    {
        $s = new PrecioEscalonadoService();
        $this->assertSame(129.0, $s->precioPara($this->modulo(), 4));
        $this->assertSame(159.0, $s->precioPara($this->modulo(), 5));
    }

    public function test_sin_unidad_adicional_no_permite_pasar_del_tope(): void
    {
        $s = new PrecioEscalonadoService();
        foreach ([null, 0.0] as $adicional) {
            try {
                $s->precioPara($this->modulo($adicional), 4);
                $this->fail('Debió lanzar excepción');
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString('No se permite contratar más de 3', $e->getMessage());
            }
        }
        $this->assertSame(99.0, $s->precioPara($this->modulo(null), 3));
    }

    public function test_unidades_invalidas_y_planes_inactivos(): void
    {
        $s = new PrecioEscalonadoService();
        $this->expectException(InvalidArgumentException::class);
        $s->precioPara($this->modulo(), 0);
    }

    public function test_plan_inactivo_se_ignora(): void
    {
        $s = new PrecioEscalonadoService();
        $m = (object) ['planes' => [$this->plan(1, 1, 60), $this->plan(2, 3, 99, 30, false)]];
        $this->expectException(InvalidArgumentException::class);
        $s->precioPara($m, 2);
    }

    public function test_rangos_validos(): void
    {
        $s = new PrecioEscalonadoService();
        $this->assertSame([], $s->validarRangos([['desde' => 2, 'hasta' => 3], ['desde' => 1, 'hasta' => 1]]));
    }

    public function test_rangos_encimados(): void
    {
        $e = (new PrecioEscalonadoService())->validarRangos([['desde' => 1, 'hasta' => 3], ['desde' => 3, 'hasta' => 5]]);
        $this->assertStringContainsString('se encima', $e[0]);
    }

    public function test_rangos_con_hueco(): void
    {
        $e = (new PrecioEscalonadoService())->validarRangos([['desde' => 1, 'hasta' => 1], ['desde' => 3, 'hasta' => 5]]);
        $this->assertStringContainsString('hueco', $e[0]);
    }

    public function test_desde_mayor_que_hasta(): void
    {
        $e = (new PrecioEscalonadoService())->validarRangos([['desde' => 4, 'hasta' => 2]]);
        $this->assertStringContainsString('mayor que', $e[0]);
    }

    public function test_precio_por_unidad(): void
    {
        $this->assertSame(33.0, (new PrecioEscalonadoService())->precioPorUnidad($this->plan(2, 3, 99)));
    }
}
