<?php

namespace App\Modules\Addons\VoIP\Services\Voz;

use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;

/**
 * Un error de la asistente contado sin lo que traía (12-dic, auditoría).
 *
 * El mensaje de una excepción puede llevar datos: el de la base trae el SQL con sus valores (lo que
 * dijo quien llama, su número, su nombre) y el de un proveedor puede repetir lo que se le mandó. Para
 * el log y para la pantalla basta con qué tipo de falla fue, la clase y dónde pasó en nuestro código.
 */
final class ErrorSinDatos
{
    /** Por ejemplo: «falló la base de datos (QueryException 23000 en ConversacionBotService.php:172)». */
    public static function texto(\Throwable $e): string
    {
        return self::motivo($e) . ' (' . self::clase($e) . ' en ' . self::donde($e) . ')';
    }

    /** Qué tipo de falla fue, en palabras simples. */
    public static function motivo(\Throwable $e): string
    {
        return match (true) {
            $e instanceof QueryException, $e instanceof \PDOException => 'falló la base de datos',
            $e instanceof ConnectionException, $e instanceof RequestException,
            $e instanceof \GuzzleHttp\Exception\TransferException => 'falló la conexión con un servicio externo',
            $e instanceof \JsonException => 'llegó una respuesta con formato inválido',
            default => 'error inesperado',
        };
    }

    /** La clase y, si es de la base, el código SQLSTATE (cinco letras o números: no lleva datos). */
    private static function clase(\Throwable $e): string
    {
        $codigo = (string) $e->getCode();
        $esDeLaBase = $e instanceof QueryException || $e instanceof \PDOException;

        return class_basename($e) . ($esDeLaBase && preg_match('/^[0-9A-Z]{5}$/', $codigo) ? " {$codigo}" : '');
    }

    /** El primer lugar en nuestro código (no en vendor/) por donde pasó, como Archivo.php:línea. */
    private static function donde(\Throwable $e): string
    {
        $lugares = array_merge([['file' => $e->getFile(), 'line' => $e->getLine()]], $e->getTrace());
        foreach ($lugares as $lugar) {
            $archivo = (string) ($lugar['file'] ?? '');
            if ($archivo !== '' && ! str_contains($archivo, DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR)) {
                return basename($archivo) . ':' . ($lugar['line'] ?? '?');
            }
        }

        return basename($e->getFile()) . ':' . $e->getLine();
    }
}
