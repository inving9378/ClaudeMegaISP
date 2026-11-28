<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * #2050 — «Configurar site» carga solo lo que se está viendo.
 * Corre el código real en Node (tests/Unit/js/cargaPerezosaSite.harness.mjs).
 */
class MapaRedCargaPerezosaSiteJsTest extends TestCase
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
        exec(escapeshellarg($node) . ' ' . escapeshellarg(__DIR__ . '/js/cargaPerezosaSite.harness.mjs') . ' ' . escapeshellarg(dirname(__DIR__, 2)) . ' 2>&1', $lineas, $codigo);
        $salida = implode("\n", $lineas);
        $this->assertSame(0, $codigo, "El arnés de Node falló:\n{$salida}");
        $r = json_decode($salida, true);
        $this->assertIsArray($r, $salida);

        return self::$r = $r;
    }

    public function test_abrir_en_informacion_no_pide_el_lienzo_y_entrar_lo_pide_una_vez(): void
    {
        $this->assertSame(['alAbrir' => 0, 'alEntrar' => 1, 'alVolver' => 1], $this->r()['info']);
        $this->assertSame(['alAbrir' => 1, 'alEntrar' => 1, 'alVolver' => 1], $this->r()['directo']);
    }

    public function test_las_lineas_se_piden_solo_al_pedirlas_y_los_odf_en_una_llamada(): void
    {
        $this->assertSame(
            ['antes' => 0, 'pedidos' => ['conexiones', 'entradas-odf'], 'plan' => 1, 'otrosDatos' => 1, 'cargando' => false],
            $this->r()['lineas']
        );
    }

    public function test_dos_pedidos_iguales_a_la_vez_comparten_una_llamada_y_una_escritura_la_olvida(): void
    {
        $this->assertSame(['juntas' => 1, 'despues' => 2, 'trasEscritura' => 4], $this->r()['compartidas']);
    }

    public function test_la_estructura_empaquetada_se_arma_igual_y_la_respuesta_normal_no_cambia(): void
    {
        $e = $this->r()['estructura'];
        $this->assertEquals([['type' => 'in', 'id' => 1, 'name' => '01'], ['type' => 'in', 'id' => 2, 'name' => '02']], $e['puertos']);
        $this->assertSame([], $e['hilos']);
        $this->assertSame(2, $e['conexiones']);
        $this->assertSame([['id' => 3]], $e['normal']);
    }
}
