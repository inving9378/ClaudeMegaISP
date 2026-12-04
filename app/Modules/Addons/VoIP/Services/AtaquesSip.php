<?php

namespace App\Modules\Addons\VoIP\Services;

/**
 * ¿Está la central recibiendo un ataque SIP ahora mismo?
 *
 * Lo cuenta del final del log de Asterisk: intentos de registro o de llamada que fallaron por
 * no tener cuenta o contraseña («No matching endpoint found», «Failed to authenticate»). Un
 * teléfono mal configurado son unos cuantos por minuto; un ataque, miles.
 *
 * 2026-12-03: en dev una sola IP mandaba ~80 por segundo. Asterisk se saturó, una recarga de
 * PJSIP tardó 9 minutos y mientras tanto ninguna troncal nueva se podía cargar.
 */
class AtaquesSip
{
    /** Desde cuántos intentos fallidos por minuto se considera ataque. */
    public const UMBRAL_POR_MINUTO = 300;

    private const COLA_LOG = 6 * 1024 * 1024;

    /** Archivo que deja «Instalar dependencias» (paso 45) cuando instala la protección. */
    public const JAULA = '/etc/fail2ban/jail.d/megaisp-asterisk.conf';

    /**
     * @return array{por_minuto: int, ataque: bool, ips: list<array{ip: string, intentos: int}>, protegida: bool, leido: bool}
     */
    public function resumen(?string $log = null): array
    {
        $lineas = $this->ultimoMinuto($log);
        $ips = [];
        foreach ($lineas as $l) {
            if (preg_match("/failed for '([0-9a-fA-F.:\\[\\]]+?)(?::\\d+)?'/", $l, $m)) {
                $ips[$m[1]] = ($ips[$m[1]] ?? 0) + 1;
            }
        }
        arsort($ips);
        $porMinuto = array_sum($ips);

        return [
            'por_minuto' => $porMinuto,
            'ataque'     => $porMinuto >= self::UMBRAL_POR_MINUTO,
            'ips'        => array_map(fn ($ip, $n) => ['ip' => $ip, 'intentos' => $n], array_keys(array_slice($ips, 0, 3, true)), array_slice($ips, 0, 3)),
            'protegida'  => is_file(self::JAULA),
            'leido'      => $lineas !== null,
        ];
    }

    /** @return list<string>|null las líneas de intentos fallidos del último minuto (null: log ilegible) */
    private function ultimoMinuto(?string $ruta): ?array
    {
        $log = LogAsterisk::cola(self::COLA_LOG, fn ($l) => str_contains($l, "failed for '"), $ruta);
        if (! $log->leido) {
            return null;
        }

        return array_values(array_filter($log->lineas, function ($l) use ($log) {
            $hace = $log->hace($l);

            return $hace !== null && $hace <= 60;
        }));
    }
}
