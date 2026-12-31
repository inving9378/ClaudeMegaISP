<?php

namespace Tests\Feature\Dashboard;

use App\Models\Invoice;
use App\Models\Payment;
use App\Modules\Core\Dashboard\Controllers\HomeController;
use App\Services\Finance\Billing\IndicadoresFacturacionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\CreatesApplication;

/**
 * Item #3684: bloques «Facturación» y «Finanzas» del Dashboard (HomeController::
 * getStatsCardFacturacionInDashBoard / getStatsCardFinanceInDashBoard). Verifica las claves y dos
 * valores numéricos de cada uno contra docs/manual/indicadores-facturacion.md, con datos inventados
 * dentro de una transacción que se revierte. Como la base de pruebas puede traer filas, los valores
 * del mes se miden como diferencia antes/después; el cálculo de días usa una ventana futura aislada.
 */
class BloquesFinanzasDashboardTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function cliente(): int
    {
        $u = (int) DB::table('users')->value('id');

        return DB::table('clients')->insertGetId([
            'created_by' => $u, 'updated_by' => $u, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function proforma(int $clienteId, Carbon $creada, ?string $pagada = null): Invoice
    {
        $f = Invoice::create([
            'number' => 'T3684-' . uniqid(), 'client_id' => $clienteId, 'type' => Invoice::TYPE_PROFORMA,
            'period' => $creada->format('Y-m'), 'subtotal' => 100, 'tax' => 16, 'total' => 116,
            'pending_balance' => $pagada ? 0 : 116, 'status' => $pagada ? Invoice::STATUS_PAID : Invoice::STATUS_DRAFT,
            'due_date' => $creada->format('Y-m-d'), 'payment_date' => $pagada,
        ]);
        DB::table('invoices')->where('id', $f->id)->update(['created_at' => $creada, 'updated_at' => $creada]);

        return $f;
    }

    private function pago(int $clienteId, Carbon $fecha, float $monto): void
    {
        Payment::withoutEvents(fn () => Payment::create([
            'payment_method_id' => 1, 'date' => $fecha->format('Y-m-d H:i:s'), 'amount' => $monto,
            'payment_period' => $fecha->format('Y-m'), 'receipt' => 'T3684',
            'add_by' => (int) DB::table('users')->value('id'),
            'paymentable_id' => $clienteId, 'paymentable_type' => 'App\\Models\\Client',
        ]));
    }

    private static function cuenta(string $total): int
    {
        return (int) explode(' ', $total)[0];
    }

    private static function monto(string $total): float
    {
        return (float) trim(explode('(', $total)[1], ' $)');
    }

    public function test_bloque_finanzas_tiene_sus_claves_y_suma_pagos_de_cada_mes(): void
    {
        $c = new HomeController();
        $antes = $c->getStatsCardFinanceInDashBoard();

        $cli = $this->cliente();
        $this->pago($cli, now()->startOfMonth()->addHours(2), 100);
        $this->pago($cli, now()->startOfMonth()->addHours(3), 50.5);
        $this->pago($cli, now()->subMonthNoOverflow()->startOfMonth()->addHours(2), 70);

        $d = $c->getStatsCardFinanceInDashBoard();

        foreach (['Mes Actual', 'Pagos', 'Facturas Pagadas Por Clientes Recurrentes', 'Facturas por Pagar Clientes Recurrentes',
            'Notas de Crédito', 'Mes Pasado', 'Pagos ', 'Facturas Pagadas Por Clientes Recurrentes ',
            'Facturas por Pagar Clientes Recurrentes ', 'Notas de Crédito '] as $clave) {
            $this->assertArrayHasKey($clave, $d);
            $this->assertArrayHasKey('total', $d[$clave]);
        }

        $this->assertSame(2, self::cuenta($d['Pagos']['total']) - self::cuenta($antes['Pagos']['total']));
        $this->assertEqualsWithDelta(150.5, self::monto($d['Pagos']['total']) - self::monto($antes['Pagos']['total']), 0.001);
        $this->assertSame(1, self::cuenta($d['Pagos ']['total']) - self::cuenta($antes['Pagos ']['total']));
        $this->assertEqualsWithDelta(70.0, self::monto($d['Pagos ']['total']) - self::monto($antes['Pagos ']['total']), 0.001);
    }

    public function test_bloque_facturacion_tiene_los_siete_indicadores_y_cuenta_proformas_del_mes(): void
    {
        $c = new HomeController();
        Cache::flush();
        $antes = $c->getStatsCardFacturacionInDashBoard();

        $cli = $this->cliente();
        $this->proforma($cli, now()->startOfMonth()->addHours(3));
        $this->proforma($cli, now()->startOfMonth()->addHours(4));
        $this->proforma($cli, now()->subMonthNoOverflow()->startOfMonth()->addHours(4)); // mes anterior: no cuenta

        Cache::flush(); // el servicio cachea 10 min
        $d = $c->getStatsCardFacturacionInDashBoard();

        $this->assertArrayHasKey('Mes actual', $d);
        foreach (['Proformas generadas', '% proformas entregadas', '% proformas aceptadas por el servidor de correo',
            'Días promedio proforma → pago', '% pagos identificados por referencia MEG (WhatsApp)',
            'Pagadas sin CFDI de clientes con datos fiscales', 'Errores de envío'] as $nombre) {
            $this->assertArrayHasKey($nombre, $d);
            $this->assertArrayHasKey('detalle', $d[$nombre]);
        }
        $this->assertSame(IndicadoresFacturacionService::SIN_DATOS, $d['% proformas entregadas']['total']);
        $this->assertSame(2, (int) $d['Proformas generadas']['total'] - (int) $antes['Proformas generadas']['total']);
    }

    public function test_dias_promedio_proforma_a_pago_en_ventana_aislada(): void
    {
        $cli = $this->cliente();
        $this->proforma($cli, Carbon::parse('2031-03-02 10:00:00'), '2031-03-07');
        $this->proforma($cli, Carbon::parse('2031-03-02 10:00:00'), '2031-03-04');

        $filas = collect((new IndicadoresFacturacionService())->sinCache(Carbon::parse('2031-03-01'), Carbon::parse('2031-04-01')))
            ->keyBy('nombre');

        $this->assertSame('2', $filas['Proformas generadas']['valor']);
        $this->assertSame('3.5', $filas['Días promedio proforma → pago']['valor']); // (5 + 2) / 2
        $this->assertStringContainsString('2 proformas pagadas', $filas['Días promedio proforma → pago']['detalle']);
    }
}
