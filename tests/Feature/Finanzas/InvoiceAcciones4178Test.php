<?php

namespace Tests\Feature\Finanzas;

use App\Models\Client;
use App\Models\GeneralAccountingCategory;
use App\Models\GeneralAccountingExpense;
use App\Models\GeneralAccountingIncome;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Modules\Addons\Finanzas\Controllers\GeneralAccounting\GeneralAccountingController;
use App\Modules\Addons\Finanzas\Controllers\Invoice\InvoiceController;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;
use Tests\CreatesApplication;

/**
 * Item #4178: pruebas de InvoiceController::markAsPaid/editPeriod/destroy y de los
 * datos del dashboard de contabilidad general. Datos inventados, transacción que se deshace.
 * Ejecutar: php artisan test tests/Feature/Finanzas/InvoiceAcciones4178Test.php
 */
class InvoiceAcciones4178Test extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function entrar(): void
    {
        $user = User::create([
            'name' => 'Prueba 4178',
            'login_user' => 'prueba_4178_' . uniqid(),
        ])->fresh();
        $this->actingAs($user);
    }

    private function cliente(): Client
    {
        return Client::create([]);
    }

    private function factura(Client $cliente, string $periodo, array $extra = []): Invoice
    {
        return Invoice::create(array_merge([
            'number' => 'T4178-' . uniqid(),
            'client_id' => $cliente->id,
            'subtotal' => 100,
            'tax' => 16,
            'total' => 116,
            'pending_balance' => 116,
            'type' => 'proforma',
            'period' => $periodo,
            'status' => Invoice::STATUS_ISSUED,
        ], $extra));
    }

    private function pago(Client $cliente): Payment
    {
        $metodo = (new \App\Models\MethodOfPayment())->newQuery()->value('id') ?? \App\Models\MethodOfPayment::create(['name' => 'Prueba 4178'])->id;

        // Sin eventos: el observer del pago lanza el job que mueve saldos, ajeno a lo que se prueba.
        return Payment::withoutEvents(fn () => Payment::create([
            'payment_method_id' => $metodo,
            'date' => '2026-01-15',
            'amount' => 116,
            'receipt' => 'T4178-' . uniqid(),
            'add_by' => auth()->id(),
            'paymentable_id' => $cliente->id,
            'paymentable_type' => Client::class,
        ]));
    }

    private function controller(): InvoiceController
    {
        return app(InvoiceController::class);
    }

    public function test_mark_as_paid_marca_pagada_y_liga_el_pago(): void
    {
        $this->entrar();
        $cliente = $this->cliente();
        $factura = $this->factura($cliente, '2026-01');
        $pago = $this->pago($cliente);

        $resp = $this->controller()->markAsPaid(new Request(['payment_id' => $pago->id]), $factura->id);

        $this->assertSame(200, $resp->getStatusCode());
        $factura->refresh();
        $this->assertSame(Invoice::STATUS_PAID, $factura->status);
        $this->assertSame($pago->id, (int) $factura->payment_id);
        $this->assertEquals(0, $factura->pending_balance);
    }

    public function test_mark_as_paid_rechaza_cancelada_con_422_sin_tocarla(): void
    {
        $this->entrar();
        $cliente = $this->cliente();
        $factura = $this->factura($cliente, '2026-02', ['status' => Invoice::STATUS_CANCELLED]);
        $pago = $this->pago($cliente);

        $resp = $this->controller()->markAsPaid(new Request(['payment_id' => $pago->id]), $factura->id);

        $this->assertSame(422, $resp->getStatusCode());
        $factura->refresh();
        $this->assertSame(Invoice::STATUS_CANCELLED, $factura->status);
        $this->assertNull($factura->payment_id);
    }

    public function test_mark_as_paid_sin_factura_o_sin_pago_da_500_y_no_cambia_nada(): void
    {
        $this->entrar();
        $cliente = $this->cliente();
        $factura = $this->factura($cliente, '2026-03');

        $this->assertSame(500, $this->controller()->markAsPaid(new Request(['payment_id' => 1]), 999999999)->getStatusCode());
        $this->assertSame(500, $this->controller()->markAsPaid(new Request(['payment_id' => 999999999]), $factura->id)->getStatusCode());
        $this->assertSame(Invoice::STATUS_ISSUED, $factura->fresh()->status);
    }

    public function test_edit_period_cambia_periodo_de_la_factura_y_de_su_pago(): void
    {
        $this->entrar();
        $cliente = $this->cliente();
        $pago = $this->pago($cliente);
        $factura = $this->factura($cliente, '2026-04', ['payment_id' => $pago->id]);

        $resp = $this->controller()->editPeriod(
            new Request(['periodo_actual' => '2026-04', 'periodo_nuevo' => '2026-05']),
            $cliente->id
        );

        $this->assertSame(200, $resp->getStatusCode());
        $this->assertSame('2026-05', $factura->fresh()->period);
        $this->assertSame('2026-05', $pago->fresh()->payment_period);
    }

    public function test_edit_period_rechaza_periodo_repetido_cliente_o_factura_inexistente(): void
    {
        $this->entrar();
        $cliente = $this->cliente();
        $this->factura($cliente, '2026-06');
        $this->factura($cliente, '2026-07');

        $repetido = $this->controller()->editPeriod(
            new Request(['periodo_actual' => '2026-06', 'periodo_nuevo' => '2026-07']),
            $cliente->id
        );
        $this->assertSame(500, $repetido->getStatusCode());
        $this->assertSame(1, Invoice::where('client_id', $cliente->id)->where('period', '2026-06')->count());

        $sinFactura = $this->controller()->editPeriod(
            new Request(['periodo_actual' => '2030-01', 'periodo_nuevo' => '2030-02']),
            $cliente->id
        );
        $this->assertSame(500, $sinFactura->getStatusCode());

        $sinCliente = $this->controller()->editPeriod(
            new Request(['periodo_actual' => '2026-06', 'periodo_nuevo' => '2026-08']),
            999999999
        );
        $this->assertSame(500, $sinCliente->getStatusCode());
    }

    public function test_destroy_bloquea_con_422_si_tiene_pago_ligado(): void
    {
        $this->entrar();
        $cliente = $this->cliente();
        $pago = $this->pago($cliente);
        $factura = $this->factura($cliente, '2026-09', ['payment_id' => $pago->id]);

        $resp = $this->controller()->destroy($factura->id);

        $this->assertSame(422, $resp->getStatusCode());
        $this->assertNotNull(Invoice::find($factura->id));
    }

    public function test_destroy_borra_factura_sin_pago_y_404_si_no_existe(): void
    {
        $this->entrar();
        $factura = $this->factura($this->cliente(), '2026-10');

        $this->assertTrue((bool) $this->controller()->destroy($factura->id));
        $this->assertNull(Invoice::find($factura->id));

        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $this->controller()->destroy(999999999);
    }

    public function test_dashboard_totales_por_rango_y_balance(): void
    {
        $this->entrar();
        $uid = auth()->id();
        $cat = fn ($tipo) => GeneralAccountingCategory::create([
            'name' => 'Cat4178 ' . $tipo . uniqid(),
            'type_id' => \App\Models\GeneralAccountingType::where('type', $tipo)->firstOrFail()->id,
        ]);
        $cat('income');
        $cat('expense');

        // Rango lejano para no mezclarse con datos que ya existan.
        $en = '2031-03-10 12:00:00';
        $fuera = '2031-05-10 12:00:00';
        foreach ([[$en, 300], [$en, 200], [$fuera, 999]] as [$f, $m]) {
            GeneralAccountingIncome::create(['amount' => $m, 'created_by' => $uid, 'created_at' => $f]);
        }
        foreach ([[$en, 120], [$fuera, 888]] as [$f, $m]) {
            GeneralAccountingExpense::create(['amount' => $m, 'created_by' => $uid, 'created_at' => $f]);
        }

        $c = app(GeneralAccountingController::class);
        $rango = ['start_date' => '2031-03-01', 'end_date' => '2031-03-31'];

        $datos = $c->getData(new Request($rango))->getData(true);
        $this->assertTrue($datos['success']);
        $this->assertEquals(500, $datos['ingresos']['total_ingresos']);
        $this->assertEquals(120, $datos['egresos']['total_gastos']);
        $this->assertEquals(380, $datos['balance']);

        $dona = $c->getDonutData(new Request($rango))->getData(true);
        $this->assertEquals(500, $dona['donut']['ingresos']);
        $this->assertEquals(120, $dona['donut']['egresos']);

        $barras = $c->getBarData(new Request(['start_date' => '2031-01-01', 'end_date' => '2031-12-31']))->getData(true);
        $this->assertCount(12, $barras['categories']);
        $this->assertEquals(500, $barras['bar']['ingresos'][2]);
        $this->assertEquals(999, $barras['bar']['ingresos'][4]);
        $this->assertEquals(120, $barras['bar']['egresos'][2]);
        $this->assertEquals(888, $barras['bar']['egresos'][4]);
        $this->assertEquals(0, $barras['bar']['ingresos'][0]);
    }

    public function test_dashboard_rango_vacio_da_ceros(): void
    {
        $this->entrar();
        $c = app(GeneralAccountingController::class);
        $rango = ['start_date' => '2040-01-01', 'end_date' => '2040-01-31'];

        $dona = $c->getDonutData(new Request($rango))->getData(true);
        $this->assertEquals(0, $dona['donut']['ingresos']);
        $this->assertEquals(0, $dona['donut']['egresos']);
        $this->assertEquals(0, $c->getData(new Request($rango))->getData(true)['balance']);
    }
}
