<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** #2048 — «el árbol manda»: corre el helper JS real (helper/permitidoMapa.js). */
class MapaRedPermitidoMapaJsTest extends TestCase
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
        exec(escapeshellarg($node) . ' ' . escapeshellarg(__DIR__ . '/js/permitidoMapa.harness.mjs') . ' ' . escapeshellarg(dirname(__DIR__, 2)) . ' 2>&1', $l, $c);
        $this->assertSame(0, $c, implode("\n", $l));

        return self::$r = json_decode(end($l), true);
    }

    public function test_permitido_es_arbol_mas_encendido(): void
    {
        $this->assertSame([true, true, false], $this->r()['union']);
        $this->assertFalse($this->r()['vacio']);
        $this->assertTrue($this->r()['sinClave']);
    }

    public function test_la_ruta_toca_tramos_cajas_y_site_de_origen(): void
    {
        $this->assertSame(['layer-10', 'layer-20', 'layer-21', 'layer-30'], $this->r()['claves']);
        $this->assertSame([], $this->r()['sinDatos']);
    }

    public function test_apagar_desmarca_solo_lo_que_marco_la_ruta(): void
    {
        $this->assertSame(['layer-10', 'layer-21', 'layer-30'], $this->r()['encendida']['porRuta']);
        $this->assertSame(['layer-20'], $this->r()['apagada']['marcados']);
        $this->assertSame([], $this->r()['apagada']['porRuta']);
        $this->assertSame(['layer-10'], $this->r()['una']);
    }

    public function test_respeta_lo_desmarcado_y_espera_a_las_rutas_que_cargan(): void
    {
        $this->assertNotContains('layer-21', $this->r()['respeta']);
        $this->assertSame(['layer-10', 'layer-20', 'layer-21', 'layer-30'], $this->r()['cargando']);
    }

    private function r2(): array
    {
        $this->r(); // omite si no hay Node
        exec(escapeshellarg(trim((string) shell_exec('command -v node'))) . ' ' . escapeshellarg(__DIR__ . '/js/permitidoMapa2.harness.mjs') . ' ' . escapeshellarg(dirname(__DIR__, 2)) . ' 2>&1', $l, $c);
        $this->assertSame(0, $c, implode("\n", $l));

        return json_decode(end($l), true);
    }

    public function test_cobertura_cortes_y_sectores_se_limitan_a_lo_permitido(): void
    {
        $r = $this->r2();
        $this->assertSame([1, 0, 2, 1, 0], [$r['cobertura'], $r['coberturaVacia'], $r['cortes'], $r['sectores'], $r['sectoresVacio']]);
        $this->assertSame(['layer-4' => [1, 2]], $r['puntos']);
        $this->assertSame(1, $r['nodos']);
    }

    public function test_encender_la_rama_y_apagarla_conserva_lo_manual(): void
    {
        $r = $this->r2();
        $this->assertSame(['layer-1', 'layer-2', 'layer-3'], $r['hojas']);
        $this->assertEqualsCanonicalizing(['layer-2', 'layer-3'], $r['on']['agregadas']);
        $this->assertSame([], $r['on']['porRuta']);
        $this->assertSame(['layer-1'], $r['off']);
    }

    public function test_nombres_de_clientes_nunca_fijos_y_etiqueta_dentro_del_mapa(): void
    {
        $r = $this->r2();
        $this->assertSame([false, true], $r['cliente']);
        $this->assertSame(['dx' => 30, 'dy' => -10], $r['dentro']);
    }

    public function test_la_leyenda_de_la_caja_solo_sale_al_cursor_o_al_seleccionar_y_nunca_queda_fija(): void
    {
        $this->r(); // omite si no hay Node
        exec(escapeshellarg(trim((string) shell_exec('command -v node'))) . ' ' . escapeshellarg(__DIR__ . '/js/etiquetaCaja.harness.mjs') . ' ' . escapeshellarg(dirname(__DIR__, 2)) . ' 2>&1', $l, $c);
        $this->assertSame(0, $c, implode("\n", $l));
        $r = json_decode(end($l), true);

        $sinFijar = ['permanente' => false, 'direccion' => 'auto', 'abierta' => false, 'alPasar' => true, 'alSeleccionar' => true, 'alSalir' => true];
        $this->assertSame(2, $r['halos']);
        $this->assertSame([$sinFijar, $sinFijar], $r['inicial']);
        $this->assertSame([$sinFijar, $sinFijar], $r['trasZoom'], 'ningún zoom la fija');
        $this->assertTrue($r['mismas']);
        $this->assertSame('Caja de servicio · 2 clientes', $r['texto']);
    }

    public function test_lo_oculto_sale_del_grupo_agrupador_y_regresa_al_encenderlo(): void
    {
        $this->r(); // omite si no hay Node
        exec(escapeshellarg(trim((string) shell_exec('command -v node'))) . ' ' . escapeshellarg(__DIR__ . '/js/reservaCapas.harness.mjs') . ' ' . escapeshellarg(dirname(__DIR__, 2)) . ' 2>&1', $l, $c);
        $this->assertSame(0, $c, implode("\n", $l));
        $r = json_decode(end($l), true);

        $this->assertSame(['grupo' => ['site'], 'mapa' => [], 'todas' => ['mufa', 'nap', 'site']], $r['oculto'], 'el agrupador ya no cuenta lo oculto');
        $this->assertSame(['grupo' => ['nap', 'site'], 'mapa' => []], $r['visible'], 'regresa al grupo, nunca suelto en el mapa');
        $this->assertSame(['nap'], $r['quitado']);
        $this->assertSame(['sinDibujar'], $r['metidas'], 'solo se repinta lo que quedó en el grupo sin dibujar');
    }
}
