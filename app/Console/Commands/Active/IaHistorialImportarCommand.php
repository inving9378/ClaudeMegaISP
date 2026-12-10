<?php

namespace App\Console\Commands\Active;

use App\Models\Asistente\Conversacion;
use App\Modules\Addons\IA\Models\IAConversacion;
use App\Modules\Addons\IA\Services\Conocimiento\HistorialChats;
use App\Modules\Addons\IA\Services\IAProveedorService;
use App\Modules\Addons\VoIP\Models\IaBotConversation;
use App\Modules\Addons\VoIP\Services\Voz\ConversacionBotService;
use App\Modules\Addons\WhatsAppAgent\Models\WhatsAppConversation;
use App\Modules\Addons\WhatsAppAgent\Support\HistorialWhatsApp;
use App\Services\Asistente\AsistenteService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pasa al historial central (Asistente IA → Chats de las IAs) las pláticas que ya existían antes
 * de que las IAs empezaran a dejar ahí su copia. Corre por tandas con tope de tiempo (las colas
 * cortan a los 90 s) y recuerda por dónde iba; el programador lo repite cada 5 minutos hasta
 * terminar y después ya no hace nada. Se puede repetir: no duplica.
 */
class IaHistorialImportarCommand extends Command
{
    protected $signature = 'ia:historial-importar {--max-segundos=50 : tope de tiempo de esta corrida} {--desde-cero : volver a revisar todo}';

    protected $description = 'Importa al historial central de chats lo que ya habían hablado JARVIS, María, WhatsApp, Marketing y el chat de Asistente IA';

    private const LISTO = 'ia:historial:importado';

    private float $hasta;

    public function handle(): int
    {
        if (!HistorialChats::listo()) {
            $this->warn('Todavía no existen las tablas del historial (falta migrar).');

            return self::SUCCESS;
        }
        if ($this->option('desde-cero')) {
            Cache::forget(self::LISTO);
            foreach (['jarvis', 'ia_chat', 'voip', 'marketing', 'whatsapp'] as $f) {
                Cache::forget("ia:historial:cursor:{$f}");
            }
        }
        if (Cache::get(self::LISTO)) {
            $this->line('Ya estaba importado.');

            return self::SUCCESS;
        }

        $this->hasta = microtime(true) + max(5, (int) $this->option('max-segundos'));
        $fuentes = [
            'jarvis' => fn ($desde) => $this->jarvis($desde),
            'ia_chat' => fn ($desde) => $this->chatIa($desde),
            'voip' => fn ($desde) => $this->voip($desde),
            'marketing' => fn ($desde) => $this->marketing($desde),
            'whatsapp' => fn ($desde) => $this->whatsapp($desde),
        ];

        foreach ($fuentes as $fuente => $importar) {
            $clave = "ia:historial:cursor:{$fuente}";
            $cursor = Cache::get($clave, 0);
            if ($cursor === 'fin') {
                continue;
            }
            [$ultimo, $termino, $n] = $importar((int) $cursor);
            Cache::forever($clave, $termino ? 'fin' : $ultimo);
            $this->line("{$fuente}: {$n} pláticas" . ($termino ? ' (terminado)' : ' (sigue en la próxima corrida)'));
            if (!$termino) {
                return self::SUCCESS;
            }
        }

        Cache::forever(self::LISTO, true);
        $this->info('Historial importado completo.');

        return self::SUCCESS;
    }

    private function queda(): bool
    {
        return microtime(true) < $this->hasta;
    }

    /** @return array{0:int, 1:bool, 2:int} último id, terminó, cuántas */
    private function recorrer($consulta, callable $importar, int $desde): array
    {
        $ultimo = $desde;
        $n = 0;
        foreach ($consulta->where('id', '>', $desde)->lazyById(50) as $fila) {
            if (!$this->queda()) {
                return [$ultimo, false, $n];
            }
            $importar($fila);
            $ultimo = $fila->id;
            $n++;
        }

        return [$ultimo, true, $n];
    }

    private function jarvis(int $desde): array
    {
        if (!Schema::hasTable('asistente_conversaciones')) {
            return [$desde, true, 0];
        }

        return $this->recorrer(Conversacion::query(), function (Conversacion $c) {
            foreach ($c->mensajes()->orderBy('id')->get() as $m) {
                AsistenteService::alHistorial($c, $m);
            }
        }, $desde);
    }

    private function chatIa(int $desde): array
    {
        if (!Schema::hasTable('ia_mensajes')) {
            return [$desde, true, 0];
        }

        return $this->recorrer(IAConversacion::query(), function (IAConversacion $c) {
            IAProveedorService::alHistorial($c, ...$c->mensajes()->orderBy('id')->get()->all());
        }, $desde);
    }

