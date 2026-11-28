<?php

namespace Tests\Unit;

use App\Modules\Addons\MapaRed\Support\DisposicionRack;
use PHPUnit\Framework\TestCase;

/**
 * #1331 — reglas puras de la disposición en el rack (U contadas desde arriba). Sin Laravel ni base.
 * Los mismos casos los corre MapaRedDisposicionJsTest contra la copia JavaScript.
 */
class DisposicionRackTest extends TestCase
{
    private const ALTOS = ['router' => 1, 'switch' => 1, 'splitter' => 1, 'olt' => 2];

    public function test_altura_por_defecto_por_tipo_y_por_puertos_del_organizador(): void
    {
        $this->assertSame(1, DisposicionRack::altoPorDefecto('router', null, self::ALTOS, 24));
        $this->assertSame(1, DisposicionRack::altoPorDefecto('switch', null, self::ALTOS, 24));
        $this->assertSame(1, DisposicionRack::altoPorDefecto('splitter', ['ports' => 16], self::ALTOS, 24));
        $this->assertSame(2, DisposicionRack::altoPorDefecto('olt', null, self::ALTOS, 24));
        foreach ([[1, 12, 1], [1, 24, 1], [4, 12, 2], [8, 12, 4], [12, 12, 6]] as [$filas, $columnas, $u]) {
            $this->assertSame($u, DisposicionRack::altoPorDefecto('organizer', ['rows' => $filas, 'columns' => $columnas], self::ALTOS, 24), "{$filas}x{$columnas}");
        }
        $this->assertSame(1, DisposicionRack::altoPorDefecto('organizer', null, self::ALTOS, 24));
    }

    /**
     * #1657 — con la cuadrícula pedida (data.cuadricula) las U salen de las filas con el puerto mínimo:
     * 20 + 6 px fijos + filas × (30, o 26 desde 73 puertos) + separaciones de 5 px, en U de 56 px.
     * Sin la marca, el equipo existente conserva la regla de siempre (8 × 12 → 4U).
     */
    public function test_odf_con_cuadricula_pedida_calcula_sus_u_por_filas(): void
    {
        foreach ([[1, 12, 1], [2, 12, 2], [8, 12, 5], [12, 12, 8]] as [$filas, $columnas, $u]) {
            $this->assertSame($u, DisposicionRack::altoPorDefecto('organizer', ['rows' => $filas, 'columns' => $columnas, 'cuadricula' => true], self::ALTOS, 24), "{$filas}x{$columnas}");
            $this->assertSame($u, DisposicionRack::uParaCuadricula($filas, $columnas));
        }
        $this->assertSame(4, DisposicionRack::altoPorDefecto('organizer', ['rows' => 8, 'columns' => 12], self::ALTOS, 24), 'Sin la marca no cambia');
    }

    public function test_un_equipo_en_la_u_42_con_alto_2_no_cabe_en_un_rack_de_42(): void
    {
        $errores = DisposicionRack::validar([['id' => 1, 'rack_u' => 42, 'alto_u' => 2]], 42);
        $this->assertCount(1, $errores);
        $this->assertStringContainsString('No cabe', $errores[0]['motivo']);

        // El borde que sí cabe: de la U 41 a la 42.
        $this->assertSame([], DisposicionRack::validar([['id' => 1, 'rack_u' => 41, 'alto_u' => 2]], 42));
    }

    public function test_traslape_u_cero_y_alto_cero_se_rechazan(): void
    {
        $errores = DisposicionRack::validar([
            ['id' => 1, 'nombre' => 'OLT', 'rack_u' => 3, 'alto_u' => 2],
            ['id' => 2, 'nombre' => 'Router', 'rack_u' => 4, 'alto_u' => 1],
            ['id' => 3, 'rack_u' => 0, 'alto_u' => 1],
            ['id' => 4, 'rack_u' => 10, 'alto_u' => 0],
        ], 42);
        $porId = array_column($errores, 'motivo', 'id');
        $this->assertStringContainsString('Se encima con «OLT»', $porId[2]);
        $this->assertArrayHasKey(3, $porId);
        $this->assertArrayHasKey(4, $porId);
        $this->assertArrayNotHasKey(1, $porId);

        $this->assertSame([], DisposicionRack::validar([
            ['id' => 1, 'rack_u' => 1, 'alto_u' => 2],
            ['id' => 2, 'rack_u' => 3, 'alto_u' => 4],
        ], 42));
    }

