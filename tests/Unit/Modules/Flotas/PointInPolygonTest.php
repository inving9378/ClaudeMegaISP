<?php

namespace Tests\Unit\Modules\Flotas;

use App\Modules\Addons\Flotas\Services\Geometry\PointInPolygon as P;
use PHPUnit\Framework\TestCase;

/** Geometría pura de geocercas (#3621): sin BD. Orden de coordenadas SIEMPRE [lat, lng]. */
class PointInPolygonTest extends TestCase
{
    private function cuadrado(): array
    {
        return [[10.0, 20.0], [10.0, 21.0], [11.0, 21.0], [11.0, 20.0]];
    }

    public function test_punto_dentro_y_fuera_de_un_cuadrado(): void
    {
        $this->assertTrue(P::contains([10.5, 20.5], $this->cuadrado()));
        $this->assertFalse(P::contains([12.0, 20.5], $this->cuadrado()));
        $this->assertFalse(P::contains([10.5, 19.0], $this->cuadrado()));
    }

    public function test_menos_de_tres_vertices_nunca_contiene(): void
    {
        $this->assertFalse(P::contains([10.0, 20.0], []));
        $this->assertFalse(P::contains([10.0, 20.0], [[10.0, 20.0], [11.0, 21.0]]));
    }

    public function test_orden_es_lat_lng_no_lng_lat(): void
    {
        // Rectángulo alto en lat (10–20) y angosto en lng (0–1).
        $poly = [[10.0, 0.0], [10.0, 1.0], [20.0, 1.0], [20.0, 0.0]];
        $this->assertTrue(P::contains([15.0, 0.5], $poly));
        $this->assertFalse(P::contains([0.5, 15.0], $poly)); // invertido queda fuera
    }

    public function test_bounding_box_y_pertenencia(): void
    {
        $bbox = P::boundingBox($this->cuadrado());
        $this->assertSame(['min_lat' => 10.0, 'max_lat' => 11.0, 'min_lng' => 20.0, 'max_lng' => 21.0], $bbox);
        $this->assertTrue(P::inBoundingBox([10.5, 20.5], $bbox));
        $this->assertFalse(P::inBoundingBox([11.5, 20.5], $bbox));
        $this->assertFalse(P::inBoundingBox([10.5, 21.5], $bbox));
    }

    public function test_bounding_box_invalida_devuelve_null_y_nada_cae_dentro(): void
    {
        $this->assertNull(P::boundingBox([[1.0, 1.0], [2.0, 2.0]]));
        $this->assertFalse(P::inBoundingBox([1.0, 1.0], null));
    }
}
