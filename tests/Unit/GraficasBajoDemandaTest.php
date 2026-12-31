<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * #3431: ApexCharts (937 KB) ya no va en app.js. `<apexchart>` sigue siendo global, pero diferido
 * (helpers/graficas.js), y la librería baja en js/modulos/graficas.<huella>.js la primera vez que una pantalla
 * pinta una gráfica. Importar vue3-apexcharts en otro archivo la regresaría al núcleo o la copiaría en el
 * archivo de su módulo.
 */
class GraficasBajoDemandaTest extends TestCase
{
    public function test_solo_el_archivo_de_graficas_importa_apexcharts(): void
    {
        $this->assertSame(['helpers/graficasCarga.js'], $this->quienImporta('/(?:\bfrom\s*|\bimport\s*|\brequire\s*\(\s*)[\'"](?:vue3-apexcharts|apexcharts)[\'"]/'));
    }

    public function test_al_archivo_de_graficas_solo_se_llega_bajo_demanda(): void
    {
        $this->assertSame([], $this->quienImporta('/(?:\bfrom\s*|\bimport\s*)[\'"][^\'"]*graficasCarga(?:\.js)?[\'"]/'));
        $graficas = file_get_contents(__DIR__ . '/../../resources/js/helpers/graficas.js');
        $this->assertMatchesRegularExpression('/import\(\s*\/\*[^*]*\*\/\s*"\.\/graficasCarga"\s*\)/', $graficas);
        $this->assertMatchesRegularExpression('/app\.component\("apexchart", Apexchart\)/', file_get_contents(__DIR__ . '/../../resources/js/app.js'));
    }

    /** Los comentarios pueden citar el import prohibido para explicarlo. */
    private static function sinComentarios(string $codigo): string
    {
        return preg_replace(['#/\*.*?\*/#s', '#(^|[^:])//[^\n]*#'], ['', '$1'], $codigo);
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
