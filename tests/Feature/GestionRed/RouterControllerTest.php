<?php

namespace Tests\Feature\GestionRed;

use App\Models\Router;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Item #3700: alta, edición y baja de un router (RouterController) con datos inventados.
 * No toca RouterOS: no se usa el botón de estado ni se pide Radius (la red va en solo lectura).
 * Ejecutar: php artisan test tests/Feature/GestionRed/RouterControllerTest.php
 */
class RouterControllerTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $rol = Role::firstOrCreate(['name' => 'super-administrator', 'guard_name' => 'web']);
        $usuario = User::factory()->create();
        $usuario->assignRole($rol);
        $this->actingAs($usuario);
    }

    private function datos(array $extra = []): array
    {
        return array_merge([
            'title' => 'Router de prueba 3700',
            'ip_host' => '192.0.2.10',
        ], $extra);
    }

    public function test_alta_crea_el_router(): void
    {
        $this->postJson('/red/router/add', $this->datos())->assertSuccessful();

        $this->assertDatabaseHas('routers', ['title' => 'Router de prueba 3700', 'ip_host' => '192.0.2.10']);
    }

    public function test_alta_rechaza_ip_invalida_y_titulo_vacio(): void
    {
        $this->postJson('/red/router/add', ['title' => '', 'ip_host' => 'no-es-ip'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['title', 'ip_host']);

        $this->assertDatabaseMissing('routers', ['ip_host' => 'no-es-ip']);
    }

    public function test_edicion_actualiza_el_router(): void
    {
        $router = Router::create($this->datos());

        $this->postJson('/red/router/update/' . $router->id, $this->datos([
            'title' => 'Router renombrado 3700',
            'ip_host' => '192.0.2.11',
        ]))->assertSuccessful();

        $this->assertDatabaseHas('routers', [
            'id' => $router->id,
            'title' => 'Router renombrado 3700',
            'ip_host' => '192.0.2.11',
        ]);
    }

    public function test_baja_elimina_el_router(): void
    {
        $router = Router::create($this->datos());

        $this->post('/red/router/destroy/' . $router->id)->assertRedirect();

        $this->assertDatabaseMissing('routers', ['id' => $router->id]);
    }
}
