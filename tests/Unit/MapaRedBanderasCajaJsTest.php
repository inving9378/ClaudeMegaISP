<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** #2151 — banderas de la caja de empalme: qué se despliega (corre el helper JS real, helper/banderasCaja.js). */
class MapaRedBanderasCajaJsTest extends TestCase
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
        exec(escapeshellarg($node).' '.escapeshellarg(__DIR__.'/js/banderasCaja.harness.mjs').' '.escapeshellarg(dirname(__DIR__, 2)).' 2>&1', $l, $c);
        $this->assertSame(0, $c, implode("\n", $l));

        return self::$r = json_decode(end($l), true);
    }

    public function test_tarjetas_por_lado_y_nada_desplegado_al_abrir(): void
    {
        $this->assertSame([[1, 3], [2]], $this->r()['lados']);
        $this->assertSame(['Cable 1', 24], $this->r()['tarjeta']);
        $this->assertTrue($this->r()['nadaDesplegado']);
    }

    public function test_clic_en_cable_abre_sus_buffers_y_clic_en_buffer_sus_hilos(): void
    {
        // [nombre, color, hilos, fusionados, hilos desplegados]
        $this->assertSame([['1', 1, 12, 2, null], ['2', 2, 12, 0, null]], $this->r()['soloCable']);
        // El hilo oculto con el ojo sigue fusionado; el que pasa sin cortar y el que va a un equipo no lo son.
        $this->assertSame(['fusionado', 'fusionado', 'paso', 'equipo', 'libre'], $this->r()['estados']);
        $this->assertSame(['E2 · buffer 1 · hilo 1', 'E1 · buffer 1 · hilo 1'], $this->r()['conOtro']);
        $this->assertSame([null, null, 12], $this->r()['soloLoAbierto']);
        $this->assertSame(1, $this->r()['cortado']);
    }

    public function test_calidad_del_empalme_y_lineas_entre_lo_desplegado(): void
    {
        $this->assertSame(['buena', 'buena', 'regular', 'regular', 'mala', 'sin-dato', 'sin-dato'], $this->r()['calidades']);
        // Todo cerrado: una línea por par de cables, con la peor pérdida; la oculta no se dibuja y el paso no lleva rombo.
        $this->assertSame([
            ['10', '20', 'cable', [1, 2], 'regular', 'Fusión · 0.05–0.2 dB'],
            ['10', '30', 'cable', [], null, 'pasa sin cortar'],
        ], $this->r()['lineasCerradas']);
        // Con el buffer abierto cada hilo tiene su línea hasta la tarjeta del otro cable.
        $this->assertSame([
            ['10|-1|1', '20', 'hilo', [1], 'buena', 'Fusión · 0.05 dB'],
            ['10|-1|2', '20', 'hilo', [2], 'regular', 'Fusión · 0.2 dB'],
            ['10|-1|4', '30', 'hilo', [], null, 'pasa sin cortar'],
        ], $this->r()['lineasUnBuffer']);
        $this->assertSame('buena', $this->r()['umbralPropio']);
    }

    public function test_cerrar_solo_cierra_lo_pedido_y_lo_inexistente_se_ignora(): void
    {
        $this->assertSame(['20', '20|-1'], $this->r()['trasCerrar']);
        $this->assertSame(['10', '10|-2'], $this->r()['cerrarBuffer']);
        $this->assertSame([true, [false, false]], $this->r()['viejas']);
        // La bandera del cable muestra un buffer: elegir otro del mismo cable cierra el anterior, sin tocar otros cables.
        $this->assertSame([['10', '20|-1', '10|-2'], ['10']], $this->r()['elegir']);
    }

    public function test_splitter_en_la_charola_toma_el_color_de_su_hilo(): void
    {
        $s = $this->r()['splitter'];
        // Solo los de la charola 7; el IN de S1 toma el hilo 1 del buffer 2 y el de S2 viene de otro splitter (sin hilo).
        $this->assertSame([
            ['S1', '1:4', 7.2, true, false, ['numero' => 2, 'buffer' => 2], '1,2,3,4'],
            ['S2', '1:4', 7.2, true, false, null, '1,2,3,4'],
        ], $s['tarjetas']);
        $this->assertSame([[3, 'E2 · buffer 1 · hilo 3'], [null, 'S2 · IN'], [null, null]], $s['salidas']);
        $this->assertSame(['db' => 6.9, 'tipica' => false], $s['perdidaPropia']);
        $this->assertSame(['db' => null, 'tipica' => false], $s['sinPerdida']);
        $this->assertSame([['10:113', 'S1 · IN'], ['20:202', 'S1 · 1']], $s['hilos']);
    }

    public function test_lineas_y_fusion_de_puertos_de_splitter(): void
    {
        $s = $this->r()['splitter'];
        $this->assertSame([
            ['10|-2|2', 'p:500', [11], 'mala'],
            ['p:501', '20', [12], 'sin-dato'],
            ['p:502', 'p:600', [13], 'sin-dato'],
        ], $s['lineas']);
        $this->assertSame(0, $s['ocultas']);
        // #2231: solo la línea del cable al IN va sin rombo; su fusión se pinta en la bandera IN (S2 viene de otro splitter).
        $this->assertSame([[11, true], [12, false], [13, false]], $s['alIn']);
        $this->assertSame([11, 13], $s['fusionIn']);
        $this->assertEquals(['rombo' => [130, 50], 'cola' => [[100, 50], [130, 50]], 'hilo' => [[130, 50], [400, 80]], 'fondo' => 1704, 'topes' => [450, -10, 65]], $s['salida']);
        // #2231: cola blanca por defecto; solo las líneas de salida llevan el hilo del cable al que llegan.
        $this->assertSame([null, 3, 2, 9], $s['colas']);
        $this->assertSame([['sin-dato', '— dB'], ['sin-dato', '— dB'], ['buena', '0.05 dB'], ['regular', '0.20 dB'], ['mala', '0.45 dB']], $s['dbs']);
        $this->assertSame([null, [12, 'a', 3], [13, 'a', null]], $s['deSalida']);
        // El par sale [puerto, hilo]; entre puertos, [entrada, salida]. Buffer sobre puerto, mismo equipo, ocupado o sin hilo: no.
        $hilo = $s['planes'][0][1];
        $this->assertSame([[700, $hilo], [700, $hilo], [503, $hilo], [700, 503], [700, 503], 'error', 'error', 'error', 'error'], $s['planes']);
    }

    public function test_cliente_en_un_puerto_del_splitter(): void
    {
        $c = $this->r()['clientes'];
        $this->assertSame([[false, 40, 'Cliente 1040'], [false, 41, 'Cliente 1041'], [true, null, null], [true, null, null]], $c['salidas']);
        // La línea va de la salida a la bandera (aunque la unión se guardara al revés) y toma el color de la potencia.
        $this->assertSame([['p:501', 'c:900', 'a', 'verde', null], ['c:901', 'p:502', 'b', 'gris', null]], $c['lineas']);
        // #2665 — activo con lectura en la lista → su color; activo sin lectura → gris («sin dato»); sin lista → la del puerto.
        $this->assertSame([['ambar', 'verde'], ['gris', 'gris'], ['verde', 'gris']], $c['deLista']);
        $this->assertSame(4, $c['sinClientes']);
        $this->assertSame(['verde', 'verde', 'ambar', 'ambar', 'rojo', 'rojo', 'gris', 'gris', 'gris'], $c['niveles']);
        $this->assertSame(['verde', 'rojo', 'ambar', 'ambar', 'gris', 'ambar'], $c['franjas']);
    }

    public function test_confirmacion_de_eliminar_splitter_dice_cuantos_clientes_vuelven(): void
    {
        $this->assertSame([
            '¿Eliminar el splitter «S1» (1:4)? Tiene 2 clientes ligados, que vuelven a la bandeja. Se quitan 3 conexiones del splitter. No se puede deshacer.',
            '¿Eliminar el splitter «S2» (1:2)? Tiene 1 cliente ligado, que vuelve a la bandeja. Se quita 1 conexión del splitter. No se puede deshacer.',
            '¿Eliminar el splitter «S3» (1:2)? No se puede deshacer.',
        ], $this->r()['avisos']);
    }

    public function test_solo_se_ligan_los_clientes_de_la_bandeja_sin_union_y_de_la_charola(): void
    {
        // El ligado, el de otra charola y el que no tiene tarjeta en la caja no se ofrecen.
        $this->assertSame([[[800, 1000, 1800, 'Prueba 800']], [800, 801], [802], []], $this->r()['porLigar']);
    }

    public function test_hormigas_solo_con_olt_y_en_el_sentido_de_la_luz(): void
    {
        $l = $this->r()['luz'];
        $this->assertSame([0, 0, 0], $l['sinOlt']);
        $this->assertSame([1, -1, 0], $l['porHilo']);
        $this->assertSame([-1, 0], $l['grupo']);
        // La entrada distingue las dos puntas de un mismo hilo.
        $this->assertSame([0, 0, 0], $l['otraEntrada']);
        // Hilo → IN, salida → hilo y salida de un splitter → IN de otro (la línea se guarda al revés de la luz).
        $this->assertSame([1, 1, -1], $l['splitter']);
    }

    public function test_recuerda_las_banderas_por_usuario_y_caja_e_ignora_lo_que_ya_no_existe(): void
    {
        $m = $this->r()['recuerdo'];
        $this->assertSame(['mapared-banderas:5:9', 'mapared-banderas:anon:9'], $m['claves']);
        $this->assertSame(['10', '10|-1', '999'], $m['leidas']);
        $this->assertSame([], $m['otraCaja']);
        $this->assertSame([true, false], $m['restaurado']);
        $this->assertSame([[], [], ['10']], $m['basura']);
        $this->assertSame([[], null, []], $m['roto']);
        $this->assertFalse($m['alCerrarTodo']);
    }

    public function test_lado_y_orden_guardados_mandan_y_el_numero_de_entrada_no_cambia(): void
    {
        $c = $this->r()['colocacion'];
        // Sin nada guardado: impares a la izquierda y pares a la derecha, por número.
        $this->assertSame(['izq' => [10, 30], 'der' => [20]], $c['base']);
        $this->assertSame(['izq' => [30, 10], 'der' => [20]], $c['subir']);
        $this->assertSame([null, null, null], $c['orilla']);
        $this->assertSame(['izq' => [10], 'der' => [30, 20]], $c['movida']);
        $this->assertSame([[1], [3, 2]], $c['vista']);
        // La fusión y la bandera abierta siguen al cable.
        $this->assertSame('E2 · buffer 1 · hilo 1', $c['sigueAbierta']);
        $this->assertContains([1], $c['lineas']); // la otra fusión está oculta con el ojo
        $this->assertSame([4, 4, 1, 1], $c['siguiente']);
    }
}
