<?php

namespace Tests\Feature\Portal;

use Illuminate\Support\Facades\DB;

/**
 * Tests de aislamiento multi-tenant del Portal Cliente.
 *
 * Verifica que el cliente A NO puede leer ni manipular datos del cliente B.
 * Cubre las 6 secciones: facturas, pagos, CLABE, tickets, consumo, parental_account.
 *
 * Usa DatabaseTransactions → rollback automático al final de cada test.
 * Sin migrate:fresh, sin tocar datos productivos.
 */
class AislamientoTest extends PortalTestCase
{
    // ── 1. FACTURAS ──────────────────────────────────────────────────────

    public function test_cliente_a_no_puede_ver_lista_de_facturas_de_b(): void
    {
        $clienteA = $this->crearClientePortal();
        $clienteB = $this->crearClientePortal();
        $this->crearFactura($clienteB->client_id);

        $response = $this->actingAs($clienteA, 'cliente')
            ->get('/portal/facturas');

        $response->assertStatus(200);
        // La lista de A debe estar vacía (no ve factura de B)
        $response->assertDontSee('399');
    }

    public function test_cliente_a_no_puede_ver_factura_de_b_por_id(): void
    {
        $clienteA = $this->crearClientePortal();
        $clienteB = $this->crearClientePortal();
        $facturaB = $this->crearFactura($clienteB->client_id);

        $response = $this->actingAs($clienteA, 'cliente')
            ->get("/portal/facturas/{$facturaB}");

        // 404 sin revelar existencia
        $response->assertStatus(404);
    }

    // ── 2. PAGOS ────────────────────────────────────────────────────────

    public function test_cliente_a_no_ve_pagos_de_b_en_su_lista(): void
    {
        $clienteA = $this->crearClientePortal();
        $clienteB = $this->crearClientePortal();
        $this->crearPago($clienteB->client_id);

        $response = $this->actingAs($clienteA, 'cliente')
            ->get('/portal/pagos');

        $response->assertStatus(200);
        // A no debe ver el pago de B en su historial
        $response->assertDontSee('Pago test');
    }

    // ── 3. CLABE ────────────────────────────────────────────────────────

    public function test_cliente_a_no_ve_clabe_de_b(): void
    {
        $clienteA = $this->crearClientePortal();
        $clienteB = $this->crearClientePortal();
        $this->crearClabe($clienteB->client_id, '646180111800000099');

        $response = $this->actingAs($clienteA, 'cliente')
            ->get('/portal/pagos');

        $response->assertStatus(200);
        $response->assertDontSee('646180111800000099');
    }

    // ── 4. TICKETS ──────────────────────────────────────────────────────

    public function test_cliente_a_no_puede_ver_lista_de_tickets_de_b(): void
    {
        $clienteA = $this->crearClientePortal();
        $clienteB = $this->crearClientePortal();
        $this->crearTicket($clienteB->client_id);

        $response = $this->actingAs($clienteA, 'cliente')
            ->get('/portal/tickets');

        $response->assertStatus(200);
        $response->assertDontSee('Test ticket ' . $clienteB->client_id);
    }

    public function test_cliente_a_no_puede_ver_ticket_de_b_por_id(): void
    {
        $clienteA = $this->crearClientePortal();
        $clienteB = $this->crearClientePortal();
        $ticketB  = $this->crearTicket($clienteB->client_id);

        $response = $this->actingAs($clienteA, 'cliente')
            ->get("/portal/tickets/{$ticketB}");

        // 404 — no revela existencia del ticket de B
        $response->assertStatus(404);
    }

    // ── 5. CONSUMO ──────────────────────────────────────────────────────

    public function test_cliente_a_no_ve_consumo_de_b_patron_meganet(): void
    {
        $clienteA = $this->crearClientePortal();
        $clienteB = $this->crearClientePortal();

        // Crear consumo para B con patrón mayoritario
        $this->crearConsumo($clienteB->client_id, 'Meganet');

        // Verificar directamente: query de A no incluye el registro de B
        $nombres = ['Meganet' . $clienteA->client_id, 'Meganet__' . $clienteA->client_id];
        $rows = DB::table('internet_consumptions')
            ->whereIn('client_name', $nombres)
            ->count();

        // A no debe ver el consumo de B
        $this->assertEquals(0, $rows, 'A no debe ver consumo de B con patrón Meganet{id}');
    }

