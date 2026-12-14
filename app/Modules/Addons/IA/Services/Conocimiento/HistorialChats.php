<?php

namespace App\Modules\Addons\IA\Services\Conocimiento;

use App\Modules\Addons\IA\Models\IAChat;
use App\Modules\Addons\IA\Models\IAChatMensaje;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Historial central: cada IA que conversa deja aquí su plática (pedido de Irving, 2026-12-03).
 * Lo llaman JARVIS, María, los bots de WhatsApp, el agente de Marketing y el chat de Asistente IA.
 *
 * Nunca lanza: guardar el historial jamás puede tumbar la respuesta de una IA. Un mensaje que
 * llega por dos caminos (el bot y el observador de WhatsApp) no se duplica gracias a
 * origen_mensaje_id.
 */
class HistorialChats
{
    /** Tope por mensaje: los resultados de herramientas de JARVIS pueden ser enormes. */
    public const MAX_CARACTERES = 6000;

    public const MAX_HERRAMIENTA = 1500;

    private static ?bool $listo = null;

    public static function listo(): bool
    {
        if (self::$listo !== true) {
            try {
                self::$listo = Schema::hasTable('ia_chat_mensajes');
            } catch (\Throwable) {
                return false;
            }
        }

        return self::$listo;
    }

    public static function olvidar(): void
    {
        self::$listo = null;
    }

    /**
     * La plática del registro original, creándola con $datos si no existe. $datos solo se usa al
     * crear; para cambiar algo después, actualizar().
     */
    public static function chat(string $origenTipo, string|int $origenId, array $datos = []): ?IAChat
    {
        if (!self::listo()) {
            return null;
        }
        try {
            $hijaId = null;
            if (!empty($datos['clave']) && !array_key_exists('ia_hija_id', $datos)) {
                $hijaId = Orquestador::hija($datos['clave'])?->id;
            }

            return IAChat::firstOrCreate(
                ['origen_tipo' => $origenTipo, 'origen_id' => (string) $origenId],
                // Las fechas las ponen sus mensajes (el primero y el último), así una plática importada
                // conserva las suyas y no aparece como de hoy.
                array_filter($datos, fn ($v) => $v !== null) + ['ia_hija_id' => $hijaId, 'ultimo_at' => $datos['inicio_at'] ?? null]
            );
        } catch (\Throwable $e) {
            Log::warning('[Historial IA] no se pudo abrir la plática', ['origen' => "{$origenTipo}:{$origenId}", 'error' => self::falla($e)]);

            return null;
        }
    }

    public static function existente(string $origenTipo, string|int $origenId): ?IAChat
    {
        if (!self::listo()) {
            return null;
        }
        try {
            return IAChat::where('origen_tipo', $origenTipo)->where('origen_id', (string) $origenId)->first();
        } catch (\Throwable) {
            return null;
        }
    }

    public static function actualizar(?IAChat $chat, array $datos): void
    {
        if (!$chat) {
            return;
        }
        try {
            $chat->fill(array_filter($datos, fn ($v) => $v !== null))->save();
        } catch (\Throwable $e) {
            Log::warning('[Historial IA] no se pudo actualizar la plática', ['chat' => $chat->id, 'error' => self::falla($e)]);
        }
    }

    /**
     * Agrega un mensaje. Devuelve false si no se guardó (ya existía o falló).
     *
     * @param string $rol cliente | usuario | ia | persona | herramienta | sistema
     */
    public static function mensaje(?IAChat $chat, string $rol, ?string $contenido, array $meta = [], ?string $origenMensajeId = null, $fecha = null): bool
    {
        if (!$chat) {
            return false;
        }
        $contenido = trim((string) $contenido);
        $tope = $rol === 'herramienta' ? self::MAX_HERRAMIENTA : self::MAX_CARACTERES;
        if (mb_strlen($contenido) > $tope) {
            $contenido = mb_substr($contenido, 0, $tope - 1) . '…';
        }
        if ($contenido === '' && $meta === []) {
            return false;
        }
        try {
            $fecha = $fecha ? \Illuminate\Support\Carbon::parse($fecha) : now();
            $insertado = IAChatMensaje::query()->insertOrIgnore([
                'ia_chat_id' => $chat->id,
                'rol' => $rol,
                'contenido' => $contenido,
                'meta' => $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) : null,
                'origen_mensaje_id' => $origenMensajeId,
                'created_at' => $fecha,
            ]);
            if ($insertado) {
                DB::table('ia_chats')->where('id', $chat->id)->update([
                    'mensajes_count' => DB::raw('mensajes_count + 1'),
                    'inicio_at' => DB::raw((DB::getDriverName() === 'sqlite' ? 'MIN' : 'LEAST') . '(COALESCE(inicio_at, ' . self::q($fecha) . '), ' . self::q($fecha) . ')'),
                    'ultimo_at' => DB::raw((DB::getDriverName() === 'sqlite' ? 'MAX' : 'GREATEST') . '(COALESCE(ultimo_at, ' . self::q($fecha) . '), ' . self::q($fecha) . ')'),
                    'updated_at' => now(),
                ]);
            }

            return (bool) $insertado;
        } catch (\Throwable $e) {
            Log::warning('[Historial IA] no se pudo guardar el mensaje', ['chat' => $chat->id, 'error' => self::falla($e)]);

            return false;
        }
    }

    /** Abre (o encuentra) la plática y agrega el mensaje en un paso. */
    public static function registrar(string $origenTipo, string|int $origenId, array $datosChat, string $rol, ?string $contenido, array $meta = [], ?string $origenMensajeId = null, $fecha = null): ?IAChat
    {
        $chat = self::chat($origenTipo, $origenId, $datosChat);
        self::mensaje($chat, $rol, $contenido, $meta, $origenMensajeId, $fecha);

        return $chat;
    }

    /**
     * Qué falló, sin el mensaje (12-dic, revisión): el de una consulta trae el SQL con sus valores, o sea lo
     * que escribió o dijo el cliente.
     */
    public static function falla(\Throwable $e): string
    {
        $estado = $e instanceof \PDOException || $e instanceof \Illuminate\Database\QueryException
            ? ' [' . (is_array($e->errorInfo ?? null) ? ($e->errorInfo[0] ?? $e->getCode()) : $e->getCode()) . ']'
            : '';

        return get_class($e) . $estado . ' en ' . basename($e->getFile()) . ':' . $e->getLine();
    }

    private static function q($fecha): string
    {
        return DB::getPdo()->quote($fecha->format('Y-m-d H:i:s'));
    }
}
