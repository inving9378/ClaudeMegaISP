<?php

namespace Tests\Feature\Marketing;

use App\Models\Marketing\Channel;
use App\Models\Marketing\Conversation;
use App\Models\Marketing\Lead;
use App\Models\Marketing\LeadSource;
use App\Models\Marketing\Message;
use App\Modules\Addons\Marketing\Jobs\DownloadWhatsAppMediaJob;
use App\Modules\Addons\Marketing\Jobs\SendOutboundMessageJob;
use App\Modules\Addons\WhatsAppAgent\Contracts\WhatsAppProviderInterface;
use Illuminate\Support\Facades\Storage;
use Mockery;

/**
 * Pruebas de DownloadWhatsAppMediaJob y SendOutboundMessageJob (#3782).
 * Todo simulado: proveedor de WhatsApp con Mockery, disco con Storage::fake; sin red ni envíos reales.
 */
class MediaWhatsAppJobsTest extends MarketingTestCase
{
    private Conversation $conv;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $channel = Channel::firstOrCreate(['code' => 'whatsapp'], [
            'name' => 'WhatsApp Business', 'company_id' => 1, 'active' => true, 'config' => [],
        ]);
        $source = LeadSource::firstOrCreate(['code' => 'whatsapp_direct'], [
            'name' => 'WhatsApp Directo', 'company_id' => 1,
        ]);
        $lead = Lead::create([
            'company_id' => 1, 'source_id' => $source->id, 'full_name' => 'Lead Medios Prueba',
            'phone' => '5550001111', 'whatsapp' => '5550001111', 'status' => 'new', 'captured_at' => now(),
        ]);
        $this->conv = Conversation::create([
            'company_id' => 1, 'lead_id' => $lead->id, 'channel_id' => $channel->id,
            'external_thread_id' => '525550001111@s.whatsapp.net', 'ai_handled' => true,
            'status' => 'open', 'unread_count' => 0,
        ]);
    }

    private function mensajeEntrante(string $tipo = 'image', ?array $meta = ['key' => ['id' => 'ABC']]): Message
    {
        return Message::create([
            'conversation_id' => $this->conv->id, 'direction' => 'inbound', 'content' => '',
            'content_type' => $tipo, 'sender' => 'lead', 'external_message_id' => 'EXT-' . uniqid(),
            'sent_at' => now(), 'metadata' => $meta,
        ]);
    }

    private function proveedor(): \Mockery\MockInterface
    {
        $m = Mockery::mock(WhatsAppProviderInterface::class);
        $this->app->instance(WhatsAppProviderInterface::class, $m);
        return $m;
    }

    private function archivosGuardados(): array
    {
        return Storage::disk('local')->allFiles('private/payments/whatsapp/comprobantes');
    }

    public function test_media_entrante_se_guarda_y_se_liga_al_mensaje(): void
    {
        $msg = $this->mensajeEntrante('document');
        $pdf = "%PDF-1.4\n" . str_repeat('x', 200);
        $this->proveedor()->shouldReceive('downloadMedia')->once()
            ->andReturn(['base64' => base64_encode($pdf), 'mimetype' => 'application/pdf']);

        (new DownloadWhatsAppMediaJob($msg->id))->handle(app(WhatsAppProviderInterface::class));

        $msg->refresh();
        $this->assertNotNull($msg->media_downloaded_at);
        $this->assertStringEndsWith('.pdf', $msg->media_path);
        Storage::disk('local')->assertExists($msg->media_path);
        $this->assertSame($pdf, Storage::disk('local')->get($msg->media_path));
    }

    public function test_es_idempotente_si_ya_se_descargo(): void
    {
        $msg = $this->mensajeEntrante('document');
        $msg->forceFill(['media_path' => 'private/x.pdf', 'media_downloaded_at' => now()])->save();
        $this->proveedor()->shouldNotReceive('downloadMedia');

        (new DownloadWhatsAppMediaJob($msg->id))->handle(app(WhatsAppProviderInterface::class));

        $this->assertSame('private/x.pdf', $msg->fresh()->media_path);
        $this->assertSame([], $this->archivosGuardados());
    }

    public function test_falla_de_descarga_reintenta_sin_duplicar(): void
    {
        $msg = $this->mensajeEntrante('document');
        $pdf = "%PDF-1.4\n" . str_repeat('y', 100);
        $this->proveedor()->shouldReceive('downloadMedia')->once()
            ->andThrow(new \RuntimeException('timeout simulado'));
        $job = new DownloadWhatsAppMediaJob($msg->id);

        try {
            $job->handle(app(WhatsAppProviderInterface::class));
            $this->fail('Debía propagar la excepción para que la cola reintente');
        } catch (\RuntimeException $e) {
            $this->assertSame('timeout simulado', $e->getMessage());
        }
        $this->assertNull($msg->fresh()->media_downloaded_at);
        $this->assertSame([], $this->archivosGuardados());
        $this->assertGreaterThan(1, $job->tries);

        // Reintento: ahora el proveedor responde bien.
        $ok = $this->proveedor();
        $ok->shouldReceive('downloadMedia')->once()
            ->andReturn(['base64' => base64_encode($pdf), 'mimetype' => 'application/pdf']);
        $job->handle(app(WhatsAppProviderInterface::class));
        // Y un tercer intento ya no baja nada más (idempotente).
        $job->handle(app(WhatsAppProviderInterface::class));

        $this->assertNotNull($msg->fresh()->media_downloaded_at);
        $this->assertCount(1, $this->archivosGuardados());
    }

    public function test_tipos_no_permitidos_se_rechazan(): void
    {
        // mime fuera de la lista
        $msg = $this->mensajeEntrante('document');
        $this->proveedor()->shouldReceive('downloadMedia')->once()
            ->andReturn(['base64' => base64_encode('MZ-ejecutable'), 'mimetype' => 'application/x-msdownload']);
        (new DownloadWhatsAppMediaJob($msg->id))->handle(app(WhatsAppProviderInterface::class));
        $this->assertNull($msg->fresh()->media_path);

        // tipo de mensaje no descargable (audio): ni siquiera consulta al proveedor
        $audio = $this->mensajeEntrante('audio');
        $this->proveedor()->shouldNotReceive('downloadMedia');
        (new DownloadWhatsAppMediaJob($audio->id))->handle(app(WhatsAppProviderInterface::class));
        $this->assertNull($audio->fresh()->media_path);

        // sin key ni media_id en metadata
        $sinMeta = $this->mensajeEntrante('image', ['otro' => 1]);
        (new DownloadWhatsAppMediaJob($sinMeta->id))->handle(app(WhatsAppProviderInterface::class));
        $this->assertNull($sinMeta->fresh()->media_path);

        $this->assertSame([], $this->archivosGuardados());
    }

    public function test_binario_mayor_al_tope_se_rechaza(): void
    {
        $msg = $this->mensajeEntrante('document');
        $grande = "%PDF-1.4\n" . str_repeat('z', 8 * 1024 * 1024 + 10);
        $this->proveedor()->shouldReceive('downloadMedia')->once()
            ->andReturn(['base64' => base64_encode($grande), 'mimetype' => 'application/pdf']);

        (new DownloadWhatsAppMediaJob($msg->id))->handle(app(WhatsAppProviderInterface::class));

        $this->assertNull($msg->fresh()->media_path);
        $this->assertSame([], $this->archivosGuardados());
    }

    public function test_envio_guarda_mensaje_y_liga_id_externo(): void
    {
        $this->proveedor()->shouldReceive('sendText')->once()
            ->with('525550001111@s.whatsapp.net', 'Hola de prueba')
            ->andReturn(['key' => ['id' => 'OUT-1']]);

        (new SendOutboundMessageJob($this->conv->id, 'Hola de prueba'))
            ->handle(app(WhatsAppProviderInterface::class));

        $m = Message::where('conversation_id', $this->conv->id)->where('direction', 'outbound')->first();
        $this->assertNotNull($m);
        $this->assertSame('OUT-1', $m->external_message_id);
        $this->assertNotNull($this->conv->fresh()->last_outbound_at);
    }

    public function test_envio_acepta_forma_meta_oficial(): void
    {
        $this->proveedor()->shouldReceive('sendText')->once()
            ->andReturn(['messages' => [['id' => 'wamid.META']]]);

        (new SendOutboundMessageJob($this->conv->id, 'Hola'))->handle(app(WhatsAppProviderInterface::class));

        $this->assertSame('wamid.META', Message::where('conversation_id', $this->conv->id)->first()->external_message_id);
    }

    public function test_envio_fallido_relanza_y_conserva_el_mensaje(): void
    {
        $this->proveedor()->shouldReceive('sendText')->once()->andThrow(new \RuntimeException('caído'));

        try {
            (new SendOutboundMessageJob($this->conv->id, 'Hola'))->handle(app(WhatsAppProviderInterface::class));
            $this->fail('Debía relanzar para reintentar');
        } catch (\RuntimeException $e) {
            $this->assertSame('caído', $e->getMessage());
        }

        $m = Message::where('conversation_id', $this->conv->id)->first();
        $this->assertNotNull($m);
        $this->assertNull($m->external_message_id);
        $this->assertNull($this->conv->fresh()->last_outbound_at);
    }

    public function test_envio_a_conversacion_inexistente_o_sin_hilo_no_envia(): void
    {
        $this->proveedor()->shouldNotReceive('sendText');

        (new SendOutboundMessageJob(999999999, 'x'))->handle(app(WhatsAppProviderInterface::class));

        $this->conv->update(['external_thread_id' => '']);
        (new SendOutboundMessageJob($this->conv->id, 'x'))->handle(app(WhatsAppProviderInterface::class));

        $this->assertSame(0, Message::where('conversation_id', $this->conv->id)->count());
    }
}
