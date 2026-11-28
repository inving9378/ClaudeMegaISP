<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** #1700 (Caja de servicio · S5) — corre helper/splitterCaja.js real con la fixture ficticia de S2. */
class MapaRedSplitterCajaJsTest extends TestCase
{
    private function r(): array
    {
        $node = trim((string) shell_exec('command -v node 2>/dev/null'));
        if ($node === '') {
            $this->markTestSkipped('Node no está instalado.');
        }
        exec(escapeshellarg($node) . ' --no-warnings ' . escapeshellarg(__DIR__ . '/js/splitterCaja.harness.mjs') . ' '
            . escapeshellarg(dirname(__DIR__, 2)) . ' 2>&1', $lineas, $codigo);
        $salida = implode("\n", $lineas);
        $this->assertSame(0, $codigo, "El arnés de Node falló:\n{$salida}");
        $datos = json_decode($salida, true);
        $this->assertIsArray($datos, "Salida inesperada:\n{$salida}");

        return $datos;
    }

    public function test_filas_y_nomenclatura_de_cascada(): void
    {
        $r = $this->r();
        $this->assertSame([8, 0], $r['n_salidas']);
        $this->assertSame(8, $r['filas21']);
        $this->assertSame('libre,libre,libre,libre,libre,cascada,libre,libre', $r['estados21']);
        $this->assertSame('D1Z25C2:6.1', $r['codigo_cascada']);
        $this->assertSame('D1Z25C2:3', $r['codigo_simple']);
    }

    public function test_perdidas_se_suman_y_potencia_no_se_inventa(): void
    {
        $r = $this->r();
        $this->assertEquals(14.2, $r['acumulada22']);
        $this->assertEquals(-17.2, $r['potencia22']);
        $this->assertNull($r['potencia_sin_entrada']);
    }

    public function test_estado_y_rx_del_cliente(): void
    {
        $r = $this->r();
        $this->assertSame(['verde', 'ambar', 'ambar', 'gris', 'gris'],
            [$r['verde'], $r['ambar_offline'], $r['ambar_suspendido'], $r['gris_cortado'], $r['gris_vacio']]);
        $this->assertEquals(-1.9, $r['rx']['margen']);
        $this->assertTrue($r['rx_bajo']);
        $this->assertSame('Rx sin lectura', $r['rx_sin']);
        $this->assertSame(['clientes', 'manual'], $r['origen']);
        $this->assertTrue($r['lectura_hora']);
        $this->assertSame('Sin lectura', $r['sin_lectura']);
    }

    public function test_menu_por_salida_respeta_permisos(): void
    {
        $r = $this->r();
        $this->assertSame(['cliente', 'fusionar', 'cascada', 'reservar', 'ocultar_cable'], $r['menu_libre']);
        $this->assertSame(['cliente_editar', 'liberar', 'ocultar_cable'], $r['menu_cliente']);
        $this->assertSame(['reservar'], $r['menu_sin_permisos']);
        $this->assertSame('/mapa-red/api/cajas/9001/salidas/31/cascada', $r['url']);
    }
}
