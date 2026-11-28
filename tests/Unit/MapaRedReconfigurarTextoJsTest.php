<?php

namespace Tests\Unit;

use App\Modules\Addons\MapaRed\Services\ReconfigurarDisposicionService;
use PHPUnit\Framework\TestCase;

/**
 * #1692 — el diálogo «Reconfigurar disposición» muestra frases de usuario, no nombres de clave. Corre el helper
 * real (helper/reconfigurarTexto.js) en Node y comprueba que traduce cada clave que propone el servicio de S2.
 */
class MapaRedReconfigurarTextoJsTest extends TestCase
{
    private function r(): array
    {
        $node = trim((string) shell_exec('command -v node 2>/dev/null'));
        if ($node === '') {
            $this->markTestSkipped('Node no está instalado.');
        }
        exec(escapeshellarg($node).' '.escapeshellarg(__DIR__.'/js/reconfigurarTexto.harness.mjs').' '.escapeshellarg(dirname(__DIR__, 2)).' 2>/dev/null', $l, $c);
        $s = implode("\n", $l);
        $this->assertSame(0, $c, "El arnés de Node falló:\n{$s}");
        $d = json_decode($s, true);
        $this->assertIsArray($d, $s);

        return $d;
    }

    public function test_odf_en_lenguaje_de_usuario(): void
    {
        $this->assertSame([
            'Dibujar con la cuadrícula 12 × 8',
            'Un buffer por fila (12 fibras)',
            'Colores de hilo TIA-598',
            'Repetir los colores de fibra abajo',
        ], $this->r()['odf']);
        $this->assertSame(['Usar 4 filas'], $this->r()['odf_solo_filas']);
    }

    public function test_switch_y_casos_borde(): void
    {
        $r = $this->r();
        $this->assertSame(['Puertos en 2 filas · impares arriba · Puerto 1 a la izquierda'], $r['switch_2f']);
        $this->assertSame('Puertos en 1 fila · Puerto 1 a la derecha', $r['switch_der']);
        $this->assertSame(['La primera tarjeta de la OLT será la 0', 'Primera tarjeta marcada como supuesta (falta confirmarla en sitio)'], $r['olt_cero']);
        $this->assertSame([], $r['desconocida']);
        $this->assertSame([], $r['vacio']);
    }

    public function test_cubre_todas_las_claves_del_servicio(): void
    {
        $js = file_get_contents(dirname(__DIR__, 2).'/resources/js/components/module/mapared/helper/reconfigurarTexto.js');
        foreach (ReconfigurarDisposicionService::CLAVES as $k) {
            $this->assertStringContainsString($k === 'cuadricula' ? '"cuadricula"' : "\"$k\"", $js, "El helper no traduce la clave {$k}");
        }
    }
}
