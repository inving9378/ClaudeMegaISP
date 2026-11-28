<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** #1984 — pan infinito del lienzo del site: corre el helper JS real (helper/panLienzo.js). */
class MapaRedPanLienzoJsTest extends TestCase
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
        exec(escapeshellarg($node) . ' ' . escapeshellarg(__DIR__ . '/js/panLienzo.harness.mjs') . ' ' . escapeshellarg(dirname(__DIR__, 2)) . ' 2>&1', $l, $c);
        $this->assertSame(0, $c, implode("\n", $l));

        return self::$r = json_decode(end($l), true);
    }

    public function test_pan_a_distancias_grandes_sin_saltos(): void
    {
        $this->assertSame(['x' => 50000, 'y' => -50000], $this->r()['panLejos']);
        $this->assertSame(0, $this->r()['maxSalto']);
        $this->assertSame(['x' => -50000, 'y' => 50000], $this->r()['panVuelta']);
    }

    public function test_zoom_centrado_en_el_cursor(): void
    {
        [$a, $b] = $this->r()['zoomPunto'];
        $this->assertEqualsWithDelta($a['x'], $b['x'], 1e-9);
        $this->assertEqualsWithDelta($a['y'], $b['y'], 1e-9);
        [$a, $b] = $this->r()['zoomGrande'];
        $this->assertEqualsWithDelta($a['x'], $b['x'], 1e-6);
        $this->assertEqualsWithDelta($a['y'], $b['y'], 1e-6);
    }

    public function test_conversion_pantalla_a_lienzo_con_pan_y_zoom(): void
    {
        // rect.left = 100+40, top = 50+10; (340-140)/2, (260-60)/2
        $this->assertSame(['x' => 100, 'y' => 100], $this->r()['conversion']);
    }

    public function test_encuadrar_todo_desde_muy_lejos(): void
    {
        $e = $this->r()['encuadre'];
        $this->assertEqualsWithDelta(0.484, $e['zoom'], 1e-9);
        // centrado en la vista (10,20,1000x600): el contenido escalado queda con holgura igual a ambos lados
        $this->assertEqualsWithDelta($e['izq'] - 10, 1010 - $e['der'], 1e-6);
        $this->assertEqualsWithDelta($e['arr'] - 20, 620 - $e['aba'], 1e-6);
        $this->assertEqualsWithDelta(2000 * 0.484, $e['der'] - $e['izq'], 1e-6);
    }

    public function test_centrar_un_punto(): void
    {
        $this->assertEqualsWithDelta(510, $this->r()['centro'][0], 1e-6);
        $this->assertEqualsWithDelta(320, $this->r()['centro'][1], 1e-6);
    }

    public function test_encuadre_automatico_solo_si_ninguno_queda_en_vista(): void
    {
        $this->assertSame([true, false, true, true], $this->r()['encuadreAuto']);
    }

    public function test_encuadra_al_abrir_si_un_tubo_del_ducto_queda_fuera_aunque_haya_equipos_dentro(): void
    {
        $this->assertSame([true, false, false, true], $this->r()['encuadreDucto']);
    }

    public function test_con_el_lienzo_o_la_vista_en_cero_se_espera_a_encuadrar(): void
    {
        $this->assertSame([true, true, true, false], $this->r()['esperarLienzo']);
    }

    public function test_la_vista_empieza_bajo_el_encabezado_y_el_encuadre_no_queda_tapado(): void
    {
        $this->assertSame(['left' => 0, 'top' => 150, 'w' => 1000, 'h' => 650], $this->r()['vistaBajoBarra']);
        $this->assertGreaterThanOrEqual(150, $this->r()['encuadreBajoBarra']['arr']);
        $this->assertLessThanOrEqual(800, $this->r()['encuadreBajoBarra']['aba']);
    }
}
