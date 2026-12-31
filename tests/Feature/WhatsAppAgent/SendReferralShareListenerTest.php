<?php

namespace Tests\Feature\WhatsAppAgent;

use App\Modules\Addons\Embajadores\Events\ReferralShareRequested;
use App\Modules\Addons\WhatsAppAgent\Listeners\SendReferralShareListener;
use App\Modules\Addons\WhatsAppAgent\Services\WhatsAppGateway;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Cache;
use Mockery;
use Tests\CreatesApplication;

/**
 * SendReferralShareListener: normalización del número, mensaje/opciones tal cual y conteo sent/failed.
 * Gateway doblado (sin envío real). Datos inventados. Correr SOLO por nombre de archivo, contra megaisp_test.
 */
class SendReferralShareListenerTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private array $llamadas = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'array']);
        Cache::flush();
    }

    private function listener(array $fallar = []): SendReferralShareListener
    {
        $this->llamadas = [];
        $self = $this;
        $gateway = Mockery::mock(WhatsAppGateway::class);
        $gateway->shouldReceive('sendText')->andReturnUsing(function ($slug, $to, $body, $ctx = []) use ($self, $fallar) {
            $self->llamadas[] = ['to' => $to, 'body' => $body, 'ctx' => $ctx];
            if (in_array($to, $fallar, true)) {
                throw new \RuntimeException('falla simulada');
            }
            return new \App\Modules\Addons\WhatsAppAgent\Models\WhatsAppMessage();
        });

        return new SendReferralShareListener($gateway);
    }

    public function test_numero_de_10_digitos_lleva_prefijo_521(): void
    {
        $r = $this->listener()->handle(new ReferralShareRequested(7, 'COD-1', [
            ['name' => 'A', 'phone' => '55 1234 5678', 'body' => 'Hola A'],
        ]));

        $this->assertSame('5215512345678', $this->llamadas[0]['to']);
        $this->assertSame(['sent' => 1, 'failed' => 0, 'total' => 1, 'duplicated' => 0], $r);
    }

    public function test_numero_de_12_digitos_con_52_se_convierte_a_521(): void
    {
        $this->listener()->handle(new ReferralShareRequested(7, 'COD-1', [
            ['name' => 'A', 'phone' => '+52 55 1234 5678', 'body' => 'x'],
        ]));

        $this->assertSame('5215512345678', $this->llamadas[0]['to']);
    }

    public function test_cuerpo_y_opciones_se_pasan_tal_cual(): void
    {
        $this->listener()->handle(new ReferralShareRequested(42, 'COD-XYZ', [
            ['name' => 'A', 'phone' => '5512345678', 'body' => 'Mensaje exacto'],
        ]));

        $this->assertSame('Mensaje exacto', $this->llamadas[0]['body']);
        $this->assertSame([
            'source'        => 'embajadores.share_masivo',
            'embajador_id'  => 42,
            'referral_code' => 'COD-XYZ',
        ], $this->llamadas[0]['ctx']);
    }

    public function test_un_fallo_cuenta_failed_y_no_corta_el_resto(): void
    {
        $r = $this->listener(['5215511111111'])->handle(new ReferralShareRequested(1, 'C', [
            ['name' => 'A', 'phone' => '5511111111', 'body' => 'a'],
            ['name' => 'B', 'phone' => '5522222222', 'body' => 'b'],
            ['name' => 'C', 'phone' => '5533333333', 'body' => 'c'],
        ]));

        $this->assertCount(3, $this->llamadas);
        $this->assertSame(['sent' => 2, 'failed' => 1, 'total' => 3, 'duplicated' => 0], $r);
    }

    /** Dedupe (#4275): mismo teléfono normalizado + mismo embajador dentro de la ventana se envía una vez. */
    public function test_contactos_duplicados_en_un_evento_se_envian_una_vez(): void
    {
        $r = $this->listener()->handle(new ReferralShareRequested(7, 'COD-1', [
            ['name' => 'A', 'phone' => '5512345678', 'body' => 'Hola'],
            ['name' => 'A bis', 'phone' => '+52 55 1234 5678', 'body' => 'Hola'],
        ]));

        $this->assertCount(1, $this->llamadas);
        $this->assertSame(['sent' => 1, 'failed' => 0, 'total' => 2, 'duplicated' => 1], $r);
    }

    public function test_el_mismo_evento_manejado_dos_veces_envia_una_vez(): void
    {
        $listener = $this->listener();
        $evento = new ReferralShareRequested(7, 'COD-1', [
            ['name' => 'A', 'phone' => '5512345678', 'body' => 'Hola'],
        ]);

        $listener->handle($evento);
        $listener->handle($evento);

        $this->assertCount(1, $this->llamadas);
    }

    public function test_otro_embajador_con_el_mismo_telefono_si_se_envia(): void
    {
        $listener = $this->listener();
        $c = [['name' => 'A', 'phone' => '5512345678', 'body' => 'Hola']];

        $listener->handle(new ReferralShareRequested(7, 'COD-1', $c));
        $listener->handle(new ReferralShareRequested(8, 'COD-2', $c));

        $this->assertCount(2, $this->llamadas);
    }
}
