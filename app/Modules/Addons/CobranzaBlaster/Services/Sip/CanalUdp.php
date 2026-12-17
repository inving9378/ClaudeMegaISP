<?php

namespace App\Modules\Addons\CobranzaBlaster\Services\Sip;

/**
 * Socket UDP «conectado» al proveedor. Sale por la misma IP que Asterisk (la de su transporte o,
 * si escucha en todas, la de la ruta: la IP privada y el NAT de la MikroTik): el proveedor ve la
 * misma IP pública que en una llamada de verdad. El puerto local es otro (el 5060 es de Asterisk).
 */
final class CanalUdp implements CanalSip
{
    /** @param resource $socket */
    private function __construct(private $socket)
    {
    }

    /** @param  string|null  $origen  la IP local por la que sale (la del transporte de Asterisk); null = la de la ruta */
    public static function abrir(string $ip, int $puerto, ?string $origen = null): self
    {
        $destino = str_contains($ip, ':') ? "[{$ip}]" : $ip;   // IPv6 va entre corchetes
        $contexto = stream_context_create($origen !== null ? ['socket' => ['bindto' => (str_contains($origen, ':') ? "[{$origen}]" : $origen) . ':0']] : []);
        $socket = @stream_socket_client("udp://{$destino}:{$puerto}", $errno, $error, 3.0, STREAM_CLIENT_CONNECT, $contexto);
        if (! $socket) {
            throw new \RuntimeException("No se pudo abrir el canal hacia {$ip}:{$puerto}: {$error}");
        }

        return new self($socket);
    }

    public function enviar(string $mensaje): bool
    {
        return @fwrite($this->socket, $mensaje) === strlen($mensaje);
    }

    public function recibir(float $segundos): ?string
    {
        if ($segundos <= 0) {
            return null;
        }
        $leer = [$this->socket];
        $nada = null;
        $otro = null;
        if (! @stream_select($leer, $nada, $otro, (int) $segundos, (int) (fmod($segundos, 1) * 1_000_000))) {
            return null;
        }
        $r = @fread($this->socket, 65535);

        return is_string($r) && $r !== '' ? $r : null;
    }

    public function local(): string
    {
        return stream_socket_get_name($this->socket, false) ?: '0.0.0.0:0';
    }

    public function cerrar(): void
    {
        if (is_resource($this->socket)) {
            fclose($this->socket);
        }
    }
}
