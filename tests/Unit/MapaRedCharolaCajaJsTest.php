<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** #1699 (Caja de servicio · S4) — corre helper/charolaCaja.js real con la fixture ficticia. */
class MapaRedCharolaCajaJsTest extends TestCase
{
    private function r(): array
    {
        $node = trim((string) shell_exec('command -v node 2>/dev/null'));
        if ($node === '') {
            $this->markTestSkipped('Node no está instalado.');
        }
        exec(escapeshellarg($node) . ' --no-warnings ' . escapeshellarg(__DIR__ . '/js/charolaCaja.harness.mjs') . ' '
            . escapeshellarg(dirname(__DIR__, 2)) . ' 2>&1', $lineas, $codigo);
        $salida = implode("\n", $lineas);
        $this->assertSame(0, $codigo, "El arnés de Node falló:\n{$salida}");
        $datos = json_decode($salida, true);
        $this->assertIsArray($datos, "Salida inesperada:\n{$salida}");

        return $datos;
    }

    public function test_barra_de_capacidad_y_perdidas(): void
    {
        $r = $this->r();
        $this->assertSame('1/12 fusiones', $r['resumen1']['texto']);
        $this->assertSame(0.1, $r['resumen1']['perdidaTotal']);
        $this->assertSame(1, $r['resumen1']['cortes']);
        $this->assertSame(24, $r['resumen2']['capacidad']);
        $this->assertSame(0, $r['resumen2']['fusiones']);
    }

    public function test_hilos_estados_y_reparto_de_buffer(): void
    {
        $r = $this->r();
        $this->assertSame([[11, 'de_linea', '0.00 dB'], [12, 'fusionado', '0.10 dB'], [13, 'corte', 'sin continuidad']], $r['hilos1']);
        $this->assertSame([[1, false], [2, true]], $r['buffer_repartido']);
        $this->assertSame([21], $r['splitters1']);
        $this->assertSame([41], $r['clientes1']);
    }

    public function test_cables_y_animacion(): void
    {
        $r = $this->r();
        $this->assertSame('M 0 0 C 50 0, 50 50, 100 50', $r['curva']);
        $this->assertSame([true, false, false], $r['anima']);
    }

    public function test_validaciones_de_asignar_y_fusionar(): void
    {
        $r = $this->r();
        $this->assertSame([], $r['asig_ok']);
        $this->assertSame(['La charola solo admite 12 hilos.'], $r['asig_llena']);
        $this->assertNotEmpty($r['asig_rango']);
        $this->assertSame([], $r['fusion_ok']);
        $this->assertSame(['La pérdida debe estar entre 0 y 5 dB.'], $r['fusion_perdida']);
        $this->assertNotEmpty($r['fusion_entrada']);
        $this->assertSame([], $r['fusion_corte_sin_perdida']);
    }

    public function test_lienzo_cables_burbujas_y_cortes(): void
    {
        $l = $this->r()['lienzo'];
        $this->assertSame([[11, 0, 0], [12, 1, 0], [13, 0, 1]], $l['cables']);
        $this->assertSame(1, $l['splitters']);
        $this->assertSame(1, $l['clientes']);
        $this->assertTrue($l['alto']);
        $this->assertSame(array_unique($l['ys']), $l['ys'], 'cada hilo tiene su propia fila');
    }

    public function test_urls_y_errores_del_servidor(): void
    {
        $r = $this->r();
        $this->assertSame(['/mapa-red/api/cajas/9001/charolas/1/fusiones', '/mapa-red/api/cajas/9001/charolas/1/fusiones/12'], $r['urls']);
        $this->assertSame('Capacidad excedida. Buffer repartido inválido.', $r['error422']);
        $this->assertSame('Sin permiso.', $r['errorMsg']);
    }
}
