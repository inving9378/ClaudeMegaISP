<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** #2164 — bandeja de llegada de la vista Atrás: corre el helper JS real (helper/bandejaLlegada.js). */
class MapaRedBandejaLlegadaJsTest extends TestCase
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
        exec(escapeshellarg($node).' '.escapeshellarg(__DIR__.'/js/bandejaLlegada.harness.mjs').' '.escapeshellarg(dirname(__DIR__, 2)).' 2>&1', $l, $c);
        $this->assertSame(0, $c, implode("\n", $l));

        return self::$r = json_decode(end($l), true);
    }

    public function test_buffers_en_orden_con_su_color_y_lo_colocado(): void
    {
        $this->assertSame([[1, 'c1', 12, 2], [2, 'c2', 12, 1]], $this->r()['resumen']);
        $this->assertSame(range(1, 12), $this->r()['orden']);
        $this->assertSame('Hilos · Buffer 2', $this->r()['titulo']);
        $this->assertSame([], $this->r()['vacia']);
    }

    public function test_estado_de_cada_hilo(): void
    {
        $r = $this->r();
        $this->assertSame(['libre', false, false], [$r['libre']['estado'], $r['libre']['colocado'], $r['libre']['quitable']]);
        $this->assertSame(['colocado · puerto 01', true, true, 501], [$r['puesto']['estado'], $r['puesto']['colocado'], $r['puesto']['quitable'], $r['puesto']['puerto_id']]);
        // Las conexiones del mapa viejo se ven, pero no se quitan desde la bandeja.
        $this->assertSame(['colocado · puerto 12', false], [$r['delMapa']['estado'], $r['delMapa']['quitable']]);
        $this->assertSame(['colocado, sin puerto registrado', true], [$r['sinRegistro']['estado'], $r['sinRegistro']['colocado']]);
    }

    public function test_colocar_un_hilo_arma_el_cuerpo_de_la_conexion_trasera(): void
    {
        $this->assertSame(
            ['cuerpo' => ['cable_id' => 7, 'entrada_id' => 3, 'equipo_id' => 9, 'puerto_inicial_id' => 502, 'hilo_id' => 101]],
            $this->r()['colocar']
        );
    }

    public function test_puerto_ocupado_o_invalido_avisa_y_no_hace_nada(): void
    {
        foreach (['ocupado', 'frontal', 'yaColocado', 'sinHilo'] as $caso) {
            $this->assertSame(['aviso'], array_keys($this->r()[$caso]), $caso);
        }
        $this->assertStringContainsString('ocupado', $this->r()['ocupado']['aviso']);
        $this->assertStringContainsString('puerto 01', $this->r()['yaColocado']['aviso']);
    }

    public function test_un_buffer_cae_en_una_fila_libre_desde_su_primer_puerto(): void
    {
        $this->assertSame([[1, 12, 601], [2, 12, 613], [3, 6, 625]], $this->r()['filas']);
        $this->assertSame(
            ['cuerpo' => ['cable_id' => 7, 'entrada_id' => 3, 'equipo_id' => 9, 'puerto_inicial_id' => 613, 'tubo' => 3, 'fila_completa' => true]],
            $this->r()['fila']
        );
    }

    public function test_fila_ocupada_o_buffer_ya_colocado_avisa_y_no_coloca(): void
    {
        foreach (['filaOcupada', 'filaCorta', 'filaBufferPuesto', 'filaSinBuffer'] as $caso) {
            $this->assertSame(['aviso'], array_keys($this->r()[$caso]), $caso);
        }
        $this->assertStringContainsString('11 libres', $this->r()['filaOcupada']['aviso']);
        $this->assertStringContainsString('ya tiene hilos colocados', $this->r()['filaBufferPuesto']['aviso']);
    }

    public function test_el_deshacer_del_lote_solo_quita_lo_que_sigue_donde_lo_puso(): void
    {
        $this->assertSame([301, 302], $this->r()['lote']); // el hilo 3 se movió a otro puerto
    }

    public function test_etiquetas_de_fila_a_la_izquierda_sin_encimarse(): void
    {
        $this->assertSame([['n' => 1, 'left' => 154, 'top' => 98], ['n' => 2, 'left' => 154, 'top' => 122]], $this->r()['etiquetas']);
        // Renglones más juntos que los 20 px de la etiqueta: se escalonan hacia la izquierda.
        $this->assertSame([154, 110], array_column($this->r()['etiquetasJuntas'], 'left'));
        // A 9.6 px de paso (1366) hacen falta tres columnas.
        $this->assertSame([154, 110, 66, 154], array_column($this->r()['etiquetasApretadas'], 'left'));
        $this->assertSame([1], $this->r()['etiquetasAnchas']);
        $this->assertSame([], $this->r()['etiquetasSinPuerto']);
    }

    public function test_fusion_por_hilo_estimada_y_suma_del_cable(): void
    {
        $r = $this->r();
        $this->assertSame([0.1, true], [$r['puesto']['fusion_db'], $r['puesto']['estimada']]);
        $this->assertSame([null, false], [$r['libre']['fusion_db'], $r['libre']['estimada']]);
        $this->assertSame(['db' => 0.55, 'fusiones' => 2, 'estimadas' => 1], $r['fusiones'][0]);
        $this->assertSame('Fusiones de este cable: 0.55 dB (1 de 2 estimadas)', $r['fusiones'][1]);
        $this->assertSame('Fusiones de este cable: sin hilos colocados.', $r['fusiones'][2]);
    }

    public function test_la_fusion_capturada_se_aplica_sin_esperar_al_servidor_ni_tocar_la_original(): void
    {
        $this->assertSame(
            [[[100, 0.45, false], [101, 0.45, false], [102, null, null]], 0.1, true, 2],
            $this->r()['captura']
        );
    }

    public function test_lo_escrito_en_la_fusion_no_admite_negativos_y_va_a_dos_decimales(): void
    {
        [$coma, $cero, $vacio, $negativo, $grande, $letras] = $this->r()['leer'];
        $this->assertSame([['db' => 0.26], ['db' => 0], ['db' => null]], [$coma, $cero, $vacio]);
        foreach ([$negativo, $grande, $letras] as $malo) {
            $this->assertSame(['aviso'], array_keys($malo));
        }
    }

    public function test_la_bandeja_se_ancla_a_un_lado_del_organizador_sin_salirse(): void
    {
        $this->assertSame([
            ['left' => 508, 'top' => 200],   // cabe a la derecha
            ['left' => 442, 'top' => 540],   // a la izquierda, sin salirse por abajo
            ['left' => 1112, 'top' => 60],   // sin hueco: pegada al borde derecho
            ['left' => 1666, 'top' => 120],  // equipo fuera de pantalla
        ], $this->r()['lugar']);
    }
}
