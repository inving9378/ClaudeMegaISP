<?php

namespace Tests\Feature\PortalCliente;

use App\Modules\Addons\PortalCliente\Controllers\TicketsController;
use App\Modules\Addons\PortalCliente\Models\PortalClient;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * #3893: lista de tickets del portal paginada de 20 en 20 con filtro ?estado= (abiertos por defecto).
 * Datos inventados, dentro de una transacción. Correr SOLO por nombre de archivo (megaisp_test).
 */
class TicketsPortalTest extends TestCase
{
    use DatabaseTransactions;

    private function ticket(int $cliente, string $estado, string $asunto): void
    {
        DB::table('tickets')->insert([
            'topic' => $asunto, 'customer_lead' => $cliente, 'estado' => $estado,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function listar(int $cliente, array $query = []): \Illuminate\Pagination\LengthAwarePaginator
    {
        $cmi = new PortalClient();
        $cmi->client_id = $cliente;
        Auth::guard('cliente')->setUser($cmi);

        $request = Request::create('/portal/tickets', 'GET', $query);
        $this->app->instance('request', $request);

        $vista = app(TicketsController::class)->index($request);

        return $vista->getData()['tickets'];
    }

    public function test_pagina_de_20_en_20_y_abiertos_por_defecto(): void
    {
        $cliente = 987001;
        for ($i = 1; $i <= 25; $i++) {
            $this->ticket($cliente, 'Nuevo', "Abierto sintético $i");
        }
        $this->ticket($cliente, 'Cerrado', 'Cerrado sintético');
        $this->ticket(987002, 'Nuevo', 'De otro cliente');

        $lista = $this->listar($cliente);

        $this->assertSame(25, $lista->total());
        $this->assertCount(20, $lista->items());
        $this->assertSame(2, $lista->lastPage());
        $this->assertCount(5, $this->listar($cliente, ['page' => 2])->items());
    }

    public function test_filtro_cerrados_solo_trae_resueltos_y_cerrados_del_cliente(): void
    {
        $cliente = 987003;
        $this->ticket($cliente, 'Nuevo', 'Abierto sintético');
        $this->ticket($cliente, 'Resuelto', 'Resuelto sintético');
        $this->ticket($cliente, 'Cerrado', 'Cerrado sintético');
        $this->ticket(987004, 'Cerrado', 'Cerrado de otro cliente');

        $lista = $this->listar($cliente, ['estado' => 'cerrados']);

        $this->assertSame(2, $lista->total());
        $this->assertEqualsCanonicalizing(['Resuelto', 'Cerrado'], collect($lista->items())->pluck('estado')->all());
    }

    public function test_cliente_sin_tickets_ve_estado_vacio(): void
    {
        $cmi = new PortalClient();
        $cmi->client_id = 987099;
        Auth::guard('cliente')->setUser($cmi);
        $request = Request::create('/portal/tickets', 'GET');
        $this->app->instance('request', $request);

        view()->share('errors', new \Illuminate\Support\ViewErrorBag());
        $html = app(TicketsController::class)->index($request)->render();

        $this->assertStringContainsString('Aún no tienes tickets abiertos', $html);
    }
}
