<?php

namespace Tests\Unit;

use App\Modules\Addons\MapaRed\Support\FiberColorScheme;
use PHPUnit\Framework\TestCase;

/**
 * #1337 — el módulo Mapas viejo comparte con el Mapa de Red dos piezas del helper único de colores:
 * `resources/js/composables/useMapConnections.js` (`getColorFromPort`, que lee el color GUARDADO del
 * hilo para pintar cada puerto) y `config/fibers_color.php` (color de los hilos nuevos que crea
 * `App\Models\MapLayer::createFibers`).
 *
 * Decisión de Irving (2026-11-12): quedan compartidas con la condición de que el módulo viejo siga
 * leyendo bien lo que ya tiene guardado — un hilo de la posición 12 guardado como `indigo-11` sale
 * aqua, no sin color ni con error. Corre la función REAL en Node (tests/Unit/js/colorPuerto.harness.mjs)
 * con datos sintéticos.
 */
class MapasViejoColorHeredadoTest extends TestCase
{
    private static ?array $puertos = null;

    private static function raiz(): string
    {
        return dirname(__DIR__, 2);
    }

    /** Resultado de getColorFromPort por caso, calculado una sola vez. */
    private function puertos(): array
    {
        if (self::$puertos !== null) {
            return self::$puertos;
        }

        $node = trim((string) shell_exec('command -v node 2>/dev/null'));
        if ($node === '') {
            $this->markTestSkipped('Node no está instalado: no se puede correr el JavaScript real.');
        }

        $cmd = escapeshellarg($node) . ' '
            . escapeshellarg(__DIR__ . '/js/colorPuerto.harness.mjs') . ' '
            . escapeshellarg(self::raiz()) . ' 2>&1';
        exec($cmd, $lineas, $codigo);
        $salida = implode("\n", $lineas);

        $this->assertSame(0, $codigo, "El arnés de Node falló:\n{$salida}");
        $datos = json_decode($salida, true);
        $this->assertIsArray($datos, "Salida inesperada del arnés:\n{$salida}");

        return self::$puertos = $datos;
    }

    public function test_hilo_12_guardado_como_indigo_11_sale_aqua_en_el_modulo_viejo(): void
    {
        foreach (['viejo', 'red'] as $modulo) {
            $p = $this->puertos()["{$modulo}.indigo_guardado"];
            $this->assertSame('cyan-11', $p['color'], "{$modulo}: indigo-11 guardado debe pintarse aqua");
            $this->assertSame('black', $p['textColor'], "{$modulo}: texto legible sobre aqua");
        }

        // El servidor lee el mismo dato con la misma regla.
        $this->assertSame('Aqua', FiberColorScheme::resolver('indigo-11')['nombre']);
        $this->assertSame('cyan-11', FiberColorScheme::resolver('indigo-11')['token']);
    }

    public function test_el_color_aqua_existe_en_la_paleta_que_se_sirve(): void
    {
        $css = file_get_contents(self::raiz() . '/public/plugins/quasar/css/quasar.prod.css');
        $this->assertNotFalse($css);

        // Un q-btn con color="cyan-11" usa estas clases: si faltaran, el puerto saldría sin color.
        $this->assertStringContainsString('.bg-cyan-11{', $css);
        $this->assertStringContainsString('.text-cyan-11{', $css);
    }

    public function test_los_hilos_nuevos_del_modulo_viejo_se_guardan_como_cyan_11_y_tambien_salen_aqua(): void
    {
        // MapLayer::createFibers asigna config('fibers_color')[$posicion - 1].
        $colores = require self::raiz() . '/config/fibers_color.php';
        $this->assertCount(12, $colores);
        $this->assertSame('cyan-11', $colores[11]);

        foreach (['viejo', 'red'] as $modulo) {
            $p = $this->puertos()["{$modulo}.cyan_nuevo"];
            $this->assertSame('cyan-11', $p['color']);
            $this->assertSame('black', $p['textColor']);
        }
    }

    public function test_lo_guardado_fuera_del_codigo_de_colores_no_truena(): void
    {
        $p = $this->puertos();

        foreach (['viejo', 'red'] as $modulo) {
            // Un color normal sigue igual.
            $this->assertSame('blue-7', $p["{$modulo}.azul"]['color']);
            $this->assertSame('white', $p["{$modulo}.azul"]['textColor']);

            // Hilo sin color: igual que antes de #1337 (sin color propio, texto blanco), sin error.
            $this->assertNull($p["{$modulo}.sin_color"]['color']);
            $this->assertSame('white', $p["{$modulo}.sin_color"]['textColor']);

            // Un valor que no es del código de colores se respeta tal cual, sin error.
            $this->assertSame('magenta-3', $p["{$modulo}.desconocido"]['color']);

            // Tubo 13 (troncal de más de 144 hilos): el borde cicla al color del tubo 1 en vez de tronar.
            $this->assertSame('cyan-11', $p["{$modulo}.tubo_13"]['color']);
            $this->assertStringContainsString('#1e88e5', $p["{$modulo}.tubo_13"]['border']);
        }

        // Puerto sin conexión: gris, como siempre.
        $this->assertSame('grey-1', $p['viejo.sin_conexion']['color']);
    }
}
