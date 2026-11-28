<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** #2053 — el puntito del puerto enciende/apaga la ruta y su estado es el mismo en todos sus puertos. */
class MapaRedRutasEspejoJsTest extends TestCase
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
        exec(escapeshellarg($node) . ' ' . escapeshellarg(__DIR__ . '/js/rutasEspejo.harness.mjs') . ' ' . escapeshellarg(dirname(__DIR__, 2)) . ' 2>&1', $l, $c);
        $this->assertSame(0, $c, implode("\n", $l));

        return self::$r = json_decode(end($l), true);
    }

    public function test_encender_en_un_extremo_y_apagar_desde_el_otro(): void
    {
        $this->assertSame([true, true, true], $this->r()['desdeOlt']);
        $this->assertSame([[false, false, false], []], $this->r()['apagadoDesdeElOtro']);
        $this->assertSame([true, true, true], $this->r()['desdeOdf']);
    }

    public function test_un_intermedio_sale_encendido_y_apaga_la_ruta(): void
    {
        $this->assertSame([[false, false, false], []], $this->r()['apagadoDesdeIntermedio']);
    }

    public function test_hilo_zona_y_otras_listas_encienden_los_puntitos(): void
    {
        $this->assertSame([true, true, true], $this->r()['porHilo']);
        $this->assertSame([[false, false, false], []], $this->r()['hiloApagadoDesdePuerto']);
        $this->assertSame([true, true, true], $this->r()['porZona']);
        $this->assertSame([true, true, true], $this->r()['deOtraLista']);
        $this->assertSame([[false, false, false], []], $this->r()['otraListaApagada']);
    }

    public function test_una_consulta_por_ruta_y_ninguna_por_puerto(): void
    {
        $this->assertSame(0, $this->r()['consultasPorPintar']);
        $this->assertSame([[true, true, true], 1], $this->r()['reabrir']);
    }

    public function test_puerto_sin_ruta_avisa_y_el_tope_sigue_en_12(): void
    {
        $this->assertSame([false, [], 'Este puerto no lleva fibra a una OLT: no hay ruta que encender.'], $this->r()['sinRuta']);
        [$n, $extra, $aviso] = $this->r()['tope'];
        $this->assertSame([12, false], [$n, $extra]);
        $this->assertStringContainsString('hasta 12 rutas encendidas', $aviso);
    }

    public function test_bandera_de_intermedios_en_sus_dos_valores(): void
    {
        $this->assertTrue($this->r()['bandera']);
        $this->assertSame([1, 2, 3], $this->r()['conIntermedios']);
        $this->assertSame([1, 3], $this->r()['soloExtremos']);
        $this->assertSame([1, 3], $this->r()['soloExtremosHilo']);
        $this->assertSame([1, 2, 3], $this->r()['propioAunqueIntermedio']);
        $this->assertSame([['hilo-77'], [], ['olt-port-out-1']], $this->r()['duenas']);
    }

    public function test_el_doble_clic_no_dispara_el_clic_simple_y_el_teclado_activa(): void
    {
        $this->assertSame([0, 4], $this->r()['clicSimple']);
        $this->assertSame(1, $this->r()['dobleClic']);
        $this->assertSame(3, $this->r()['teclado']);
        $this->assertSame(['Doble clic para encender/apagar', 'Encender ruta de este puerto', 'Apagar ruta de este puerto'], $this->r()['textos']);
    }
}