    public function test_primer_hueco_libre(): void
    {
        $this->assertSame(1, DisposicionRack::primerHuecoLibre([], 1, 42));
        $this->assertSame(3, DisposicionRack::primerHuecoLibre([[1, 2]], 1, 42));
        $this->assertSame(2, DisposicionRack::primerHuecoLibre([[1, 1], [4, 2]], 2, 42));
        $this->assertSame(6, DisposicionRack::primerHuecoLibre([[1, 1], [4, 2]], 3, 42));
        $this->assertNull(DisposicionRack::primerHuecoLibre([[1, 2]], 1, 2));
        $this->assertNull(DisposicionRack::primerHuecoLibre([], 3, 2));
    }

    public function test_layout_sin_nada_guardado_apila_en_el_orden_de_siempre(): void
    {
        $l = DisposicionRack::layoutEfectivo([
            ['id' => 1, 'type' => 'organizer', 'rack_u' => null, 'alto_u' => 4],
            ['id' => 2, 'type' => 'router', 'rack_u' => null, 'alto_u' => 1],
            ['id' => 3, 'type' => 'olt', 'rack_u' => null, 'alto_u' => 2],
        ], 42);
        $this->assertSame([1, 2, 6], [$l[2]['rack_u'], $l[1]['rack_u'], $l[3]['rack_u']]);
        $this->assertFalse($l[1]['guardado']);
        $this->assertTrue($l[3]['cabe']);
    }

    public function test_layout_con_algo_guardado_pone_lo_nuevo_en_el_primer_hueco_libre(): void
    {
        $l = DisposicionRack::layoutEfectivo([
            ['id' => 2, 'type' => 'router', 'rack_u' => 10, 'alto_u' => 1],
            ['id' => 1, 'type' => 'organizer', 'rack_u' => null, 'alto_u' => 4],
            ['id' => 4, 'type' => 'switch', 'rack_u' => null, 'alto_u' => 1],
        ], 42);
        $this->assertSame(10, $l[2]['rack_u']);
        $this->assertTrue($l[2]['guardado']);
        $this->assertSame(1, $l[1]['rack_u']);
        $this->assertSame(5, $l[4]['rack_u']);

        // Rack lleno: lo que no cabe queda debajo del último y marcado.
        $l = DisposicionRack::layoutEfectivo([
            ['id' => 1, 'type' => 'olt', 'rack_u' => 1, 'alto_u' => 2],
            ['id' => 2, 'type' => 'router', 'rack_u' => null, 'alto_u' => 1],
        ], 2);
        $this->assertFalse($l[2]['cabe']);
        $this->assertSame(3, $l[2]['rack_u']);
    }

    /** Posición [fila, columna] de un número en la disposición. */
    private function pos(array $r, int $numero): array
    {
        $p = $r['posiciones'][$numero - 1];

        return [$p['fila'], $p['columna']];
    }

