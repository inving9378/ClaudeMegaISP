<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** #1698 (Caja de servicio · S3) — corre helper/cajaInformacion.js real con la fixture ficticia de S2. */
class MapaRedCajaInformacionJsTest extends TestCase
{
    private function r(): array
    {
        $node = trim((string) shell_exec('command -v node 2>/dev/null'));
        if ($node === '') {
            $this->markTestSkipped('Node no está instalado.');
        }
        exec(escapeshellarg($node) . ' --no-warnings ' . escapeshellarg(__DIR__ . '/js/cajaInformacion.harness.mjs') . ' '
            . escapeshellarg(dirname(__DIR__, 2)) . ' 2>&1', $lineas, $codigo);
        $salida = implode("\n", $lineas);
        $this->assertSame(0, $codigo, "El arnés falló:\n{$salida}");
        $datos = json_decode($salida, true);
        $this->assertIsArray($datos, "Salida inesperada:\n{$salida}");

        return $datos;
    }

    public function test_ficha_y_distancias(): void
    {
        $r = $this->r();
        $this->assertSame('D1Z25C2', $r['ficha'][1]);
        $this->assertSame('D1 · Z25', $r['ficha'][2]);
        $this->assertSame('—', $r['ficha'][4]);
        $this->assertSame(['850 m', '1.50 km', '—'], $r['distancias']);
    }

    public function test_barras_de_hilos_por_troncal(): void
    {
        $b = $this->r()['barras'][0];
        $this->assertSame([1, 1, 0, 1, 3], [$b['de_linea'], $b['fusionados'], $b['a_splitter'], $b['cortes'], $b['total']]);
    }

    public function test_resumen_de_charolas_y_aviso(): void
    {
        $r = $this->r();
        $this->assertSame(1, $r['charolas']['filas'][0]['usadas']);
        $this->assertNull($r['charolas']['aviso']);
        $this->assertStringContainsString('sin charola', $r['charolas_sin']);
    }
}
