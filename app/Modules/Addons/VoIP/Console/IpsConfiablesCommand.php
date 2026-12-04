<?php

namespace App\Modules\Addons\VoIP\Console;

use App\Modules\Addons\VoIP\Models\Troncal;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * IPs que la protección contra ataques SIP (paso 45 de «Instalar dependencias») nunca debe
 * bloquear: la red de la oficina y los servidores de los proveedores de las troncales. Una por
 * línea, para el instalador.
 */
class IpsConfiablesCommand extends Command
{
    protected $signature = 'voip:ips-confiables';

    protected $description = 'Lista las IPs/redes que la protección SIP no debe bloquear (oficina y proveedores)';

    public function handle(): int
    {
        $ips = [];
        foreach (preg_split('/[\s,]+/', (string) config('voip.asterisk.local_net', '')) as $red) {
            if ($red !== '') {
                $ips[] = $red;
            }
        }

        $hosts = Troncal::pluck('host')->all();
        try {
            $hosts[] = DB::table('voip_configuracion')->value('sip_host'); // troncal de Campañas/Blaster
        } catch (\Throwable) {
            // sin el módulo de Campañas no hay tabla
        }
        foreach (array_filter(array_unique($hosts)) as $host) {
            $host = trim((string) $host);
            if (filter_var($host, FILTER_VALIDATE_IP)) {
                $ips[] = $host;
                continue;
            }
            foreach ((array) @gethostbynamel($host) as $ip) {
                if ($ip) {
                    $ips[] = $ip;
                }
            }
        }

        foreach (array_unique($ips) as $ip) {
            if (preg_match('/^[0-9a-fA-F.:\/]+$/', $ip)) {
                $this->line($ip);
            }
        }

        return self::SUCCESS;
    }
}
