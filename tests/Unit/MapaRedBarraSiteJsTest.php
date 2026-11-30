<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * #2065 — barra de «Configurar site»: interruptor de conexiones, caché y botón de rutas encendidas.
 * Corre el código real en Node (tests/Unit/js/barraSite.harness.mjs).
 */
class MapaRedBarraSiteJsTest extends TestCase
{
    private const APAGAR = 'Apagar todas las rutas, incluidas las de otros sites y del mapa';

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
        exec(escapeshellarg($node) . ' ' . escapeshellarg(__DIR__ . '/js/barraSite.harness.mjs') . ' ' . escapeshellarg(dirname(__DIR__, 2)) . ' 2>&1', $lineas, $codigo);
        $salida = implode("\n", $lineas);
        $this->assertSame(0, $codigo, "El arnés de Node falló:\n{$salida}");
        $r = json_decode((string) end($lineas), true);
        $this->assertIsArray($r, $salida);

        return self::$r = $r;
    }

    public function test_el_interruptor_muestra_y_oculta_todas_las_lineas(): void
    {
        $r = $this->r();
        $this->assertSame([0, 'Ver conexiones', false], $r['alAbrir']);
        $this->assertSame('Cargando conexiones…', $r['cargando']);
        $this->assertSame([3, 'Ocultar conexiones', true], $r['mostrar']);
        $this->assertSame([0, 'Ver conexiones', false], $r['ocultar']);
        $this->assertSame([1, 'Ocultar conexiones', true], $r['unOjo']);
        $this->assertSame([0, 'Ver conexiones', false], $r['ocultaElOjo']);
    }

    public function test_la_segunda_apertura_pinta_lo_guardado_sin_esperar_y_refresca_si_cambio(): void
    {
        $r = $this->r();
        $this->assertSame(['completas'], $r['primeraVez']);
        $this->assertSame([3, 'Ocultar conexiones', true, ['version'], [false, false, false]], $r['alInstante']);
        $this->assertSame(['version'], $r['sinCambios']);
        $this->assertSame([['version', 'completas'], ['v2', 'v2', 'v2'], 'v2', 3], $r['refrescada']);
    }

    public function test_editar_invalida_la_cache(): void
    {
        $r = $this->r();
        $this->assertSame([null], $r['invalidada']);
        $this->assertSame(['completas'], $r['trasEditar']);
        $this->assertSame([null, null], $r['cruzada']);
        $this->assertSame([null, 3], $r['sinAlmacen']);
        $this->assertSame('mapared-conexiones:7:v1', $r['clave']);
        $this->assertSame([true, true, true, false, false, false, false], $r['escrituras']);
    }

    public function test_boton_de_rutas_contador_textos_y_reencender(): void
    {
        $r = $this->r();
        $this->assertSame([0, 'No hay rutas encendidas'], $r['rojoVacio']);
        $this->assertSame([0, 'No hay rutas encendidas'], $r['clicVacio']);
        $this->assertSame([1, self::APAGAR . ' (1 ruta encendida)'], $r['una']);
        $this->assertSame([2, self::APAGAR . ' (2 rutas encendidas)'], $r['dos']);
        $this->assertSame([0, 'Volver a encender las últimas rutas', false], $r['apagadas']);
        $this->assertSame([0, 'Volver a encender las últimas rutas', false], $r['reabrir']);
        $this->assertSame([2, self::APAGAR . ' (2 rutas encendidas)', true, ['odf-port-out-1', 'odf-port-out-2']], $r['reencendidas']);
        // Apagadas una por una desde sus puertos: el botón reenciende las dos.
        $this->assertSame(['odf-port-out-1', 'odf-port-out-2'], $r['unaPorUna']);
        // #2311 — dos de este site, una de otro y una del mapa: misma cifra y se apagan todas.
        $this->assertSame([4, self::APAGAR . ' (4 rutas encendidas)'], $r['todasLasListas']);
        $this->assertSame([0, 'Volver a encender las últimas rutas', [], []], $r['todasApagadas']);
        $this->assertSame(['hilo-5', 'odf-port-out-1', 'odf-port-out-2', 'zona-9'], $r['todasDeVuelta']);
        // Solo hay rutas fuera de este site: el botón las apaga, no reenciende.
        $this->assertSame([[1, true], [0, []]], $r['soloDeFuera']);
        // Lo que el mapa guarda con el site ya abierto entra a la cuenta al releer.
        $this->assertSame([0, 1], $r['releida']);
        $this->assertCount(12, $r['tope']);
        $this->assertSame(['nueva', 'p0', 'p1'], array_slice($r['tope'], 0, 3));
    }

    public function test_la_barra_usa_el_icono_propio_y_los_atributos_de_teclado(): void
    {
        $base = dirname(__DIR__, 2) . '/resources/js/components/module/mapared/components/';
        $vue = file_get_contents($base . 'configuration/SiteConfiguration.vue');
        $this->assertStringContainsString('<icono-rutas :encendidas="todasLasRutas.length > 0" />', $vue);
        $this->assertStringContainsString(':aria-pressed="lineasVisibles ? \'true\' : \'false\'"', $vue);
        $this->assertStringNotContainsString('icon="fa fa-thumbtack" :title="`Apagar', $vue);
        $this->assertStringContainsString('mr-icono-rutas--off', file_get_contents($base . 'others/IconoRutas.vue'));
    }
}
