<?php

namespace Tests\Unit;

use App\Modules\Core\Clientes\Services\BillingPaymentDateService;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

/** #1345 (B): fechas al cambiar el día de cobro. Sin BD: cálculo puro con datos sintéticos. */
class CambioDiaCobroFechasTest extends TestCase
{
    private function calc(?string $fechaPago, int $dia, string $hoy): ?array
    {
        $c = (object) ['fecha_pago' => $fechaPago];
        return (new BillingPaymentDateService())->calcularFechasAlCambiarDia($c, $dia, Carbon::parse($hoy));
    }

    public function test_conserva_el_mes_adelantado_y_fija_corte_un_dia_despues()
    {
        $r = $this->calc('2030-11-24 23:59:59', 7, '2030-08-08');
        $this->assertSame('2030-11-07 23:59:59', $r['fecha_pago']);
        $this->assertSame('2030-11-08 23:59:59', $r['fecha_corte']);
    }

    public function test_si_la_fecha_nueva_ya_paso_se_va_al_mes_siguiente()
    {
        $r = $this->calc('2030-08-24 23:59:59', 7, '2030-08-08');
        $this->assertSame('2030-09-07 23:59:59', $r['fecha_pago']);
    }

    public function test_no_desborda_en_meses_cortos()
    {
        $r = $this->calc('2030-02-10 23:59:59', 31, '2030-02-01');
        $this->assertSame('2030-02-28 23:59:59', $r['fecha_pago']);
    }

    public function test_sin_fecha_pago_no_calcula()
    {
        $this->assertNull($this->calc(null, 7, '2030-08-08'));
    }
}
