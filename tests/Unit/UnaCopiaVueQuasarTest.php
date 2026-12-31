<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * #3432: Vue y Quasar se cargan una sola vez, dentro de app.js. Antes el layout cargaba además vue.global 3.2
 * y quasar.umd sueltos, y avisos, diálogos y la pantalla de carga corrían sobre esa copia vieja. Ahora
 * resources/js/quasarGlobal.js publica window.Quasar con la copia de app.js, y tiene que ser su primer import
 * para existir antes que cualquier otro módulo.
 */
class UnaCopiaVueQuasarTest extends TestCase
{
    private const RAIZ = __DIR__ . '/../../';

    public function test_los_layouts_no_cargan_vue_ni_quasar_sueltos(): void
    {
        foreach ([
            'app/Modules/Core/Layout/views/vendor-scripts.blade.php',
            'app/Modules/Addons/PortalCliente/views/layouts/portal.blade.php',
        ] as $layout) {
            $html = preg_replace('#\{\{--.*?--\}\}#s', '', file_get_contents(self::RAIZ . $layout));
            $this->assertDoesNotMatchRegularExpression('#plugins/quasar/(js|icon-set)/[^"\']+\.js#', $html, $layout);
        }
    }

    public function test_app_js_publica_su_quasar_antes_que_todo(): void
    {
        $global = file_get_contents(self::RAIZ . 'resources/js/quasarGlobal.js');
        $this->assertMatchesRegularExpression('#^import Quasar from "\.\./\.\./public/plugins/quasar/js/quasar\.umd\.prod";$#m', $global);
        $this->assertMatchesRegularExpression('#^window\.Quasar = Quasar;$#m', $global);

        $app = file_get_contents(self::RAIZ . 'resources/js/app.js');
        preg_match_all('#^(?:import\b|require\()#m', $app, $m, PREG_OFFSET_CAPTURE);
        $primero = substr($app, $m[0][0][1], 80);
        $this->assertStringStartsWith('import Quasar from "./quasarGlobal";', $primero);
    }
}
