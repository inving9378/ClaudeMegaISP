<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * #4205 — Humo GET de Mapa de Red: toda ruta GET sin parámetros de /mapa-red y /zonas-cobertura responde 200 (o 302/422 si exige parámetros de consulta)
 * con un usuario de prueba que tiene todos los permisos. Solo lectura, datos inventados.
 * Una ruta que falle NO se arregla aquí: se lista en el mensaje como hallazgo.
 * Correr SOLO por nombre de archivo (megaisp_test).
 */
class HumoRutasMapaRedTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['mapa_red_view', 'maps_service_box_edit', 'mapa_red.caja.view', 'mapared_generar_orden'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $u = User::forceCreate(['name' => 'Prueba humo mapa', 'login_user' => 'prueba_humo_mapared', 'email' => 'prueba_humo_mapared@sistema.local', 'estado' => 'activo']);
        $u->givePermissionTo(Permission::where('guard_name', 'web')->get());
        $this->actingAs($u);
    }

    /** @return string[] */
    private function rutas(): array
    {
        $uris = [];
        foreach (Route::getRoutes() as $r) {
            $uri = $r->uri();
            if (! in_array('GET', $r->methods(), true) || str_contains($uri, '{')) {
                continue;
            }
            if (str_starts_with($uri, 'mapa-red') || str_starts_with($uri, 'zonas-cobertura')) {
                $uris[] = '/' . $uri;
            }
        }
        sort($uris);

        return $uris;
    }

    public function test_rutas_get_sin_parametros_responden_200(): void
    {
        $rutas = $this->rutas();
        $this->assertNotEmpty($rutas, 'No se encontraron rutas de Mapa de Red');

        $fallos = [];
        foreach ($rutas as $uri) {
            try {
                $codigo = $this->get($uri)->getStatusCode();
            } catch (\Throwable $e) {
                $codigo = 'EXC ' . class_basename($e) . ': ' . mb_substr($e->getMessage(), 0, 100);
            }
            // 302/422 = la ruta exige parámetros de consulta (validación): no es fallo de humo, sí lo es 403/404/5xx/excepción.
            if ($codigo !== 200 && $codigo !== 302 && $codigo !== 422) {
                $fallos[] = "$uri → $codigo";
            }
        }

        $this->assertSame([], $fallos, "Hallazgos (" . count($fallos) . " de " . count($rutas) . "):\n" . implode("\n", $fallos));
    }
}
