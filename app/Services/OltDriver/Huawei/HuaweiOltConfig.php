<?php

namespace App\Services\OltDriver\Huawei;

use App\Models\Olt;

/**
 * Config del driver Huawei para UNA OLT (#1605, F0-OLT).
 *
 * - olt_id = olts.id (la misma clave que usa el cron en su candado
 *   "olt-huawei-telnet-{id}", y la que recibe getOnusByOlt()).
 * - host / port propios de la OLT si los tiene; usuario y clave siguen siendo
 *   los globales (credenciales por OLT cifradas = fase siguiente).
 * - prompt_name según el modelo: 1 = MA5608T, 2 = MA5800-X7; otro = el global/por defecto.
 */
class HuaweiOltConfig
{
    private const PROMPT_POR_VERSION = [1 => 'MA5608T', 2 => 'MA5800-X7'];

    public static function paraOlt(Olt $olt, array $base): array
    {
        $cfg = $base;
        $cfg['olt_id'] = (string) $olt->id;

        $ip = trim((string) ($olt->ip ?? ''));
        if ($ip !== '') {
            $cfg['host'] = $ip;
        }
        if ((int) ($olt->telnet_port ?? 0) > 0) {
            $cfg['port'] = (int) $olt->telnet_port;
        }

        $prompt = self::PROMPT_POR_VERSION[(int) ($olt->olt_hardware_version ?? 0)] ?? null;
        if ($prompt !== null && empty($base['prompt_name'])) {
            $cfg['prompt_name'] = $prompt;
        }

        return $cfg;
    }
}
