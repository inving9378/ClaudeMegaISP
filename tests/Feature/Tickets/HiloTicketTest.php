<?php

namespace Tests\Feature\Tickets;

use App\Jobs\SendTicketNotificationJob;
use App\Models\Ticket;
use App\Models\TicketThread;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #3828: hilo de mensajes del ticket (TicketThreadController::store/update y los getters).
 * Solo pruebas, sin tocar el controlador. Datos inventados creados aquí mismo.
 */
class HiloTicketTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function usuario(): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $user = User::factory()->create();
        $user->assignRole('super-administrator');

        return $user;
    }

    private function http(User $user)
    {
        return $this->withoutMiddleware(\App\Modules\Core\Auth\Middleware\CheckRoutePermission::class)
            ->actingAs($user);
    }

    private function ticket(): Ticket
    {
        return Ticket::create(['topic' => 'Ticket inventado hilo 3828']);
    }

    private function padre(Ticket $t, ?User $u = null): TicketThread
    {
        return TicketThread::create(['ticket_id' => $t->id, 'message' => 'Mensaje raíz inventado', 'edited_by' => $u?->id]);
    }

    public function test_responder_crea_mensaje_con_el_padre_y_despacha_notificacion(): void
    {
        Queue::fake();
        config(['unificacion.interruptores.tickets_g1' => false]);
        $t = $this->ticket();
        $padre = $this->padre($t);

        $this->http($this->usuario())->postJson("/tickets/mensaje/add/{$t->id}", ['message' => 'Respuesta inventada'])
            ->assertSuccessful();

        $this->assertDatabaseHas('ticket_threads', [
            'ticket_id' => $t->id,
            'ticket_thread_id' => $padre->id,
            'message' => 'Respuesta inventada',
        ]);
        Queue::assertPushed(SendTicketNotificationJob::class);
    }

    public function test_sin_mensaje_responde_422(): void
    {
        $t = $this->ticket();
        $this->padre($t);

        $this->http($this->usuario())->postJson("/tickets/mensaje/add/{$t->id}", [])
            ->assertStatus(422)->assertJsonValidationErrors(['message']);
    }

    public function test_con_bandera_g1_sin_padre_crea_raiz(): void
    {
        Queue::fake();
        config(['unificacion.interruptores.tickets_g1' => true]);
        $t = $this->ticket();

        $this->http($this->usuario())->postJson("/tickets/mensaje/add/{$t->id}", ['message' => 'Primer mensaje'])
            ->assertSuccessful();

        $this->assertDatabaseHas('ticket_threads', [
            'ticket_id' => $t->id,
            'ticket_thread_id' => null,
            'message' => 'Primer mensaje',
        ]);
    }

    public function test_get_parent_y_get_child_devuelven_lo_esperado(): void
    {
        $u = $this->usuario();
        $t = $this->ticket();
        $padre = $this->padre($t, $u);
        $hijo = TicketThread::create(['ticket_id' => $t->id, 'ticket_thread_id' => $padre->id, 'message' => 'Hijo', 'edited_by' => $u->id]);

        $r = $this->http($u)->postJson("/tickets/get-parent-ticket-by-id/{$t->id}")->assertSuccessful();
        $this->assertSame($padre->id, $r->json('id'));

        $r = $this->http($u)->postJson("/tickets/get-child-ticket-by-id/{$t->id}")->assertSuccessful();
        $this->assertSame([$hijo->id], collect($r->json())->pluck('id')->all());
    }

    public function test_update_despacha_notificacion(): void
    {
        Queue::fake();
        config(['unificacion.interruptores.tickets_g1' => true]);
        $t = $this->ticket();
        $padre = $this->padre($t);

        $this->http($this->usuario())->postJson("/tickets/mensaje/update/{$padre->id}", ['message' => 'Editado'])
            ->assertSuccessful();

        Queue::assertPushed(SendTicketNotificationJob::class);
        $this->assertDatabaseHas('ticket_threads', ['id' => $padre->id, 'message' => 'Editado']);
    }
}
