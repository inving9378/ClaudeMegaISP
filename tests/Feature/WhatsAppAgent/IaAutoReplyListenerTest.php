<?php

namespace Tests\Feature\WhatsAppAgent;

use App\Modules\Addons\WhatsAppAgent\Events\WhatsAppTextReceived;
use App\Modules\Addons\WhatsAppAgent\Listeners\IaAutoReplyListener;
use App\Modules\Addons\WhatsAppAgent\Models\WhatsAppConversation;
use App\Modules\Addons\WhatsAppAgent\Models\WhatsAppInstance;
use App\Modules\Addons\WhatsAppAgent\Models\WhatsAppMessage;
use App\Modules\Addons\WhatsAppAgent\Services\EvolutionApiService;
use App\Modules\Addons\WhatsAppAgent\Services\WhatsAppAutoReplyService;
use App\Modules\Addons\WhatsAppAgent\Services\WhatsAppCrmService;
use App\Modules\Addons\WhatsAppAgent\Services\WhatsAppIAService;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

/**
 * #4115: casos en que IaAutoReplyListener SÍ responde (bandera y función
 * "ventas" permiten). La IA se sustituye por un doble de WhatsAppAutoReplyService;
 * nunca se usa el adaptador real. Datos inventados.
 */
class IaAutoReplyListenerTest extends TestCase
{
    private function evento(array $funciones = ['ventas']): WhatsAppTextReceived
    {
        $linea = WhatsAppInstance::forceCreate([
            'name' => 'Linea prueba', 'slug' => 'lin-' . Str::lower(Str::random(8)),
            'instance_id' => 'x', 'api_url' => 'http://localhost', 'api_key' => 'x', 'webhook_secret' => 'x',
        ]);
        $conv = WhatsAppConversation::forceCreate([
            'instance_id' => $linea->id, 'contact_number' => '5210000000000', 'status' => 'open',
        ]);
        $msg = WhatsAppMessage::forceCreate([
            'conversation_id' => $conv->id, 'instance_id' => $linea->id, 'direction' => 'in',
            'message_type' => 'text', 'body' => 'Hola, quiero informes', 'status' => 'received',
        ]);

        return new WhatsAppTextReceived(
            $linea->id, $linea->slug, $conv->id, $msg->id, '5210000000000', 'text', 'Hola, quiero informes', $funciones
        );
    }

    private function doble(int $veces, ?\Closure $accion = null): void
    {
        $mock = Mockery::mock(WhatsAppAutoReplyService::class);
        $exp = $mock->shouldReceive('maybeReply')->times($veces);
        if ($accion) {
            $exp->andReturnUsing($accion);
        }
        $this->app->instance(WhatsAppAutoReplyService::class, $mock);
    }

    public function test_responde_cuando_bandera_y_funcion_ventas_permiten(): void
    {
        config(['whatsapp.auto_reply' => true]);
        $evento = $this->evento(['ventas']);
        $this->doble(1, function ($m, $c) use ($evento) {
            $this->assertSame($evento->messageId, $m->id);
            $this->assertSame($evento->conversationId, $c->id);
        });

        (new IaAutoReplyListener())->handle($evento);
    }

    public function test_responde_con_ventas_junto_a_otras_funciones_distintas_de_agente_ventas(): void
    {
        config(['whatsapp.auto_reply' => true]);
        $this->doble(1);

        (new IaAutoReplyListener())->handle($this->evento(['cobranza', 'ventas']));
    }

    public function test_un_fallo_de_la_ia_no_se_propaga(): void
    {
        config(['whatsapp.auto_reply' => true]);
        $this->doble(1, fn () => throw new \RuntimeException('IA caída (doble)'));

        (new IaAutoReplyListener())->handle($this->evento(['ventas']));
        $this->assertTrue(true);
    }

    public function test_no_responde_con_bandera_apagada(): void
    {
        config(['whatsapp.auto_reply' => false]);
        $this->doble(0);

        (new IaAutoReplyListener())->handle($this->evento(['ventas']));
    }

    public function test_no_responde_sin_funcion_ventas_en_la_bandeja(): void
    {
        config(['whatsapp.auto_reply' => true]);
        $this->doble(0);

        (new IaAutoReplyListener())->handle($this->evento(['cobranza']));
        (new IaAutoReplyListener())->handle($this->evento([]));
    }

    public function test_no_responde_si_la_linea_tambien_tiene_agente_ventas(): void
    {
        config(['whatsapp.auto_reply' => true]);
        $this->doble(0);

        (new IaAutoReplyListener())->handle($this->evento(['ventas', 'agente_ventas']));
    }

    /**
     * Mensaje propio (fromMe → direction 'out'): el listener lo entrega al servicio real
     * y éste lo ignora; la IA, Evolution y el CRM (dobles) nunca se tocan.
     */
    public function test_mensaje_propio_fromme_no_genera_respuesta(): void
    {
        config(['whatsapp.auto_reply' => true]);
        $ia = Mockery::mock(WhatsAppIAService::class);
        $ia->shouldNotReceive('assist');
        $evo = Mockery::mock(EvolutionApiService::class);
        $evo->shouldNotReceive('sendTextViaApi');
        $crm = Mockery::mock(WhatsAppCrmService::class);
        $this->app->instance(WhatsAppAutoReplyService::class, new WhatsAppAutoReplyService($ia, $evo, $crm));

        $evento = $this->evento(['ventas']);
        WhatsAppMessage::where('id', $evento->messageId)->update(['direction' => 'out']);
        $antes = WhatsAppMessage::count();

        (new IaAutoReplyListener())->handle($evento);

        $this->assertSame($antes, WhatsAppMessage::count(), 'No debe crearse ninguna respuesta');
    }
}
