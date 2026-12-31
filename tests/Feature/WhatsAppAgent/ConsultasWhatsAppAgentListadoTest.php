<?php

namespace Tests\Feature\WhatsAppAgent;

use App\Models\User;
use App\Modules\Addons\WhatsAppAgent\Controllers\WhatsAppPanelController;
use App\Modules\Addons\WhatsAppAgent\Models\WhatsAppConversation;
use App\Modules\Addons\WhatsAppAgent\Models\WhatsAppInstance;
use App\Modules\Addons\WhatsAppAgent\Models\WhatsAppMessage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * #3537: la bandeja de conversaciones (GET /whatsapp/api/conversations) no debe consultar por fila.
 * Se mide el método del controlador con 1 y con 30 conversaciones (cada una con 2 mensajes). Datos inventados.
 */
class ConsultasWhatsAppAgentListadoTest extends TestCase
{
    private function sembrar(int $n): void
    {
        $inst = WhatsAppInstance::first() ?? WhatsAppInstance::forceCreate([
            'name' => 'Instancia prueba', 'slug' => 'prueba-' . Str::lower(Str::random(6)),
            'instance_id' => 'x', 'api_url' => 'http://localhost', 'api_key' => 'x', 'webhook_secret' => 'x',
        ]);
        for ($i = 0; $i < $n; $i++) {
            $c = WhatsAppConversation::forceCreate([
                'instance_id' => $inst->id, 'contact_number' => '5500' . random_int(100000, 999999) . $i,
                'contact_name' => 'Contacto ' . $i, 'status' => 'open', 'last_message_at' => now()->subMinutes($i),
            ]);
            foreach (['in', 'out'] as $d) {
                WhatsAppMessage::forceCreate([
                    'conversation_id' => $c->id, 'instance_id' => $inst->id, 'direction' => $d,
                    'message_type' => 'text', 'body' => 'Hola ' . $i, 'status' => 'sent',
                ]);
            }
        }
    }

    private function medir(): array
    {
        $u = new User();
        $l = 'wa_' . Str::lower(Str::random(6));
        $u->forceFill(['name' => $l, 'email' => $l . '@prueba.test', 'login_user' => $l, 'password' => 'x'])->save();
        $this->actingAs($u);
        $ctl = app(WhatsAppPanelController::class);
        $ctl->conversations(Request::create('/whatsapp/api/conversations', 'GET')); // calienta cachés
        DB::flushQueryLog();
        DB::enableQueryLog();
        $r = $ctl->conversations(Request::create('/whatsapp/api/conversations', 'GET'));
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [$r->getData(true), $n];
    }

    public function test_bandeja_no_consulta_por_conversacion(): void
    {
        $this->sembrar(1);
        [$r1, $n1] = $this->medir();
        $this->assertCount(1, $r1['data']);

        $this->sembrar(29);
        [$r30, $n30] = $this->medir();
        $this->assertCount(30, $r30['data']);

        fwrite(STDERR, "\n[#3537] consultas bandeja: 1 fila = {$n1}, 30 filas = {$n30}\n");
        $this->assertLessThanOrEqual($n1 + 2, $n30, "La bandeja crece con las filas: {$n1} → {$n30}");
    }
}
