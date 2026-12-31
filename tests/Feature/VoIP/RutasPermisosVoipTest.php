<?php

namespace Tests\Feature\VoIP;

use App\Models\User;
use App\Modules\Core\Auth\Middleware\CheckRoutePermission;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\CreatesApplication;

/**
 * #4187 (punto 1 de #3945): rutas y permisos voip.*. Datos inventados, base de pruebas, sin tocar Asterisk
 * (solo se piden páginas de listado y se prueba el middleware de permisos por URL con una petición armada).
 */
class RutasPermisosVoipTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', (string) config('database.connections.mysql.database'));
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function usuario(): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::findOrFail($id);
    }

    private function pasaPorMiddleware(User $u, string $metodo, string $uri, bool $json = false): ?int
    {
        $this->actingAs($u);
        $req = Request::create($uri, $metodo);
        if ($json) {
            $req->headers->set('Accept', 'application/json');
        }
        $resp = app(CheckRoutePermission::class)->handle($req, fn () => response('ok', 200));

        return $resp->getStatusCode();
    }

    public function test_invitado_es_enviado_al_login_en_todas_las_rutas_get_de_voip(): void
    {
        $rutas = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($r) => str_starts_with($r->uri(), 'voip') && in_array('GET', $r->methods()) && ! str_contains($r->uri(), '{'));
        $this->assertGreaterThan(10, $rutas->count());

        foreach ($rutas as $r) {
            $this->get('/' . $r->uri())->assertRedirect(route('login'));
        }
    }

    public function test_sin_permiso_se_niega_y_con_permiso_pasa(): void
    {
        $u = $this->usuario();

        // Sin permiso: navegación → redirige en silencio; JSON → 403 real.
        $this->assertSame(302, $this->pasaPorMiddleware($u, 'GET', '/voip/troncales/data'));
        $this->assertSame(403, $this->pasaPorMiddleware($u, 'GET', '/voip/troncales/data', true));

        // Con el permiso granular de troncales pasa a troncales, pero no a extensiones.
        $u->givePermissionTo(Permission::findOrCreate('voip.troncales.view', 'web'));
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $u = User::findOrFail($u->id);

        $this->assertSame(200, $this->pasaPorMiddleware($u, 'GET', '/voip/troncales/data'));
        $this->assertSame(200, $this->pasaPorMiddleware($u, 'POST', '/voip/troncales/12/provisionar'));
        $this->assertSame(403, $this->pasaPorMiddleware($u, 'GET', '/voip/extensiones/data', true));
    }

    public function test_cada_ruta_declarada_en_config_voip_existe_como_ruta_real(): void
    {
        $uris = collect(Route::getRoutes()->getRoutes())->map(fn ($r) => '/' . ltrim($r->uri(), '/'))->unique()->all();
        $huerfanas = [];

        foreach (config('route_permission') as $permiso => $patrones) {
            if (! str_starts_with($permiso, 'voip.')) {
                continue;
            }
            foreach ($patrones as $p) {
                // Las llaves {x} del config se comparan por forma, no por nombre del parámetro.
                $forma = preg_replace('/\{[^}]+\}/', '{}', $p);
                $hay = collect($uris)->contains(fn ($u) => preg_replace('/\{[^}]+\}/', '{}', $u) === $forma);
                if (! $hay) {
                    $huerfanas[] = "$permiso → $p";
                }
            }
        }

        $this->assertSame([], $huerfanas, 'Rutas del config voip.* que ya no existen');
    }
}
