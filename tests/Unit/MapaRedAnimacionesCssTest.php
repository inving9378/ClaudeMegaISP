<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * #1613 — toda animación CSS que usan las pantallas de Mapa de Red (y _quasar.scss, que define la de las
 * conexiones) debe tener su @keyframes. Las de .map-connection.animate-right/left se usaban sin definir
 * desde el primer commit y la clase no hacía nada. Además, la capa de líneas del site no recorta.
 */
class MapaRedAnimacionesCssTest extends TestCase
{
    private function raiz(): string
    {
        return dirname(__DIR__, 2);
    }

    /** @return string[] archivos donde se USAN animaciones */
    private function usos(): array
    {
        $r = $this->raiz();
        $vue = glob("{$r}/resources/js/components/module/mapared/{,*/,*/*/}*.vue", GLOB_BRACE) ?: [];

        return array_merge([$r . '/resources/sass/base/quasar/_quasar.scss'], $vue);
    }

    /** @return string[] nombres de @keyframes definidos en sass, css y componentes Vue */
    private function keyframes(): array
    {
        $r = $this->raiz();
        $archivos = array_merge(
            glob("{$r}/resources/sass/{,*/,*/*/,*/*/*/}*.scss", GLOB_BRACE) ?: [],
            glob("{$r}/resources/css/*.css") ?: [],
            glob("{$r}/resources/js/components/{,*/,*/*/,*/*/*/,*/*/*/*/}*.vue", GLOB_BRACE) ?: []
        );
        $nombres = [];
        foreach ($archivos as $f) {
            preg_match_all('/@keyframes\s+([A-Za-z0-9_-]+)/', (string) file_get_contents($f), $m);
            array_push($nombres, ...$m[1]);
        }

        return array_values(array_unique($nombres));
    }

    public function test_cada_animacion_usada_tiene_sus_keyframes(): void
    {
        $definidas = $this->keyframes();
        $faltan = [];
        foreach ($this->usos() as $f) {
            preg_match_all('/animation(?:-name)?\s*:\s*([A-Za-z][A-Za-z0-9_-]*)/', (string) file_get_contents($f), $m);
            foreach ($m[1] as $nombre) {
                if (in_array($nombre, ['none', 'inherit', 'initial', 'unset'], true) || in_array($nombre, $definidas, true)) {
                    continue;
                }
                $faltan[] = basename($f) . ': ' . $nombre;
            }
        }
        $this->assertSame([], $faltan, 'Animaciones sin @keyframes');
    }

    public function test_el_camino_de_hormigas_y_la_capa_sin_recorte_estan_definidos(): void
    {
        $svg = (string) file_get_contents($this->raiz() . '/resources/js/components/module/mapared/components/others/SvgConnections.vue');
        $this->assertStringContainsString('class="mr-cable__hormigas"', $svg);
        $this->assertMatchesRegularExpression('/\.mr-cable__hormigas\s*\{[^}]*stroke-dasharray[^}]*animation:\s*mr-hormigas/', $svg);
        $site = (string) file_get_contents($this->raiz() . '/resources/js/components/module/mapared/components/configuration/SiteConfiguration.vue');
        $this->assertMatchesRegularExpression('/\.map-workspace-container\s*>\s*\.map-connections-overlay\s*\{\s*overflow:\s*visible;/', $site);
    }
}
