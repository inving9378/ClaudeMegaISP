<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * #3435: una sola copia de jQuery, la suelta del layout (assets/libs/jquery). Carga antes de app.js y
 * webpack.mix.js declara "jquery" como externo, así que bootstrap.js y toastr usan esa misma window.jQuery.
 * Antes app.js traía además la 3.7.1 de npm y el layout la reemplazaba en window.$ al cargar la suelta después.
 */
class UnaCopiaJqueryTest extends TestCase
{
    private const RAIZ = __DIR__ . '/../../';

    public function test_jquery_es_externo_en_webpack(): void
    {
        $mix = file_get_contents(self::RAIZ . 'webpack.mix.js');
        $this->assertMatchesRegularExpression('#^mix\.webpackConfig\(\{ externals: \{ jquery: "jQuery" \} \}\);$#m', $mix);
    }

    public function test_el_layout_carga_jquery_antes_de_app_js(): void
    {
        $html = preg_replace('#\{\{--.*?--\}\}#s', '', file_get_contents(self::RAIZ . 'app/Modules/Core/Layout/views/vendor-scripts.blade.php'));
        $jquery = strpos($html, "assets/libs/jquery/jquery.min.js");
        $app = strpos($html, "js/app.js");
        $this->assertNotFalse($jquery);
        $this->assertNotFalse($app);
        $this->assertLessThan($app, $jquery, 'jQuery tiene que cargar antes de app.js: toastr la pide al evaluarse.');
        $this->assertSame(1, substr_count($html, 'jquery.min.js'));
    }
}
