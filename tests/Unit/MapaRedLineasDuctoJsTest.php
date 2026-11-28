<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** #2067 — trazo ducto → puerto trasero y cara de los puertos: corre los helpers JS reales. */
class MapaRedLineasDuctoJsTest extends TestCase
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
        exec(escapeshellarg($node).' '.escapeshellarg(__DIR__.'/js/lineasDucto.harness.mjs').' '.escapeshellarg(dirname(__DIR__, 2)).' 2>&1', $l, $c);
        $this->assertSame(0, $c, implode("\n", $l));

        return self::$r = json_decode(end($l), true);
    }

    public function test_cada_tramo_es_ortogonal_sale_del_ducto_y_llega_al_borde_inferior_del_puerto(): void
    {
        $l = collect($this->r()['lineas'])->keyBy('clave');
        foreach ($l as $x) {
            $this->assertTrue($x['orto'], $x['clave']);
            $this->assertSame(40, $x['ini']['x']);
            $this->assertGreaterThan(0, $x['vueltas']);
        }
        $this->assertSame(['x' => 300, 'y' => 135], $l['1:1:1']['fin']);
        $this->assertGreaterThan(0, $this->r()['rombos']);
    }

    public function test_color_por_hilo_y_longitud_en_metros(): void
    {
        $l = collect($this->r()['lineas'])->keyBy('clave');
        $this->assertSame(['#0000ff', '#ff8000'], [$l['1:1:1']['color'], $l['1:1:2']['color']]);
        $this->assertSame(['≈ 3.5 m', '≈ 7.0 m'], $this->r()['metros']);
        foreach ($this->r()['etiquetas'] as $t) {
            $this->assertStringContainsString(' m', $t);
        }
    }

    public function test_punto_lleno_en_el_ocupado_circulo_vacio_en_el_libre_y_bajo_el_puerto(): void
    {
        $p = collect($this->r()['llegadas'])->keyBy('id');
        $this->assertSame([11, 12, 13], $p->keys()->sort()->values()->all(), 'Solo puertos visibles');
        $this->assertTrue($p[11]['lleno']);
        $this->assertFalse($p[13]['lleno']);
        $this->assertGreaterThanOrEqual(135, $p[11]['y']);
    }

    public function test_lo_que_no_se_ve_o_no_tiene_puerto_llega_al_equipo_y_el_aviso_se_marca(): void
    {
        $agrupadas = collect($this->r()['lineas'])->where('agrupada', true);
        $this->assertCount(3, $agrupadas);
        $this->assertCount(1, $agrupadas->where('aviso', true));
        $textos = implode('|', $this->r()['etiquetas']);
        $this->assertStringContainsString('1 hilo atrás', $textos);
        $this->assertStringContainsString('sin puerto registrado', $textos);
        $this->assertStringContainsString('corrígelo a mano', $textos);
    }

    public function test_el_cable_sin_ligar_muestra_su_punta(): void
    {
        $s = $this->r()['sueltas'];
        $this->assertCount(1, $s);
        $this->assertSame([2, 160, 230], [$s[0]['cable_id'], $s[0]['x'], $s[0]['y']]);
    }

    public function test_la_etiqueta_usa_la_escala_del_cuarto(): void
    {
        $r = $this->r()['escala'];
        $this->assertSame(sprintf('≈ %.1f m', $r['largo'] * 0.02), $r['texto']);
    }

    public function test_la_vista_trasera_del_organizador_muestra_su_lado_out(): void
    {
        $c = $this->r()['cara'];
        $this->assertSame([[1], [2]], [$c['frente'], $c['atras']]);
        $this->assertSame([true, false, false, true], $c['trasero']);
    }
}
