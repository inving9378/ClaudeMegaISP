<?php

namespace App\Modules\Addons\WhatsAppAgent\Support;

use App\Modules\Addons\IA\Models\IAChat;
use App\Modules\Addons\IA\Services\Conocimiento\HistorialChats;
use App\Modules\Addons\IA\Services\Conocimiento\Orquestador;
use App\Modules\Addons\WhatsAppAgent\Models\WhatsAppConversation;
use App\Modules\Addons\WhatsAppAgent\Models\WhatsAppMessage;

/**
 * Las pláticas de WhatsApp en el historial central del módulo IA. Plomería compartida (como el
 * CRM): la usan el bot de soporte y el agente de ventas, que siguen sin compartir su cerebro.
 *
 * - abrir(): cuando una IA atiende un mensaje, abre la plática y guarda lo que dijo el cliente.
 * - seguir(): cada mensaje nuevo de una conversación que ya tiene plática (lo que sigue diciendo
 *   el cliente y lo que contesta una persona del equipo). Lo que mandó la IA no se repite aquí:
 *   ya lo guardó su servicio.
 *
 * Nunca lanza (HistorialChats no lanza).
 */
class HistorialWhatsApp
{
    public static function abrir(WhatsAppConversation $conversation, string $clave, ?WhatsAppMessage $entrante = null): ?IAChat
    {
        $chat = HistorialChats::chat('whatsapp', $conversation->id, [
            'clave' => $clave,
            'canal' => 'whatsapp',
            'contacto_tipo' => $conversation->client_id ? 'cliente' : ($conversation->crm_id ? 'prospecto' : 'desconocido'),
            'contacto_id' => $conversation->client_id ?: $conversation->crm_id,
            'contacto_nombre' => $conversation->contact_name,
            'contacto_telefono' => $conversation->contact_number,
            'titulo' => $conversation->contact_name ?: $conversation->contact_number,
        ]);
        if ($chat && ($hija = Orquestador::hija($clave)) && $chat->ia_hija_id !== $hija->id) {
            HistorialChats::actualizar($chat, ['ia_hija_id' => $hija->id, 'clave' => $clave]);
        }
        if ($entrante) {
            self::guardar($chat, $entrante, 'cliente');
        }

        return $chat;
    }

    public static function seguir(WhatsAppMessage $mensaje): void
    {
        if (!HistorialChats::listo() || !$mensaje->conversation_id) {
            return;
        }
        $contexto = is_array($mensaje->context) ? $mensaje->context : [];
        if ($mensaje->direction !== 'in' && (!empty($contexto['auto_reply']) || !empty($contexto['agente_ventas']))) {
            return;
        }
        $chat = HistorialChats::existente('whatsapp', $mensaje->conversation_id);
        if ($chat) {
            self::guardar($chat, $mensaje, self::rol($mensaje->direction, $contexto));
        }
    }

    /**
     * Quién habló. Solo lo que escribe una persona del equipo en el panel lleva `sent_by`; lo que
     * mandan solos otros módulos (avisos de pago, de instalación, de Talento…) queda como nota del
     * sistema: antes contaba como «persona del equipo» y la base de conocimiento lo tomaba como una
     * corrección del personal (12-dic, auditoría de llamadas).
     */
    public static function rol(?string $direccion, array $contexto): string
    {
        if ($direccion === 'in') {
            return 'cliente';
        }

        return !empty($contexto['sent_by']) ? 'persona' : 'sistema';
    }

    private static function guardar(?IAChat $chat, WhatsAppMessage $m, string $rol): void
    {
        $texto = trim((string) $m->body);
        $meta = [];
        if ($m->message_type && $m->message_type !== 'text') {
            $meta['tipo'] = $m->message_type;
            if ($texto === '') {
                $texto = '(mandó ' . match ($m->message_type) {
                    'image' => 'una imagen',
                    'document' => 'un documento',
                    'audio' => 'un audio',
                    'video' => 'un video',
                    default => 'un archivo',
                } . ')';
            }
        }
        HistorialChats::mensaje($chat, $rol, $texto, $meta, 'wa:' . $m->id, $m->created_at);
    }
}
