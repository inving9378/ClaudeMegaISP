<?php

namespace App\Traits;

trait CleanSignals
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
}
