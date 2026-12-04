<?php

namespace App\Modules\Addons\VoIP\Services;

/**
 * Lee el final del log de mensajes de Asterisk (/var/log/asterisk/messages.log, legible por el
 * usuario web) sin cargar el archivo entero: con un ataque SIP crece ~1 GB al día.
 *
 * Las líneas traen hora sin año ni zona («[Dec  3 14:08:49]»). Para saber cuánto hace de cada
 * una se toma como referencia la última línea del archivo, que se escribió cuando dice su fecha
 * de modificación; así no importa si PHP y Asterisk usan zonas horarias distintas.
 */
class LogAsterisk
{
    public const RUTAS = ['/var/log/asterisk/messages.log', '/var/log/asterisk/messages'];

    /** @var list<string> */
    public array $lineas = [];

    /** Segundos que hay que sumar a la hora de una línea para compararla con time(). */
    private int $desfase = 0;

    public bool $leido = false;

    /**
     * @param  callable(string): bool|null  $filtro  qué líneas conservar (las demás se tiran)
     */
    public static function cola(int $bytes = 6 * 1024 * 1024, ?callable $filtro = null, ?string $ruta = null): self
    {
        $log = new self();
        foreach (array_filter([$ruta, ...self::RUTAS]) as $archivo) {
            if (! is_readable($archivo) || ! ($f = @fopen($archivo, 'rb'))) {
                continue;
            }
            $tam = filesize($archivo) ?: 0;
            fseek($f, max(0, $tam - $bytes));
            $todas = explode("\n", (string) stream_get_contents($f));
            fclose($f);

            $log->leido = true;
            for ($i = count($todas) - 1; $i >= 0; $i--) {
                if (($hora = self::hora($todas[$i])) !== null) {
                    $log->desfase = (filemtime($archivo) ?: time()) - $hora;
                    break;
                }
            }
            $log->lineas = array_values($filtro ? array_filter($todas, $filtro) : $todas);

            return $log;
        }

        return $log;
    }

    /** Cuántos segundos hace que se escribió la línea (null si no trae hora). */
    public function hace(string $linea): ?int
    {
        $hora = self::hora($linea);

        return $hora === null ? null : max(0, time() - ($hora + $this->desfase));
    }

    /** Hora de la línea como timestamp de este año (zona de PHP), o null. */
    private static function hora(string $linea): ?int
    {
        if (! preg_match('/^\[(\w{3})\s+(\d{1,2}) (\d{2}:\d{2}:\d{2})\]/', $linea, $m)) {
            return null;
        }
        $t = strtotime("{$m[1]} {$m[2]} " . date('Y') . " {$m[3]}");
        if ($t === false) {
            return null;
        }

        return $t > time() + 86400 ? strtotime('-1 year', $t) : $t; // línea de diciembre leída en enero
    }
}
