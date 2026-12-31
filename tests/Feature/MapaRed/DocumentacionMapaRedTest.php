<?php

namespace Tests\Feature\MapaRed;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Foundation\Testing\TestCase as LaravelTestCase;
use Tests\CreatesApplication;

/**
 * #3812/#4086 — lo que docs/modulos/mapas.md cita de Mapa de red existe de verdad:
 * cada URL `/mapa-red/api/...` está en routes.php y cada comando `mapared:*` está registrado.
 */
class DocumentacionMapaRedTest extends LaravelTestCase
{
    use CreatesApplication;

    private function doc(): string
    {
        return file_get_contents(base_path('docs/modulos/mapas.md'));
    }

    public function test_urls_de_salud_y_ocupacion_documentadas_existen_en_routes(): void
    {
        $doc = $this->doc();
        $routes = file_get_contents(base_path('app/Modules/Addons/MapaRed/routes.php'));

        foreach (['/naps/salud', '/naps/salud-lote', '/naps/ocupacion-lote'] as $ruta) {
            $this->assertStringContainsString('/mapa-red/api'.$ruta, $doc, "El doc no cita $ruta");
            $this->assertStringContainsString("'$ruta'", $routes, "routes.php no define $ruta");
        }
    }

    public function test_comando_huecos_red_documentado_esta_registrado(): void
    {
        $this->assertStringContainsString('mapared:huecos-red', $this->doc());
        $this->assertArrayHasKey('mapared:huecos-red', Artisan::all());
    }

    /**
     * Extrae del doc las URLs en código (`/mapa-red...`, `/regiones-zona...`, `/zonas-cobertura...`)
     * de la sección «Mapa de red» y exige que cada una case con alguna ruta registrada.
     */
    public function test_cada_url_citada_en_el_doc_existe_en_las_rutas_registradas(): void
    {
        $doc = $this->doc();
        $inicio = strpos($doc, '## Mapa de red (addon `MapaRed`)');
        $this->assertNotFalse($inicio, 'No se encontró la sección «Mapa de red» en mapas.md');
        $seccion = substr($doc, $inicio);

        preg_match_all('#`(?:(?:GET|POST|PUT|PATCH|DELETE) )?(/(?:mapa-red|regiones-zona|zonas-cobertura)[^`\s?]*)#', $seccion, $m);
        $urls = array_values(array_unique($m[1]));
        $this->assertNotEmpty($urls, 'La sección no cita ninguna URL');

        $regex = [];
        foreach (app('router')->getRoutes() as $ruta) {
            $ruta->bind(\Illuminate\Http\Request::create("/")); $regex[] = $ruta->getCompiled()->getRegex();
        }

        foreach ($urls as $url) {
            $url = rtrim($url, '.,;:)');
            if (str_contains($url, '*')) { // cita de prefijo: basta una ruta que cuelgue de él
                $prefijo = ltrim(explode('*', $url)[0], '/');
                $hay = collect(app('router')->getRoutes()->getRoutes())->contains(fn ($r) => str_starts_with($r->uri(), $prefijo));
                $this->assertTrue($hay, "mapas.md cita el prefijo $url y no hay rutas bajo él");
                continue;
            }
            $ejemplo = preg_replace('/\{[^}]+\}/', '1', $url);
            $ejemplo = str_replace('*', '', $ejemplo);
            // El doc cita `/regiones-zona` en corto: cuelga de /mapa-red/api.
            $candidatas = str_starts_with($ejemplo, '/regiones-zona') ? [$ejemplo, '/mapa-red/api'.$ejemplo] : [$ejemplo];
            $existe = false;
            foreach ($regex as $r) {
                foreach ($candidatas as $c) {
                    if (preg_match($r, rawurldecode($c))) {
                        $existe = true;
                        break 2;
                    }
                }
            }
            $this->assertTrue($existe, "mapas.md cita $url y ninguna ruta registrada lo atiende");
        }
    }
}
