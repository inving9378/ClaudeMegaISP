<?php

namespace Tests\Feature\MegaFamilia;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Coherencia entre module.json (api_endpoints) y las rutas reales api/megafamilia/*.
 */
class CatalogoEndpointsMegaFamiliaTest extends TestCase
{
    private function catalogo(): array
    {
        $json = json_decode(file_get_contents(app_path('Modules/Addons/MegaFamilia/module.json')), true);
        $out = [];
        foreach ($json['api_endpoints'] as $e) {
            $out[$e['method'] . ' ' . trim($e['path'], '/')] = $e['scope'];
        }
        return $out;
    }

    private function rutasMoviles(): array
    {
        $out = [];
        foreach (Route::getRoutes() as $r) {
            $uri = $r->uri();
            if (!str_starts_with($uri, 'api/megafamilia/') || str_starts_with($uri, 'api/megafamilia/embajadores/')) {
                continue;
            }
            foreach ($r->methods() as $m) {
                if (in_array($m, ['HEAD', 'OPTIONS'], true)) {
                    continue;
                }
                $out[] = $m . ' ' . $uri;
            }
        }
        return $out;
    }

    public function test_toda_ruta_movil_esta_en_module_json(): void
    {
        $catalogo = $this->catalogo();
        $faltan = array_values(array_diff($this->rutasMoviles(), array_keys($catalogo)));
        $this->assertSame([], $faltan, 'Rutas sin catalogar en module.json: ' . implode(', ', $faltan));
    }

    public function test_devices_link_y_auth_son_publicos(): void
    {
        $catalogo = $this->catalogo();
        $this->assertSame('public', $catalogo['POST api/megafamilia/devices/link'] ?? null);
        foreach ($catalogo as $k => $scope) {
            if (str_contains($k, 'api/megafamilia/auth/')) {
                $this->assertSame('public', $scope, $k);
            }
        }
    }
}
