<?php

namespace Tests\Feature\Flotas;

use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\CreatesApplication;

/**
 * #3620: cada enlace del menú de Flotas (module.json → menu[], hijos incluidos, y el sidebar Blade)
 * debe resolver a una ruta GET registrada; ninguno puede dar 404. No toca la base de datos.
 */
class MenuFlotasRutasTest extends TestCase
{
    use CreatesApplication;

    private function urlsDelModulo(): array
    {
        $modulo = json_decode(file_get_contents(base_path('app/Modules/Addons/Flotas/module.json')), true);
        $urls = [];
        $recorre = function (array $items) use (&$recorre, &$urls) {
            foreach ($items as $item) {
                if (!empty($item['url'])) {
                    $urls[] = $item['url'];
                }
                if (!empty($item['children'])) {
                    $recorre($item['children']);
                }
            }
        };
        $recorre($modulo['menu'] ?? []);

        return $urls;
    }

    private function urlsDelSidebar(): array
    {
        $blade = file_get_contents(base_path('resources/views/module-sidebar/flotas.blade.php'));
        preg_match_all("/url\('(\/[^']*)'\)/", $blade, $m);

        return $m[1];
    }

    private function assertResuelve(string $url): void
    {
        try {
            $ruta = app('router')->getRoutes()->match(Request::create($url, 'GET'));
            $this->assertNotNull($ruta);
        } catch (NotFoundHttpException $e) {
            $this->fail("El enlace del menú {$url} no tiene ruta GET registrada (404).");
        }
    }

    public function test_cada_enlace_del_menu_del_modulo_tiene_ruta_get(): void
    {
        $urls = $this->urlsDelModulo();
        $this->assertNotEmpty($urls);
        $this->assertNotContains('/flotas/proveedores', $urls);
        foreach ($urls as $url) {
            $this->assertResuelve($url);
        }
    }

    public function test_cada_enlace_del_sidebar_tiene_ruta_get(): void
    {
        $urls = $this->urlsDelSidebar();
        $this->assertNotEmpty($urls);
        foreach ($urls as $url) {
            $this->assertResuelve($url);
        }
    }
}
