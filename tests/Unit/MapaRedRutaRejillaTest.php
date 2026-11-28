<?php

namespace Tests\Unit;

use App\Modules\Addons\MapaRed\Support\RutaRejilla as R;
use PHPUnit\Framework\TestCase;

/**
 * #1985 (rejillas 1/3) — motor de ruteo por rejilla del servidor (su espejo JS se retiró en #2088).
 * Datos sintéticos, sin BD. Correr por nombre de archivo.
 */
class MapaRedRutaRejillaTest extends TestCase
{
    private static function h(int $id, int $x0, int $y, int $x1, int $ancho = 12): array
    {
        return ['id' => $id, 'ancho_cm' => $ancho, 'tramos' => [['a' => ['x' => $x0, 'y' => $y], 'b' => ['x' => $x1, 'y' => $y]]]];
    }

    private static function v(int $id, int $x, int $y0, int $y1): array
    {
        return ['id' => $id, 'ancho_cm' => 12, 'tramos' => [['a' => ['x' => $x, 'y' => $y0], 'b' => ['x' => $x, 'y' => $y1]]]];
    }

    private static function c(int $dx, int $dy, int $hx, int $hy, array $extra = []): array
    {
        return ['desde' => ['x' => $dx, 'y' => $dy], 'hasta' => ['x' => $hx, 'y' => $hy]] + $extra;
    }

    /** Casos del motor. */
    private static function casos(): array
    {
        return [
            'simple' => ['rejillas' => [self::h(1, 0, 200, 600)], 'cables' => [1 => self::c(100, 50, 500, 60)]],
            'salida_cercana' => ['rejillas' => [self::h(1, 0, 200, 600)], 'cables' => [1 => self::c(60, 150, 480, 150, [
                'desde_rack' => ['x' => 20, 'y' => 100, 'w' => 100, 'h' => 100], 'hasta_rack' => ['x' => 400, 'y' => 100, 'w' => 100, 'h' => 100]])]],
            'dos_rejillas' => ['rejillas' => [self::h(1, 0, 200, 600), self::h(2, 0, 100, 600)], 'cables' => [1 => self::c(100, 50, 500, 60)]],
            'empate' => ['rejillas' => [self::h(7, 0, 100, 600), self::h(3, 0, 100, 600)], 'cables' => [1 => self::c(100, 50, 500, 60)]],
            'red' => ['rejillas' => [self::h(1, 0, 200, 300), self::v(2, 300, 200, 500)], 'cables' => [1 => self::c(100, 50, 320, 480)]],
            'carriles' => ['rejillas' => [self::h(1, 0, 200, 600)], 'cables' => [
                1 => self::c(100, 50, 500, 60), 2 => self::c(120, 50, 480, 60), 3 => self::c(140, 50, 460, 60)]],
            'sin_rejilla' => ['rejillas' => [], 'cables' => [1 => self::c(100, 50, 500, 60)]],
            'desconectadas' => ['rejillas' => [self::h(1, 0, 200, 100), self::h(2, 400, 500, 600)], 'cables' => [1 => self::c(50, 50, 500, 600)]],
            'vieja' => ['rejillas' => [['id' => 1, 'puntos' => [['x' => 0, 'y' => 200], ['x' => 300, 'y' => 200], ['x' => 300, 'y' => 400]]]], 'cables' => [1 => self::c(100, 50, 320, 420)]],
        ];
    }

    private function ruta(string $caso, int $cable = 1): array
    {
        $c = self::casos()[$caso];

        return R::lote($c['cables'], $c['rejillas'])[$cable];
    }

    public function test_sale_por_el_punto_mas_cercano_al_destino_y_no_por_el_primero_que_toca(): void
    {
        $r = $this->ruta('salida_cercana');
        // El rack destino (x 400..500) toca la rejilla en todo su borde inferior; el equipo está en x=480.
        $this->assertSame(['x' => 480, 'y' => 200], $r['punto_salida']);
        $this->assertSame(['x' => 60, 'y' => 200], $r['punto_entrada']);
        $this->assertFalse($r['pendiente']);
    }

    public function test_entre_dos_rejillas_gana_la_de_tramo_suelto_mas_corto_y_el_empate_es_estable(): void
    {
        $r = $this->ruta('dos_rejillas');
        $this->assertSame([2], $r['rejillas']);
        $this->assertSame(50 + 40, $r['suelto_ini_cm'] + $r['suelto_fin_cm']);
        $this->assertSame([3], $this->ruta('empate')['rejillas'], 'empate total: la de menor id');
    }

    public function test_red_de_dos_rejillas_que_se_tocan_con_vueltas_de_90_grados(): void
    {
        $r = $this->ruta('red');
        $this->assertSame([1, 2], $r['rejillas']);
        $this->assertSame([['x' => 100, 'y' => 50], ['x' => 100, 'y' => 200], ['x' => 300, 'y' => 200], ['x' => 300, 'y' => 480], ['x' => 320, 'y' => 480]], $r['puntos']);
        $this->assertTrue($this->ortogonal($r['puntos']));
    }

    public function test_cada_cable_lleva_su_carril_y_no_se_encima(): void
    {
        $c = self::casos()['carriles'];
        $rutas = R::lote($c['cables'], $c['rejillas']);
        $ys = [];
        foreach ($rutas as $r) {
            $this->assertTrue($this->ortogonal($r['puntos']));
            $ys[] = $r['puntos'][1]['y'];
        }
        $this->assertSame([200, 202, 198], $ys);
        $this->assertCount(3, array_unique($ys));
    }

    public function test_sin_rejilla_conectable_queda_pendiente_con_aviso(): void
    {
        foreach (['sin_rejilla'] as $caso) {
            $r = $this->ruta($caso);
            $this->assertTrue($r['pendiente'], $caso);
            $this->assertNotEmpty($r['aviso']);
            $this->assertSame([], $r['rejillas']);
            $this->assertNull($r['punto_entrada']);
            $this->assertGreaterThanOrEqual(2, count($r['puntos']));
        }
    }

    public function test_rejillas_sin_conexion_entre_si_usa_la_de_menos_tramo_suelto(): void
    {
        $r = $this->ruta('desconectadas');
        $this->assertSame([2], $r['rejillas']);
        $this->assertFalse($r['pendiente']);
    }

    public function test_longitud_y_cm_sueltos(): void
    {
        $r = $this->ruta('simple');
        $this->assertSame(690, $r['largo_cm']);
        $this->assertSame(150, $r['suelto_ini_cm']); // 150 de bajada (y 50→200)
        $this->assertSame(140, $r['suelto_fin_cm']);
        $this->assertSame(400, $r['largo_cm'] - $r['suelto_ini_cm'] - $r['suelto_fin_cm']); // lo que corre por la rejilla
        $this->assertSame(6, R::capacidad(12));
        $this->assertSame(600, R::largoCm(self::casos()['simple']['rejillas'][0]['tramos']));
    }

    public function test_la_rejilla_vieja_de_puntos_sigue_enrutando(): void
    {
        $r = $this->ruta('vieja');
        $this->assertSame([1], $r['rejillas']);
        $this->assertFalse($r['pendiente']);
    }

    private function ortogonal(array $p): bool
    {
        for ($i = 1; $i < count($p); $i++) {
            if ($p[$i]['x'] !== $p[$i - 1]['x'] && $p[$i]['y'] !== $p[$i - 1]['y']) {
                return false;
            }
        }

        return true;
    }
}
