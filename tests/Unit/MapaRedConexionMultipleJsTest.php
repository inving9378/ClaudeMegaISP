<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** #2367 — «Conectar varios hilos» de Banderas: corre el helper JS real (helper/conexionMultiple.js). */
class MapaRedConexionMultipleJsTest extends TestCase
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
        exec(escapeshellarg($node).' '.escapeshellarg(__DIR__.'/js/conexionMultiple.harness.mjs').' '.escapeshellarg(dirname(__DIR__, 2)).' 2>&1', $l, $c);
        $this->assertSame(0, $c, implode("\n", $l));

        return self::$r = json_decode(end($l), true);
    }

    public function test_buffer_completo_va_uno_a_uno_sin_desfase(): void
    {
        $this->assertEquals(['n' => 12, 'desfase' => 0, 'boton' => 'Conectar 12 hilos', 'uno' => true], $this->r()['completo']);
    }

    public function test_rango_con_desfase_empata_origen_con_destino_desplazado(): void
    {
        $d = $this->r()['desfase'];
        $this->assertSame(6, $d['n']);
        $this->assertSame([1, 7], $d['primero']);
        $this->assertSame([6, 12], $d['ultimo']);
        $this->assertSame(6, $d['desfase']);
        $this->assertSame([1000, 2006], $d['ids']);
    }

    public function test_rango_que_no_cabe_dice_cuanto_falta_y_el_boton_pide_revisar(): void
    {
        $n = $this->r()['noCabe'];
        $this->assertSame(3, $n['faltan']);
        $this->assertStringContainsString('faltan 3 hilos', $n['error']);
        $this->assertSame('Revisa el rango', $n['boton']);
    }

    public function test_hilos_ya_fusionados_se_omiten_y_no_se_pisan(): void
    {
        $o = $this->r()['omite'];
        $this->assertSame(2, $o['n']);
        $this->assertSame([[2, 2, 'ya está fusionado'], [4, 4, 'ya está fusionado']], $o['omitidos']);
        $this->assertStringContainsString('ya están fusionados', $this->r()['todoOcupado']);
    }

    public function test_validaciones_de_campos_y_cables(): void
    {
        $this->assertStringContainsString('Escribe el hilo inicial', $this->r()['vacioRango']);
        $this->assertStringContainsString('dos cables distintos', $this->r()['mismo']);
    }
}
