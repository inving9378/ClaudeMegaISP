<?php

namespace App\Modules\Addons\VoIP\Console;

use App\Modules\Addons\VoIP\Models\Troncal;
use App\Modules\Core\Voice\TextoAsterisk;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * IPs que la protección contra ataques SIP (paso 45 de «Instalar dependencias») nunca debe
 * bloquear: la red de la oficina y los servidores de los proveedores de las troncales. Una por
 * línea, para el instalador (y para el panel de Seguridad, que ignora lo que no es IP).
 *
 * 19-dic: también el proxy de salida de Campañas/Blaster, y una línea «# sin IP: nombre» por cada
 * servidor en uso que el DNS no resolvió: antes se omitía callado y la protección podía dejar fuera
 * de la lista al proveedor.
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

        $hosts = [];   // servidor => ¿está en uso?
        foreach (Troncal::get(['host', 'activo']) as $t) {
            $hosts[(string) $t->host] = ($hosts[(string) $t->host] ?? false) || $t->activo;
        }
        try {
            $blaster = DB::table('voip_configuracion')->first(); // línea de Campañas/Blaster
            $hosts[(string) ($blaster->sip_host ?? '')] = true;
            $proxy = trim((string) ($blaster->sip_outbound_proxy ?? ''));
            $hosts[$proxy !== '' ? (TextoAsterisk::hostYPuerto($proxy)[0] ?? '') : ''] = true;
        } catch (\Throwable) {
            // sin el módulo de Campañas no hay tabla
        }
        [$deProveedores, $sinIp] = self::resolver($hosts, fn (string $h) => @gethostbynamel($h) ?: []);
        $ips = array_merge($ips, $deProveedores);

        foreach (array_unique($ips) as $ip) {
            if (preg_match('/^[0-9a-fA-F.:\/]+$/', $ip)) {
                $this->line($ip);
            }
        }
        foreach ($sinIp as $host) {
            $this->line("# sin IP: {$host}");
        }

        return self::SUCCESS;
    }

    /**
     * @param  array<string, bool>  $hosts  servidor => ¿está en uso?
     * @param  callable(string): list<string>  $dns
     * @return array{0: list<string>, 1: list<string>}  IPs, y los servidores en uso que no dieron ninguna
     */
    public static function resolver(array $hosts, callable $dns): array
    {
        $ips = $sinIp = [];
        foreach ($hosts as $host => $enUso) {
            $host = trim((string) $host);
            if ($host === '') {
                continue;
            }
            if (filter_var($host, FILTER_VALIDATE_IP)) {
                $ips[] = $host;
                continue;
            }
            $suyas = array_values(array_filter($dns($host)));
            array_push($ips, ...$suyas);
            // Los nombres van a la bitácora del instalador: solo si parecen un servidor.
            if (! $suyas && $enUso && preg_match('/^[A-Za-z0-9._-]+$/', $host)) {
                $sinIp[] = $host;
            }
        }

        return [$ips, $sinIp];
    }
}
