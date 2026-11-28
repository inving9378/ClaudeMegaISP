<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** #1701 (Caja de servicio · S6) — corre helper/planoCaja.js real con la fixture ficticia. */
class MapaRedPlanoCajaJsTest extends TestCase
{
    private function r(): array
    {
        $node = trim((string) shell_exec('command -v node 2>/dev/null'));
        if ($node === '') {
            $this->markTestSkipped('Node no está instalado.');
        }
        exec(escapeshellarg($node) . ' --no-warnings ' . escapeshellarg(__DIR__ . '/js/planoCaja.harness.mjs') . ' '
            . escapeshellarg(dirname(__DIR__, 2)) . ' 2>&1', $lineas, $codigo);
        $salida = implode("\n", $lineas);
        $this->assertSame(0, $codigo, "El arnés de Node falló:\n{$salida}");
        $datos = json_decode($salida, true);
        $this->assertIsArray($datos, "Salida inesperada:\n{$salida}");

        return $datos;
    }

    public function test_titulo_y_linea_de_resumen(): void
    {
        $r = $this->r();
        $this->assertSame('Plano de caja · D1Z25C2 · segundo nivel', $r['titulo']);
        $linea = $r['textos_c1'][1];
        $this->assertStringContainsString('3 fusiones / 12 de capacidad', $linea);
        $this->assertStringContainsString('pérdida total 14.30 dB', $linea);
        $this->assertStringContainsString('entrada -3.0 dBm', $linea);
        $this->assertStringContainsString('lectura 18/11 10:00', $linea);
        $this->assertContains('Generado 18/11/2026 21:05', $r['textos_c1']);
    }

    public function test_los_tres_estados_de_hilo_se_distinguen(): void
    {
        $r = $this->r();
        $this->assertContains('de línea · 0 dB · no se abre', $r['textos_c1']);
        $this->assertContains('sin continuidad', $r['textos_c1']);
        $this->assertContains('manga-12', $r['ids_c1']);
        $this->assertContains('corte-13', $r['ids_c1']);
        $this->assertNotContains('manga-11', $r['ids_c1']);
    }

    public function test_splitter_puertos_cliente_y_cascada(): void
    {
        $r = $this->r();
        $this->assertContains('PLC 1:8', $r['textos_c1']);
        $this->assertContains('cascada → PLC 1:2 (abajo)', $r['textos_c1']);
        $this->assertContains('D1Z25C2:6.1 · Cliente Ficticio Uno · activo · ONU online · Rx -21.4 dBm (18/11 10:00)', $r['textos_c1']);
        $this->assertContains('libre', $r['textos_c1']);
        $this->assertSame(8, $r['puertos_1_8']);
        $this->assertCount(8, array_filter($r['ids_c1'], fn ($i) => str_starts_with($i, 'puerto-21-')));
    }

    public function test_presupuesto_solo_con_permiso_y_semaforo(): void
    {
        $r = $this->r();
        $this->assertTrue($r['pres_off_igual']);
        $this->assertTrue($r['pres_alto_mayor']);
        $this->assertContains('presupuesto-semaforo', $r['pres_ids']);
        $this->assertContains('presupuesto-tramo-2', $r['pres_ids']);
        $this->assertSame(['verde', 'ambar', 'rojo', 'sin_dato'], $r['sem']);
        $this->assertStringContainsString('desviación -3.5 dB (desviación alta)', implode('|', $r['pres_textos']));
    }

    public function test_svg_valido_y_charola_sin_hilos(): void
    {
        $r = $this->r();
        $this->assertStringStartsWith('<svg xmlns', $r['svg_inicio']);
        $this->assertTrue($r['svg_cierra']);
        $this->assertTrue($r['svg_con_texto']);
        $this->assertTrue($r['alto_positivo']);
        $this->assertSame([11, 12, 13], $r['hilos_c1']);
        $this->assertSame([], $r['hilos_c2']);
        $this->assertContains('Esta charola no tiene splitters.', $r['textos_c2']);
    }
}
