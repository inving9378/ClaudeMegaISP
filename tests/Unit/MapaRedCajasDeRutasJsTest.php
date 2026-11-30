<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** #2312 — NAPs y Mufas con rutas encendidas: corre el helper JS real (helper/permitidoMapa.js). */
class MapaRedCajasDeRutasJsTest extends TestCase
{
    public function test_solo_las_cajas_de_la_ruta_y_lo_elegido(): void
    {
        $node = trim((string) shell_exec('command -v node'));
        if ($node === '') {
            $this->markTestSkipped('node no está disponible');
        }
        exec(escapeshellarg($node).' '.escapeshellarg(__DIR__.'/js/cajasDeRutas.harness.mjs').' '.escapeshellarg(dirname(__DIR__, 2)).' 2>&1', $l, $c);
        $this->assertSame(0, $c, implode("\n", $l));
        $r = json_decode(end($l), true);

        // troncal y site nunca los filtra este interruptor
        $this->assertSame(['layer-1', 'layer-3', 'client-1', 'layer-9', 'layer-8'], $r['conRuta']);
        $this->assertSame(['layer-1', 'layer-2', 'layer-3', 'client-1', 'client-2', 'layer-9', 'layer-8'], $r['elegidos']);
        $this->assertSame(8, $r['apagado']);
        $this->assertSame(8, $r['sinRutas']);
        // mientras se calcula, las cajas esperan (mismo criterio que Clientes); lo demás sigue
        $this->assertSame(['client-1', 'client-2', 'layer-9', 'layer-8'], $r['cargando']);
        $this->assertSame(['layer-2', 'layer-4', 'client-2'], $r['conRutasAcumula']);
        $this->assertSame(['layer-4'], $r['sinRutasUltimo']);
        $this->assertSame([], $r['ignora']);
        $this->assertTrue($r['sinCambio']);
    }
}
