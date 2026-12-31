<?php

namespace Tests\Feature\Tickets;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #3515: validación del alta de un ticket (POST /tickets/add).
 * Solo pruebas, sin tocar código de la aplicación. Datos inventados.
 */
class ValidacionTicketsTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function usuario(): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $user = User::factory()->create();
        $user->assignRole('super-administrator');

        return $user;
    }

    private function alta(array $datos)
    {
        return $this->withoutMiddleware(\App\Modules\Core\Auth\Middleware\CheckRoutePermission::class)
            ->actingAs($this->usuario())
            ->postJson('/tickets/add', $datos);
    }

    public function test_sin_campos_obligatorios_responde_422_y_no_guarda(): void
    {
        $antes = Ticket::count();

        $this->alta([])->assertStatus(422)->assertJsonValidationErrors(['topic', 'colony_id']);

        $this->assertSame($antes, Ticket::count());
    }

    public function test_campos_obligatorios_vacios_responde_422_y_no_guarda(): void
    {
        $antes = Ticket::count();

        $this->alta(['topic' => '', 'colony_id' => null, 'date_time' => '2026-12-29T10:00'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['topic', 'colony_id']);

        $this->assertSame($antes, Ticket::count());
    }

    public function test_falta_solo_la_colonia_responde_422_y_no_guarda(): void
    {
        $antes = Ticket::count();

        $this->alta(['topic' => 'Sin internet de prueba', 'date_time' => '2026-12-29T10:00'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['colony_id']);

        $this->assertSame($antes, Ticket::count());
    }

    public function test_caso_valido_minimo_guarda_el_ticket(): void
    {
        $antes = Ticket::count();

        $resp = $this->alta([
            'topic' => 'Ticket de prueba validación 3515',
            'colony_id' => 1,
            'date_time' => '2026-12-29T10:00',
            'message' => 'Mensaje inventado',
        ]);

        $resp->assertSuccessful()->assertJsonStructure(['id']);
        $this->assertSame($antes + 1, Ticket::count());
        $this->assertDatabaseHas('tickets', ['id' => $resp->json('id'), 'topic' => 'Ticket de prueba validación 3515']);
    }
}
