<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * #1679 — mapeo hilo → puerto con desfase, llave y avisos del cable de entrada al ODF
 * (helper/entradasOdf.js). Corre el JS real con datos de ejemplo genéricos (ODF 6 × 12 en modo buffer).
 */
class MapaRedEntradasOdfJsTest extends TestCase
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
        exec(escapeshellarg($node) . ' ' . escapeshellarg(__DIR__ . '/js/entradasOdf.harness.mjs') . ' ' . escapeshellarg(dirname(__DIR__, 2)) . ' 2>&1', $lineas, $codigo);
        $salida = implode("\n", $lineas);
        $this->assertSame(0, $codigo, "El arnés de Node falló:\n{$salida}");

        return self::$r = json_decode($salida, true);
    }

    public function test_mapeo_hilo_a_puerto_con_desfase(): void
    {
        $this->assertSame(['primero' => 1, 'ultimo' => 48, 'filaDesde' => 1, 'filaHasta' => 4], $this->r()['rangoA']);
        $this->assertSame(['primero' => 49, 'ultimo' => 72, 'filaDesde' => 5, 'filaHasta' => 6], $this->r()['rangoB']);
        $this->assertSame('Troncal A · hilos 1-48 → B1–B4', $this->r()['etiquetaA']);
        $this->assertSame('Troncal B · hilos 1-24 → B5–B6', $this->r()['etiquetaB']);
        $this->assertSame('Troncal A · hilos 1-48 → filas 1–6', $this->r()['etiquetaSinBuffer']);
        $this->assertSame(24, $this->r()['nHilosB']);
        $this->assertSame(['hilo' => 1, 'puerto' => 49, 'fila' => 5, 'columna' => 1, 'color' => ['nombre' => 'c1']], $this->r()['hilo1']);
        $this->assertSame(13, $this->r()['hilo13']['puerto']);
        $this->assertSame(2, $this->r()['hilo13']['fila']);
        $this->assertSame([false, false, true], $this->r()['confirma']);
    }

    public function test_la_llave_cubre_exactamente_las_filas(): void
    {
        $this->assertSame(['filaDesde' => 1, 'filaHasta' => 4, 'y1' => 0, 'y2' => 78, 'yMedio' => 39], $this->r()['llaveA']);
        $this->assertSame(['filaDesde' => 5, 'filaHasta' => 6, 'y1' => 80, 'y2' => 118, 'yMedio' => 99], $this->r()['llaveB']);
        // Si pasa del equipo, se recorta a la última fila existente.
        $this->assertSame(6, $this->r()['llaveExcede']['filaDesde']);
        $this->assertSame([0, 1, -1], $this->r()['filaDe']);
        $this->assertSame('M0,100 H96 V39 H200', $this->r()['trazo']['d']);
        $this->assertSame('M200,39 H214', $this->r()['trazo']['dPunteado']);
    }

    public function test_avisos_rojo_y_ambar(): void
    {
        $this->assertSame([], $this->r()['avisosBase']);
        $this->assertSame(['ambar'], array_column($this->r()['avisosAmbar'], 'nivel'));
        $this->assertSame('choque', $this->r()['avisosChoque'][0]['tipo']);
        $this->assertSame('rojo', $this->r()['avisosChoque'][0]['nivel']);
        $this->assertStringContainsString('41–48', $this->r()['avisosChoque'][0]['texto']);
        $this->assertSame([['rojo', 'excede']], array_map(fn ($a) => [$a['nivel'], $a['tipo']], $this->r()['avisosExcede']));
    }

    /** #1894: buffer incompleto avisa en ámbar y troncal sin hilos en rojo; sin cable no avisa. */
    public function test_avisos_de_buffer_incompleto_y_sin_hilos(): void
    {
        $a = $this->r()['avisosEntrada'];
        $this->assertSame([], $a['ok']);
        $this->assertSame([['ambar', 'buffer_incompleto', 2]], array_map(fn ($x) => [$x['nivel'], $x['tipo'], $x['tubo']], $a['incompleto']));
        $this->assertStringContainsString('buffer 2: 1 de 12 hilos', $a['incompleto'][0]['texto']);
        $this->assertSame(['rojo'], array_column($a['sinHilos'], 'nivel'));
        $this->assertSame([], $a['sinCable']);
    }

    /** #1688: el plan guardado se normaliza sin inventar troncales. */
    public function test_troncales_de_plan_descarta_lo_invalido(): void
    {
        $plan = $this->r()['plan'];
        $this->assertCount(2, $plan);
        $this->assertSame(['id' => '7', 'etiqueta' => 'Entrada N', 'hilos' => 48, 'desfase' => 0, 'entrada_id' => 7], $plan[0]);
        $this->assertSame('X', $plan[1]['etiqueta']);
        $this->assertSame([0, 0, 0], $this->r()['planVacio']);
    }

    /** #1690 (E2c): el tinte solo toca los puertos de una troncal y atenúa los de la otra al resaltar. */
    public function test_tinte_de_puertos_por_troncal(): void
    {
        $t = $this->r()['tintes'];
        $this->assertCount(2, array_unique($t['colores']));
        $this->assertSame(['id' => 'A', 'color' => $t['colores'][0], 'atenuado' => false], $t['p1']);
        $this->assertSame('A', $t['p48']['id']);
        $this->assertSame(['id' => 'B', 'color' => $t['colores'][1], 'atenuado' => true], $t['p49']);
        $this->assertFalse($t['p72']['atenuado']);
        $this->assertNull($t['p73']);
        $this->assertNull($t['p0']);
        $this->assertSame([51, null], $t['cel']);
    }
}
