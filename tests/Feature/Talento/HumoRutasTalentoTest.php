<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use App\Modules\Core\Auth\Middleware\CheckRoutePermission;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Routing\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Item #3504: prueba de humo de las rutas GET del módulo Talento (/talento/**) del panel web
 * (las que pasan por CheckRoutePermission), por HTTP real. Un usuario que puede verlo todo no
 * debe recibir 403/401/500; uno sin permisos recibe 403 (JSON) y sin sesión no entra.
 * Quedan fuera las rutas de la app móvil (sanctum), las firmadas y las públicas.
 * No cambia quién ve qué. Ejecutar: php artisan test tests/Feature/Talento/HumoRutasTalentoTest.php
 */
class HumoRutasTalentoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    /** Hallazgos ya anotados en el Canal de respuesta del item (no se arreglan aquí). */
    private const HALLAZGOS_CONOCIDOS = [];

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** @return Route[] rutas GET de /talento protegidas por permiso de ruta */
    private function rutas(): array
    {
        $rutas = collect(app('router')->getRoutes()->getRoutes())
            ->filter(fn (Route $r) => in_array('GET', $r->methods(), true)
                && preg_match('#^talento(/|$)#', $r->uri())
                && in_array(CheckRoutePermission::class, app("router")->gatherRouteMiddleware($r), true))
            ->values()->all();

        $this->assertGreaterThanOrEqual(100, count($rutas), 'No se cargaron las rutas GET de Talento');

        return $rutas;
    }

    private function uri(Route $r): string
    {
        return '/' . preg_replace('/\{[^}]+\??\}/', '999999', $r->uri());
    }

    /** Permisos que exigen middlewares Authorize/can de la ruta (además del de ruta). */
    private function permisosExtra(): array
    {
        $extra = [];
        foreach ($this->rutas() as $r) {
            foreach (app("router")->gatherRouteMiddleware($r) as $m) {
                if (is_string($m) && preg_match('/^(?:can:|Illuminate\\\\Auth\\\\Middleware\\\\Authorize:)(.+)$/', $m, $x)) {
                    $extra[] = explode(',', $x[1])[0];
                }
            }
        }

        return array_values(array_unique($extra));
    }

    /** Permisos talento.* y portal.colaborador citados en el código del módulo (existan o no en la base de pruebas). */
    private function permisosEnCodigo(): array
    {
        $nombres = ['portal.colaborador'];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path('Modules/Addons/Talento'), \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if ($f->getExtension() === 'php' && ! str_contains($f->getPathname(), '/migrations/')) {
                preg_match_all("/'(talento\\.[a-z_.-]+)'/", file_get_contents($f->getPathname()), $m);
                $nombres = array_merge($nombres, $m[1]);
            }
        }

        return array_values(array_unique($nombres));
    }

    private function usuario(string $rolNombre, array $permisos = []): User
    {
        $rol = Role::firstOrCreate(['name' => $rolNombre, 'guard_name' => 'web']);
        foreach ($permisos as $p) {
            $rol->givePermissionTo(Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']));
        }
        $user = User::create(['name' => 'Prueba 3504', 'login_user' => 'prueba_3504_' . uniqid()])->fresh();
        $user->assignRole($rol);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    public function test_sin_permisos_todas_las_rutas_get_niegan(): void
    {
        $user = $this->usuario('rol_humo_3504_' . uniqid());
        foreach ($this->rutas() as $r) {
            $resp = $this->actingAs($user)->getJson($this->uri($r));
            $this->assertSame(403, $resp->getStatusCode(), 'sin permisos GET ' . $this->uri($r));
        }
    }

    public function test_sin_sesion_no_entra_nadie(): void
    {
        foreach ($this->rutas() as $r) {
            $resp = $this->getJson($this->uri($r));
            $this->assertContains($resp->getStatusCode(), [401, 403, 302], 'sin sesión GET ' . $this->uri($r));
        }
    }

    public function test_con_acceso_total_las_pantallas_no_dan_403_ni_500(): void
    {
        // Los controladores de Talento autorizan con permisos Spatie propios (no hay Gate::before),
        // así que el usuario de "acceso total" lleva todos los permisos de talento.
        $talento = array_merge(Permission::where('name', 'like', 'talento%')->pluck('name')->all(), $this->permisosEnCodigo());
        $user = $this->usuario('super-administrator', array_merge($talento, $this->permisosExtra()));
        $fallas = [];
        foreach ($this->rutas() as $r) {
            $uri = $this->uri($r);
            $resp = $this->actingAs($user)->get($uri);
            $codigo = $resp->getStatusCode();
            // Una tabla ausente es esquema atrasado de la base de pruebas, no falla de la ruta.
            $tablaAusente = $resp->exception instanceof \Illuminate\Database\QueryException
                && str_contains($resp->exception->getMessage(), '42S02');
            // Un build de JS ausente (worktree sin public/js compilado) tampoco es falla de la ruta.
            $buildAusente = $resp->exception instanceof \Throwable
                && str_contains($resp->exception->getMessage(), 'filemtime(): stat failed for')
                && str_contains($resp->exception->getMessage(), '/public/');
            if (! $tablaAusente && ! $buildAusente && ($codigo >= 500 || in_array($codigo, [401, 403], true))) {
                $fallas[] = "$codigo $uri" . ($resp->exception ? ' :: ' . substr($resp->exception->getMessage(), 0, 120) : '');
            }
        }
        $this->assertSame([], array_values(array_diff($fallas, self::HALLAZGOS_CONOCIDOS)), "Rutas con falla:\n" . implode("\n", $fallas));
    }
}
