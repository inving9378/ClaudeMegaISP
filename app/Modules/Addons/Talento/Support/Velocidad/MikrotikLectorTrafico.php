<?php

namespace App\Modules\Addons\Talento\Support\Velocidad;

use App\Models\ClientInternetService;
use App\Services\MikrotikService;
use PEAR2\Net\RouterOS\Query;
use PEAR2\Net\RouterOS\Request;
use RuntimeException;

/**
 * 30-nov-2026: lee del MikroTik del cliente su sesión PPPoE y el tráfico de su interfaz dinámica «<pppoe-usuario>»
 * (/interface/monitor-traffic once, una vez por segundo). Solo consultas: el candado de solo lectura las deja pasar.
 * Lo que el router manda al cliente (tx) es su bajada; lo que recibe de él (rx), su subida.
 */
final class MikrotikLectorTrafico implements LectorTraficoCliente
{
    public function enLinea(ClientInternetService $servicio): ?bool
    {
        try {
            $c = $this->conexion($servicio);
        } catch (RuntimeException) {
            return null;
        }
        $p = new Request('/ppp/active/print');
        $p->setArgument('.proplist', 'name');
        $p->setQuery(Query::where('name', $servicio->getNameClient()));
        foreach ($c->sendSync($p) as $r) {
            if ($r->getType() === '!re') {
                return true;
            }
        }

        return false;
    }

    public function muestras(ClientInternetService $servicio, string $fase, int $segundos): array
    {
        $c = $this->conexion($servicio);
        $propiedad = $fase === 'subida' ? 'rx-bits-per-second' : 'tx-bits-per-second';
        $interfaz = '<pppoe-' . $servicio->getNameClient() . '>';
        $valores = [];
        for ($i = 0; $i < $segundos; $i++) {
            $inicio = microtime(true);
            $m = new Request('/interface/monitor-traffic');
            $m->setArgument('interface', $interfaz);
            $m->setArgument('once', '');
            foreach ($c->sendSync($m) as $r) {
                if ($r->getType() === '!re') {
                    $valores[] = (int) $r->getProperty($propiedad);
                }
            }
            $resta = 1.0 - (microtime(true) - $inicio);
            if ($resta > 0 && $i < $segundos - 1) {
                usleep((int) ($resta * 1_000_000));
            }
        }

        return $valores;
    }

    private function conexion(ClientInternetService $servicio)
    {
        $router = $servicio->router;
        $c = $router ? (new MikrotikService())->getConnection($router) : null;
        if (! $c) {
            throw new RuntimeException('No se pudo conectar al MikroTik del cliente.');
        }

        return $c;
    }
}
