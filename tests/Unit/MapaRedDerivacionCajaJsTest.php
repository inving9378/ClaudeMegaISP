<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** #2058 — lógica de la Derivación (equipos del lienzo, tira de drops, confirmación, hilos y potencia): corre el helper JS real. */
class MapaRedDerivacionCajaJsTest extends TestCase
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
        exec(escapeshellarg($node) . ' ' . escapeshellarg(__DIR__ . '/js/derivacionCaja.harness.mjs') . ' ' . escapeshellarg(dirname(__DIR__, 2)) . ' 2>&1', $l, $c);
        $this->assertSame(0, $c, implode("\n", $l));

        return self::$r = json_decode(end($l), true);
    }

    public function test_derivacion_muestra_todos_los_equipos_sin_repetir_el_splitter_nuevo(): void
    {
        $this->assertSame([51, 52, 53], $this->r()['derivacion']);
        $this->assertSame([51, 52], $this->r()['charola']);
        $this->assertSame([], $this->r()['sinCharola']);
        $this->assertSame([true, false, false], $this->r()['vacia']);
    }

    public function test_tira_de_drops_solo_ocupados_y_confirmacion_al_eliminar(): void
    {
        $this->assertSame([300, 302], $this->r()['drops']);
        $this->assertTrue($this->r()['tiraSoloOcupados']);
        $this->assertTrue($this->r()['tiraConfirma']);
        $this->assertTrue($this->r()['tarjetaConfirma']);
        $this->assertSame('¿Seguro que deseas eliminar este cliente de la salida drop?', $this->r()['confirma']);
    }

    public function test_que_hace_cada_hilo_y_con_que_esta_fusionado_cada_cliente(): void
    {
        $this->assertSame(['Fusionado a Splitter Caja A · IN', 'Pasa de largo a E2', 'Cortado', 'Libre (sin fusión)'], $this->r()['hilos']);
        $this->assertSame(['Fusionado a Splitter Caja A · salida 01', null, null], $this->r()['fusion']);
    }

    public function test_solo_se_reacomoda_lo_encimado_en_la_esquina_y_el_lienzo_mide_lo_dibujado(): void
    {
        $this->assertSame(['splitter', 'cliente'], $this->r()['encimadas']);
        $this->assertSame([], $this->r()['sueltas']);
        $this->assertSame([360, 600], $this->r()['altos']);
    }

    public function test_potencia_sin_medicion_sale_sin_dato(): void
    {
        $this->assertSame(['sin dato', 'sin dato', '-19.5 dBm'], $this->r()['potencia']);
    }
}