    private function voip(int $desde): array
    {
        if (!Schema::hasTable('ia_bot_conversations')) {
            return [$desde, true, 0];
        }

        return $this->recorrer(IaBotConversation::query(), function (IaBotConversation $c) {
            $chat = ConversacionBotService::historial($c);
            $turnos = array_values((array) $c->transcript);
            $hora = $c->started_at ?? $c->created_at;
            for ($i = 0; $i < count($turnos); $i += 2) {
                $turno = $i + 2;
                HistorialChats::mensaje($chat, 'cliente', (string) ($turnos[$i]['contenido'] ?? ''), [], "v{$turno}c", $hora);
                if (isset($turnos[$i + 1])) {
                    HistorialChats::mensaje($chat, 'ia', (string) ($turnos[$i + 1]['contenido'] ?? ''), [], "v{$turno}i", $hora);
                }
            }
            HistorialChats::actualizar($chat, [
                'resumen' => mb_substr((string) data_get($c->lead_data, 'resumen', ''), 0, 500) ?: null,
                'estado' => $c->escalated ? 'transferido' : ($c->ended_at ? 'cerrado' : null),
            ]);
        }, $desde);
    }

    private function marketing(int $desde): array
    {
        if (!Schema::hasTable('marketing_conversations')) {
            return [$desde, true, 0];
        }
        $conIa = DB::table('marketing_messages')->where('sender', 'ai_agent')->select('conversation_id');

        return $this->recorrer(DB::table('marketing_conversations')->whereIn('id', $conIa), function ($c) {
            $lead = $c->lead_id ? DB::table('marketing_leads')->where('id', $c->lead_id)->first() : null;
            $chat = HistorialChats::chat('marketing', $c->id, [
                'clave' => 'marketing.agente_whatsapp',
                'canal' => 'whatsapp',
                'contacto_tipo' => 'prospecto',
                'contacto_id' => $lead?->id,
                'contacto_nombre' => $lead?->full_name,
                'contacto_telefono' => $lead?->whatsapp ?: $lead?->phone,
                'titulo' => $lead?->full_name ?: ($lead?->whatsapp ?: $lead?->phone),
                'inicio_at' => $c->created_at,
            ]);
            foreach (DB::table('marketing_messages')->where('conversation_id', $c->id)->orderBy('id')->get() as $m) {
                $rol = match ($m->sender) {
                    'ai_agent' => 'ia',
                    'lead' => 'cliente',
                    default => 'persona',
                };
                HistorialChats::mensaje($chat, $rol, (string) $m->content, [], 'mkh:' . $m->id, $m->sent_at ?? $m->created_at);
            }
        }, $desde);
    }

    private function whatsapp(int $desde): array
    {
        if (!Schema::hasTable('whatsapp_messages')) {
            return [$desde, true, 0];
        }
        $conIa = DB::table('whatsapp_messages')->where(function ($q) {
            foreach (['auto_reply', 'agente_ventas', 'ai_draft', 'agente_ventas_draft'] as $marca) {
                $q->orWhere('context', 'like', "%\"{$marca}\"%");
            }
        })->select('conversation_id');

        return $this->recorrer(WhatsAppConversation::query()->whereIn('id', $conIa), function (WhatsAppConversation $c) {
            $ventas = DB::table('whatsapp_messages')->where('conversation_id', $c->id)->where('context', 'like', '%"agente_ventas%')->exists();
            $chat = HistorialWhatsApp::abrir($c, $ventas ? 'whatsapp.ventas' : 'whatsapp.soporte');
            HistorialChats::actualizar($chat, ['inicio_at' => $c->created_at]);
            foreach ($c->messages()->orderBy('id')->get() as $m) {
                $ctx = is_array($m->context) ? $m->context : [];
                $esIa = $m->direction !== 'in' && (!empty($ctx['auto_reply']) || !empty($ctx['agente_ventas']));
                $rol = $m->direction === 'in' ? 'cliente' : ($esIa ? 'ia' : 'persona');
                $texto = trim((string) $m->body) !== '' ? (string) $m->body : '(mandó ' . ($m->message_type ?: 'un archivo') . ')';
                HistorialChats::mensaje($chat, $rol, $texto, $esIa ? ['confianza' => $ctx['confidence'] ?? null] : [], 'wa:' . $m->id, $m->created_at);
                $borrador = $ctx['ai_draft'] ?? $ctx['agente_ventas_draft'] ?? null;
                if ($m->direction === 'in' && $borrador) {
                    HistorialChats::mensaje($chat, 'ia', (string) $borrador, ['borrador' => true], 'wa-borrador:' . $m->id, $m->created_at);
                }
            }
        }, $desde);
    }
}
