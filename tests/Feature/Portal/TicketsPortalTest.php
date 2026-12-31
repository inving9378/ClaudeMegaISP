<?php

namespace Tests\Feature\Portal;

use App\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;

/**
 * Tickets del Portal Cliente: crear, responder y aislamiento entre clientes.
 * DatabaseTransactions (PortalTestCase): todo se revierte; datos inventados.
 */
class TicketsPortalTest extends PortalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(VerifyCsrfToken::class);
    }

    public function test_crear_ticket_deja_ticket_portal_con_lead_y_primer_hilo(): void
    {
        $cli = $this->crearClientePortal();

        $this->actingAs($cli, 'cliente')->post('/portal/tickets', [
            'topic' => 'Sin internet',
            'tipo' => 'Incidente',
            'descripcion' => 'Descripción inventada',
        ])->assertRedirect();

        $ticket = DB::table('tickets')->where('customer_lead', $cli->client_id)->first();
        $this->assertNotNull($ticket);
        $this->assertSame('[Portal] Sin internet', $ticket->topic);
        $this->assertSame('Incidente', $ticket->type);

        $hilos = DB::table('ticket_threads')->where('ticket_id', $ticket->id)->get();
        $this->assertCount(1, $hilos);
        $this->assertSame('Descripción inventada', $hilos[0]->message);
    }

    public function test_responder_agrega_hilo_y_pasa_a_esperando_al_agente(): void
    {
        $cli = $this->crearClientePortal();
        $id = $this->crearTicket($cli->client_id, ['estado' => 'Esperando al cliente']);

        $this->actingAs($cli, 'cliente')
            ->post("/portal/tickets/{$id}/reply", ['respuesta' => 'Ya reinicié el equipo'])
            ->assertRedirect();

        $this->assertSame(1, DB::table('ticket_threads')->where('ticket_id', $id)->count());
        $this->assertSame('Esperando al agente', DB::table('tickets')->where('id', $id)->value('estado'));
    }

    public function test_responder_a_ticket_cerrado_o_resuelto_devuelve_error(): void
    {
        $cli = $this->crearClientePortal();

        foreach (['Cerrado', 'Resuelto'] as $estado) {
            $id = $this->crearTicket($cli->client_id, ['estado' => $estado]);

            $this->actingAs($cli, 'cliente')
                ->post("/portal/tickets/{$id}/reply", ['respuesta' => 'Hola'])
                ->assertSessionHasErrors('respuesta');

            $this->assertSame(0, DB::table('ticket_threads')->where('ticket_id', $id)->count());
            $this->assertSame($estado, DB::table('tickets')->where('id', $id)->value('estado'));
        }
    }

    public function test_cliente_b_recibe_404_al_ver_o_responder_ticket_de_a(): void
    {
        $a = $this->crearClientePortal();
        $b = $this->crearClientePortal();
        $id = $this->crearTicket($a->client_id);

        $this->actingAs($b, 'cliente')->get("/portal/tickets/{$id}")->assertStatus(404);
        $this->actingAs($b, 'cliente')
            ->post("/portal/tickets/{$id}/reply", ['respuesta' => 'intruso'])
            ->assertStatus(404);

        $this->assertSame(0, DB::table('ticket_threads')->where('ticket_id', $id)->count());
    }

    public function test_marcar_resuelto_propio_deja_hilo_y_cambia_estado(): void
    {
        $cli = $this->crearClientePortal();
        $id = $this->crearTicket($cli->client_id, ['estado' => 'Trabajo en curso']);

        $this->actingAs($cli, 'cliente')->post("/portal/tickets/{$id}/resuelto")->assertRedirect();

        $this->assertSame('Resuelto', DB::table('tickets')->where('id', $id)->value('estado'));
        $this->assertSame('El cliente indica que ya se resolvió',
            DB::table('ticket_threads')->where('ticket_id', $id)->value('message'));
    }

    public function test_marcar_resuelto_ajeno_da_404_y_no_cambia(): void
    {
        $a = $this->crearClientePortal();
        $b = $this->crearClientePortal();
        $id = $this->crearTicket($a->client_id, ['estado' => 'Nuevo']);

        $this->actingAs($b, 'cliente')->post("/portal/tickets/{$id}/resuelto")->assertStatus(404);

        $this->assertSame('Nuevo', DB::table('tickets')->where('id', $id)->value('estado'));
        $this->assertSame(0, DB::table('ticket_threads')->where('ticket_id', $id)->count());
    }

    public function test_marcar_resuelto_en_ticket_cerrado_no_cambia_nada(): void
    {
        $cli = $this->crearClientePortal();
        $id = $this->crearTicket($cli->client_id, ['estado' => 'Cerrado']);

        $this->actingAs($cli, 'cliente')->post("/portal/tickets/{$id}/resuelto")->assertRedirect();

        $this->assertSame('Cerrado', DB::table('tickets')->where('id', $id)->value('estado'));
        $this->assertSame(0, DB::table('ticket_threads')->where('ticket_id', $id)->count());
    }

    public function test_pedir_cambio_de_datos_crea_ticket_y_no_toca_la_ficha(): void
    {
        $cmi = $this->crearClientePortal(['phone' => '5511112222']);

        $this->actingAs($cmi, 'cliente')
            ->post('/portal/perfil/pedir-cambio', [
                'dato'        => 'Teléfono',
                'nuevo_valor' => '5599998888',
                'comentario'  => 'Cambié de número',
            ])->assertRedirect();

        $t = DB::table('tickets')->where('customer_lead', $cmi->client_id)->first();
        $this->assertNotNull($t);
        $this->assertSame('[Portal] Cambio de datos', $t->topic);
        $this->assertSame('Solicitud de función', $t->type);
        $msg = DB::table('ticket_threads')->where('ticket_id', $t->id)->value('message');
        $this->assertStringContainsString('5599998888', $msg);
        $this->assertSame('5511112222', DB::table('client_main_information')->where('id', $cmi->id)->value('phone'));
    }

    public function test_pedir_cambio_valida_el_dato(): void
    {
        $cmi = $this->crearClientePortal();

        $this->actingAs($cmi, 'cliente')
            ->post('/portal/perfil/pedir-cambio', ['dato' => 'Nombre', 'nuevo_valor' => 'x'])
            ->assertSessionHasErrors('dato');

        $this->assertSame(0, DB::table('tickets')->where('customer_lead', $cmi->client_id)->count());
    }
}