    /**
     * #1663 — motor único de disposición de puertos, casos de 24 puertos que pidió Irving. La columna se cuenta desde
     * la izquierda; el número de cada puerto nunca cambia, solo dónde se dibuja.
     */
    public function test_motor_de_disposicion_casos_de_24_puertos(): void
    {
        $izq = DisposicionRack::posicionesPuertos(24, ['filas' => 1, 'origen' => 'izq']);
        $this->assertSame([1, 24], [$izq['filas'], $izq['columnas']]);
        $this->assertSame([[1, 1], [1, 24]], [$this->pos($izq, 1), $this->pos($izq, 24)]);

        $der = DisposicionRack::posicionesPuertos(24, ['filas' => 1, 'origen' => 'der']);
        $this->assertSame([[1, 24], [1, 1]], [$this->pos($der, 1), $this->pos($der, 24)], 'Con origen derecha el 1 queda a la derecha');

        $imp = DisposicionRack::posicionesPuertos(24, ['filas' => 2, 'orden' => 'impares_arriba']);
        $this->assertSame([2, 12], [$imp['filas'], $imp['columnas']]);
        $this->assertSame([[1, 1], [2, 1], [1, 2], [2, 12]], [$this->pos($imp, 1), $this->pos($imp, 2), $this->pos($imp, 3), $this->pos($imp, 24)]);

        $par = DisposicionRack::posicionesPuertos(24, ['filas' => 2, 'orden' => 'pares_arriba']);
        $this->assertSame([[2, 1], [1, 1], [1, 12]], [$this->pos($par, 1), $this->pos($par, 2), $this->pos($par, 24)]);

        $filas = DisposicionRack::posicionesPuertos(24, ['filas' => 2, 'orden' => 'por_filas']);
        $this->assertSame([[1, 1], [1, 12], [2, 1], [2, 12]], [$this->pos($filas, 1), $this->pos($filas, 12), $this->pos($filas, 13), $this->pos($filas, 24)]);

        // 24 de cobre + 4 SFP+ (25-28) con origen derecha: los SFP+ siguen la numeración y quedan al final del camino,
        // o sea a la IZQUIERDA.
        $sfp = DisposicionRack::posicionesPuertos(28, ['filas' => 1, 'origen' => 'der']);
        $this->assertSame([[1, 28], [1, 5], [1, 4], [1, 1]], [$this->pos($sfp, 1), $this->pos($sfp, 24), $this->pos($sfp, 25), $this->pos($sfp, 28)]);

        $this->assertSame('1 → 24', DisposicionRack::etiquetaRegla(['filas' => 1], 1, 24));
        $this->assertSame('24 ← 1', DisposicionRack::etiquetaRegla(['origen' => 'der'], 1, 24));
        $this->assertSame('2 filas · impares arriba', DisposicionRack::etiquetaRegla(['filas' => 2], 1, 24));
    }

    public function test_dos_filas_piden_2u_y_los_encabezados_de_fibra_cuentan(): void
    {
        $this->assertSame(2, DisposicionRack::altoPorDefecto('switch', ['disposicion' => ['filas' => 2]], self::ALTOS, 24));
        $this->assertSame(1, DisposicionRack::altoPorDefecto('switch', ['disposicion' => ['filas' => 1]], self::ALTOS, 24));
        $this->assertSame(1, DisposicionRack::altoPorDefecto('switch', null, self::ALTOS, 24), 'Sin disposición: lo de siempre');
        $this->assertSame(6, DisposicionRack::uParaCuadricula(8, 12, true), '8 × 12 con los dos encabezados de fibra');
        $this->assertSame(5, DisposicionRack::uParaCuadricula(8, 12, true, false), '#1672: con la franja de abajo apagada cabe en 5U');
        $this->assertSame(5, DisposicionRack::uParaCuadricula(8, 12, false));
        $this->assertSame(5, DisposicionRack::altoPorDefecto('organizer', ['rows' => 8, 'columns' => 12, 'cuadricula' => true, 'buffer12' => true, 'fibras_abajo' => false], self::ALTOS, 24));
        $this->assertSame(6, DisposicionRack::altoPorDefecto('organizer', ['rows' => 8, 'columns' => 12, 'cuadricula' => true, 'buffer12' => true], self::ALTOS, 24));
        $this->assertSame(5, DisposicionRack::uParaCuadricula(8, 10, true), 'Con otras columnas no hay encabezados');
    }

    public function test_origen_del_panel_se_normaliza_y_no_aplica_en_modo_buffer(): void
    {
        $this->assertSame('der', DisposicionRack::normalizarOrigenPanel('der'));
        $this->assertSame('izq', DisposicionRack::normalizarOrigenPanel('der', true));
        $this->assertSame('izq', DisposicionRack::normalizarOrigenPanel('otro'));
        $this->assertSame('izq', DisposicionRack::normalizarOrigenPanel(null));
    }
}
