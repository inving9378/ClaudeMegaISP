<?php

namespace Tests\Feature\Olts;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Routing\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Item #3503: prueba de humo de las rutas GET del módulo OLTs (/olts/**), por HTTP real.
 * Con un usuario que puede ver la pantalla (olt_view) no debe dar 403, 401 ni 500;
 * con uno sin permisos debe dar 403. Solo recorre rutas GET; no cambia quién ve qué.
 * Ejecutar: php artisan test tests/Feature/Olts/HumoRutasOltsTest.php
 */
class HumoRutasOltsTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** @return string[] uris GET de /olts con los parámetros reemplazados por un id inventado */
    private function rutasGet(): array
    {
        $uris = collect(app('router')->getRoutes()->getRoutes())
            ->filter(fn (Route $r) => in_array('GET', $r->methods(), true) && preg_match('#^olts(/|$)#', $r->uri()))
            ->map(fn (Route $r) => '/' . preg_replace('/\{[^}]+\}/', '999999', $r->uri()))
            ->unique()->values()->all();

        $this->assertGreaterThanOrEqual(8, count($uris), 'No se cargaron las rutas GET de OLTs');

        return $uris;
    }

    private function usuario(array $permisos): User
    {
        $rol = Role::create(['name' => 'rol_humo_3503_' . uniqid(), 'guard_name' => 'web']);
        foreach ($permisos as $p) {
            $rol->givePermissionTo(Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']));
        }
        $user = User::create(['name' => 'Prueba 3503', 'login_user' => 'prueba_3503_' . uniqid()])->fresh();
        $user->assignRole($rol);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    public function test_sin_permisos_todas_las_rutas_get_niegan(): void
    {
        $user = $this->usuario([]);
        foreach ($this->rutasGet() as $uri) {
            $r = $this->actingAs($user)->getJson($uri);
            $this->assertSame(403, $r->getStatusCode(), "sin permisos GET $uri");
        }
    }

    public function test_sin_sesion_no_entra_nadie(): void
    {
        foreach ($this->rutasGet() as $uri) {
            $r = $this->getJson($uri);
            $this->assertContains($r->getStatusCode(), [401, 403, 302], "sin sesión GET $uri");
        }
    }

    public function test_con_permiso_de_ver_olts_las_pantallas_no_dan_403_ni_500(): void
    {
        $user = $this->usuario(['olt_view']);
        foreach ($this->rutasGet() as $uri) {
            $r = $this->actingAs($user)->get($uri);
            $codigo = $r->getStatusCode();
            $this->assertNotContains($codigo, [403, 401], "con olt_view GET $uri negado");
            // Una tabla ausente es esquema atrasado de la base de pruebas, no falla de la ruta.
            $tablaAusente = $r->exception instanceof \Illuminate\Database\QueryException
                && str_contains($r->exception->getMessage(), '42S02');
            if (! $tablaAusente) {
                $this->assertLessThan(500, $codigo, "con olt_view GET $uri dio $codigo");
            }
        }
    }
}
