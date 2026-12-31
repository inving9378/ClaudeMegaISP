<?php

namespace Tests\Feature\Planes;

use App\Modules\Addons\Planes\Services\PlanEnUso;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\CreatesApplication;

/**
 * #3687 — El helper PlanEnUso cuenta clientes por plan; datos inventados, todo dentro de una transacción.
 */
class BorradoPlanEnUsoTest extends TestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();
        if (!Schema::hasTable('client_internet_services')) {
            $this->markTestSkipped('La base de pruebas no tiene client_internet_services.');
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
        parent::tearDown();
    }

    public function test_plan_sin_clientes_no_se_bloquea(): void
    {
        $this->assertSame(0, PlanEnUso::clientes('internet', 987654));
        $this->assertNull(PlanEnUso::mensajeBloqueo('internet', 987654));
    }

    public function test_plan_con_clientes_se_bloquea_con_mensaje(): void
    {
        foreach ([990001, 990002] as $cid) {
            DB::table('client_internet_services')->insert(['client_id' => $cid, 'internet_id' => 987655, 'pay_period' => 'mensual']);
        }
        $this->assertSame(2, PlanEnUso::clientes('internet', 987655));
        $this->assertSame(
            'El plan lo usan 2 clientes; márcalo como no disponible.',
            PlanEnUso::mensajeBloqueo('internet', 987655)
        );
    }

    public function test_cuenta_por_tipo(): void
    {
        DB::table('client_custom_services')->insert(['client_id' => 990003, 'custom_id' => 987656, 'pay_period' => 'mensual']);
        $this->assertSame(1, PlanEnUso::clientes('custom', 987656));
        $this->assertSame(0, PlanEnUso::clientes('internet', 987656));
    }
}
