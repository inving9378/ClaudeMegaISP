<?php

namespace Tests\Feature\Portal;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Pantallas de lectura del Portal Cliente (#3874): inicio, mi plan, pagos y consumo.
 * Datos inventados creados aquí; DatabaseTransactions los revierte.
 */
class PantallasLecturaTest extends PortalTestCase
{
    private function crearPlan(int $clientId, string $titulo, int $bajada): void
    {
        $internetId = DB::table('internets')->insertGetId([
            'title' => $titulo, 'service_name' => $titulo, 'price' => 349.00,
            'tax_include' => 1, 'tax' => 0,
            'download_speed' => $bajada * 1024, 'upload_speed' => $bajada * 512,
            'guaranteed_speed_limit' => 0, 'priority' => 'Normal', 'aggregation' => 1, 'burst' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('client_internet_services')->insert([
            'client_id' => $clientId, 'internet_id' => $internetId, 'estado' => 'Activo',
            'pay_period' => 'Mensual', 'client_name' => 'Meganet' . $clientId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function crearConsumoDiario(int $clientId, int $bytesIn): void
    {
        DB::table('daily_internet_consumptions')->insert([
            'client_name' => 'Meganet' . $clientId, 'date' => now()->toDateString(),
            'bytes_in' => $bytesIn, 'bytes_out' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_pantallas_muestran_plan_saldo_pagos_y_consumo_del_cliente(): void
    {
        $a = $this->crearClientePortal();
        $this->crearPlan($a->client_id, 'PlanPruebaAlfa', 50);
        $this->crearBalance($a->client_id, 123.45);
        $this->crearPago($a->client_id, ['amount' => 777.00, 'comment' => 'PagoPruebaAlfa']);
        $this->crearConsumoDiario($a->client_id, 3 * 1073741824);

        $this->actingAs($a, 'cliente');

        $this->get('/portal')->assertStatus(200)
            ->assertSee('PlanPruebaAlfa')->assertSee('123.45');
        $this->get('/portal/mi-plan')->assertStatus(200)->assertSee('PlanPruebaAlfa');
        $this->get('/portal/pagos')->assertStatus(200)
            ->assertSee('PagoPruebaAlfa')->assertSee('777.00');
        $this->get('/portal/consumo')->assertStatus(200)->assertSee('3 GB');
    }

    public function test_pantallas_no_muestran_nada_de_otro_cliente(): void
    {
        $a = $this->crearClientePortal();
        $this->crearPlan($a->client_id, 'PlanPruebaAlfa', 50);
        $this->crearBalance($a->client_id, 123.45);
        $this->crearPago($a->client_id, ['amount' => 777.00, 'comment' => 'PagoPruebaAlfa']);
        $this->crearConsumoDiario($a->client_id, 3 * 1073741824);

        $b = $this->crearClientePortal();

        $this->actingAs($b, 'cliente');

        foreach (['/portal', '/portal/mi-plan', '/portal/pagos', '/portal/consumo'] as $ruta) {
            $this->get($ruta)->assertStatus(200)
                ->assertDontSee('PlanPruebaAlfa')
                ->assertDontSee('123.45')
                ->assertDontSee('PagoPruebaAlfa')
                ->assertDontSee('777.00')
                ->assertDontSee('3 GB');
        }
    }

    public function test_dashboard_muestra_estado_de_conexion_segun_ultima_actividad(): void
    {
        $a = $this->crearClientePortal();
        $b = $this->crearClientePortal();
        DB::table('internet_consumptions')->insert([
            'client_name' => 'Meganet' . $a->client_id, 'session_id' => 'sa' . $a->client_id, 'bytes_in' => 0, 'bytes_out' => 0, 'uptime' => 0, 'date_recorded' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now()->subMinutes(5),
        ]);
        DB::table('internet_consumptions')->insert([
            'client_name' => 'Meganet' . $b->client_id, 'session_id' => 'sb' . $b->client_id, 'bytes_in' => 0, 'bytes_out' => 0, 'uptime' => 0, 'date_recorded' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now()->subHours(3),
        ]);

        $this->actingAs($a, 'cliente');
        $this->get('/portal')->assertStatus(200)->assertSee('En línea')->assertDontSee('Sin reporte reciente');

        $this->actingAs($b, 'cliente');
        $this->get('/portal')->assertStatus(200)->assertSee('Sin reporte reciente')
            ->assertSee(now()->subHours(3)->format('d/m/Y H:i'));
    }

    public function test_pagos_pagina_de_25_y_la_segunda_trae_los_siguientes_sin_repetir(): void
    {
        $cliente = $this->crearClientePortal();
        for ($i = 1; $i <= 60; $i++) {
            $this->crearPago($cliente->client_id, [
                'comment' => sprintf('PG%02d', $i),
                'date' => sprintf('%02d/01/2026', ($i % 28) + 1),
            ]);
        }
        $this->crearPago($this->crearClientePortal()->client_id, ['comment' => 'AJENO']);

        $p1 = $this->actingAs($cliente, 'cliente')->get('/portal/pagos');
        $p1->assertStatus(200)->assertSee('Ver más')->assertDontSee('AJENO');
        preg_match_all('/PG\d\d/', $p1->getContent(), $m1);
        $this->assertCount(25, array_unique($m1[0]));

        $p2 = $this->actingAs($cliente, 'cliente')->get('/portal/pagos?page=2');
        preg_match_all('/PG\d\d/', $p2->getContent(), $m2);
        $this->assertCount(25, array_unique($m2[0]));
        $this->assertSame([], array_intersect($m1[0], $m2[0]));

        $p3 = $this->actingAs($cliente, 'cliente')->get('/portal/pagos?page=3');
        preg_match_all('/PG\d\d/', $p3->getContent(), $m3);
        $this->assertCount(10, array_unique($m3[0]));
        $p3->assertDontSee('Ver más');
    }

    public function test_facturas_pagina_de_25_con_ver_mas(): void
    {
        $cliente = $this->crearClientePortal();
        for ($i = 1; $i <= 30; $i++) {
            $this->crearFactura($cliente->client_id, ['number' => 700000 + $i]);
        }
        $r1 = $this->actingAs($cliente, 'cliente')->get('/portal/facturas');
        $r1->assertStatus(200)->assertSee('Ver más');
        preg_match_all('/70\d{4}/', $r1->getContent(), $a);
        $this->assertCount(25, array_unique($a[0]));

        $r2 = $this->actingAs($cliente, 'cliente')->get('/portal/facturas?pagina=2');
        preg_match_all('/70\d{4}/', $r2->getContent(), $b);
        $this->assertCount(5, array_unique($b[0]));
        $this->assertSame([], array_intersect($a[0], $b[0]));
    }

    /** La base de pruebas puede no traer usuarios; clients.created_by exige uno (dentro de la transacción). */
    private function asegurarUsuario(): void
    {
        if (DB::table('users')->count() === 0) {
            DB::table('users')->insert([
                'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
                'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function fila(string $nombre, string $fecha, int $gbIn, int $gbOut): void
    {
        DB::table('daily_internet_consumptions')->insert([
            'client_name' => $nombre, 'date' => $fecha,
            'bytes_in' => $gbIn * 1024 ** 3, 'bytes_out' => $gbOut * 1024 ** 3,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_consumo_selector_de_mes_muestra_total_del_mes_elegido(): void
    {
        $this->asegurarUsuario();
        $c = $this->crearClientePortal();
        $n = 'Meganet' . $c->client_id;
        $m1 = now()->subMonthsNoOverflow(2)->startOfMonth();
        $m2 = now()->subMonthNoOverflow()->startOfMonth();
        $this->fila($n, $m1->copy()->addDays(1)->toDateString(), 10, 2);
        $this->fila($n, $m1->copy()->addDays(2)->toDateString(), 5, 1);
        $this->fila($n, $m2->copy()->addDays(1)->toDateString(), 40, 7);

        $r = $this->actingAs($c, 'cliente')->get('/portal/consumo?mes=' . $m1->format('Y-m'));
        $r->assertStatus(200);
        $r->assertSee('value="' . $m1->format('Y-m') . '"', false);
        $r->assertSee('value="' . $m2->format('Y-m') . '"', false);
        $r->assertSee('⬇ 15 GB · ⬆ 3 GB');
        $r->assertDontSee('⬇ 40 GB');
    }

    public function test_consumo_mes_invalido_o_sin_datos_se_ignora(): void
    {
        $this->asegurarUsuario();
        $c = $this->crearClientePortal();
        $this->fila('Meganet' . $c->client_id, now()->subMonthNoOverflow()->toDateString(), 3, 1);

        foreach (['basura', '2001-01', '2026-13'] as $mes) {
            $r = $this->actingAs($c, 'cliente')->get('/portal/consumo?mes=' . $mes);
            $r->assertStatus(200);
            $r->assertDontSee('Total de ');
        }
    }

    public function test_mi_plan_ofrece_pedir_cambio_como_ticket_del_cliente(): void
    {
        $cmi = $this->crearClientePortal();
        $internet = DB::table('internets')->insertGetId(['title' => 'PLAN PRUEBA 50', 'service_name' => 'PLAN PRUEBA 50', 'download_speed' => 51200, 'upload_speed' => 51200, 'price' => 1, 'tax_include' => 0, 'tax' => 0, 'guaranteed_speed_limit' => 0, 'priority' => 'Normal', 'aggregation' => 0, 'burst' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('client_internet_services')->insert(['client_id' => $cmi->client_id, 'internet_id' => $internet, 'pay_period' => 0, 'estado' => 'Activo', 'created_at' => now(), 'updated_at' => now()]);

        $html = $this->actingAs($cmi, 'cliente')->get('/portal/mi-plan')->assertOk()->getContent();
        $this->assertStringContainsString('data-pedir-cambio-plan', $html);
        $this->assertStringContainsString(rawurlencode('Quiero cambiar mi plan PLAN PRUEBA 50'), $html);

        $this->actingAs($cmi, 'cliente')->get('/portal/tickets?asunto=' . urlencode('Quiero cambiar mi plan PLAN PRUEBA 50'))
            ->assertOk()->assertSee('value="Quiero cambiar mi plan PLAN PRUEBA 50"', false);

        $this->actingAs($cmi, 'cliente')->post('/portal/tickets', [
            'topic' => 'Quiero cambiar mi plan PLAN PRUEBA 50', 'tipo' => 'Solicitud de función',
        ])->assertRedirect();
        $this->assertSame(1, DB::table('tickets')->where('customer_lead', $cmi->client_id)->where('topic', '[Portal] Quiero cambiar mi plan PLAN PRUEBA 50')->count());
        $this->assertSame($internet, (int) DB::table('client_internet_services')->where('client_id', $cmi->client_id)->value('internet_id'));
    }

    public function test_pagos_y_facturas_sin_datos_muestran_estado_vacio_y_aviso_de_clabe(): void
    {
        $this->actingAs($this->crearClientePortal(), 'cliente');

        $this->get('/portal/pagos')->assertStatus(200)
            ->assertSee('Aún no tienes pagos registrados')
            ->assertSee('Aún no tienes una CLABE asignada');
        $this->get('/portal/facturas')->assertStatus(200)
            ->assertSee('Aún no tienes facturas registradas');
    }

    public function test_consumo_sin_datos_muestra_estado_vacio(): void
    {
        $this->actingAs($this->crearClientePortal(), 'cliente');

        $this->get('/portal/consumo')->assertStatus(200)
            ->assertSee('Aún no hay consumo registrado');
    }
}
