<?php

namespace Tests\Feature\PortalPago;

use App\Events\InvoicePaid;
use App\Models\ClientInvoice;
use App\Models\Payment;
use App\Models\User;
use App\Modules\Addons\PortalPago\Models\PortalPagoAccount;
use App\Modules\Addons\PortalPago\Models\PortalPagoPaymentLink;
use App\Modules\Addons\PortalPago\Models\PortalPagoPaymentReport;
use App\Modules\Addons\PortalPago\Services\Cep\CepConciliationException;
use App\Modules\Addons\PortalPago\Services\CepValidatorService;
use App\Modules\Addons\PortalPago\Services\PortalPagoLinkService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\CreatesApplication;

/**
 * Portal de Pago con Banxico SIMULADO (Http::fake): sin red real ni OpenPay.
 * Datos inventados. Corre solo contra megaisp_test (transacción que se deshace).
 */
class PortalPagoFlujoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const CLABE = '646180999900000011';
    private const CLAVE = 'ABCD1234EFGH5678IJ';

    private int $uid;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Event::fake([InvoicePaid::class]);
        config(['pagos.cep_mode' => 'banxico']);
        $this->uid = User::create(['name' => 'Prueba 4394', 'login_user' => 'prueba_4394_' . uniqid()])->id;
    }

    private function cuenta(bool $activa = true): PortalPagoAccount
    {
        return PortalPagoAccount::create([
            'nombre' => 'Cuenta de prueba', 'clabe' => self::CLABE, 'banco' => 'STP',
            'titular' => 'Titular Inventado', 'activa' => $activa,
        ]);
    }

    private function factura(string $estado = 'Pagar'): ClientInvoice
    {
        $u = $this->uid;
        $clientId = DB::table('clients')->insertGetId([
            'created_by' => $u, 'updated_by' => $u, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('client_main_information')->insert([
            'client_id' => $clientId, 'name' => 'Cliente Inventado 4394', 'estado' => 'Activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('balances')->insert([
            'amount' => 0, 'balanceable_id' => $clientId, 'balanceable_type' => 'App\\Models\\Client',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return ClientInvoice::create([
            'client_id' => $clientId, 'number' => random_int(900000, 999999), 'total' => 350,
            'estado' => $estado, 'added_by' => 0,
        ]);
    }

    private function liga(?ClientInvoice $f = null, ?PortalPagoAccount $c = null): PortalPagoPaymentLink
    {
        return app(PortalPagoLinkService::class)->generate(
            $f ?? $this->factura(),
            ($c ?? $this->cuenta())->id
        );
    }

    private function reporte(PortalPagoPaymentLink $l, string $clave = self::CLAVE): PortalPagoPaymentReport
    {
        return PortalPagoPaymentReport::create([
            'payment_link_id' => $l->id, 'clave_rastreo' => $clave, 'banco_emisor' => 'BBVA',
            'fecha_operacion' => now()->toDateString(), 'monto_reportado' => '350.00',
            'estado' => PortalPagoPaymentReport::ESTADO_PENDIENTE,
        ]);
    }

    private function fakeBanxico(string $monto = '350.00', string $clabe = self::CLABE, string $estado = 'LIQUIDADO'): void
    {
        $xml = '<SPEI_Tercero><Estado>' . $estado . '</Estado><Beneficiario MontoPago="' . $monto
            . '" Cuenta="' . $clabe . '"/></SPEI_Tercero>';
        Http::fake(['*' => Http::response($xml, 200)]);
    }

    // ── Liga única ────────────────────────────────────────────────────────

    public function test_liga_nace_con_token_uuid_referencia_y_expiracion(): void
    {
        $f = $this->factura();
        $l = $this->liga($f);

        $this->assertTrue(Str::isUuid($l->token));
        $this->assertMatchesRegularExpression('/^PP[A-Z0-9]{10}$/', $l->referencia_unica);
        $this->assertSame('350.00', (string) $l->monto_esperado);
        $this->assertSame(PortalPagoPaymentLink::ESTADO_PENDIENTE, $l->estado);
        $this->assertTrue($l->expira_at->isFuture());
        $this->assertSame($f->id, $l->document_id);
    }

    public function test_dos_ligas_de_la_misma_factura_tienen_token_y_referencia_distintos(): void
    {
        $f = $this->factura();
        $c = $this->cuenta();
        $a = $this->liga($f, $c);
        $b = $this->liga($f, $c);

        $this->assertNotSame($a->token, $b->token);
        $this->assertNotSame($a->referencia_unica, $b->referencia_unica);
    }

    public function test_pantalla_publica_muestra_la_liga_vigente(): void
    {
        $l = $this->liga();
        $this->get('/f/' . $l->token)->assertOk()->assertSee(self::CLABE);
    }

    // ── Liga expirada / inexistente: 404 neutro ───────────────────────────

    public function test_liga_expirada_responde_404_neutro(): void
    {
        $l = $this->liga();
        $l->update(['expira_at' => now()->subMinute()]);

        $r = $this->get('/f/' . $l->token);
        $r->assertNotFound();
        // Mismo cuerpo que un token que no existe (no se puede enumerar).
        $this->assertSame($this->get('/f/' . Str::uuid())->getContent(), $r->getContent());
    }

    public function test_token_que_no_es_uuid_responde_404(): void
    {
        $this->get('/f/no-es-uuid')->assertNotFound();
    }

    public function test_reportar_en_liga_expirada_no_crea_reporte(): void
    {
        $l = $this->liga();
        $l->update(['expira_at' => now()->subDay()]);

        $this->post('/f/' . $l->token . '/reportar', $this->datosReporte())->assertNotFound();
        $this->assertSame(0, PortalPagoPaymentReport::where('payment_link_id', $l->id)->count());
    }

    private function datosReporte(string $clave = self::CLAVE): array
    {
        return [
            'clave_rastreo' => $clave, 'banco_emisor' => 'BBVA',
            'fecha_operacion' => now()->toDateString(), 'monto_reportado' => '350.00',
        ];
    }

    // ── Banxico simulado: validar y conciliar ─────────────────────────────

    public function test_cep_que_cuadra_valida_y_concilia(): void
    {
        $this->fakeBanxico();
        $f = $this->factura();
        $l = $this->liga($f);
        $r = $this->reporte($l);

        $res = app(CepValidatorService::class)->validar($r);

        $this->assertTrue($res->isValidated());
        $this->assertSame(PortalPagoPaymentReport::ESTADO_VALIDADO, $r->fresh()->estado);
        $this->assertSame(PortalPagoPaymentLink::ESTADO_CONCILIADO, $l->fresh()->estado);
        $this->assertStringStartsWith('Pagado', (string) $f->fresh()->estado);
        $this->assertSame(1, Payment::where('number', self::CLAVE)->count());
        Event::assertDispatched(InvoicePaid::class);
    }

    public function test_monto_distinto_en_cep_queda_en_discrepancia_sin_pago(): void
    {
        $this->fakeBanxico('100.00');
        $l = $this->liga();
        $r = $this->reporte($l);

        $res = app(CepValidatorService::class)->validar($r);

        $this->assertTrue($res->isDiscrepancy());
        $this->assertSame(PortalPagoPaymentReport::ESTADO_DISCREPANCIA, $r->fresh()->estado);
        $this->assertNotSame(PortalPagoPaymentLink::ESTADO_CONCILIADO, $l->fresh()->estado);
        $this->assertSame(0, Payment::where('number', self::CLAVE)->count());
    }

    public function test_clabe_ajena_en_cep_queda_en_discrepancia(): void
    {
        $this->fakeBanxico('350.00', '646180111122223333');
        $r = $this->reporte($this->liga());

        $this->assertTrue(app(CepValidatorService::class)->validar($r)->isDiscrepancy());
    }

    public function test_banxico_caido_deja_el_reporte_pendiente_para_revision_manual(): void
    {
        Http::fake(['*' => Http::response('', 500)]);
        $l = $this->liga();
        $r = $this->reporte($l);

        $res = app(CepValidatorService::class)->validar($r);

        $this->assertTrue($res->isInconclusive());
        $this->assertSame(PortalPagoPaymentReport::ESTADO_PENDIENTE, $r->fresh()->estado);
        $this->assertSame(0, Payment::where('number', self::CLAVE)->count());
    }

    public function test_cep_no_liquidado_no_concilia(): void
    {
        $this->fakeBanxico('350.00', self::CLABE, 'DEVUELTO');
        $r = $this->reporte($this->liga());

        $res = app(CepValidatorService::class)->validar($r);

        $this->assertTrue($res->isNotFound());
        $this->assertSame(PortalPagoPaymentReport::ESTADO_DISCREPANCIA, $r->fresh()->estado);
    }

    // ── Doble submit ──────────────────────────────────────────────────────

    public function test_doble_submit_por_http_no_duplica_el_pago(): void
    {
        $this->fakeBanxico();
        $l = $this->liga();

        $this->post('/f/' . $l->token . '/reportar', $this->datosReporte())
            ->assertRedirect('/f/' . $l->token . '/estado');
        // Segundo envío: la liga ya está conciliada → 404 neutro, sin segundo pago.
        $this->post('/f/' . $l->token . '/reportar', $this->datosReporte())->assertNotFound();

        $this->assertSame(1, Payment::where('number', self::CLAVE)->count());
        $this->assertSame(1, PortalPagoPaymentReport::where('payment_link_id', $l->id)->count());
    }

    public function test_misma_clave_ya_validada_lanza_guard(): void
    {
        $this->fakeBanxico();
        $l = $this->liga();
        PortalPagoPaymentReport::create([
            'payment_link_id' => $l->id, 'clave_rastreo' => self::CLAVE, 'banco_emisor' => 'BBVA',
            'fecha_operacion' => now()->toDateString(), 'monto_reportado' => '350.00',
            'estado' => PortalPagoPaymentReport::ESTADO_VALIDADO,
        ]);
        $segundo = $this->reporte($l);

        $this->expectException(CepConciliationException::class);
        app(CepValidatorService::class)->validateReport($segundo);
    }

    // ── Factura ya pagada ─────────────────────────────────────────────────

    public function test_factura_ya_pagada_no_se_concilia_de_nuevo(): void
    {
        $this->fakeBanxico();
        $f = $this->factura('Pagado');
        $r = $this->reporte($this->liga($f));

        try {
            app(CepValidatorService::class)->validar($r);
            $this->fail('Debió lanzar CepConciliationException');
        } catch (CepConciliationException $e) {
            $this->assertStringContainsString('ya está pagada', $e->getMessage());
        }
        $this->assertSame(0, Payment::where('number', self::CLAVE)->count());
        Http::assertNothingSent();
    }

    public function test_reportar_con_factura_pagada_redirige_a_estado_con_aviso(): void
    {
        $this->fakeBanxico();
        $l = $this->liga($this->factura('Pagado'));

        $this->post('/f/' . $l->token . '/reportar', $this->datosReporte())
            ->assertRedirect('/f/' . $l->token . '/estado')
            ->assertSessionHas('aviso');
        $this->assertSame(0, Payment::where('number', self::CLAVE)->count());
    }

    // ── Pantalla de estado ────────────────────────────────────────────────

    public function test_estado_muestra_la_liga_conciliada_aunque_ya_no_sea_pagable(): void
    {
        $l = $this->liga();
        $l->update(['estado' => PortalPagoPaymentLink::ESTADO_CONCILIADO]);

        $this->get('/f/' . $l->token)->assertNotFound();
        $this->get('/f/' . $l->token . '/estado')->assertOk();
    }

    // ── Modo manual ───────────────────────────────────────────────────────

    public function test_modo_manual_nunca_llama_a_banxico(): void
    {
        config(['pagos.cep_mode' => 'manual']);
        Http::fake();
        $r = $this->reporte($this->liga());

        $res = app(CepValidatorService::class)->validar($r);

        $this->assertFalse($res->isValidated());
        $this->assertSame(PortalPagoPaymentReport::ESTADO_PENDIENTE, $r->fresh()->estado);
        Http::assertNothingSent();
    }
}
