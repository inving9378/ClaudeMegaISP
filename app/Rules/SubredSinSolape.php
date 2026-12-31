<?php

namespace App\Rules;

use App\Models\Network;
use Illuminate\Contracts\Validation\Rule;

/**
 * #3710: rechaza una subred IPv4 que se traslape con otra ya registrada.
 * Solo cuenta el solape real (comparten al menos una dirección); subredes adyacentes se permiten.
 */
class SubredSinSolape implements Rule
{
    private ?string $choque = null;

    public function __construct(private $bm, private ?int $ignorarId = null)
    {
    }

    public function passes($attribute, $value)
    {
        $prefijo = (int) ltrim(trim((string) $this->bm), '/');
        $ip = ip2long((string) $value);
        if ($ip === false || $prefijo < 0 || $prefijo > 32) {
            return true; // otras reglas (ipv4/required) se encargan del formato
        }
        [$ini, $fin] = self::rango($ip, $prefijo);

        $query = Network::query()->whereNotNull('network');
        if ($this->ignorarId) {
            $query->where('id', '!=', $this->ignorarId);
        }
        foreach ($query->get(['id', 'network', 'bm']) as $otra) {
            $oIp = ip2long((string) $otra->network);
            $oPref = (int) ltrim(trim((string) $otra->bm), '/');
            if ($oIp === false || $oPref < 0 || $oPref > 32) {
                continue;
            }
            [$oIni, $oFin] = self::rango($oIp, $oPref);
            if ($ini <= $oFin && $oIni <= $fin) {
                $this->choque = long2ip($oIp) . '/' . $oPref;
                return false;
            }
        }
        return true;
    }

    public function message()
    {
        return 'La subred se traslapa con otra ya registrada (' . $this->choque . ').';
    }

    private static function rango(int $ip, int $prefijo): array
    {
        $mask = $prefijo === 0 ? 0 : (-1 << (32 - $prefijo)) & 0xFFFFFFFF;
        $ini = $ip & $mask;
        return [$ini, $ini | (~$mask & 0xFFFFFFFF)];
    }
}
