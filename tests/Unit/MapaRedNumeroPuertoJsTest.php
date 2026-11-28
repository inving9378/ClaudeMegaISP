<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * #2054 — el número del puerto nunca queda tapado (helper/numeroPuerto.js): número grande dentro del puerto, lejos
 * de la lámpara; el hilo termina en el borde y su punto y pestaña quedan debajo. Corre el JS real con Node.
 */
class MapaRedNumeroPuertoJsTest extends TestCase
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
        exec(escapeshellarg($node) . ' ' . escapeshellarg(__DIR__ . '/js/numeroPuerto.harness.mjs') . ' ' . escapeshellarg(dirname(__DIR__, 2)) . ' 2>&1', $lineas, $codigo);
        $salida = implode("\n", $lineas);
        $this->assertSame(0, $codigo, "El arnés de Node falló:\n{$salida}");

        return self::$r = json_decode($salida, true);
    }

    private function cruzan(array $a, array $b): bool
    {
        return $a['x'] < $b['x'] + $b['w'] && $a['x'] + $a['w'] > $b['x'] && $a['y'] < $b['y'] + $b['h'] && $a['y'] + $a['h'] > $b['y'];
    }

    public function test_el_numero_cabe_en_el_puerto_y_no_toca_la_lampara(): void
    {
        foreach ($this->r()['casos'] as $c) {
            $n = $c['numero']['caja'];
            $this->assertGreaterThanOrEqual(2, $n['x'], "{$c['nombre']}: se sale por la izquierda");
            $this->assertLessThanOrEqual($c['ancho'] - 2 + 0.01, $n['x'] + $n['w'], "{$c['nombre']}: se sale por la derecha");
            $this->assertGreaterThanOrEqual(2, $n['y'], "{$c['nombre']}: se sale por arriba");
            $this->assertLessThanOrEqual($c['alto'] - 2 + 0.01, $n['y'] + $n['h'], "{$c['nombre']}: se sale por abajo");
            $this->assertFalse($this->cruzan($n, $c['lampara']), "{$c['nombre']}: la lámpara tapa el número");
        }
    }

    public function test_el_numero_es_dominante_y_las_etiquetas_largas_se_ajustan_al_ancho(): void
    {
        $casos = array_column($this->r()['casos'], null, 'nombre');
        // En el puerto chico la lámpara obliga a bajar el número y la letra queda un poco menor.
        $this->assertGreaterThanOrEqual(0.5, $casos['odf_chico']['numero']['fuente'] / $casos['odf_chico']['alto']);
        foreach (['odf_grande', 'switch'] as $k) {
            $fraccion = $casos[$k]['numero']['fuente'] / $casos[$k]['alto'];
            $this->assertGreaterThanOrEqual(0.55, $fraccion, $k);
            $this->assertLessThanOrEqual(0.6, $fraccion, $k);
        }
        // «0/00» manda el ancho: casi lo llena sin salirse (con el dígito medido en negritas, ≈11.9 px en 36 px).
        $this->assertGreaterThanOrEqual(11.5, $casos['olt']['numero']['fuente']);
        $this->assertGreaterThan(0.75 * 36, $casos['olt']['numero']['caja']['w']);
    }

    public function test_el_hilo_su_punto_y_la_pestana_quedan_fuera_del_numero(): void
    {
        foreach ($this->r()['casos'] as $c) {
            $n = $c['numero']['caja'];
            $p = $c['pestana'];
            $this->assertEqualsWithDelta($c['alto'], $p['y'], 0.01, "{$c['nombre']}: la pestaña cuelga del borde inferior");
            $this->assertEqualsWithDelta($c['ancho'] / 2, $p['x'], 0.01, "{$c['nombre']}: centrada");
            $this->assertGreaterThan($c['alto'], $c['punto']['y'], "{$c['nombre']}: el punto queda debajo del borde");
            $this->assertGreaterThanOrEqual($c['alto'], $c['punto']['y'] - 4.5 - 0.01, "{$c['nombre']}: el punto no entra al puerto");
            $this->assertFalse($this->cruzan($n, ['x' => $p['x'] - $p['ancho'] / 2, 'y' => $p['y'], 'w' => $p['ancho'], 'h' => $p['alto']]), $c['nombre']);
            // La pestaña tampoco alcanza el número del puerto de la fila de abajo.
            $this->assertLessThanOrEqual($c['vecinoArriba'] + 0.01, $p['y'] + $p['alto'], "{$c['nombre']}: pisa el número de abajo");
            foreach ($c['llegadas'] as $l) {
                $dentro = $l['x'] > $n['x'] && $l['x'] < $n['x'] + $n['w'] && $l['y'] > $n['y'] && $l['y'] < $n['y'] + $n['h'];
                $this->assertFalse($dentro, "{$c['nombre']}: la llegada por {$l['lado']} cae sobre el número");
            }
        }
    }

    public function test_la_pestana_mide_12_por_16_en_el_puerto_grande_y_se_reduce_en_el_chico(): void
    {
        $casos = array_column($this->r()['casos'], null, 'nombre');
        $this->assertEquals([12, 16], [$casos['odf_grande']['pestana']['ancho'], $casos['odf_grande']['pestana']['alto']]);
        $this->assertLessThan(12, $casos['odf_chico']['pestana']['alto']);
        $this->assertLessThan(9, $casos['odf_chico']['pestana']['ancho']);
        $this->assertStringStartsWith('M16,44 L28,44', $casos['odf_grande']['trazo']);
    }

    public function test_llegando_por_cualquier_lado_termina_en_ese_borde(): void
    {
        $d = $this->r()['desde'];
        $this->assertEquals(['x' => 100, 'y' => 115], $d['abajo']);
        $this->assertEquals(['x' => 100, 'y' => 85], $d['arriba']);
        $this->assertEquals(['x' => 82, 'y' => 100], $d['izq']);
        $this->assertEquals(['x' => 118, 'y' => 100], $d['der']);
        $this->assertNotEquals(['x' => 100, 'y' => 100], $d['mismo']);
    }
}
