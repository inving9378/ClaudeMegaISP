<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * #1595 — reglas de la placa del equipo en el rack del site (helper/placaRack.js): bahías y columnas,
 * tamaño de puerto, numeración, tramos de U libres y ancho del rack. Corre el JS real con Node y solo
 * datos genéricos.
 */
class MapaRedPlacaRackJsTest extends TestCase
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
        exec(escapeshellarg($node) . ' ' . escapeshellarg(__DIR__ . '/js/placaRack.harness.mjs') . ' ' . escapeshellarg(dirname(__DIR__, 2)) . ' 2>&1', $lineas, $codigo);
        $salida = implode("\n", $lineas);
        $this->assertSame(0, $codigo, "El arnés de Node falló:\n{$salida}");

        return self::$r = json_decode($salida, true);
    }

    /** [n, cols, filas] de cada bahía. */
    private function forma(array $d): array
    {
        return array_map(fn ($b) => [$b['n'], $b['cols'], $b['filas']], $d['bahias']);
    }

    public function test_alto_de_1u_sale_de_la_relacion_19_a_1_75(): void
    {
        $this->assertEqualsWithDelta(56.7, $this->r()['altoU616'], 0.05);
        // Rack angosto: 1U nunca baja de 56 px (cabecera 20 + relleno 6 + puerto de 30).
        $this->assertEquals(56, $this->r()['altoU496']);
    }

    public function test_odf_de_60_en_4u_llena_el_ancho_en_2_bahias_de_6_por_5(): void
    {
        $d = $this->r()['odf60_4u'];
        $this->assertSame([[30, 6, 5], [30, 6, 5]], $this->forma($d));
        $this->assertGreaterThanOrEqual(36, $d['anchoPuerto']);
        $this->assertGreaterThanOrEqual(30, $d['altoPuerto']);
        $this->assertFalse($d['aviso']);
        $this->assertSame(0, $d['bahias'][0]['desde']);
        $this->assertSame(30, $d['bahias'][1]['desde']);
        // Las dos bahías + el hueco entre ellas ocupan la zona (616 − 2 × 10 de relleno).
        $this->assertEqualsWithDelta(596, $d['bahias'][0]['ancho'] + $d['bahias'][1]['ancho'] + 14, 1);
    }

    public function test_odf_de_96_en_4u_queda_legible_con_el_minimo_denso(): void
    {
        $d = $this->r()['odf96_4u'];
        $this->assertSame([[48, 8, 6], [48, 8, 6]], $this->forma($d));
        $this->assertSame(['ancho' => 30, 'alto' => 26], $d['minimo']);
        $this->assertGreaterThanOrEqual(30, $d['anchoPuerto']);
        $this->assertGreaterThanOrEqual(26, $d['altoPuerto']);
        $this->assertFalse($d['aviso']);
    }

    public function test_si_no_cabe_no_encoge_y_avisa(): void
    {
        $r = $this->r();
        foreach (['odf96_2u', 'odf24_1u', 'switch24_1u', 'odf60_rackAngosto'] as $caso) {
            $this->assertTrue($r[$caso]['aviso'], $caso);
            $this->assertGreaterThanOrEqual($r[$caso]['minimo']['ancho'], $r[$caso]['anchoPuerto'], $caso);
            $this->assertGreaterThanOrEqual($r[$caso]['minimo']['alto'], $r[$caso]['altoPuerto'], $caso);
        }
    }

    public function test_odf_chico_router_y_olt(): void
    {
        $r = $this->r();
        $this->assertSame([[4, 12, 1]], $this->forma($r['odf4_1u']));
        $this->assertSame([[8, 12, 1]], $this->forma($r['odf8_1u']));
        $this->assertFalse($r['odf8_1u']['aviso']);
        // Router 1U: cabecera dentro de la U y puertos de 30 px o más; la consola va en su propia bahía.
        $this->assertSame([[10, 10, 1], [2, 2, 1]], $this->forma($r['router10_1u']));
        $this->assertTrue($r['router10_1u']['bahias'][1]['secundaria']);
        $this->assertGreaterThanOrEqual(30, $r['router10_1u']['altoPuerto']);
        $this->assertFalse($r['router10_1u']['aviso']);
        $this->assertSame([[4, 10, 1]], $this->forma($r['router4_1u']));
        // OLT 2U: 16 PON en una bahía de 8 × 2.
        $this->assertSame([16, 8, 2], $this->forma($r['olt16_2u'])[0]);
        $this->assertLessThanOrEqual(40, $r['olt16_2u']['altoPuerto']);
        $this->assertFalse($r['olt16_2u']['aviso']);
        $this->assertSame([], $r['vacio']['bahias']);
    }

    public function test_reglas_de_bahias(): void
    {
        $g = $this->r()['reglas'];
        $this->assertSame([['n' => 15, 'cols' => 3], ['n' => 15, 'cols' => 3]], $g['odf30']);
        $this->assertSame([['n' => 31, 'cols' => 7], ['n' => 30, 'cols' => 7]], $g['odf61']);
        $this->assertSame([['n' => 8, 'cols' => 8]], $g['olt8']);
        $this->assertSame([['n' => 32, 'cols' => 16]], $g['olt32']);
    }

    public function test_numeracion_con_ceros_y_continua_entre_bahias(): void
    {
        $e = $this->r()['etiquetas'];
        $esperado = array_map(fn ($i) => str_pad((string) $i, 2, '0', STR_PAD_LEFT), range(1, 60));
        $this->assertSame($esperado, $e['de60']);
        $this->assertSame('07', $e['sinCeros']);
        $this->assertSame('007', $e['tresCifras']);
        $this->assertSame('03', $e['conTexto']);
        $this->assertSame('IN', $e['sinNumero']);
        $this->assertSame('05', $e['sinNombre']);
        $this->assertSame('00', $e['oltDesdeCero']);
        $this->assertSame(['1', '2', '10', 'IN'], $this->r()['orden']);
        $this->assertSame(['principales' => 2, 'secundarios' => 1], $this->r()['separar']);
        // Muchos «otros» (consolas) no son de servicio: van en la bahía principal, después de los de datos.
        $this->assertSame(['principales' => 32, 'secundarios' => 0, 'primero' => 'in', 'ultimo' => 'console'], $this->r()['separarSwitchConsolas']);
    }

    public function test_tramos_de_u_libres(): void
    {
        $t = $this->r()['tramos'];
        $this->assertSame([['tipo' => 'libre', 'desde' => 1, 'hasta' => 42, 'n' => 42]], $t['vacio']);
        $this->assertSame(['tipo' => 'libre', 'desde' => 8, 'hasta' => 42, 'n' => 35], end($t['criterio1']));
        $this->assertCount(4, $t['criterio1']);
        $this->assertSame(['tipo' => 'libre', 'desde' => 3, 'hasta' => 9, 'n' => 7], $t['huecoViejo'][1]);
        $this->assertSame([['tipo' => 'equipo', 'id' => 1]], $t['lleno']);
        $x = $this->r()['textos'];
        $this->assertSame('U8 a U42 libres (35U)', $x['libres35']);
        $this->assertSame('U5 libre (1U)', $x['libre1']);
        $this->assertSame(['2 U libres · Ventilación', '1 U libres'], $x['marcadas']);
        // #2183: el bloque partido por un equipo se dibuja en dos partes y nunca pasa de la capacidad.
        $this->assertSame(
            [['equipo', null, null], ['libre', 2, 1], ['marcada', 3, 2], ['marcada', 5, 1], ['equipo', null, null], ['marcada', 7, 3]],
            array_map(fn ($m) => [$m['tipo'], $m['desde'] ?? null, $m['n'] ?? null], $t['marcadas'])
        );
        $this->assertSame('Puerto 08 · SC/APC · ocupado → ODF B · Puerto 13', $x['detalle']);
        $this->assertSame('Puerto 02 · Cobre/SFP · libre', $x['detalleLibre']);
    }

    public function test_conector_y_color_por_tipo(): void
    {
        $c = $this->r()['conectores'];
        // #2772: un puerto de fibra sin conector_tipo guardado ya no se pinta APC por defecto: sale «Sin dato».
        $this->assertSame(['clase' => 'sindato', 'texto' => 'Sin dato', 'forma' => 'sc'], $c['vacio']);
        $this->assertSame(['clase' => 'upc', 'texto' => 'LC/UPC', 'forma' => 'lc'], $c['lcUpc']);
        $this->assertSame('cobre', $c['router']['clase']);
        // #2263: OLT y puertos SFP salen del punto único del conector.
        // #2772: el puerto PON sin conector_tipo también sale «sin dato» (el backfill de #2773 se lo pone a los equipos de catálogo).
        $this->assertSame('sindato', $c['olt']['clase']);
        $this->assertSame('cobre', $c['oltConsola']['clase']);
        $this->assertSame(['clase' => 'upc', 'texto' => 'LC/UPC', 'forma' => 'lc'], $c['sfpUpc']);
    }

    public function test_olt_por_tarjetas(): void
    {
        $r = $this->r();
        // #1614: cada tarjeta de 16 en UNA fila de 16; en 2U no caben → aviso, sin encoger
        $this->assertSame([1, 1, 1, 1, 1, 1, 1], array_column($r['olt5_2u']['bloques'], 'filas'));
        $this->assertSame(16, $r['olt5_2u']['cols']);
        $this->assertTrue($r['olt5_2u']['aviso']);
        $this->assertGreaterThanOrEqual(30, $r['olt5_2u']['altoPuerto']);
        // con rack de 640 px: puerto de ~36 px (35.6) y en 7U caben las 5 tarjetas + uplink + consola
        $this->assertGreaterThanOrEqual(35.5, $r['olt5_7u']['anchoPuerto']);
        $this->assertFalse($r['olt5_7u']['aviso']);
        $this->assertFalse($r['olt5_10u']['aviso']);
        // en rack de 520 px no alcanza el ancho → aviso
        $this->assertTrue($r['olt5_7u_rack520']['aviso']);
        $this->assertSame(['2/09', '1/00', '07', '0/03'], $r['etiquetasOlt']);
        // sentido de numeración por tarjeta (data.service_cards[i].order): solo cambia el orden visual
        $t = $r['tarjetas'];
        $this->assertSame('Tarjeta 1 · PON · 16 p', $t[0]['titulo']);
        $this->assertSame('0 → 15', $t[0]['sentido']);
        $this->assertSame(['1/00', '1/01'], $t[0]['primeras']);
        $this->assertSame(0, $t[0]['cero']);
        $this->assertSame('15 ← 0', $t[1]['sentido']);
        $this->assertSame(['2/15', '2/14'], $t[1]['primeras']);
        $this->assertSame('2/00', $t[1]['ultima']);
        $this->assertSame(15, $t[1]['cero']);
        $this->assertSame(1, $t[1]['indice']);
        $this->assertSame('Uplink (WAN) · 1 p', $t[2]['titulo']);
        $this->assertSame('U01', $t[2]['primeras'][0]);
        $this->assertSame(['C01', 'C02'], $t[3]['primeras']);
        $this->assertNull($t[3]['sentido']);
    }

    /** #1615 — zonas por puerto PON en orden visual (ejemplo de Irving con datos genéricos). */
    public function test_zonas_en_orden_visual(): void
    {
        $z = $this->r()['zonas'];
        $this->assertSame(64, $z['total']); // uplink y consola no llevan zona
        // OLT de arriba, tarjetas 0 y 1, izquierda→derecha
        $this->assertSame(['Z1', 'Z16', 'Z17', 'Z32'], [$z['a00'], $z['a15'], $z['a2_00'], $z['a2_15']]);
        // OLT de abajo, derecha→izquierda: el puerto 15 queda a la izquierda → zona 33; el 0 → 48
        $this->assertSame(['Z33', 'Z48', 'Z49', 'Z64'], [$z['b15'], $z['b00'], $z['b2_15'], $z['b2_00']]);
        // primer número de tarjeta por OLT: 0 en la de arriba, 1 en la de abajo
        $this->assertSame('0/00', $z['primeraEtiquetaA']);
        $this->assertSame('1/15', $z['primeraEtiquetaB']);
        // lo guardado no se renumera solo: mover la OLT solo produce diferencias que hay que confirmar
        $this->assertSame(0, $z['sinCambios']);
        $this->assertSame(64, $z['alMoverOlt']);
        $this->assertSame(['Z1' => [1, 2]], $z['repetidas']);
        $this->assertSame([['zona' => 'Z1', 'conflicto' => false], ['zona' => 'Z2', 'conflicto' => false]], $z['faltantes']);
        $this->assertSame(['S1Z12', 'Z3', ''], $z['etiqueta']);
        $this->assertSame([true, true, false, false, false, false], $z['validas']);
        $this->assertSame([0, 1, 4, null], $z['tarjetaVisible']);
        // letra: 12/8.5 px con ancho normal; en celdas angostas baja para no encimarse (mínimo 9/6.5)
        $this->assertEquals([['numero' => 12, 'zona' => 8.5], ['numero' => 11.1, 'zona' => 7.8], ['numero' => 9, 'zona' => 6.5]], $z['fuentes']);
    }

    public function test_ancho_del_rack_sin_mover_racks(): void
    {
        $a = $this->r()['ancho'];
        $this->assertSame(640, $a['solo']);
        $this->assertSame(530, $a['juntos610']);   // 610 entre racks − 80 de pasillo
        $this->assertSame(520, $a['muyJuntos']);   // nunca menos de lo que ya medía
        $this->assertSame(640, $a['lejos']);
        $this->assertSame(600, $a['cuarto']);      // no se sale del cuarto
        $this->assertSame(640, $a['mismaColumna']);
    }

    /**
     * #1657 — hallazgo de Irving: un ODF de 12 columnas × 8 filas salía partido en dos bahías de 8 × 6.
     * Con la cuadrícula pedida (data.cuadricula) se dibuja exacta y numerada por filas; los equipos sin la
     * marca conservan sus bahías.
     */
    public function test_odf_con_cuadricula_pedida_es_una_sola_cuadricula_y_cabe_en_5u(): void
    {
        $c = $this->r()['cuadricula'];
        $this->assertSame(['cols' => 12, 'filas' => 8, 'buffer' => true, 'preset' => 'tia598_12', 'origen' => 'izq'], $c['cq']);
        $this->assertSame([[96, 12, 8]], $c['u5']['bahias'], 'Una sola cuadrícula de 12 × 8');
        // #1663: en modo buffer cuentan los dos encabezados de colores de fibra: 12 × 8 cabe en 6U (en 5U avisa).
        $this->assertTrue($c['u5']['aviso'], 'En 5U, con los dos encabezados, no caben 8 filas: avisa (no encoge)');
        $this->assertFalse($c['u6']['aviso'], 'En 6U cabe con el mínimo de ODF grande');
        $this->assertGreaterThanOrEqual(30, $c['u6']['anchoPuerto']);
        $this->assertGreaterThanOrEqual(26, $c['u6']['altoPuerto']);
        $this->assertFalse($c['u5SinAbajo']['aviso'], '#1672: con la franja de abajo apagada, 12 × 8 con buffer cabe en 5U');
        $this->assertFalse($c['sinBuffer5u']['aviso'], 'Sin buffer (sin encabezados) 12 × 8 cabe en 5U');
        $this->assertTrue($c['u4']['aviso'], 'En 4U no caben 8 filas: avisa (no encoge)');
        $this->assertSame([[48, 8, 6], [48, 8, 6]], $c['legado4u']['bahias'], 'Sin la marca sigue igual que antes');
        $this->assertSame([[96, 16, 6]], $c['cols16']['bahias'], 'Respeta las columnas pedidas aunque no sean 12');
        $this->assertNull($c['sinMarca']);
        $this->assertNull($c['noOdf']);
    }

    public function test_numeracion_por_filas_y_colores_tia_598_por_buffer(): void
    {
        $c = $this->r()['cuadricula'];
        $this->assertSame([['fila' => 1, 'columna' => 1], ['fila' => 1, 'columna' => 12], ['fila' => 2, 'columna' => 1], ['fila' => 2, 'columna' => 12], ['fila' => 8, 'columna' => 12]], $c['filaColumna']);
        $this->assertSame([1, 13, 96], $c['numero']);
        $this->assertSame([['Azul', 1, 'Azul'], ['Naranja', 1, 'Azul'], ['Aqua', 1, 'Azul'], ['Azul', 2, 'Naranja'], ['Azul', 3, 'Verde'], ['Aqua', 8, 'Negro']], $c['colores']);
        $this->assertNull($c['sinLista'], 'Preset «sin colores»: no hay color de hilo');
        $this->assertSame('Puerto 08 · Buffer 1 azul · fibra 8 negro · SC/APC · libre', $c['texto']);
        $this->assertSame('Puerto 08 · SC/APC · libre', $c['textoSinHilo']);
        $this->assertFalse($c['buffer10'], 'El modo buffer solo vale con 12 columnas');
        $this->assertSame('tia598_12', $c['presetRaro']);
        $this->assertSame('ninguno', $c['sinColores']);
        $this->assertSame([true, true, false], $c['sugerir']);
    }

    public function test_ancho_de_la_cuadricula_con_los_minimos(): void
    {
        $c = $this->r()['cuadricula'];
        $this->assertTrue($c['ancho']['cabe']);
        $this->assertSame(12, $c['ancho']['fuente']);
        $this->assertEqualsWithDelta(42.5, $c['ancho']['anchoPuerto'], 0.05);
        $this->assertFalse($c['anchoAngosto']['cabe'], '24 columnas en un rack de 520 px no caben con el mínimo');
        // En un rack angosto el rótulo pasa a corto («B3») y el puerto conserva el mínimo de 30 px.
        $this->assertSame(26, $c['anchoRotuloNormal'], '#1672: el rótulo es siempre el corto');
        $this->assertSame('Puerto 87 · Buffer 8 negro · fibra 3 verde · SC/APC · ocupado → ODF B · Puerto 13', $c['tooltip87']);
        $this->assertSame(26, $c['angosto']['anchoRotulo']);
        $this->assertGreaterThanOrEqual(30, $c['angosto']['anchoPuerto']);
        $this->assertFalse($c['angosto']['aviso']);
        $this->assertSame(['Buffer 3', 'B3'], $c['textoBuffer']);
    }

    /** #1663 — encabezado de colores de fibra (12 columnas, dos letras) y tooltip «Buffer N color · fibra M color». */
    public function test_encabezado_de_fibras_y_tooltip_del_buffer(): void
    {
        $c = $this->r()['cuadricula'];
        $this->assertSame(['AZ:Azul', 'NA:Naranja', 'VE:Verde', 'CA:Café', 'GR:Gris', 'BL:Blanco', 'RO:Rojo', 'NE:Negro', 'AM:Amarillo', 'VI:Violeta', 'RS:Rosa', 'AQ:Aqua'], $c['encabezado']);
        $this->assertSame([], $c['encabezadoSinColores'], 'Preset «sin colores»: sin encabezado');
        $this->assertSame('Buffer 3 verde · fibra 5 gris', $c['tooltip29']);
    }

    /** #1663 — router/switch con el motor único: 24 de cobre + 4 SFP+ con origen derecha, 2 filas y U. */
    public function test_router_y_switch_con_el_motor_unico(): void
    {
        $m = $this->r()['motor'];
        $this->assertSame('28 ← 1', $m['regla']);
        $this->assertSame(28, $m['columnas']);
        $this->assertSame(1, $m['secundarios'], 'La consola va aparte');
        // [id, número del camino, tipo, fila, columna]: el SFP+ «01» (id 100) es el 25 y queda a la izquierda.
        $this->assertSame([[1, 1, 'Cobre', 1, 28], [24, 24, 'Cobre', 1, 5], [100, 25, 'SFP+', 1, 4], [103, 28, 'SFP+', 1, 1]], $m['lugares']);
        $this->assertSame(['regla' => '2 filas · impares arriba', 'filas' => 2, 'columnas' => 14, 'p2' => [2, 1]], $m['dos']);
        $this->assertSame([[28, 14, 2], [1, 1, 1]], $m['bahia1u']['bahias']);
        $this->assertTrue($m['bahia1u']['aviso'], 'Con 2 filas en 1U avisa (no encoge)');
        $this->assertNull($m['sinDisposicion'], 'Sin la marca: se dibuja como siempre');
        $this->assertNull($m['olt'], 'La OLT usa sus tarjetas (su sentido es el origen del mismo motor)');
        $this->assertSame(['15 ← 0', '0 → 15'], $m['sentidoOlt']);
        $this->assertSame(['regla' => '18 ← 1', 'secundarios' => 0, 'tercero' => [10, 'Consola']], $m['muchasConsolas'], 'Más de 4 consolas siguen la numeración, como en la placa de siempre');
    }

    public function test_panel_con_origen_derecha_espeja_cada_fila_sin_cambiar_numeros(): void
    {
        $o = $this->r()['panelOrigen'];
        $this->assertSame('der', $o['der']);
        $this->assertSame('izq', $o['izq']);
        $this->assertSame('izq', $o['bufferIgnora'], 'En modo buffer de 12 las columnas son las fibras');
        $this->assertSame([4, 3, 2, 1, 8, 7, 6, 5], $o['espejo']);
        $this->assertSame([1, 2, 3, 4, 5, 6], $o['sinEspejo']);
        $this->assertSame([3, 2, 1, 5, 4], $o['incompleta']);
        $this->assertSame([null, null, null, null, null, null, 7, 12], $o['columnasUltima'], '#1693: la última fila incompleta se ancla a la derecha');
        $this->assertNull($o['columnasUltimaIzq']);
        $this->assertNull($o['columnasUltimaCompleta']);
    }

    public function test_grupos_de_puertos_muestran_su_rango_al_crear_y_al_editar(): void
    {
        $g = $this->r()['gruposRango'];
        $this->assertSame([['Cobre', '1–24'], ['SFP+', '25–28']], $g['crear']);
        $this->assertSame([['Cobre', '1–8'], ['SFP+', '9']], $g['editar'], 'La consola no cuenta');
    }

    public function test_si_no_caben_a_lo_ancho_solo_se_ven_columnas_enteras(): void
    {
        $c = $this->r()['columnasEnteras'];
        ['desde' => $desde, 'hasta' => $hasta] = $c['izq'][0];
        $derechaDe = fn (int $col) => $c['padX'] + $col * $c['anchoPuerto'] + ($col - 1) * $c['gap'];
        $this->assertSame(1, $desde);
        $this->assertLessThanOrEqual($c['ancho'] - $c['franja'], $derechaDe($hasta), 'La última visible entra completa, antes del aviso');
        $this->assertGreaterThan($c['ancho'] - $c['franja'], $derechaDe($hasta + 1), 'No se oculta un puerto que sí cabía');
        // Anclado a la derecha es el espejo: se ven las últimas columnas.
        $this->assertSame(18, $c['der'][0]['hasta']);
        $this->assertSame(18 - $hasta + 1, $c['der'][0]['desde']);
        $this->assertNull($c['holgado'], 'Si caben todos no se oculta nada');
        $this->assertNull($c['sinAncho']);
    }

    public function test_con_el_puerto_1_a_la_derecha_y_recorte_la_rejilla_se_ancla_a_la_derecha(): void
    {
        $a = $this->r()['anclaDer'];
        $this->assertTrue($a['aviso'], 'En ese ancho no caben: se avisa');
        $this->assertFalse($a['avisoHolgado']);
        $this->assertGreaterThan($a['anchoZona'], $a['anchoRejilla'], 'La rejilla sí rebasa el ancho');
        $this->assertTrue($a['primeroALaDerecha'], 'El puerto 1 es la última columna (borde derecho, el que queda visible)');
        $this->assertTrue($a['ultimoALaIzquierda'], 'Los números altos quedan a la izquierda: lo recortado');
        $this->assertSame(['der', 'izq', 'izq', 'izq'], $a['ancla'], 'Solo origen der con aviso se ancla a la derecha; sin recorte nada cambia');
        $this->assertSame(1, $a['izqPrimero']);
    }
}
