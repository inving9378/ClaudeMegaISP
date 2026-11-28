<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** #2063 — diagrama de fusiones de la caja de empalme: corre el helper JS real (helper/fusionesCaja.js). */
class MapaRedFusionesCajaJsTest extends TestCase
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
        exec(escapeshellarg($node).' '.escapeshellarg(__DIR__.'/js/fusionesCaja.harness.mjs').' '.escapeshellarg(dirname(__DIR__, 2)).' 2>&1', $l, $c);
        $this->assertSame(0, $c, implode("\n", $l));

        return self::$r = json_decode(end($l), true);
    }

    public function test_un_buffer_completo_tres_hilos_y_dos_buffers_sin_fusionar_sin_cruces(): void
    {
        // Una línea gruesa, tres delgadas y dos punteadas.
        $this->assertEquals(['buffer' => 1, 'hilo' => 3, 'libre' => 2], $this->r()['filas']);
        $this->assertTrue($this->r()['izquierda']);
        $this->assertTrue($this->r()['sinCruces']);
        $this->assertSame('Fusión · 0.1 dB', $this->r()['textoBuffer']);
        $this->assertSame([[3, 3], [4, 4]], $this->r()['libres']);
        $this->assertSame([69, 69], $this->r()['resumen']);
    }

    public function test_niveles_de_linea_al_abrir_cable_completo_paso_y_equipo(): void
    {
        $this->assertSame(24 + 3, $this->r()['abierto']['hilo']);
        $this->assertArrayNotHasKey('buffer', $this->r()['abierto']);
        $this->assertSame(['cable' => 1], $this->r()['completo']);
        $this->assertSame([['buffer' => 1, 'libre' => 3], true, 'pasa sin cortar'], $this->r()['paso']);
        $this->assertSame(1, $this->r()['equipo']['equipo']);
    }

    public function test_tres_modos_de_fusionar(): void
    {
        // Cable completo: salta los 27 ya fusionados; solo los buffers 3 y 4 entran completos.
        $this->assertSame(['pares' => 69, 'omitidos' => 0, 'completos' => 48], $this->r()['pCable']);
        $this->assertSame(['pares' => 24, 'destino' => [4]], $this->r()['pBuffer']);
        $this->assertSame([[3, 2, 4, 7]], $this->r()['pHilo']);
        $this->assertCount(2, array_filter($this->r()['errores']));
    }

    public function test_empalmes_del_modelo_de_la_caja_se_dibujan_sin_poderse_borrar_aqui(): void
    {
        $this->assertSame(1, $this->r()['nuevo']['hilo']);
        $this->assertSame([], $this->r()['nuevoSinIds']);
    }
}
