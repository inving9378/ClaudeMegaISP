<?php

namespace App\Modules\Core\Voice;

/**
 * Texto escrito en pantalla que termina en la configuración de Asterisk (auditoría de VoIP, 11-dic).
 *
 * El plan de marcado y el archivo de registraciones se escriben con nombres, servidores y
 * usuarios que vienen de la pantalla. Sin limpiar:
 *  - en el plan de marcado, `NoOp(Grupo … ${SHELL(comando)} …)` ejecuta el comando en el
 *    servidor cuando entra una llamada (func_shell y app_system vienen cargados);
 *  - un salto de línea agrega líneas propias: otra extensión, otro contexto u otro endpoint
 *    de PJSIP sin contraseña que llama a costa de la cuenta;
 *  - en AMI, un salto de línea en el CallerID mete otra acción.
 *
 * Todo lo que va a Asterisk pasa por aquí; la pantalla además lo valida al guardar.
 */
final class TextoAsterisk
{
    /** Una sola línea: sin saltos ni caracteres de control. Para comentarios y valores de archivo. */
    public static function linea(?string $texto): string
    {
        $texto = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string) $texto) ?? '';

        return trim(preg_replace('/\s{2,}/u', ' ', $texto) ?? '');
    }

    /**
     * Texto dentro de una aplicación del plan de marcado (NoOp, comentarios con nombre): sin lo
     * que Asterisk interpreta — `${…}` y `$[…]` (variables, funciones como SHELL), paréntesis y
     * comas (argumentos), `;` (comentario), `\` (escape) y comillas.
     */
    public static function dato(?string $texto): string
    {
        $texto = preg_replace('/[$\[\]{}(),;\\\\"\'|`]+/u', ' ', self::linea($texto)) ?? '';

        return trim(preg_replace('/\s{2,}/u', ' ', $texto) ?? '');
    }

    /**
     * Servidor de una troncal o línea: nombre o IPv4, sin «sip:», puerto, espacios ni saltos
     * de línea. Va al contacto `sip:{host}:{puerto}`, al `Dial()` y a `server_uri`.
     */
    public static function hostValido(?string $host): bool
    {
        $host = (string) $host;
        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return true;
        }

        return strlen($host) <= 253
            && (bool) preg_match('/^(?:[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?\.)*[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?\.?$/D', $host);
    }

    /**
     * «servidor» o «servidor:puerto» → [servidor, puerto] (5060 si no lo trae); null si no vale.
     * Para el proxy de salida de la línea de Blaster (15-dic): el servidor con la misma regla que
     * hostValido(), sin «sip:», «;» ni espacios, porque va tal cual a `outbound_proxy` de Asterisk.
     *
     * @return array{0: string, 1: int}|null
     */
    public static function hostYPuerto(?string $texto): ?array
    {
        $texto = trim((string) $texto);
        $puerto = 5060;
        if (preg_match('/^(.+):(\d{1,5})$/D', $texto, $m)) {
            [$texto, $puerto] = [$m[1], (int) $m[2]];
        }

        return $texto !== '' && self::hostValido($texto) && $puerto >= 1 && $puerto <= 65535 ? [$texto, $puerto] : null;
    }

    /** Usuario SIP de una cuenta: letras, números y . _ - + * # ! ~ % & = @ (sin espacios, saltos de línea, «:» ni «;»). */
    public static function usuarioValido(?string $usuario): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9._\-+*#!~%&=@]{1,100}$/D', (string) $usuario);
    }

    /** CallerID «Nombre <número>» seguro para AMI y PJSIP; null si no hay nada que mostrar. */
    public static function callerId(?string $nombre, ?string $numero): ?string
    {
        $nombre = trim(preg_replace('/[<>"]+/', ' ', self::dato($nombre)) ?? '');
        $numero = preg_replace('/[^0-9+*#]/', '', (string) $numero) ?? '';

        if ($nombre === '' && $numero === '') {
            return null;
        }

        return $numero !== '' ? trim("{$nombre} <{$numero}>") : $nombre;
    }

    /** Regla de validación: una sola línea (sin saltos ni caracteres de control). */
    public const SIN_SALTOS = 'not_regex:/[\x00-\x1F\x7F]/';
}
