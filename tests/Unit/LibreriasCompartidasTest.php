<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * #3437: lo que comparten 2 o más archivos de módulo (js/modulos/) sale a un archivo común que baja una sola
 * vez, en lugar de ir copiado dentro de cada módulo. Laravel Mix apaga ese reparto (cacheGroups default:false),
 * por eso webpack.mix.js declara el grupo `compartidos`. Dos condiciones lo hacen seguro:
 * - chunks "async": solo reparte lo que se baja bajo demanda. Si tocara app.js o portal-flotas.js, el layout
 *   tendría que cargar archivos extra que no tiene en sus etiquetas <script> y las páginas no arrancarían.
 * - sin `name`: cada combinación de módulos tiene su propio archivo. Con un nombre fijo todo lo compartido
 *   quedaría en un solo archivo, y cada pantalla bajaría también lo que solo usan otras.
 */
class LibreriasCompartidasTest extends TestCase
{
    private const RAIZ = __DIR__ . '/../../';

    private static function grupoCompartidos(): string
    {
        $mix = file_get_contents(self::RAIZ . 'webpack.mix.js');
        preg_match('#^\s*compartidos: \{([^}]*)\},$#m', $mix, $m);

        return $m[1] ?? '';
    }

    public function test_webpack_reparte_lo_que_comparten_dos_o_mas_modulos(): void
    {
        $grupo = self::grupoCompartidos();
        $this->assertNotSame('', $grupo, 'Falta el grupo `compartidos` en las cacheGroups de webpack.mix.js.');
        $this->assertMatchesRegularExpression('#\bminChunks: 2\b#', $grupo);
    }

    public function test_el_reparto_solo_toca_lo_que_baja_bajo_demanda(): void
    {
        $grupo = self::grupoCompartidos();
        $this->assertMatchesRegularExpression('#\bchunks: "async"#', $grupo, 'Con otro valor partiría app.js y el layout no cargaría las partes.');
        $this->assertDoesNotMatchRegularExpression('#\bname:#', $grupo, 'Un nombre fijo junta todo lo compartido en un archivo que bajarían todas las pantallas.');
    }
}
