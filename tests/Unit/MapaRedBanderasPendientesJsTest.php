<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** #2318 — «Banderas» cerrada: hilos sin fusionar por cable y buffers a medias (corre los helpers JS reales). */
class MapaRedBanderasPendientesJsTest extends TestCase
{
    public function test_libres_por_cable_y_por_buffer_con_la_marca_de_a_medias(): void
    {
        $node = trim((string) shell_exec('command -v node 2>/dev/null'));
        if ($node === '') {
            $this->markTestSkipped('Node no está instalado.');
        }
        exec(escapeshellarg($node).' '.escapeshellarg(__DIR__.'/js/banderasPendientes.harness.mjs').' '.escapeshellarg(dirname(__DIR__, 2)).' 2>&1', $l, $c);
        $this->assertSame(0, $c, implode("\n", $l));
        $r = json_decode(end($l), true);

        // [buffer, libres, hilos, a medias]. Un hilo que va a un equipo no cuenta como libre; el buffer lleno no sale.
        $this->assertSame([
            ['libres' => 12, 'buffers' => [['3', 12, 12, false]]],
            ['libres' => 13, 'buffers' => [['1', 1, 12, true], ['3', 12, 12, false]]],
        ], $r['conUniones']);
        $this->assertSame([36, 36], array_column($r['vacia'], 'libres'));
        $this->assertSame(['libres' => 0, 'buffers' => []], $r['sinCable']);
    }
}
