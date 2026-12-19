<?php

namespace App\Modules\Addons\Seguridad\Services;

/**
 * IPs y redes («1.2.3.4», «1.2.3.0/24», IPv6). Usa las mismas funciones que el agente root
 * (system/agente/agente.php): lo que MegaISP acepta es exactamente lo que el agente aplica.
 */
class Red
{
    private static bool $cargado = false;

    private static function cargar(): void
    {
        if (! self::$cargado) {
            require_once dirname(__DIR__) . '/system/agente/agente.php';
            self::$cargado = true;
        }
    }

    /** @return array{fam: int, bin: string, len: int, texto: string}|null */
    public static function parsear(?string $s): ?array
    {
        if ($s === null) {
            return null;
        }
        self::cargar();

        return \AgenteSeguridad::red($s);
    }

    public static function normalizar(?string $s): ?string
    {
        return self::parsear($s)['texto'] ?? null;
    }

    public static function contiene(array $red, array $otra): bool
    {
        self::cargar();

        return \AgenteSeguridad::contiene($red, $otra);
    }

    public static function traslapan(array $a, array $b): bool
    {
        self::cargar();

        return \AgenteSeguridad::traslapan($a, $b);
    }

    public static function esUnaIp(array $red): bool
    {
        return $red['len'] === ($red['fam'] === 4 ? 32 : 128);
    }

    /** Prefijo mínimo aceptado (más grande sería medio internet por un error de dedo). */
    public static function prefijoMinimo(int $fam): int
    {
        self::cargar();

        return $fam === 4 ? \AgenteSeguridad::MIN_PREFIJO_V4 : \AgenteSeguridad::MIN_PREFIJO_V6;
    }

    /** ¿Dirección de red privada, del proveedor (CGNAT) o reservada? */
    public static function esPrivada(array $red): bool
    {
        foreach (['10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', 'fc00::/7', 'fe80::/10', '::1/128'] as $p) {
            if (self::traslapan(self::parsear($p), $red)) {
                return true;
            }
        }

        return false;
    }
}
