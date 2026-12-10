<?php

namespace App\Console\Commands\Active;

use App\Modules\Addons\IA\Models\IAChat;
use App\Modules\Addons\IA\Models\IAPadre;
use App\Modules\Addons\IA\Services\Conocimiento\AprendizajeService;
use App\Modules\Addons\IA\Services\Conocimiento\HistorialChats;
use App\Modules\Addons\IA\Services\IA;
use App\Modules\Addons\IA\Services\IANoConfigurada;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * La base de conocimiento aprende de los chats de las IAs (Asistente IA → Base de conocimiento).
 * Cada hora revisa las pláticas que ya se quedaron quietas (30 min sin mensajes), de los últimos
 * 30 días, hasta el tope por hora de la IA padre. Se apaga desde la pantalla de la IA padre, y sin
 * una hija en la sección «aprender de los chats» no corre.
 */
class IaAprenderDeChatsCommand extends Command
{
    protected $signature = 'ia:aprender-de-chats {--limite= : cuántas pláticas revisar (por omisión, el tope por hora de la IA padre)} {--chat= : solo esta plática}';

    protected $description = 'Revisa los chats recientes de las IAs y aprende de ellos (lo del personal entra solo; lo de clientes queda en Sugerencias)';

    public function handle(AprendizajeService $aprendizaje): int
    {
        if (!HistorialChats::listo() || !IA::hayHijas()) {
            return self::SUCCESS;
        }
        $padre = IAPadre::actual();
        if (!$padre->aprendizaje_automatico && !$this->option('chat')) {
            $this->line('El aprendizaje automático está apagado en la IA padre.');

            return self::SUCCESS;
        }
        if (!IA::configurada(AprendizajeService::CLAVE_APRENDER)) {
            $this->line('La sección «aprender de los chats» no tiene IA hija asignada: no se revisa nada.');

            return self::SUCCESS;
        }

        $chats = $this->option('chat')
            ? IAChat::whereKey((int) $this->option('chat'))->get()
            : IAChat::query()
                ->where('mensajes_count', '>=', 2)
                ->where('ultimo_at', '<', now()->subMinutes(30))
                ->where('ultimo_at', '>', now()->subDays(30))
                ->where(fn ($q) => $q->whereNull('aprendizaje_at')->orWhereColumn('ultimo_at', '>', 'aprendizaje_at'))
                ->orderBy('ultimo_at')
                ->limit((int) ($this->option('limite') ?: $padre->max_chats_por_hora ?: 30))
                ->get();

        $total = ['aplicadas' => 0, 'pendientes' => 0];
        foreach ($chats as $chat) {
            try {
                $r = $aprendizaje->aprenderDeChat($chat);
                $total['aplicadas'] += $r['aplicadas'];
                $total['pendientes'] += $r['pendientes'];
            } catch (IANoConfigurada $e) {
                $this->warn($e->getMessage());

                return self::SUCCESS;
            } catch (\Throwable $e) {
                Log::warning('[Base de conocimiento] no se pudo aprender de una plática', ['chat' => $chat->id, 'error' => $e->getMessage()]);
            }
            $chat->forceFill(['aprendizaje_at' => now()])->save();
        }

        $this->info("Pláticas revisadas: {$chats->count()} · aprendido solo: {$total['aplicadas']} · en Sugerencias: {$total['pendientes']}");

        return self::SUCCESS;
    }
}
