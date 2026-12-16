<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** #1401 — reglas puras del acercamiento (helper/acercamiento.js), ejecutadas con Node real. */
class MapaRedAcercamientoJsTest extends TestCase
{
    public function test_helpers(): void
    {
        $node = trim((string) shell_exec('command -v node 2>/dev/null'));
        if ($node === '') {
            $this->markTestSkipped('Node no está instalado.');
        }
        $js = <<<'JS'
import * as h from 'file://__R__/resources/js/components/module/mapared/helper/acercamiento.js';
const z = h.zoomEnPunto({zoom:1,x:0,y:0}, 2, 100, 50);
const largos = h.conLargoDeTrazo({escala_trazo_m_px:0.01, material:{metros:3}, conexiones:[
 {id:1,largo_m:null,holgura_m:1}, {id:2,largo_m:3,largo_manual_m:3,holgura_m:1}, {id:3,largo_m:null,holgura_m:1}]}, new Map([[1,500],[2,500]]));
const sinEscala = {escala_trazo_m_px:null, conexiones:[{id:1,largo_m:2.5}]};
console.log(JSON.stringify({
 largos: largos.conexiones.map((c)=>c.largo_m), metrosTrazo: largos.material.metros, igual: h.conLargoDeTrazo(sinEscala, new Map([[1,500]])) === sinEscala,
 apc: h.colorConector('SC/APC'), upc: h.colorConector('lc/upc'),
 lc: h.formaConector('LC/APC'), sc: h.formaConector('SC/UPC'),
 z, max: h.limitarZoom(99), min: h.limitarZoom(0.01),
 sig: h.vecino([{id:1},{id:2}],1,1), fin: h.vecino([{id:1},{id:2}],2,1),
 mat: h.materialDe([{conector:'SC/APC',largo_m:2},{conector:'SC/APC',largo_m:1.5},{}]),
}));
JS;
        $f = tempnam(sys_get_temp_dir(), 'acj') . '.mjs';
        file_put_contents($f, str_replace('__R__', dirname(__DIR__, 2), $js));
        $out = shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($f) . ' 2>/dev/null');
        @unlink($f);
        $r = json_decode((string) $out, true);
        $this->assertIsArray($r, (string) $out);
        // #3062: Atrás usa los mismos colores que la placa frontal (COLOR_CONECTOR de placaRack.js).
        $this->assertSame('#639922', $r['apc']);
        $this->assertSame('#1E88E5', $r['upc']);
        $this->assertSame(14, $r['lc']['w']);
        $this->assertSame(22, $r['sc']['w']);
        $this->assertEquals(['zoom' => 2, 'x' => -100, 'y' => -50], $r['z']);
        $this->assertSame(8, $r['max']);
        $this->assertSame(0.25, $r['min']);
        $this->assertSame(2, $r['sig']['id']);
        $this->assertNull($r['fin']);
        $this->assertEquals(['SC/APC' => 2, 'Sin conector' => 1], $r['mat']['porConector']);
        $this->assertEquals(3.5, $r['mat']['metros']);
        // #2044: sin rejillas, trazo × escala + holgura; el manual manda y sin trazo queda sin largo.
        $this->assertEquals([6, 3, null], $r['largos']);
        $this->assertEquals(9, $r['metrosTrazo']);
        $this->assertTrue($r['igual']);
    }
}
