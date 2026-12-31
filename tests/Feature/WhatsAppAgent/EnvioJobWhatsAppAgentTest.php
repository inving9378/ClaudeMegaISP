<?php

namespace Tests\Feature\WhatsAppAgent;

use App\Modules\Addons\WhatsAppAgent\Contracts\WhatsAppProviderInterface;
use App\Modules\Addons\WhatsAppAgent\Jobs\SendWhatsAppMessageJob;
use App\Modules\Addons\WhatsAppAgent\Models\WhatsAppMessage;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\CreatesApplication;

/**
 * SendWhatsAppMessageJob: éxito con proveedor simulado (#4113, hijo de #4098).
 * El proveedor de la interfaz se sustituye por un doble que cuenta invocaciones, el modo simulado
 * de la línea queda encendido y cualquier HTTP real falla la prueba. Datos inventados.
 * Correr SOLO por nombre de archivo, contra megaisp_test.
 */
class EnvioJobWhatsAppAgentTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function mensajePendiente(): int
    {
        $instancia = DB::table('whatsapp_instances')->insertGetId([
            'name' => 'Línea inventada', 'slug' => 'linea-' . Str::random(8), 'instance_id' => 'inv-' . Str::random(6),
            'api_url' => 'http://proveedor.invalid', 'api_key' => 'x', 'webhook_secret' => Str::random(16),
            'active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $conversacion = DB::table('whatsapp_conversations')->insertGetId([
            'instance_id' => $instancia, 'contact_number' => '5550000001',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('whatsapp_messages')->insertGetId([
            'conversation_id' => $conversacion, 'instance_id' => $instancia, 'direction' => 'out',
            'message_type' => 'text', 'body' => 'Mensaje de prueba', 'status' => 'pending',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_el_job_marca_enviado_sin_invocar_proveedor_real(): void
    {
        config(['whatsapp.fake' => true]);
        Http::fake();

        $doble = new class {
            public int $llamadas = 0;
        };
        $this->app->bind(WhatsAppProviderInterface::class, function () use ($doble) {
            $doble->llamadas++;
            throw new \LogicException('No debe resolverse ningún proveedor real');
        });

        $id = $this->mensajePendiente();

        (new SendWhatsAppMessageJob($id))->handle($this->app->make(\App\Modules\Addons\WhatsAppAgent\Services\EvolutionApiService::class));

        $mensaje = WhatsAppMessage::find($id);
        $this->assertSame('sent', $mensaje->status);
        $this->assertNotNull($mensaje->sent_at);
        $this->assertStringStartsWith('fake_', (string) $mensaje->evolution_message_id);
        $this->assertSame(0, $doble->llamadas);
        Http::assertNothingSent();
    }

    public function test_fallo_del_proveedor_queda_registrado_y_el_job_lo_delega_a_la_cola(): void
    {
        config(['whatsapp.fake' => false, 'whatsapp.sender_enabled' => true]);
        Http::fake(['*' => Http::response('proveedor caído (simulado)', 500)]);

        $id = $this->mensajePendiente();
        $job = new SendWhatsAppMessageJob($id);

        // El servicio registra el fallo en el mensaje y relanza: la cola reintenta o llama a failed().
        $lanzo = null;
        try {
            $job->handle($this->app->make(\App\Modules\Addons\WhatsAppAgent\Services\EvolutionApiService::class));
        } catch (\RuntimeException $e) {
            $lanzo = $e;
        }

        $this->assertNotNull($lanzo, 'El job debe relanzar RuntimeException para que la cola reintente');
        $mensaje = WhatsAppMessage::find($id);
        $this->assertSame('failed', $mensaje->status);
        $this->assertStringContainsString('proveedor caído', (string) $mensaje->error_message);
        Http::assertSentCount(1);

        // Agotados los intentos, la cola llama a failed(): no lanza y deja el error registrado.
        $mensaje->update(['status' => 'pending', 'error_message' => null]);
        $job->failed(new \RuntimeException('agotados los intentos'));
        $mensaje->refresh();
        $this->assertSame('failed', $mensaje->status);
        $this->assertSame('agotados los intentos', $mensaje->error_message);
    }
}
