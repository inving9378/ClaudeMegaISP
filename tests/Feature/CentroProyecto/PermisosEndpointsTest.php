<?php

namespace Tests\Feature\CentroProyecto;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Item #3832. Las rutas de `centro-proyecto/*` van solo bajo `web`+`auth` (sin `check_route_permission`),
 * así que CADA método del controlador debe comprobar `centro-proyecto.view` a mano. Esta prueba recorre
 * todas las rutas GET del módulo y exige 403 sin permiso. Correr SOLO por nombre contra megaisp_test.
 */
class PermisosEndpointsTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function usuario(): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::find($id);
    }

    /** @return array<int,string> URIs GET del módulo sin parámetros. */
    private function rutasDelModulo(): array
    {
        $uris = [];
        foreach (Route::getRoutes() as $ruta) {
            if (str_starts_with($ruta->uri(), 'centro-proyecto') && in_array('GET', $ruta->methods(), true)) {
                $uris[] = '/' . ltrim($ruta->uri(), '/');
            }
        }

        return $uris;
    }

    public function test_cada_ruta_del_modulo_da_403_sin_permiso(): void
    {
        $rutas = $this->rutasDelModulo();
        $this->assertNotEmpty($rutas, 'El módulo no registró rutas.');

        $u = $this->usuario();
        foreach ($rutas as $uri) {
            $this->actingAs($u)->get($uri)->assertStatus(403);
        }
    }

    public function test_con_permiso_la_pantalla_abre(): void
    {
        Permission::findOrCreate('centro-proyecto.view', 'web');
        $u = $this->usuario();
        $u->givePermissionTo('centro-proyecto.view');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($u)->get('/centro-proyecto')->assertOk();
    }

    public function test_sin_sesion_no_entra(): void
    {
        $this->get('/centro-proyecto')->assertRedirect();
    }
}
