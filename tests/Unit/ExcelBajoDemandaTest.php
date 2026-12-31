<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * #3433: SheetJS (xlsx, 273 KB) ya no va en app.js. Se baja al exportar con `await cargarExcel()`
 * (helpers/excel.js), en js/modulos/excel.<huella>.js. Importar xlsx en otro archivo lo regresaría al núcleo
 * (Datatable) o lo copiaría en el archivo de su módulo.
 */
class ExcelBajoDemandaTest extends TestCase
{
    public function test_solo_el_cargador_pide_la_libreria_de_excel(): void
    {
        $raiz = realpath(__DIR__ . '/../../resources/js') . '/';
        $hallados = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($raiz, \FilesystemIterator::SKIP_DOTS)) as $f) {
            $texto = in_array($f->getExtension(), ['js', 'vue'], true) ? self::sinComentarios(file_get_contents($f->getPathname())) : '';
            if (preg_match('/(?:\bfrom\s*|\bimport\s*\(\s*|\bimport\s*|\brequire\s*\(\s*)[\'"]xlsx[\'"]/s', $texto)) {
                $hallados[] = substr($f->getPathname(), strlen($raiz));
            }
        }
        $this->assertSame(['helpers/excel.js'], $hallados);
    }

    public function test_el_cargador_la_baja_con_import_dinamico(): void
    {
        $excel = file_get_contents(__DIR__ . '/../../resources/js/helpers/excel.js');
        $this->assertMatchesRegularExpression('/import\(\s*\/\*[^*]*webpackExports[^*]*\*\/\s*"xlsx"\s*\)/', $excel);
        $this->assertDoesNotMatchRegularExpression('/\bfrom\s*[\'"]xlsx[\'"]/', self::sinComentarios($excel));
    }

    /** Los comentarios pueden citar el import prohibido para explicarlo (y el de import() lleva webpackExports). */
    private static function sinComentarios(string $codigo): string
    {
        return preg_replace(['#/\*.*?\*/#s', '#(^|[^:])//[^\n]*#'], ['', '$1'], $codigo);
    }
}
