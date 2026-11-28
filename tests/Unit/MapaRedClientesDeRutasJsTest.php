<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** #2152 — la capa Clientes con rutas encendidas: corre el helper JS real (helper/permitidoMapa.js). */
class MapaRedClientesDeRutasJsTest extends TestCase
{
    public function test_filtra_por_las_rutas_y_vuelve_a_la_vista_normal(): void
    {
        $node = trim((string) shell_exec('command -v node'));
        if ($node === '') {
            $this->markTestSkipped('node no está disponible');
        }
        exec(escapeshellarg($node).' '.escapeshellarg(__DIR__.'/js/clientesDeRutas.harness.mjs').' '.escapeshellarg(dirname(__DIR__, 2)).' 2>&1', $l, $c);
        $this->assertSame(0, $c, implode("\n", $l));
        $r = json_decode(end($l), true);

        $this->assertSame(['client-1', 'client-2'], $r['unaRuta']);
        $this->assertSame(['client-1', 'client-2', 'client-3'], $r['union']); // dos rutas: sin duplicados
        $this->assertSame([], $r['sinCampo']);
        $this->assertSame(['client-1', 'client-3'], $r['filtrado']);
        $this->assertSame(['client-1', 'client-3', 'client-9'], $r['elegido']);
        $this->assertSame(['client-1', 'client-3', 'client-9'], $r['interruptorApagado']);
        $this->assertSame(['client-1', 'client-3', 'client-9'], $r['sinRutas']);
        $this->assertSame([], $r['rutaSinClientes']);
        $this->assertSame([true, true, true, false, false], $r['filtra']);
        $this->assertTrue($r['porDefecto']);
        $this->assertSame([false, true], $r['recordado']);
        $this->assertTrue($r['sinAlmacen']);
    }
}
