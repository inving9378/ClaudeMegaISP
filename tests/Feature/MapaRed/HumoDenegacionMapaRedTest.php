<?php

namespace Tests\Feature\MapaRed;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #3521: humo de DENEGACIÓN de las rutas GET sin parámetros de Mapa de Red (/mapa-red/...).
 * Un usuario sin rol ni permisos debe recibir 403 o redirección (3xx); un 200 o un 5xx es hallazgo.
 * Solo pruebas: no cambia quién ve qué. Los hallazgos se registran en HALLAZGOS_ABIERTAS (no se arreglan aquí).
 * Va en archivo propio (el de accesos 200, HumoRutasMapaRedTest, es del item hermano #3520).
 * Datos sintéticos; correr SOLO por nombre de archivo contra megaisp_test.
 */
class HumoDenegacionMapaRedTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    /** HALLAZGOS: rutas que un usuario sin permisos abre con 200 (se llena si la prueba los detecta). */
    private const HALLAZGOS_ABIERTAS = [];

    private function usuarioSinPermisos(): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return User::find($id);
    }

    /** @return string[] */
    private function rutasGet(): array
    {
        $uris = [];
        foreach (Route::getRoutes() as $ruta) {
            $uri = $ruta->uri();
            if (! in_array('GET', $ruta->methods(), true) || ! str_starts_with($uri, 'mapa-red') || str_contains($uri, '{')) {
                continue;
            }
            if (! in_array('check_route_permission', (array) ($ruta->getAction('middleware') ?? []), true)
                && ! in_array(\App\Modules\Core\Auth\Middleware\CheckRoutePermission::class, (array) ($ruta->getAction('middleware') ?? []), true)) {
                continue;
            }
            $uris[] = '/' . $uri;
        }
        sort($uris);

        return array_values(array_unique($uris));
    }

    public function test_hay_rutas_que_probar(): void
    {
        $this->assertGreaterThan(10, count($this->rutasGet()));
    }

    public function test_usuario_sin_permisos_recibe_403_o_redireccion(): void
    {
        $nadie = $this->usuarioSinPermisos();
        $abiertas = [];
        foreach ($this->rutasGet() as $uri) {
            $codigo = $this->actingAs($nadie)->get($uri)->getStatusCode();
            if (in_array($uri, self::HALLAZGOS_ABIERTAS, true)) {
                $this->assertSame(200, $codigo, "$uri ya deniega: quitarla de HALLAZGOS_ABIERTAS");
                continue;
            }
            if ($codigo !== 403 && ! ($codigo >= 300 && $codigo < 400)) {
                $abiertas[] = "$uri → $codigo";
            }
        }
        $this->assertSame([], $abiertas, "Rutas de Mapa de Red que no deniegan a un usuario sin permisos:\n" . implode("\n", $abiertas));
    }

    public function test_visitante_sin_sesion_es_redirigido_al_login(): void
    {
        foreach (array_slice($this->rutasGet(), 0, 15) as $uri) {
            $codigo = $this->get($uri)->getStatusCode();
            $this->assertTrue($codigo === 401 || $codigo === 403 || ($codigo >= 300 && $codigo < 400), "$uri sin sesión → $codigo");
        }
    }
}
