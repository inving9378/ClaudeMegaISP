<?php

namespace Tests\Feature\Tickets;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #3528: prueba de humo de las rutas GET del módulo Tickets.
 * Con permiso no debe haber error de servidor; sin permiso se niega o se redirige.
 * Solo pruebas, sin tocar código de la aplicación. Datos inventados.
 */
class HumoRutasTicketsTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    /** Rutas GET sin parámetros de app/Modules/Addons/Tickets/routes.php. */
    public static function rutasSinParametros(): array
    {
        return [
            'dashboard' => ['/tickets'],
            'abiertos' => ['/tickets/abiertos'],
            'cerrados' => ['/tickets/cerrados'],
            'reciclados' => ['/tickets/reciclados'],
            'crear' => ['/tickets/crear'],
        ];
    }

    /** Rutas GET con parámetro; se prueban con un id inexistente (no debe ser 500). */
    public static function rutasConParametro(): array
    {
        return [
            'abiertos cliente' => ['/tickets/abiertos/0'],
            'cerrados cliente' => ['/tickets/cerrados/0'],
            'crear cliente' => ['/tickets/crear/0'],
            'success' => ['/tickets/success/0'],
            'editar' => ['/tickets/editar/0'],
            'ver' => ['/tickets/ver/0'],
            'notifica' => ['/tickets/notifica/0'],
        ];
    }

    private function conPermiso(): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $user = User::factory()->create();
        $user->assignRole('super-administrator');

        return $user;
    }

    private function sinPermiso(): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return User::factory()->create();
    }

    /** @dataProvider rutasSinParametros */
    public function test_con_permiso_responde_200(string $ruta): void
    {
        $this->actingAs($this->conPermiso())->get($ruta)->assertOk();
    }

    /** @dataProvider rutasSinParametros */
    public function test_sin_permiso_niega_o_redirige(string $ruta): void
    {
        $status = $this->actingAs($this->sinPermiso())->get($ruta)->getStatusCode();

        $this->assertContains($status, [302, 401, 403], "Sin permiso {$ruta} respondió {$status}");
    }

    /** @dataProvider rutasSinParametros */
    public function test_sin_sesion_redirige_al_login(string $ruta): void
    {
        $this->get($ruta)->assertRedirect();
    }

    /** @dataProvider rutasConParametro */
    public function test_con_permiso_y_id_inexistente_no_da_error_de_servidor(string $ruta): void
    {
        $status = $this->actingAs($this->conPermiso())->get($ruta)->getStatusCode();

        $this->assertLessThan(500, $status, "{$ruta} respondió {$status}");
    }

    /** @dataProvider rutasConParametro */
    public function test_con_parametro_sin_permiso_niega_o_redirige(string $ruta): void
    {
        $status = $this->actingAs($this->sinPermiso())->get($ruta)->getStatusCode();

        $this->assertContains($status, [302, 401, 403], "Sin permiso {$ruta} respondió {$status}");
    }
}
