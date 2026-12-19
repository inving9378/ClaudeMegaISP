<?php

namespace App\Modules\Addons\Seguridad\Services;

/**
 * Nombre del servicio que hay detrás de cada puerto. Lo que viene de los logs ya trae servicio
 * (voip, ssh, web); el tráfico por puerto se nombra por el programa que escucha ahí.
 */
class Servicios
{
    public const CATALOGO = [
        'voip'       => ['nombre' => 'VoIP (SIP)', 'color' => '#7c3aed'],
        'voip-audio' => ['nombre' => 'VoIP (audio de llamadas)', 'color' => '#a78bfa'],
        'ssh'        => ['nombre' => 'SSH', 'color' => '#dc2626'],
        'web'        => ['nombre' => 'Web', 'color' => '#2563eb'],
        'mysql'      => ['nombre' => 'MySQL', 'color' => '#ea580c'],
        'turn'       => ['nombre' => 'TURN (teléfonos web)', 'color' => '#0d9488'],
        'dns'        => ['nombre' => 'DNS', 'color' => '#65a30d'],
        'correo'     => ['nombre' => 'Correo', 'color' => '#ca8a04'],
        'mdns'       => ['nombre' => 'mDNS (red local)', 'color' => '#94a3b8'],
        'otro'       => ['nombre' => 'Otros puertos', 'color' => '#64748b'],
    ];

    private const PROCESOS = [
        'sshd' => 'ssh', 'sshd-session' => 'ssh',
        'nginx' => 'web', 'apache2' => 'web', 'httpd' => 'web', 'caddy' => 'web', 'php-fpm8.2' => 'web',
        'mysqld' => 'mysql', 'mariadbd' => 'mysql',
        'turnserver' => 'turn',
        'named' => 'dns', 'dnsmasq' => 'dns', 'systemd-resolve' => 'dns', 'unbound' => 'dns',
        'master' => 'correo', 'exim4' => 'correo', 'postfix' => 'correo', 'dovecot' => 'correo',
        'avahi-daemon' => 'mdns',
    ];

    private const PUERTOS = [
        22 => 'ssh', 80 => 'web', 443 => 'web', 8080 => 'web', 8443 => 'web',
        5060 => 'voip', 5061 => 'voip', 5080 => 'voip', 5081 => 'voip', 4569 => 'voip',
        3306 => 'mysql', 3478 => 'turn', 5349 => 'turn', 53 => 'dns',
        25 => 'correo', 465 => 'correo', 587 => 'correo', 993 => 'correo', 995 => 'correo', 5353 => 'mdns',
    ];

    public static function dePuerto(string $proto, int $puerto, ?string $proceso): string
    {
        if ($proceso === 'asterisk') {
            return $puerto >= 10000 && $puerto <= 20000 && $proto === 'udp' ? 'voip-audio' : 'voip';
        }
        if ($proceso !== null && isset(self::PROCESOS[$proceso])) {
            return self::PROCESOS[$proceso];
        }

        return self::PUERTOS[$puerto] ?? 'otro';
    }

    public static function nombre(string $clave): string
    {
        return self::CATALOGO[$clave]['nombre'] ?? $clave;
    }
}
