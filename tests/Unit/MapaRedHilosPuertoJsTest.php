<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** #2158 — qué hilo está en qué puerto: corre el helper JS real. */
class MapaRedHilosPuertoJsTest extends TestCase
{
    public function test_cada_puerto_dice_su_cable_buffer_e_hilo_y_solo_lo_del_lienzo_se_desconecta(): void
    {
        $node = trim((string) shell_exec('command -v node 2>/dev/null'));
        if ($node === '') {
            $this->markTestSkipped('Node no está instalado.');
        }
        exec(escapeshellarg($node).' '.escapeshellarg(__DIR__.'/js/hilosPuerto.harness.mjs').' '.escapeshellarg(dirname(__DIR__, 2)).' 2>&1', $l, $c);
        $this->assertSame(0, $c, implode("\n", $l));
        $r = json_decode(end($l), true);

        $this->assertSame([11, 12], $r['puertos'], 'Lo conectado sin puerto registrado no marca ninguno');
        $this->assertSame('FO12 PRUEBA · buffer 1 · hilo 1', $r['texto']);
        $this->assertSame(['#2', '#4'], $r['colores']);
        $this->assertSame([102], $r['desconectables']);
        $this->assertSame([12], $r['delCable2']);
        $this->assertSame(0, $r['vacio']);
        // Las parejas hilo → puerto en orden y los puertos de «Ver dónde».
        $this->assertSame(['Buffer 1 · hilo 1 → puerto 01', 'Buffer 1 · hilo 2 → puerto 02'], $r['pares']);
        $this->assertSame([5, 6, 9], $r['donde']);
    }
}
