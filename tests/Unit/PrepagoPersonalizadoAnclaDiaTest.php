<?php

namespace Tests\Unit;

use App\Models\TypeBilling;
use App\Modules\Core\Clientes\Models\Client;
use App\Modules\Core\Clientes\Services\BillingExpirationService;
use Carbon\Carbon;
use Tests\TestCase;

/** #1424 (F1 de #1060): corte del prepago personalizado anclado al día original. */
class PrepagoPersonalizadoAnclaDiaTest extends TestCase
{
    private function corte(?string $anterior, string $hoy, int $meses = 1): string
    {
        Carbon::setTestNow(Carbon::parse($hoy));
        $svc = new BillingExpirationService(new Client());
        $m = new \ReflectionMethod($svc, 'getFechaCorteForBillingPrepaidCustom');
        $m->setAccessible(true);
        return substr($m->invoke($svc, TypeBilling::TYPE_OF_BILLING_PREPAID_CUSTOM, $anterior, $meses), 0, 10);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_apagado_conserva_el_comportamiento_actual(): void
    {
        config(['billing.prepago_personalizado_ancla_dia_original' => false]);
        $this->assertSame('2027-02-28', $this->corte('2027-01-31 23:59:59', '2027-01-20'));
        $this->assertSame('2027-03-28', $this->corte('2027-02-28 23:59:59', '2027-02-20'));
    }

    public function test_encendido_ancla_con_billing_date_en_varios_meses(): void
    {
        config(['billing.prepago_personalizado_ancla_dia_original' => true]);
        $svc = new BillingExpirationService(new Client());
        $client = new Client();
        $client->setRelation('billing_configuration', (object) ['billing_date' => 31]);
        Carbon::setTestNow(Carbon::parse('2027-01-20'));
        $svc = new BillingExpirationService($client);
        $m = new \ReflectionMethod($svc, 'getFechaCorteForBillingPrepaidCustom');
        $m->setAccessible(true);
        $f = fn ($ant) => substr($m->invoke($svc, TypeBilling::TYPE_OF_BILLING_PREPAID_CUSTOM, $ant, 1), 0, 10);
        $this->assertSame('2027-02-28', $f('2027-01-31 23:59:59'));
        $this->assertSame('2027-03-31', $f('2027-02-28 23:59:59'));
        $this->assertSame('2027-04-30', $f('2027-03-31 23:59:59'));
        $this->assertSame('2027-05-31', $f('2027-04-30 23:59:59'));
        $this->assertSame('2028-02-29', $f('2028-01-31 23:59:59')); // bisiesto
    }

    public function test_encendido_sin_billing_date_usa_el_dia_de_la_base(): void
    {
        config(['billing.prepago_personalizado_ancla_dia_original' => true]);
        $this->assertSame('2027-04-30', $this->corte('2027-03-30 23:59:59', '2027-03-10'));
        $this->assertSame('2027-02-28', $this->corte('2027-01-29 23:59:59', '2027-01-10'));
        $this->assertSame('2028-02-29', $this->corte('2028-01-29 23:59:59', '2028-01-10'));
        $this->assertSame('2027-03-15', $this->corte('2027-02-15 23:59:59', '2027-02-01'));
    }
}
