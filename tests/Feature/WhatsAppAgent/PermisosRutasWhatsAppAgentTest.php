<?php

namespace Tests\Feature\WhatsAppAgent;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Matriz ruta → permiso: cada ruta de /whatsapp/api/* (todos los verbos) debe negarse (403 por AJAX)
 * a un usuario autenticado sin ningún permiso, y mandar al login a quien no tiene sesión.
 * La lista de rutas sale del router real, así que una ruta nueva sin protección entra sola a la prueba.
 * Datos inventados. Correr SOLO por nombre de archivo, contra megaisp_test.
 */
class PermisosRutasWhatsAppAgentTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function usuarioSinPermisos(): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return User::find($id);
    }

    /** @return array<string,array{0:string,1:string}> [verbo, uri con parámetros de ejemplo] */
    public static function rutasApi(): array
    {
        $app = (new self('x'))->createApplication();
        $out = [];
        foreach ($app['router']->getRoutes() as $ruta) {
            $uri = $ruta->uri();
            if (! str_starts_with($uri, 'whatsapp/api/')) {
                continue;
            }
            $uri = preg_replace('/\{[^}]+\}/', '1', $uri);
            foreach (array_diff($ruta->methods(), ['HEAD']) as $verbo) {
                $out["$verbo /$uri"] = [$verbo, '/' . $uri];
            }
        }

        return $out;
    }

    public function test_hay_rutas_api_que_probar(): void
    {
        $this->assertGreaterThanOrEqual(20, count(self::rutasApi()));
    }

    /** @dataProvider rutasApi */
    public function test_sin_permiso_responde_403(string $verbo, string $uri): void
    {
        $this->actingAs($this->usuarioSinPermisos())->json($verbo, $uri)->assertStatus(403);
    }

    /** @dataProvider rutasApi */
    public function test_sin_sesion_no_deja_pasar(string $verbo, string $uri): void
    {
        $r = $this->json($verbo, $uri);
        $this->assertContains($r->getStatusCode(), [401, 302, 403], "$verbo $uri sin sesión devolvió {$r->getStatusCode()}");
    }

    public function test_todas_las_rutas_api_llevan_el_middleware_de_permisos(): void
    {
        foreach (Route::getRoutes() as $ruta) {
            if (str_starts_with($ruta->uri(), 'whatsapp/api/')) {
                $this->assertContains('check_route_permission', $ruta->gatherMiddleware(), $ruta->uri() . ' sin check_route_permission');
                $this->assertContains('auth', $ruta->gatherMiddleware(), $ruta->uri() . ' sin auth');
            }
        }
    }
}
