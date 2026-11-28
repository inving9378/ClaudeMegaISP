<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * #1671 — orden de las acciones de la cabecera de un equipo del mapa (helper/cabeceraEquipo.js).
 * Corre el JS real con Node y solo datos genéricos.
 */
class MapaRedCabeceraEquipoJsTest extends TestCase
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
        exec(escapeshellarg($node) . ' ' . escapeshellarg(__DIR__ . '/js/cabeceraEquipo.harness.mjs') . ' ' . escapeshellarg(dirname(__DIR__, 2)) . ' 2>&1', $lineas, $codigo);
        $salida = implode("\n", $lineas);
        $this->assertSame(0, $codigo, "El arnés de Node falló:\n{$salida}");

        return self::$r = json_decode($salida, true);
    }

    public function test_orden_exacto_por_tipo_con_permiso(): void
    {
        $r = $this->r();
        $this->assertSame(['ver', 'editar', 'intercambiar', 'acercar', 'eliminar'], $r['organizer']['edita']);
        $this->assertSame(['ver', 'editar', 'acercar', 'eliminar'], $r['router']['edita']);
        $this->assertSame(['ver', 'editar', 'acercar', 'eliminar'], $r['switch']['edita']);
        $this->assertSame(['ver', 'editar', 'ligar-olt', 'acercar', 'eliminar'], $r['olt']['edita']);
        $this->assertSame(['ver', 'editar', 'aviso-u', 'acercar', 'eliminar'], $r['router']['editaConAviso']);
    }

    public function test_sin_permiso_no_hay_editar_ni_intercambiar_ni_eliminar(): void
    {
        $r = $this->r();
        foreach (['organizer', 'router', 'switch', 'olt', 'splitter', 'panel'] as $tipo) {
            foreach (['lectura', 'lecturaConAviso'] as $k) {
                foreach (['editar', 'intercambiar', 'eliminar'] as $prohibida) {
                    $this->assertNotContains($prohibida, $r[$tipo][$k], "$tipo/$k");
                }
            }
        }
        $this->assertSame(['ver', 'acercar'], $r['router']['lectura']);
        $this->assertSame(['ver', 'ligar-olt', 'acercar'], $r['olt']['lectura']);
    }

    public function test_ver_siempre_primero_y_eliminar_siempre_ultimo(): void
    {
        foreach ($this->r() as $tipo => $casos) {
            if (!is_array($casos) || !isset($casos['edita'])) {
                continue;
            }
            foreach ($casos as $k => $lista) {
                $this->assertSame('ver', $lista[0], "$tipo/$k");
                if (in_array('eliminar', $lista, true)) {
                    $this->assertSame('eliminar', end($lista), "$tipo/$k");
                }
            }
        }
        $this->assertSame(['ver', 'acercar'], $this->r()['sinArgumentos']);
    }

    public function test_panel_sin_formulario_no_tiene_editar(): void
    {
        $this->assertSame(['ver', 'acercar', 'eliminar'], $this->r()['panel']['edita']);
    }

    public function test_variante_lista_orden_exacto(): void
    {
        $r = $this->r();
        $this->assertSame(['ver', 'editar', 'intercambiar', 'eliminar'], $r['organizer']['listaEdita']);
        $this->assertSame(['ver', 'editar', 'intercambiar', 'eliminar'], $r['splitter']['listaEdita']);
        $this->assertSame(['ver', 'editar', 'agregar-puertos', 'eliminar'], $r['olt']['listaEdita']);
        $this->assertSame(['ver', 'editar', 'eliminar'], $r['router']['listaEdita']);
        $this->assertSame(['ver', 'editar', 'eliminar'], $r['switch']['listaEdita']);
        foreach (['organizer', 'router', 'switch', 'olt', 'splitter'] as $tipo) {
            $this->assertSame(['ver'], $r[$tipo]['listaLectura'], "$tipo sin permiso");
        }
    }
}
