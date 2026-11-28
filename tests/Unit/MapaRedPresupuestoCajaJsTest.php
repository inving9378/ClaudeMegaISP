<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** #1744 (Caja de servicio · S11-a) — corre helper/presupuestoCaja.js real con la fixture ficticia. */
class MapaRedPresupuestoCajaJsTest extends TestCase
{
    private function r(): array
    {
        $node = trim((string) shell_exec('command -v node 2>/dev/null'));
        if ($node === '') {
            $this->markTestSkipped('Node no está instalado.');
        }
        exec(escapeshellarg($node) . ' --no-warnings ' . escapeshellarg(__DIR__ . '/js/presupuestoCaja.harness.mjs') . ' '
            . escapeshellarg(dirname(__DIR__, 2)) . ' 2>&1', $lineas, $codigo);
        $salida = implode("\n", $lineas);
        $this->assertSame(0, $codigo, "El arnés falló:\n{$salida}");
        $datos = json_decode($salida, true);
        $this->assertIsArray($datos, "Salida inesperada:\n{$salida}");

        return $datos;
    }

    public function test_semaforo_con_bordes_inclusivos(): void
    {
        $this->assertSame(['verde', 'verde', 'verde', 'ambar', 'ambar', 'rojo', null], $this->r()['semaforos']);
    }

    public function test_formatos(): void
    {
        $this->assertSame(['0.30 dB', '-1.50 dBm', '+0.50 dB', '-0.50 dB', '—'], $this->r()['formatos']);
    }

    public function test_filas_del_calculo(): void
    {
        $f = $this->r()['filas'];
        $this->assertCount(6, $f);
        $this->assertSame('—', $f[0]['perdida']);
        $this->assertSame('Splitter 1:2', $f[4]['concepto']);
        $this->assertSame('Troncal (800 m)', $f[3]['concepto']);
        $this->assertSame('Puerto con conector sucio', $f[2]['motivo']);
        $this->assertTrue($f[5]['sin_dato']);
        $this->assertSame('Automático', $f[3]['origen']);
    }

    public function test_resumen_y_casos_sin_dato(): void
    {
        $r = $this->r();
        $this->assertSame(['-1.50 dBm', '-2.00 dBm', '-0.50 dB', 'verde'], [$r['resumen']['esperada'], $r['resumen']['declarada'], $r['resumen']['desviacion'], $r['resumen']['semaforo']['clave']]);
        $this->assertFalse($r['resumen_vacio']['exacta']);
        $this->assertSame('sin ruta', $r['resumen_vacio']['motivo']);
        $this->assertSame(['3.00 dBm · capturada', '2.00 dBm · de la OLT', 'Valor de catálogo'], $r['pon']);
    }

    public function test_validaciones_alertas_permisos_y_urls(): void
    {
        $r = $this->r();
        $this->assertNotNull($r['excepcion_sin_motivo']);
        $this->assertNull($r['excepcion_ok']);
        $this->assertSame([null], array_slice($r['declarada'], 0, 1));
        $this->assertNotNull($r['declarada'][1]);
        $this->assertNotNull($r['declarada'][2]);
        $this->assertSame('warning', $r['alertas'][0]['color']);
        $this->assertSame(['ver' => true, 'editar' => false, 'declarar' => false], $r['acciones']);
        $this->assertSame('/mapa-red/api/cajas/7/presupuesto', $r['urls'][0]);
        $this->assertSame('/mapa-red/api/presupuesto/puertos/5/excepcion', $r['urls'][4]);
    }
}
