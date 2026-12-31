<?php

namespace Tests\Feature\Clientes;

use App\Models\User;
use App\Modules\Core\Auth\Middleware\CheckRoutePermission;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Tests\CreatesApplication;

/**
 * #3729 — prueba de humo del alta y la ficha de clientes (reemplaza al viejo ClientTest, todo comentado).
 * Datos inventados creados aquí. Correr SOLO por nombre de archivo (megaisp_test).
 */
class AltaFichaClienteTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $this->withoutMiddleware(CheckRoutePermission::class);
        $this->actingAs(User::factory()->create());
    }

    public function test_formulario_de_alta_responde_200(): void
    {
        $this->get('/cliente/crear')->assertOk();
    }

    public function test_listado_responde_200(): void
    {
        $this->get('/cliente/listar')->assertOk();
    }

    public function test_alta_sin_datos_devuelve_422(): void
    {
        $this->postJson('/cliente/add', [])->assertStatus(422);
    }

    public function test_ficha_de_cliente_inventado_responde_200(): void
    {
        $cliente = \App\Modules\Core\Clientes\Models\Client::create([]);
        $this->get('/cliente/editar/' . $cliente->id)->assertOk();
    }
}
