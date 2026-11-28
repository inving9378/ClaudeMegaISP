<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** #1432 — trazo por pasillos (composables/ruteoOrtogonal.js), ejecutado con Node real. */
class RuteoPasillosJsTest extends TestCase
{
    public function test_cables_ortogonales_y_por_los_pasillos(): void
    {
        $node = trim((string) shell_exec('command -v node 2>/dev/null'));
        if ($node === '') {
            $this->markTestSkipped('Node no está instalado.');
        }
        $js = <<<'JS'
import { rutearPorPasillos } from 'file://__R__/resources/js/composables/ruteoOrtogonal.js';
const racks = [{left:0,right:200,top:20},{left:280,right:480,top:20},{left:560,right:760,top:20}];
const items = [
 {id:'a', ax:100, ay:100, bx:350, by:150, ra:0, rb:1},   // adyacentes
 {id:'b', ax:100, ay:100, bx:650, by:180, ra:0, rb:2},   // por arriba
 {id:'c', ax:60,  ay:100, bx:140, by:300, ra:0, rb:0},   // mismo rack
 {id:'d', ax:100, ay:100, bx:350, by:150, ra:0, rb:1, sa:70, sb:120},   // #1596: anclado al centro del puerto
 {id:'e', ax:100, ay:100, bx:350, by:150, ra:0, rb:1, sa:70, sb:120, va:{x:120, y:85}, vb:{x:370, y:135}},   // #1596: sale por el hueco entre columnas
];
console.log(JSON.stringify(rutearPorPasillos(items, racks)));
JS;
        $f = tempnam(sys_get_temp_dir(), 'rpj') . '.mjs';
        file_put_contents($f, str_replace('__R__', dirname(__DIR__, 2), $js));
        $out = shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($f) . ' 2>/dev/null');
        @unlink($f);
        $r = json_decode((string) $out, true);
        $this->assertIsArray($r, (string) $out);
        $racks = [[0, 200], [280, 480], [560, 760]];
        foreach ($r as $id => $t) {
            if ($id === 'e') {
                continue; // baja por el hueco de su placa (dentro del rack), se revisa aparte abajo
            }
            $p = $t['pts'];
            for ($i = 1; $i < count($p); $i++) {
                $this->assertTrue($p[$i]['x'] === $p[$i - 1]['x'] || $p[$i]['y'] === $p[$i - 1]['y'], "$id: tramo no ortogonal");
                // los tramos verticales intermedios (no los de entrada/salida del puerto) van por pasillo, no por un rack
                if ($i > 1 && $i < count($p) - 1 && $p[$i]['x'] === $p[$i - 1]['x']) {
                    foreach ($racks as [$l, $rr]) {
                        $this->assertFalse($p[$i]['x'] > $l && $p[$i]['x'] < $rr, "$id: baja por dentro de un rack");
                    }
                }
            }
            // sale por debajo del puerto y entra por debajo del puerto
            $this->assertGreaterThan($p[0]['y'], $p[1]['y']);
            $this->assertGreaterThan($p[count($p) - 1]['y'], $p[count($p) - 2]['y']);
        }
        // el no adyacente sube por encima de los racks (top 20)
        $this->assertLessThan(20, min(array_column($r['b']['pts'], 'y')));
        // #1596: con el centro del puerto (sa/sb) la línea empieza y termina sobre el puerto, no debajo
        $d = $r['d']['pts'];
        $this->assertSame(['x' => 100, 'y' => 70], $d[0]);
        $this->assertSame(['x' => 350, 'y' => 120], $d[count($d) - 1]);
        // #1607 con va/vb: centro del puerto → hueco bajo su fila → corre por ese hueco al pasillo (sin bajar
        // a un canal del fondo que pasaba encima de la última fila); todo ortogonal
        $e = $r['e']['pts'];
        $this->assertSame([['x' => 100, 'y' => 70], ['x' => 100, 'y' => 85]], array_slice($e, 0, 2));
        $this->assertSame(85, $e[2]['y']);
        $this->assertSame(135, $e[count($e) - 3]['y']);
        $this->assertSame([['x' => 350, 'y' => 135], ['x' => 350, 'y' => 120]], array_slice($e, -2));
        for ($i = 1; $i < count($e); $i++) {
            $this->assertTrue($e[$i]['x'] === $e[$i - 1]['x'] || $e[$i]['y'] === $e[$i - 1]['y'], 'e: tramo no ortogonal');
        }
        // #2044: `largo` es la suma de sus tramos (todos ortogonales)
        $suma = 0;
        for ($i = 1; $i < count($e); $i++) {
            $suma += abs($e[$i]['x'] - $e[$i - 1]['x']) + abs($e[$i]['y'] - $e[$i - 1]['y']);
        }
        $this->assertEqualsWithDelta($suma, $r['e']['largo'], 0.001);
        // sin sa/sb sigue igual que antes (sale del punto bajo el puerto)
        $this->assertSame(['x' => 100, 'y' => 100], $r['a']['pts'][0]);
    }
}
