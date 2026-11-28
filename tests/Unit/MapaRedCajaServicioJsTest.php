<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * #1697 (Caja de servicio · S2) — corre el helper JS real (helper/cajaServicio.js) con una fixture
 * ficticia: nomenclatura, pestañas, chip, estados de hilo y validación del contrato de vista.
 */
class MapaRedCajaServicioJsTest extends TestCase
{
    private function r(): array
    {
        $node = trim((string) shell_exec('command -v node 2>/dev/null'));
        if ($node === '') {
            $this->markTestSkipped('Node no está instalado.');
        }
        exec(escapeshellarg($node) . ' --no-warnings ' . escapeshellarg(__DIR__ . '/js/cajaServicio.harness.mjs') . ' '
            . escapeshellarg(dirname(__DIR__, 2)) . ' 2>&1', $lineas, $codigo);
        $salida = implode("\n", $lineas);
        $this->assertSame(0, $codigo, "El arnés de Node falló:\n{$salida}");
        $datos = json_decode($salida, true);
        $this->assertIsArray($datos, "Salida inesperada:\n{$salida}");

        return $datos;
    }

    public function test_nomenclatura_y_cascada(): void
    {
        $r = $this->r();
        $this->assertSame('D1Z25C2:3', $r['nomenclatura_simple']);
        $this->assertSame('D1Z25C2:6.1', $r['nomenclatura_cascada']);
        $this->assertSame('D1Z25C2', $r['nomenclatura_caja']);
    }

    public function test_titulo_pestanas_y_chip(): void
    {
        $r = $this->r();
        $this->assertSame('Configurar caja de segundo nivel · D1Z25C2', $r['titulo']);
        $this->assertSame(['Diagrama', 'Información', 'Zona y clientes', 'Charola 1', 'Charola 2'], $r['pestanas']);
        $this->assertSame('Caja: -3.0 dBm entrada', $r['chip']);
        $this->assertSame('Caja: entrada sin dato', $r['chip_sin_dato']);
    }

    public function test_estados_de_hilo_se_distinguen(): void
    {
        $r = $this->r();
        $this->assertSame(['De línea · 0 dB', 'Fusionado · 0.10 dB', 'Corte · sin continuidad'], $r['estados']);
    }

    public function test_contrato_valida_fixture_y_detecta_roto(): void
    {
        $r = $this->r();
        $this->assertSame([], $r['problemas_fixture']);
        $this->assertContains('Falta la sección «lecturas»', $r['problemas_roto']);
        $this->assertContains('Hilo 0: estado inválido «raro»', $r['problemas_roto']);
    }

    public function test_tipo_de_caja_desde_el_marcador(): void
    {
        $r = $this->r();
        $this->assertSame('empalme', $r['tipo_empalme']);
        $this->assertSame('segundo_nivel', $r['tipo_nivel2']);
        $this->assertSame('primer_nivel', $r['tipo_default']);
        $this->assertSame(['tipo_caja' => 'segundo_nivel', 'nivel' => 2], $r['data_tipo']);
    }
}
