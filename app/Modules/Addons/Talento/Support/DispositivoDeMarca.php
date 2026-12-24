<?php

namespace App\Modules\Addons\Talento\Support;

/**
 * Desde qué aparato se marcó el inicio del día (24-dic-2026), leído del User-Agent. Es para que el supervisor lo vea,
 * no un candado: un celular en «versión para computadora» se presenta como PC.
 */
class DispositivoDeMarca
{
    public const TIPOS = ['pc' => 'PC', 'celular' => 'Celular', 'tablet' => 'Tableta'];

    /** @return array{check_in_device: ?string, check_in_os: ?string, check_in_via: ?string} */
    public static function desde(?string $ua): array
    {
        $ua = (string) $ua;
        // La app Talento Equipo no pasa por un navegador: en Android se presenta como okhttp y en iPhone como CFNetwork.
        if (stripos($ua, 'okhttp/') === 0) {
            return self::fila('celular', 'Android', 'App Talento');
        }
        if (str_contains($ua, 'CFNetwork/')) {
            return self::fila('celular', 'iPhone', 'App Talento');
        }

        [$tipo, $sistema] = match (true) {
            str_contains($ua, 'iPhone')      => ['celular', 'iPhone'],
            str_contains($ua, 'iPad')        => ['tablet', 'iPad'],
            str_contains($ua, 'Android')     => [str_contains($ua, 'Mobile') ? 'celular' : 'tablet', 'Android'],
            str_contains($ua, 'Windows')     => ['pc', 'Windows'],
            str_contains($ua, 'Macintosh')   => ['pc', 'Mac'],
            str_contains($ua, 'CrOS')        => ['pc', 'ChromeOS'],
            str_contains($ua, 'Linux')       => ['pc', 'Linux'],
            default                          => [null, null],
        };

        return self::fila($tipo, $sistema, $tipo ? self::navegador($ua) : null);
    }

    /** El orden importa: Edge, Opera y Samsung también dicen «Chrome», y Chrome también dice «Safari». */
    private static function navegador(string $ua): ?string
    {
        foreach (['Edg' => 'Edge', 'OPR/' => 'Opera', 'SamsungBrowser' => 'Samsung Internet', 'Firefox/' => 'Firefox',
            'FxiOS' => 'Firefox', 'CriOS' => 'Chrome', 'Chrome/' => 'Chrome', 'Safari/' => 'Safari'] as $marca => $nombre) {
            if (str_contains($ua, $marca)) {
                return $nombre;
            }
        }

        return null;
    }

    private static function fila(?string $tipo, ?string $sistema, ?string $via): array
    {
        return ['check_in_device' => $tipo, 'check_in_os' => $sistema, 'check_in_via' => $via];
    }
}
