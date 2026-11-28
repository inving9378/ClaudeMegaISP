<?php

namespace Tests\Feature\Portal;

use App\Http\Middleware\VerifyCsrfToken;
use App\Modules\Addons\PortalCliente\Services\OpenpayService;
use Illuminate\Support\Facades\DB;

/**
 * #2034: el portal decidía «pagada» buscando «pagado» dentro del estado, y «impagado» lo contiene. Las facturas sin
 * pagar se veían «Pagada», no tenían botón de pago, el cobro las rechazaba y el aviso de OpenPay no registraba el pago.
 * DatabaseTransactions; OpenPay simulado.
 */
class FacturasImpagadasTest extends PortalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        config(['openpay.sandbox' => true]);
    }

    private function cobrador(bool $seCobra)
    {
        $this->app->bind(OpenpayService::class, function () use ($seCobra) {
            $mock = $this->createMock(OpenpayService::class);
            $seCobra
                ? $mock->expects($this->once())->method('cobrarTarjeta')->willReturn((object) ['id' => 'trk_' . uniqid(), 'status' => 'completed'])
                : $mock->expects($this->never())->method('cobrarTarjeta');

            return $mock;
        });
    }

    public function test_la_lista_y_el_detalle_muestran_cada_estado_y_el_boton_solo_donde_se_puede_pagar(): void
    {
        $cliente = $this->crearClientePortal();
        $id = $cliente->client_id;
        $impagado = $this->crearFactura($id, ['estado' => 'impagado', 'number' => 900001]);
        $this->crearFactura($id, ['estado' => 'Atrasado', 'number' => 900002]);
        $this->crearFactura($id, ['estado' => 'Pagado', 'number' => 900003]);
        $parcial = $this->crearFactura($id, ['estado' => 'Partially paid', 'number' => 900004]);
        $this->crearFactura($id, ['estado' => 'Pagado (del saldo de la cuenta)', 'number' => 900005]);

        $lista = $this->actingAs($cliente, 'cliente')->get('/portal/facturas')->assertOk();
        $html = $lista->getContent();
        $insignias = [];
        foreach ([900001, 900002, 900003, 900004, 900005] as $n) {
            preg_match('/' . $n . '.*?class="badge [^"]+">([^<]+)</s', $html, $m);
            $insignias[$n] = $m[1] ?? null;
        }
        $this->assertSame([900001 => 'Pendiente', 900002 => 'Atrasada', 900003 => 'Pagada', 900004 => 'Pagada en parte', 900005 => 'Pagada'], $insignias);
        $this->assertSame(2, substr_count($html, '💳 Pagar'), 'Solo «impagado» y «Atrasado» llevan botón de pago');

        $this->get("/portal/facturas/{$impagado}")->assertOk()->assertSee('Pagar con tarjeta')->assertSee('Pendiente');
        $this->get("/portal/facturas/{$parcial}")->assertOk()->assertDontSee('Pagar con tarjeta')
            ->assertSee('Pagada en parte')->assertSee('Para pagar el resto, contacta a soporte');
    }

    public function test_una_factura_impagada_se_cobra_y_queda_pagada(): void
    {
        $cliente = $this->crearClientePortal();
        $this->crearBalance($cliente->client_id, -399.00);
        $factura = $this->crearFactura($cliente->client_id, ['estado' => 'impagado']);
        $this->cobrador(true);

        $this->actingAs($cliente, 'cliente')
            ->postJson("/portal/facturas/{$factura}/pagar", ['token' => 'tok_prueba', 'device_session_id' => 'ses_prueba'])
            ->assertOk()->assertJson(['success' => true]);

        $this->assertSame('Pagado', DB::table('client_invoices')->where('id', $factura)->value('estado'));
    }

    public function test_con_abono_no_se_cobra_el_total(): void
    {
        $cliente = $this->crearClientePortal();
        $factura = $this->crearFactura($cliente->client_id, ['estado' => 'Partially paid']);
        $this->cobrador(false);

        $r = $this->actingAs($cliente, 'cliente')
            ->postJson("/portal/facturas/{$factura}/pagar", ['token' => 'tok_prueba', 'device_session_id' => 'ses_prueba'])
            ->assertOk()->assertJson(['success' => false]);
        $this->assertStringContainsString('contacta a soporte', $r->json('error'));
        $this->assertSame('Partially paid', DB::table('client_invoices')->where('id', $factura)->value('estado'));
    }

    public function test_el_aviso_de_openpay_registra_el_pago_de_una_factura_impagada(): void
    {
        config(['openpay.private_key' => 'sk_prueba_webhook']);
        $cliente = $this->crearClientePortal();
        $factura = $this->crearFactura($cliente->client_id, ['estado' => 'impagado']);
        DB::table('portal_payment_attempts')->insert([
            'client_id' => $cliente->client_id, 'invoice_id' => $factura, 'order_id' => 'pp-prueba-2034',
            'amount' => 399.00, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->withHeaders(['Authorization' => 'Basic ' . base64_encode('openpay:sk_prueba_webhook')])
            ->postJson('/portal/openpay/webhook', [
                'type' => 'charge.succeeded',
                'transaction' => ['id' => 'trk_webhook_2034', 'status' => 'completed', 'order_id' => 'pp-prueba-2034'],
            ])->assertOk();

        $this->assertSame('Pagado', DB::table('client_invoices')->where('id', $factura)->value('estado'));
        $this->assertSame(1, DB::table('payments')->where('receipt', 'trk_webhook_2034')->count());
    }
}
