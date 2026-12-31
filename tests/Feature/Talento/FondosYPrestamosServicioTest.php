<?php

namespace Tests\Feature\Talento;

use App\Modules\Addons\Talento\Models\TalentoFund;
use App\Modules\Addons\Talento\Models\TalentoLedgerEntry;
use App\Modules\Addons\Talento\Models\TalentoLoan;
use App\Modules\Addons\Talento\Services\FundService;
use App\Modules\Addons\Talento\Services\LoanService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Schema;
use Tests\CreatesApplication;

/** #4169: pruebas de FundService y LoanService (solo pruebas, sin cambiar la lógica de pago). */
class FondosYPrestamosServicioTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const COL = 987001;

    private Carbon $ini;
    private Carbon $fin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ini = Carbon::parse('2031-03-01');
        $this->fin = Carbon::parse('2031-03-07');
        Schema::disableForeignKeyConstraints();
    }

    protected function tearDown(): void
    {
        Schema::enableForeignKeyConstraints();
        parent::tearDown();
    }

    private function fondo(array $o = []): TalentoFund
    {
        return TalentoFund::create($o + ['colaborador_id' => self::COL, 'purpose' => 'license', 'target_amount' => 1000,
            'accumulated' => 0, 'weekly_deduction' => 300, 'status' => 'accumulating', 'authorized' => true]);
    }

    private function prestamo(array $o = []): TalentoLoan
    {
        return TalentoLoan::create($o + ['colaborador_id' => self::COL, 'amount' => 1000, 'balance' => 1000,
            'repayment_weekly' => 400, 'reason' => 'prueba', 'authorized' => true, 'status' => 'active']);
    }

    private function asientos(string $concepto)
    {
        return TalentoLedgerEntry::where('colaborador_id', self::COL)->where('concept', $concepto)->get();
    }

    public function test_fondo_aparta_la_cuota_semanal(): void
    {
        $f = $this->fondo();
        $this->assertSame([$f->id => 300.0], app(FundService::class)->deductionsForPeriod(self::COL, $this->ini, $this->fin));
    }

    public function test_fondo_nunca_supera_lo_que_falta_para_la_meta(): void
    {
        $f = $this->fondo(['accumulated' => 900]);
        $this->assertSame([$f->id => 100.0], app(FundService::class)->deductionsForPeriod(self::COL, $this->ini, $this->fin));
    }

    public function test_fondo_sin_autorizar_o_no_acumulando_no_descuenta(): void
    {
        $this->fondo(['authorized' => false]);
        $this->fondo(['status' => 'spent']);
        $this->assertSame([], app(FundService::class)->deductionsForPeriod(self::COL, $this->ini, $this->fin));
    }

    public function test_fondo_ya_completo_pasa_a_ready_sin_descontar(): void
    {
        $f = $this->fondo(['accumulated' => 1000]);
        $this->assertSame([], app(FundService::class)->deductionsForPeriod(self::COL, $this->ini, $this->fin));
        $this->assertSame('ready', $f->fresh()->status);
    }

    public function test_aplicar_fondo_escribe_asiento_acumula_y_es_idempotente_por_periodo(): void
    {
        $f = $this->fondo();
        $s = app(FundService::class);
        $this->assertSame(300.0, $s->applyDeductions(self::COL, [$f->id => 300.0], $this->ini, $this->fin, null, null));
        $this->assertSame(300.0, $s->applyDeductions(self::COL, [$f->id => 300.0], $this->ini, $this->fin, null, null));
        $this->assertCount(1, $this->asientos('fund_contribution'));
        $this->assertSame('debit', $this->asientos('fund_contribution')->first()->type);
    }

    public function test_aplicar_fondo_que_llega_a_la_meta_queda_ready(): void
    {
        $f = $this->fondo(['accumulated' => 900]);
        app(FundService::class)->applyDeductions(self::COL, [$f->id => 100.0], $this->ini, $this->fin, null, null);
        $f = $f->fresh();
        $this->assertEquals(1000.0, (float) $f->accumulated);
        $this->assertSame('ready', $f->status);
    }

    public function test_aplicar_fondo_ignora_fondos_no_autorizados(): void
    {
        $f = $this->fondo(['authorized' => false]);
        $this->assertSame(0.0, app(FundService::class)->applyDeductions(self::COL, [$f->id => 300.0], $this->ini, $this->fin, null, null));
        $this->assertCount(0, $this->asientos('fund_contribution'));
    }

    public function test_revertir_fondo_deshace_asiento_y_acumulado_pero_no_el_de_un_fondo_gastado(): void
    {
        $s = app(FundService::class);
        $f = $this->fondo();
        $s->applyDeductions(self::COL, [$f->id => 300.0], $this->ini, $this->fin, null, null);
        $s->revertirDeducciones(self::COL, $this->ini, $this->fin);
        $this->assertEquals(0.0, (float) $f->fresh()->accumulated);
        $this->assertCount(0, $this->asientos('fund_contribution'));

        $s->applyDeductions(self::COL, [$f->id => 300.0], $this->ini, $this->fin, null, null);
        $s->markSpent($f);
        $s->revertirDeducciones(self::COL, $this->ini, $this->fin);
        $this->assertCount(1, $this->asientos('fund_contribution'));
        $this->assertEquals(300.0, (float) $f->fresh()->accumulated);
    }

    public function test_autorizar_fondo_marca_quien_y_cuando(): void
    {
        $f = app(FundService::class)->authorize($this->fondo(['authorized' => false]), 5);
        $this->assertTrue((bool) $f->authorized);
        $this->assertSame(5, (int) $f->authorized_by);
        $this->assertNotNull($f->authorized_at);
    }

    public function test_prestamo_descuenta_la_cuota_sin_pasarse_del_saldo(): void
    {
        $a = $this->prestamo();
        $b = $this->prestamo(['balance' => 150]);
        $this->assertSame([$a->id => 400.0, $b->id => 150.0], app(LoanService::class)->deductionsForPeriod(self::COL));
    }

    public function test_prestamo_sin_autorizar_pagado_o_sin_cuota_no_descuenta(): void
    {
        $this->prestamo(['authorized' => false]);
        $this->prestamo(['status' => 'paid', 'balance' => 0]);
        $this->prestamo(['repayment_weekly' => null]);
        $this->assertSame([], app(LoanService::class)->deductionsForPeriod(self::COL));
    }

    public function test_aplicar_prestamo_baja_saldo_y_es_idempotente_por_periodo(): void
    {
        $l = $this->prestamo();
        $s = app(LoanService::class);
        $this->assertSame(400.0, $s->applyDeductions(self::COL, [$l->id => 400.0], $this->ini, $this->fin, null));
        $this->assertCount(1, $this->asientos('loan_repayment'));
        $this->assertEquals(600.0, (float) $l->fresh()->balance);
        $s->applyDeductions(self::COL, [$l->id => 400.0], $this->ini, $this->fin, null);
        $this->assertCount(1, $this->asientos('loan_repayment'));
    }

    public function test_aplicar_prestamo_que_salda_queda_paid_y_el_saldo_no_es_negativo(): void
    {
        $l = $this->prestamo(['balance' => 100]);
        app(LoanService::class)->applyDeductions(self::COL, [$l->id => 400.0], $this->ini, $this->fin, null);
        $l = $l->fresh();
        $this->assertEquals(0.0, (float) $l->balance);
        $this->assertSame('paid', $l->status);
    }

    public function test_revertir_prestamo_devuelve_saldo_sin_pasar_del_monto_y_reactiva(): void
    {
        $l = $this->prestamo(['balance' => 100]);
        $s = app(LoanService::class);
        $s->applyDeductions(self::COL, [$l->id => 100.0], $this->ini, $this->fin, null);
        $this->assertSame('paid', $l->fresh()->status);
        $s->revertirDeducciones(self::COL, $this->ini, $this->fin);
        $l = $l->fresh();
        $this->assertEquals(100.0, (float) $l->balance);
        $this->assertSame('active', $l->status);
        $this->assertCount(0, $this->asientos('loan_repayment'));
    }

    public function test_autorizar_prestamo_marca_quien_y_cuando(): void
    {
        $l = app(LoanService::class)->authorize($this->prestamo(['authorized' => false]), 7);
        $this->assertTrue((bool) $l->authorized);
        $this->assertSame(7, (int) $l->authorized_by);
        $this->assertNotNull($l->authorized_at);
    }
}
