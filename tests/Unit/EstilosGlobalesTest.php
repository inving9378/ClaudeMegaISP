<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Desde que app.js se dividió por módulo (21-dic), un estilo solo llega a las páginas que bajan el archivo donde
 * vive. Dos cosas que antes llegaban «de rebote» a todo el sistema y dejaron de hacerlo:
 * - el CSS del selector de fechas (@vuepic/vue-datepicker): solo lo importaban Finanzas, Tickets y Vendedores, y en
 *   Tareas y en los demás formularios salía sin estilos (un calendario gigante bajo el campo);
 * - las reglas que evitan que Bootstrap (.row > *) estire los botones, barras y pestañas de Quasar.
 */
class EstilosGlobalesTest extends TestCase
{
    private const RAIZ = __DIR__ . '/../../resources/';

    public function test_quien_usa_el_selector_de_fechas_importa_su_css(): void
    {
        $usan = 0;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::RAIZ . 'js', \FilesystemIterator::SKIP_DOTS)) as $f) {
            if (! in_array($f->getExtension(), ['vue', 'js'], true)) {
                continue;
            }
            $codigo = file_get_contents($f->getPathname());
            if (! preg_match('/^\s*import\s+\w+\s+from\s+[\'"]@vuepic\/vue-datepicker[\'"]/m', $codigo)) {
                continue;
            }
            $usan++;
            $this->assertMatchesRegularExpression(
                '/^\s*import\s+[\'"]@vuepic\/vue-datepicker\/dist\/main\.css[\'"]/m',
                $codigo,
                "{$f->getFilename()} usa VueDatePicker y no importa @vuepic/vue-datepicker/dist/main.css"
            );
        }
        $this->assertGreaterThan(0, $usan);
    }

    public function test_las_reglas_de_quasar_dentro_de_filas_de_bootstrap_van_en_el_css_de_todas_las_paginas(): void
    {
        $this->assertMatchesRegularExpression('/^@use "base\/quasar_bootstrap";/m', file_get_contents(self::RAIZ . 'sass/app.scss'));

        $reglas = file_get_contents(self::RAIZ . 'sass/base/_quasar_bootstrap.scss');
        $this->assertMatchesRegularExpression('/\.q-toolbar\.row,\s*\.q-item\.row,\s*\.q-tabs\.row\s*\{\s*--bs-gutter-x: 0px !important;/', $reglas);
        $this->assertMatchesRegularExpression('/\.q-btn,[^{]*\.q-icon,[^{]*\{\s*width: auto !important;/', $reglas);
    }
}
