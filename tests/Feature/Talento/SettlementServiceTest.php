<?php

namespace Tests\Feature\Talento;

use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoFund;
use App\Modules\Addons\Talento\Models\TalentoLedgerEntry;
use App\Modules\Addons\Talento\Models\TalentoLoan;
use App\Modules\Addons\Talento\Models\TalentoSettlement;
use App\Modules\Addons\Talento\Models\TalentoSettlementItem;
use App\Modules\Addons\Talento\Services\SettlementService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Schema;
use Tests\CreatesApplication;

/** #4243: pruebas de SettlementService (solo pruebas, sin cambiar la lógica de pago). Datos ficticios. */
class SettlementServiceTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const USER = 987102;

    private int $col;

    protected function setUp(): void
    {
        parent::setUp();
        Schema::disableForeignKeyConstraints();
        $this->col = TalentoColaborador::create(['user_id' => self::USER, 'type' => 'interno', 'status' => 'active'])->id;
    }

    protected function tearDown(): void
    {
        Schema::enableForeignKeyConstraints();
        parent::tearDown();
    }

    private function asiento(string $type, string $concept, float $amount): void
    {
        TalentoLedgerEntry::create(['colaborador_id' => $this->col, 'type' => $type, 'concept' => $concept,
            'amount' => $amount, 'period_start' => '2031-03-01', 'period_end' => '2031-03-07']);
    }

    private function prestamo(float $balance, string $status = 'active'): TalentoLoan
    {
        return TalentoLoan::create(['colaborador_id' => $this->col, 'amount' => $balance, 'balance' => $balance,
            'repayment_weekly' => 100, 'reason' => 'prueba', 'authorized' => true, 'status' => $status]);
    }

    private function fondo(float $acumulado, string $status = 'accumulating'): TalentoFund
    {
        return TalentoFund::create(['colaborador_id' => $this->col, 'purpose' => 'license', 'target_amount' => 5000,
            'accumulated' => $acumulado, 'weekly_deduction' => 300, 'status' => $status, 'authorized' => true]);
    }

    public function test_borrador_calcula_neto_con_creditos_fondos_debitos_y_prestamos(): void
    {
        $this->asiento('credit', 'salary', 1000);
        $this->asiento('credit', 'fund_return', 777); // se excluye del borrador
        $this->asiento('debit', 'penalty', 150);
        $this->prestamo(200);
        $this->prestamo(500, 'paid'); // no cuenta
        $this->fondo(300);
        $this->fondo(900, 'spent'); // no cuenta

        $s = app(SettlementService::class)->draft($this->col, '2031-03-10');

        $this->assertSame('draft', $s->status);
        $this->assertEquals(1300.0, (float) $s->gross_credits);
        $this->assertEquals(350.0, (float) $s->gross_debits);
        $this->assertEquals(950.0, (float) $s->net_settlement);
        $this->assertSame(0, $s->detail['custody_items_count']);
        $this->assertSame('2031-03-10', $s->settlement_date->toDateString());
    }

    public function test_borrador_es_idempotente_y_no_duplica(): void
    {
        $this->asiento('credit', 'salary', 100);
        $svc = app(SettlementService::class);
        $a = $svc->draft($this->col);
        $b = $svc->draft($this->col);
        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, TalentoSettlement::where('colaborador_id', $this->col)->count());
    }

    public function test_actualizar_item_dañado_perdido_y_devuelto(): void
    {
        $this->asiento('credit', 'salary', 1000);
        $s = app(SettlementService::class)->draft($this->col);
        $item = TalentoSettlementItem::create(['settlement_id' => $s->id, 'stock_id' => 1, 'inventory_item_id' => 1,
            'item_name' => 'Router', 'unit_cost' => 100, 'current_stock' => 2, 'disposition' => 'returned', 'debit_amount' => 0]);
        $svc = app(SettlementService::class);

        $r = $svc->updateItem($item, 'damaged', null, null);
        $this->assertEquals(100.0, (float) $item->fresh()->debit_amount); // 100*2*0.5
        $this->assertEquals(100.0, (float) $r->gross_debits);
        $this->assertEquals(900.0, (float) $r->net_settlement);

        $r = $svc->updateItem($item->fresh(), 'missing', null, 'extraviado');
        $this->assertEquals(200.0, (float) $item->fresh()->debit_amount);
        $this->assertEquals(800.0, (float) $r->net_settlement);

        $r = $svc->updateItem($item->fresh(), 'missing', 50.0, null);
        $this->assertEquals(50.0, (float) $item->fresh()->debit_amount);

        $r = $svc->updateItem($item->fresh(), 'returned', null, null);
        $this->assertEquals(0.0, (float) $r->gross_debits);
        $this->assertEquals(1000.0, (float) $r->net_settlement);
    }

    public function test_actualizar_item_de_finiquito_cerrado_falla(): void
    {
        $s = app(SettlementService::class)->draft($this->col);
        $item = TalentoSettlementItem::create(['settlement_id' => $s->id, 'stock_id' => 1, 'inventory_item_id' => 1,
            'item_name' => 'Router', 'unit_cost' => 10, 'current_stock' => 1, 'disposition' => 'returned', 'debit_amount' => 0]);
        $s->update(['status' => 'closed']);
        $this->expectException(\RuntimeException::class);
        app(SettlementService::class)->updateItem($item->fresh(), 'missing', null, null);
    }

    public function test_cerrar_devuelve_fondos_salda_prestamos_y_mantiene_el_descuento(): void
    {
        $this->asiento('credit', 'salary', 1000);
        $this->prestamo(200);
        $f = $this->fondo(300);
        $svc = app(SettlementService::class);

        $closed = $svc->close($svc->draft($this->col));

        $this->assertSame('closed', $closed->status);
        $this->assertNotNull($closed->closed_at);
        $this->assertEquals(1300.0, (float) $closed->gross_credits); // salario + fund_return
        $this->assertEquals(200.0, (float) $closed->gross_debits);   // el préstamo sí se descontó
        $this->assertEquals(1100.0, (float) $closed->net_settlement);
        $this->assertSame('spent', $f->fresh()->status);
        $this->assertSame(0, TalentoLoan::where('colaborador_id', $this->col)->where('status', 'active')->count());
        $this->assertSame(1, TalentoLedgerEntry::where('colaborador_id', $this->col)->where('concept', 'fund_return')->count());
    }

    public function test_cerrar_dos_veces_falla(): void
    {
        $svc = app(SettlementService::class);
        $closed = $svc->close($svc->draft($this->col));
        $this->expectException(\RuntimeException::class);
        $svc->close($closed);
    }

    public function test_cerrar_ignora_fondos_en_cero(): void
    {
        $this->fondo(0);
        $svc = app(SettlementService::class);
        $svc->close($svc->draft($this->col));
        $this->assertSame(0, TalentoLedgerEntry::where('colaborador_id', $this->col)->where('concept', 'fund_return')->count());
    }
}
