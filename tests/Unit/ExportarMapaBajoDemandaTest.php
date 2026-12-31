<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * #3436: jsPDF y JSZip ya no van fijos en los archivos de Mapa de red y Mapas. Bajan al exportar
 * (helpers/exportarMapa.js) y los dos módulos comparten el mismo archivo. Importarlos en otro lado los
 * regresaría al archivo de su módulo.
 */
class ExportarMapaBajoDemandaTest extends TestCase
{
    public function test_solo_el_helper_de_exportar_pide_jspdf_y_jszip(): void
    {
        $this->assertSame(['helpers/exportarMapa.js'], $this->quienImporta('#(?:\bfrom\s*|\bimport\s*\(?\s*(?:/\*[^*]*\*/\s*)?|\brequire\s*\(\s*)[\'"](?:jspdf|jszip)[\'"]#'));
    }

    public function test_el_helper_las_pide_con_import_dinamico(): void
    {
        $helper = self::sinComentarios(file_get_contents(__DIR__ . '/../../resources/js/helpers/exportarMapa.js'));
        $this->assertMatchesRegularExpression('#import\(/\*[^*]*webpackChunkName: "exportar-pdf"[^*]*\*/ "jspdf"\)#', $helper);
        $this->assertMatchesRegularExpression('#import\(/\*[^*]*webpackChunkName: "exportar-zip"[^*]*\*/ "jszip"\)#', $helper);
        $this->assertDoesNotMatchRegularExpression('#\bfrom\s*[\'"](?:jspdf|jszip)[\'"]#', $helper);
    }

    /** Los comentarios pueden citar el import prohibido para explicarlo; los de webpack se conservan. */
    private static function sinComentarios(string $codigo): string
    {
        return preg_replace(['#/\*(?!\s*webpack).*?\*/#s', '#(^|[^:])//[^\n]*#'], ['', '$1'], $codigo);
    }

    /** @return string[] archivos de resources/js (ruta relativa) cuyo texto coincide con el patrón */
    private function quienImporta(string $patron): array
    {
        $raiz = realpath(__DIR__ . '/../../resources/js') . '/';
        $hallados = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($raiz, \FilesystemIterator::SKIP_DOTS)) as $f) {
            if (in_array($f->getExtension(), ['js', 'vue'], true) && preg_match($patron, self::sinComentarios(file_get_contents($f->getPathname())))) {
                $hallados[] = substr($f->getPathname(), strlen($raiz));
            }
        }
        sort($hallados);

        return $hallados;
    }
}