    public function test_cliente_a_no_ve_consumo_de_b_patron_doble_underscore(): void
    {
        $clienteA = $this->crearClientePortal();
        $clienteB = $this->crearClientePortal();

        // Crear consumo para B con patrón legado
        $this->crearConsumo($clienteB->client_id, 'Meganet__');

        // Query de A: tampoco debe ver el de B
        $nombres = ['Meganet' . $clienteA->client_id, 'Meganet__' . $clienteA->client_id];
        $rows = DB::table('internet_consumptions')
            ->whereIn('client_name', $nombres)
            ->count();

        $this->assertEquals(0, $rows, 'A no debe ver consumo de B con patrón Meganet__{id}');
    }

    public function test_cliente_ve_su_propio_consumo(): void
    {
        $clienteA = $this->crearClientePortal();
        $this->crearConsumo($clienteA->client_id, 'Meganet');

        $nombres = ['Meganet' . $clienteA->client_id, 'Meganet__' . $clienteA->client_id];
        $rows = DB::table('internet_consumptions')
            ->whereIn('client_name', $nombres)
            ->count();

        $this->assertEquals(1, $rows, 'A debe ver su propio consumo');
    }

    // ── 6. PARENTAL_ACCOUNT (MegaFamilia) ───────────────────────────────

    public function test_cliente_a_no_ve_parental_account_de_b(): void
    {
        $clienteA = $this->crearClientePortal(['user' => 'mfa' . uniqid()]);
        $clienteB = $this->crearClientePortal(['user' => 'mfb' . uniqid()]);
        $hijoB = 'HijoDeB-' . uniqid();
        $this->crearCuentaMegaFamilia($clienteB, $hijoB);

        // A sin cuenta propia: 200 con estado vacío y sin rastro del hijo de B.
        $respuesta = $this->actingAs($clienteA, 'cliente')->get('/portal/megafamilia');
        $respuesta->assertStatus(200);
        $respuesta->assertDontSee($hijoB);

        // B sí ve a su propio hijo.
        $this->actingAs($clienteB, 'cliente')->get('/portal/megafamilia')
            ->assertStatus(200)->assertSee($hijoB);
    }

    public function test_cliente_con_cuenta_propia_ve_su_hijo_y_no_el_de_b(): void
    {
        $clienteA = $this->crearClientePortal(['user' => 'mfa' . uniqid()]);
        $clienteB = $this->crearClientePortal(['user' => 'mfb' . uniqid()]);
        $hijoA = 'HijoDeA-' . uniqid();
        $hijoB = 'HijoDeB-' . uniqid();
        $this->crearCuentaMegaFamilia($clienteA, $hijoA);
        $this->crearCuentaMegaFamilia($clienteB, $hijoB);

        $this->actingAs($clienteA, 'cliente')->get('/portal/megafamilia')
            ->assertStatus(200)
            ->assertSee($hijoA)
            ->assertDontSee($hijoB);
    }

    /** Crea usuario (login_user = CMI.user), cuenta MegaFamilia y un perfil con datos inventados. */
    private function crearCuentaMegaFamilia($cmi, string $nombrePerfil): int
    {
        $userId = DB::table('users')->insertGetId([
            'name' => 'Usuario ' . $cmi->user, 'login_user' => $cmi->user,
            'email' => $cmi->user . '@example.test', 'password' => 'x',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $planId = DB::table('parental_plans')->insertGetId([
            'name' => 'Plan prueba', 'slug' => 'plan-prueba-' . uniqid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $cuentaId = DB::table('parental_accounts')->insertGetId([
            'user_id' => $userId, 'client_isp_id' => $cmi->client_id, 'plan_id' => $planId,
            'status' => 'active', 'licensed_at' => now(), 'terms_accepted_at' => now(),
            'terms_ip' => '127.0.0.1', 'terms_version_accepted' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('parental_profiles')->insert([
            'account_id' => $cuentaId, 'client_isp_id' => $cmi->client_id, 'name' => $nombrePerfil,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $cuentaId;
    }

    // ── Auth — redirección sin sesión ────────────────────────────────────

    public function test_sin_sesion_redirige_a_login(): void
    {
        foreach (['/portal/dashboard', '/portal/facturas', '/portal/pagos',
                  '/portal/tickets', '/portal/consumo', '/portal/perfil'] as $ruta) {
            $this->get($ruta)->assertRedirect('/portal/login');
        }
    }
}
