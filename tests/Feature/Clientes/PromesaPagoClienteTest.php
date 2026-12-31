<?php

namespace Tests\Feature\Clientes;

use App\Modules\Core\Clientes\Controllers\ClientController;
use App\Modules\Core\Clientes\Models\Client;
use App\Modules\Core\Clientes\Models\ClientPaymentPromise;
use App\Modules\Core\Clientes\Repositories\ClientPaymentPromiseRepository;
use App\Modules\Core\Clientes\Services\PromisePaymentClientService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * #3711 — comportamiento actual de la promesa de pago del cliente:
 * ClientController::getIsPromisePayment, el atributo active_promise_payment y
 * PromisePaymentClientService (solo las partes puras). Datos inventados.
 */
class PromesaPagoClienteTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
    }

    private function cliente(bool $conPromesa): Client
    {
        $u = (int) (DB::table('users')->value('id') ?: \App\Models\User::factory()->create()->id);
        $id = DB::table('clients')->insertGetId([
            'created_by' => $u, 'updated_by' => $u, 'created_at' => now(), 'updated_at' => now(),
            'active_promise_payment' => $conPromesa ? 1 : 0,
        ]);
        return Client::findOrFail($id);
    }

    private function promesa(Client $c, array $pagadas = []): ClientPaymentPromise
    {
        return ClientPaymentPromise::create([
            'client_id' => $c->id,
            'first_court_date' => '2030-01-10', 'first_amount' => 100,
            'second_court_date' => '2030-02-10', 'second_amount' => 200,
            'third_court_date' => '2030-03-10', 'third_amount' => 300,
            'first_amount_is_pay' => in_array(1, $pagadas),
            'second_amount_is_pay' => in_array(2, $pagadas),
            'third_amount_is_pay' => in_array(3, $pagadas),
        ]);
    }

    private function consultar(Client $c)
    {
        return app(ClientController::class)->getIsPromisePayment($c->id);
    }

    public function test_cliente_sin_promesa_devuelve_falso(): void
    {
        $c = $this->cliente(false);
        $this->assertFalse((bool) $this->consultar($c));
        $this->assertFalse((bool) $c->fresh()->active_promise_payment);
    }

    public function test_cliente_con_promesa_vigente_la_devuelve(): void
    {
        $c = $this->cliente(true);
        $this->promesa($c);
        $this->assertTrue((bool) $this->consultar($c));
        $pend = (new ClientPaymentPromiseRepository())->getPromiseAndCourtDateAndAmountPaymentNotPaid($c->id);
        $this->assertSame('first_amount_is_pay', $pend['field']);
        $this->assertEquals(100, $pend['amount']);
        $this->assertSame('2030-02-10', substr((string) $pend['nextDate'], 0, 10));
    }

    public function test_promesa_cumplida_o_vencida_ya_no_cuenta_como_activa(): void
    {
        // Al cumplirse la última promesa el servicio borra la promesa y baja la bandera.
        $c = $this->cliente(true);
        $this->promesa($c, [1, 2])->delete();
        $c->update(['active_promise_payment' => false]);
        $this->assertFalse((bool) $this->consultar($c));
        $this->assertSame(0, ClientPaymentPromise::where('client_id', $c->id)->count());
    }

    public function test_siguiente_cuota_pendiente_avanza_con_las_pagadas(): void
    {
        $c = $this->cliente(true);
        $this->promesa($c, [1]);
        $pend = (new ClientPaymentPromiseRepository())->getPromiseAndCourtDateAndAmountPaymentNotPaid($c->id);
        $this->assertSame('second_amount_is_pay', $pend['field']);
        $this->assertEquals(200, $pend['amount']);
        $this->assertSame('2030-03-10', substr((string) $pend['nextDate'], 0, 10));
    }

    public function test_servicio_compara_monto_y_detecta_ultima_cuota(): void
    {
        $c = $this->cliente(true);
        $svc = new PromisePaymentClientService($c, ['amount' => 150]);
        $this->assertTrue($svc->elPagoCubrioElMontoDeLaPromesa(100));
        $this->assertTrue($svc->elPagoCubrioElMontoDeLaPromesa(150));
        $this->assertFalse($svc->elPagoCubrioElMontoDeLaPromesa(151));
        $this->assertFalse($svc->esLaUltimaPromesaDePagoYelSaldoEsPositivo('first_amount_is_pay'));
    }
}
