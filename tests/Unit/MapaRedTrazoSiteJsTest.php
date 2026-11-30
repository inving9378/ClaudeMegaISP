<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** #2218 — trazo encendido dentro del site, color por conector y líneas hilo → puerto de la bandeja (helpers JS reales). */
class MapaRedTrazoSiteJsTest extends TestCase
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
        exec(escapeshellarg($node).' '.escapeshellarg(__DIR__.'/js/trazoSite.harness.mjs').' '.escapeshellarg(dirname(__DIR__, 2)).' 2>&1', $l, $c);
        $this->assertSame(0, $c, implode("\n", $l));

        return self::$r = json_decode(end($l), true);
    }

    public function test_desde_un_puerto_trasero_o_de_la_olt_sale_el_mismo_trazo(): void
    {
        $this->assertSame([1, 11, 21], $this->r()['desdeAtras']);
        $this->assertSame([1, 11, 21], $this->r()['desdeOlt']);
    }

    public function test_no_cruza_equipos_activos_ni_conexiones_ocultas_o_de_cable(): void
    {
        $this->assertSame([12, 22], $this->r()['suelto']);
        $this->assertSame([2], $this->r()['hiloNoEsPuerto']);
    }

    public function test_color_y_texto_por_conector(): void
    {
        $this->assertSame(['#2e9e44', '#1e88e5', '#8a8f98', 'UPC', ''], $this->r()['colores']);
    }

    public function test_marca_donde_se_juntan_apc_y_upc(): void
    {
        $this->assertSame([true, true, false, false], $this->r()['mezcla']);
        $this->assertSame([['x' => 10, 'y' => 10], null], $this->r()['medio']);
    }

    public function test_una_linea_por_hilo_del_buffer_elegido_y_una_por_cada_otro_buffer(): void
    {
        [$hilo, $grupo] = $this->r()['lineas'];
        $this->assertCount(2, $this->r()['lineas']);
        $this->assertSame(['h101', [21], false], [$hilo['clave'], $hilo['puertos'], $hilo['agrupada']]);
        // Sale del renglón (recortado a la lista) y termina en el borde inferior del puerto.
        $this->assertSame('M500 400H404V119H110V116', $hilo['d']);
        $this->assertSame(['b2', [22, 12], true], [$grupo['clave'], $grupo['puertos'], $grupo['agrupada']]);
        $this->assertSame(2, substr_count($grupo['d'], 'M'));
    }
}
