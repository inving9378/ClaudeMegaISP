<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * app.js lo baja cada página. Las librerías pesadas que solo usan unas pantallas o un campo bajan aparte,
 * cuando se usan (#3431 gráficas, #3433 Excel, #3434 calendario, mapa y selector de color del formulario
 * genérico). Esta prueba sigue los import fijos desde app.js y falla si alguno vuelve a alcanzar una de
 * ellas: el import() no cuenta, porque webpack lo saca a otro archivo.
 */
class NucleoSinLibreriasPesadasTest extends TestCase
{
    private const PESADAS = '#^(@vuepic/vue-datepicker|leaflet|@cyhnkckali/vue3-color-picker|apexcharts|vue3-apexcharts|xlsx|jspdf|html2canvas|jszip)(/|$)#';

    private const CAMPOS = ['InputVuePickerSingle', 'InputVuePickerMultiple', 'InputVueHourPicker', 'InputModalWithGoogleMapForm', 'QColorPicker'];

    public function test_app_js_no_alcanza_ninguna_libreria_pesada(): void
    {
        $raiz = realpath(__DIR__ . '/../../resources/js');
        $alcanzadas = [];
        foreach ($this->importsFijos($raiz . '/app.js', $raiz) as [$paquete, $desde]) {
            if (preg_match(self::PESADAS, $paquete)) {
                $alcanzadas[] = "$paquete (desde $desde)";
            }
        }

        $this->assertSame([], $alcanzadas);
    }

    public function test_los_campos_pesados_solo_se_importan_diferidos(): void
    {
        $raiz = realpath(__DIR__ . '/../../resources/js') . '/';
        $patron = '#\bimport\s+[^;()]*?\bfrom\s*[\'"][^\'"]*/(' . implode('|', self::CAMPOS) . ')(\.vue)?[\'"]#';
        $directos = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($raiz, \FilesystemIterator::SKIP_DOTS)) as $f) {
            if (in_array($f->getExtension(), ['js', 'vue'], true) && preg_match($patron, self::sinComentarios(file_get_contents($f->getPathname())))) {
                $directos[] = substr($f->getPathname(), strlen($raiz));
            }
        }

        $this->assertSame([], $directos, 'Importar de shared/camposDiferidos, no el .vue del campo');

        $diferidos = file_get_contents($raiz . 'shared/camposDiferidos.js');
        foreach (self::CAMPOS as $campo) {
            $this->assertMatchesRegularExpression('#export const ' . $campo . ' = campo\(\(\) => import\(/\*[^*]*\*/ "\./' . $campo . '\.vue"\)\)#', $diferidos);
        }
    }

    /**
     * Recorre los import fijos (no los import()) desde $entrada, siguiendo solo rutas relativas.
     *
     * @return array<int, array{0: string, 1: string}> [paquete, archivo que lo importa]
     */
    private function importsFijos(string $entrada, string $raiz): array
    {
        $pendientes = [$entrada];
        $vistos = [$entrada => true];
        $paquetes = [];
        while ($pendientes) {
            $archivo = array_shift($pendientes);
            $codigo = file_get_contents($archivo);
            if (str_ends_with($archivo, '.vue')) {
                preg_match_all('#<script[^>]*>(.*?)</script>#s', $codigo, $m);
                $codigo = implode("\n", $m[1]);
            }
            preg_match_all('#(?:^|[\s;])import\s+(?:[^\'"()]*?\s*from\s*)?[\'"]([^\'"]+)[\'"]|\brequire\(\s*[\'"]([^\'"]+)[\'"]\s*\)#', self::sinComentarios($codigo), $m, PREG_SET_ORDER);
            foreach ($m as $i) {
                $spec = ($i[2] ?? '') !== '' ? $i[2] : $i[1];
                if (!str_starts_with($spec, '.')) {
                    $paquetes[] = [$spec, substr($archivo, strlen($raiz) + 1)];
                    continue;
                }
                $resuelto = $this->resolver(dirname($archivo) . '/' . $spec);
                if ($resuelto !== null && !isset($vistos[$resuelto])) {
                    $vistos[$resuelto] = true;
                    $pendientes[] = $resuelto;
                }
            }
        }

        $this->assertGreaterThan(50, count($vistos), 'El recorrido debería alcanzar el núcleo completo');

        return $paquetes;
    }

    private function resolver(string $base): ?string
    {
        foreach ([$base, "$base.js", "$base.vue", "$base/index.js", "$base/index.vue"] as $c) {
            if (is_file($c)) {
                return realpath($c);
            }
        }

        return null;
    }

    /** Los comentarios pueden citar el import prohibido para explicarlo. */
    private static function sinComentarios(string $codigo): string
    {
        return preg_replace(['#/\*.*?\*/#s', '#(^|[^:])//[^\n]*#'], ['', '$1'], $codigo);
    }
}
