<?php

namespace Tests\Unit;

use App\Modules\Addons\MapaRed\Support\TipoConector;
use PHPUnit\Framework\TestCase;

/** #2220 — tipo de conector APC/UPC: la regla PHP y su gemela JS (helper/tipoConector.js) deben leer lo mismo. */
class MapaRedTipoConectorTest extends TestCase
{
    /** [conector_tipo, tipo de equipo, tipo de puerto, transfer, nombre] => esperado */
    private const CASOS = [
        [[null, 'odf', 'in', null, '01'], 'apc'],
        [['sc_apc', 'organizer', 'out', null, '01'], 'apc'],
        [['sc_upc', 'splitter', 'out', null, '01'], 'upc'],
        [['lc_upc', 'olt', 'in', null, 'UPLINK 01'], 'upc'],
        [[null, 'olt', 'out', null, '00'], 'apc'],
        [[null, 'olt', 'console', null, '01'], null],
        [['lc_upc', 'switch', 'in', null, 'ETH 01'], null],
        [[null, 'switch', 'in', 10, '01'], 'apc'],
        [['lc_upc', 'router', 'in', null, 'SFP 01'], 'upc'],
        [[null, 'router', 'in', null, '01'], null],
    ];

    public function test_lectura_del_tipo_en_php(): void
    {
        foreach (self::CASOS as $i => [$args, $esperado]) {
            $this->assertSame($esperado, TipoConector::pulido(...$args), "caso $i");
        }
    }

    public function test_el_helper_js_lee_igual(): void
    {
        $node = trim((string) shell_exec('command -v node 2>/dev/null'));
        if ($node === '') {
            $this->markTestSkipped('Node no está instalado.');
        }
        $casos = json_encode(array_column(self::CASOS, 0));
        exec(implode(' ', array_map('escapeshellarg', [$node, __DIR__ . '/js/tipoConector.harness.mjs', dirname(__DIR__, 2), $casos])) . ' 2>&1', $l, $c);
        $this->assertSame(0, $c, implode("\n", $l));
        $r = json_decode(end($l), true);

        $this->assertSame(array_column(self::CASOS, 1), $r['pulidos']);
        $this->assertSame(['apc', 'upc', 'mixto', null], $r['equipos']);
    }
}
