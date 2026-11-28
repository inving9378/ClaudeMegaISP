<?php

namespace App\Http\Traits;

trait SmartOltTrait
{

    public function cleanSignal($signal)
    {
        if (!$signal || $signal === '-') {
            return null;
        }

        $limpia = str_replace([' dBm', ' '], '', $signal);

        // Una potencia óptica Rx positiva es físicamente inválida (#1685): se descarta.
        if (is_numeric($limpia) && (float) $limpia > 0) {
            return null;
        }

        return $limpia;
    }

    public function extractClientId($name)
    {
        if (!in_array($name, ['Local2', 'BODEGA MEGANET 1'])) {
            preg_match_all('/\d+/', $name, $matches);
            if (empty($matches[0])) {
                return null;
            }
            $ids = array_map('intval', $matches[0]);
            return max($ids);
        }
        return null;
    }
}
