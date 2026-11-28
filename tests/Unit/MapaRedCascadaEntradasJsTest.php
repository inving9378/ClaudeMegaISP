<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** #1952 — cascada de entradas del site: corre el helper JS real (helper/cascadaEntradas.js). */
class MapaRedCascadaEntradasJsTest extends TestCase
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
        exec(escapeshellarg($node) . ' ' . escapeshellarg(__DIR__ . '/js/cascadaEntradas.harness.mjs') . ' ' . escapeshellarg(dirname(__DIR__, 2)) . ' 2>&1', $l, $c);
        $this->assertSame(0, $c, implode("\n", $l));

        return self::$r = json_decode(end($l), true);
    }

    public function test_abrir_cerrar_y_primer_buffer_por_defecto(): void
    {
        $this->assertSame('-1', $this->r()['abre']['buffer']);
        $this->assertSame(['troncal' => null, 'buffer' => null], $this->r()['cierraTroncal']);
        $this->assertNull($this->r()['sinHilos']['buffer']);
    }

    public function test_troncal_de_96_hilos(): void
    {
        $this->assertSame(8, $this->r()['buffers96']);
        $this->assertSame(array_fill(0, 8, 12), $this->r()['hilosPorBuffer']);
    }

    public function test_hilos_conectados_atenuados(): void
    {
        $this->assertSame([2, 3], $this->r()['atenuados']);
    }

    public function test_que_lleva_cada_punta(): void
    {
        $this->assertSame(93, $this->r()['libresTroncal']);
        $this->assertSame(10, $this->r()['libresBuffer1']);
        $this->assertCount(11, $this->r()['libresBuffer2']);
        $this->assertSame([['buffer' => '-1', 'n' => 5]], $this->r()['hiloLibre']);
        $this->assertSame([], $this->r()['hiloConectado']);
        $this->assertSame([], $this->r()['hiloOtroBuffer']);
    }

    public function test_1953_puerto_destino_tubo_y_alcance_de_la_punta(): void
    {
        $this->assertSame([123, 7, null, null], $this->r()['dom']);
        $this->assertSame([3, 5, null], $this->r()['tubos']);
        $this->assertSame(['tubo' => null, 'numero' => null], $this->r()['alcances'][0]);
        $this->assertSame(['tubo' => 2, 'numero' => null], $this->r()['alcances'][1]);
        $this->assertSame(['tubo' => 1, 'numero' => 5], $this->r()['alcances'][2]);
    }

    public function test_1992_apertura_hacia_el_interior_y_posicion_anclada(): void
    {
        $r = $this->r();
        $this->assertSame(['izquierda', 'derecha'], $r['apertura']);
        $this->assertSame([640, 320], $r['anchos']);
        // Ducto izquierdo: abre a la derecha, pegada al ancla.
        $this->assertSame(['left' => '306px', 'top' => '200px'], $r['posIzq']);
        // Ducto derecho: abre a la izquierda.
        $this->assertSame(['right' => '272px', 'top' => '200px'], $r['posDer']);
    }

    public function test_1992_la_cascada_no_se_sale_de_la_pantalla(): void
    {
        $r = $this->r();
        $this->assertSame('722px', $r['posBordeDer']['left']); // 1366 - 640 - 4
        $this->assertSame('370px', $r['posBordeIzq']['top']);  // 768 - 390 - 8
        $this->assertSame('722px', $r['posBordeIzq']['right']); // acotada: no pasa del borde izquierdo
        // 2154: bajo 1366 las columnas se apilan (320 px) y la bandera arranca arriba.
        $this->assertSame(['left' => '700px', 'top' => '48px'], $r['posApilada']);
    }

    public function test_2154_estado_de_cada_renglon(): void
    {
        $this->assertSame(
            ['sin puerto', 'sin puerto', 'sin puerto', 'conectado', 'ODF P1', 'sin puerto', 'sin puerto', 'sin puerto'],
            $this->r()['estados']
        );
    }

    public function test_1992_pista_de_destino_y_jalon(): void
    {
        $r = $this->r();
        $this->assertSame(['ok' => true, 'texto' => 'Suelta aquí · cabe en puerto trasero 3'], $r['pistas'][0]);
        $this->assertFalse($r['pistas'][1]['ok']);
        $this->assertStringContainsString('ocupados', $r['pistas'][1]['texto']);
        $this->assertNull($r['pistas'][2]);
        $this->assertSame([false, true], $r['jalon']);
    }

    public function test_cable_del_ducto_se_resuelve_por_su_cable_id_y_la_linea_es_roja(): void
    {
        $this->assertSame(['cableId' => 7, 'entradaId' => 3], $this->r()['cableDucto']);
        $this->assertSame(['cableId' => 9, 'entradaId' => 5], $this->r()['cableViejo']);
        $this->assertNull($this->r()['cableNinguno']);
        $this->assertSame('#c62828', $this->r()['colorDucto']);
    }

    public function test_hilo_se_lee_de_buffers_y_la_lista_se_pide_una_vez(): void
    {
        $this->assertSame([12, 21, null, null], $this->r()['hiloReal']);
        $this->assertSame(1, $this->r()['cargasUnaVez']);
        $this->assertSame(2, $this->r()['cargasTrasLimpiar']);
    }

    public function test_hilos_conectados_a_un_organizador_no_se_jalan_y_la_troncal_se_rotula(): void
    {
        $this->assertSame([0, 0, 0, 1, 1, 1, 0, 0], $this->r()['marcados']);
        $this->assertSame(['Conectado a ODF A · puerto P1', 'Conectado a ODF A · puerto sin registrar', null], $this->r()['destinos']);
        $this->assertSame(5, $this->r()['lleva']);
        $this->assertSame('Conectada a ODF A', $this->r()['rotulo'][0]['titulo']);
        $this->assertSame('1 con puerto · 2 sin puerto · 3 libres', $this->r()['rotulo'][0]['conteo']);
        $this->assertNull($this->r()['rotulo'][1]);
    }

    public function test_resumen_del_cable_completo_y_su_previsualizacion(): void
    {
        $this->assertSame('Cable Troncal A · 4 buffers · 5 hilos libres (3 ya conectados)', $this->r()['resumenCable']);
        $this->assertSame('Cable B · 20 hilos libres (4 ya conectados)', $this->r()['resumenSinTrazo']);
        $this->assertSame(['Buffer 1 · hilos 2–12 → 1–11', 'Buffer 2 · hilo 1 → 12'], $this->r()['lineasPrevia']);
        $this->assertSame([true, false, false, false], $this->r()['ofrece']);
    }
}
