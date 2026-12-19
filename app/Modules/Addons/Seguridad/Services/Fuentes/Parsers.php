<?php

namespace App\Modules\Addons\Seguridad\Services\Fuentes;

use App\Modules\Addons\Seguridad\Services\Red;
use Carbon\Carbon;

/**
 * Convierte líneas de log en eventos:
 *   ['t' => epoch, 'ip', 'servicio' => voip|ssh|web, 'fallo' => bool (intento de ataque),
 *    'exito' => bool (entrada por SSH), 'peticion' => bool (petición web), 'usuario', 'tipo',
 *    'motivo', 'ruta', 'linea']
 */
class Parsers
{
    private const MOTIVOS_SIP = [
        'No matching endpoint found'   => 'cuenta que no existe',
        'Failed to authenticate'       => 'contraseña incorrecta',
        'Not match Endpoint ACL'       => 'IP no permitida (ACL)',
        'Not match Endpoint Contact ACL' => 'IP no permitida (ACL)',
        'Wrong password'               => 'contraseña incorrecta',
        'Username/auth name mismatch'  => 'usuario incorrecto',
        'Device does not match ACL'    => 'IP no permitida (ACL)',
        'Peer is not supposed to register' => 'cuenta que no registra',
    ];

    /** Rutas que solo pide quien busca huecos (MegaISP no tiene ninguna). */
    private const ESCANEO_WEB = '#(/\.env|/\.git(/|$)|/\.svn|/\.aws|/\.ssh|/\.DS_Store|wp-login\.php|xmlrpc\.php|/wp-(admin|content|includes|json)|phpmyadmin|/pma(/|$)|/myadmin|/mysqladmin|/cgi-bin/|/boaform|/HNAP1|/GponForm|/vendor/phpunit|eval-stdin\.php|/actuator(/|$)|/server-status|/solr/|/manager/html|/owa/|/autodiscover|/telescope|/_profiler|/_ignition|/setup\.cgi|/hudson|/jenkins|/druid/|/console(/|$)|/shell|/etc/passwd|\.\./|/bin/(ba)?sh|base64_decode|<script|\$\{jndi:|/remote/login|/geoserver|/sdk$|/cf_scripts)#i';

    private const METODOS = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD', 'OPTIONS'];

    // ------------------------------------------------------------------ Asterisk

    public static function asterisk(string $linea, ?int $ahora = null): ?array
    {
        if (! str_contains($linea, "failed for '") && ! str_contains($linea, 'rejected because extension not found')) {
            return null;
        }
        $t = self::horaAsterisk($linea, $ahora ?? time());
        if ($t === null) {
            return null;
        }
        $ip = '(?<ip>\[[0-9a-fA-F:.]+\]|[0-9a-fA-F.:]+?)';
        if (preg_match("/Request '(?<tipo>[A-Z]+)' from '(?<from>[^']*)' failed for '$ip(?::\\d+)?' \\(callid: (?<callid>[^)]*)\\) - (?<motivo>.+?)\\s*$/", $linea, $m)
            || preg_match("/Registration from '(?<from>[^']*)' failed for '$ip(?::\\d+)?' - (?<motivo>.+?)\\s*$/", $linea, $m)) {
            $tipo = $m['tipo'] ?? 'REGISTER';
            $usuario = preg_match('/sip:([^@>;:]+)@/', $m['from'], $u) ? $u[1] : (preg_match('/^"([^"]+)"/', $m['from'], $u) ? $u[1] : null);
            $motivo = self::MOTIVOS_SIP[$m['motivo']] ?? $m['motivo'];
        } elseif (preg_match("/Call from '(?<from>[^']*)' \\((?:UDP|TCP|TLS|WSS?):$ip:\\d+\\) to extension '(?<ext>[^']*)' rejected because extension not found in context '(?<ctx>[^']*)'/", $linea, $m)) {
            $tipo = 'INVITE';
            $usuario = $m['ext'] !== '' ? $m['ext'] : null;
            $motivo = 'llamada a un número que no existe (contexto ' . $m['ctx'] . ')';
        } else {
            return null;
        }
        $ipNorm = Red::normalizar(trim($m['ip'], '[]'));
        if ($ipNorm === null) {
            return null;
        }

        $ev = self::evento($t, $ipNorm, 'voip', $linea, fallo: true, usuario: self::corto($usuario, 64), tipo: $tipo, motivo: self::corto($motivo, 80));
        $ev['callid'] = isset($m['callid']) && $m['callid'] !== '' ? substr($m['callid'], 0, 120) : null;
        $ev['sip'] = $m['motivo'] ?? null;

        return $ev;
    }

    /**
     * Como asterisk(), pero una petición = un intento. Cuando la cuenta no existe, Asterisk deja
     * DOS líneas por la misma petición: «No matching endpoint found» y enseguida «Failed to
     * authenticate», con el mismo callid. La segunda no se cuenta. (El mismo callid sí se repite
     * en peticiones distintas —cada contraseña probada—, por eso no basta con «callid ya visto».)
     *
     * @param array<string,int> $pendientes  estado entre líneas (ip|callid → hora del «No matching»)
     */
    public static function asteriskPorPeticion(string $linea, int $ahora, array &$pendientes): ?array
    {
        $ev = self::asterisk($linea, $ahora);
        if ($ev === null || $ev['callid'] === null) {
            return $ev;
        }
        $clave = $ev['ip'] . '|' . $ev['callid'];
        if ($ev['sip'] === 'No matching endpoint found') {
            $pendientes[$clave] = $ev['t'];
            if (count($pendientes) > 4000) {
                $pendientes = array_slice($pendientes, -2000, null, true);
            }
        } elseif ($ev['sip'] === 'Failed to authenticate' && isset($pendientes[$clave])) {
            $antes = $pendientes[$clave];
            unset($pendientes[$clave]);
            if (abs($ev['t'] - $antes) <= 2) {
                return null;
            }
        }

        return $ev;
    }

    /** «[Dec  8 14:38:14]» (sin año) o «[2026-12-08 14:38:14]». */
    private static function horaAsterisk(string $linea, int $ahora): ?int
    {
        if (preg_match('/^\[(\d{4}-\d\d-\d\d \d\d:\d\d:\d\d)/', $linea, $m)) {
            return strtotime($m[1]) ?: null;
        }
        if (! preg_match('/^\[([A-Z][a-z]{2})\s+(\d{1,2}) (\d\d:\d\d:\d\d)/', $linea, $m)) {
            return null;
        }
        $anio = (int) date('Y', $ahora);
        $t = strtotime("{$m[2]} {$m[1]} $anio {$m[3]}");
        if ($t === false) {
            return null;
        }
        // Una línea de diciembre leída en enero es del año anterior.
        if ($t > $ahora + 86400) {
            $t = strtotime("{$m[2]} {$m[1]} " . ($anio - 1) . " {$m[3]}") ?: $t;
        }

        return $t;
    }

    // ------------------------------------------------------------------ Web (nginx / Apache «combined»)

    public static function web(string $linea): ?array
    {
        if (! preg_match('/^(?<ip>[0-9a-fA-F.:]+) \S+ \S+ \[(?<t>[^\]]+)\] "(?<req>(?:[^"\\\\]|\\\\.)*)" (?<st>\d{3}) (?:\d+|-)/', $linea, $m)) {
            return null;
        }
        $ip = Red::normalizar($m['ip']);
        $t = Carbon::createFromFormat('d/M/Y:H:i:s O', $m['t']);
        if ($ip === null || ! $t) {
            return null;
        }
        $estado = (int) $m['st'];
        $req = $m['req'];
        $motivo = null;
        $metodo = null;
        $ruta = null;
        if (preg_match('#^([A-Z]{3,10}) (\S+) HTTP/\d(?:\.\d)?$#', $req, $r)) {
            $metodo = $r[1];
            $ruta = $r[2];
            if (! in_array($metodo, self::METODOS, true)) {
                $motivo = "método $metodo";
            } elseif (preg_match(self::ESCANEO_WEB, rawurldecode($ruta))) {
                $motivo = 'busca archivos o huecos conocidos';
            } elseif (preg_match('#\.(php|asp|aspx|jsp|cgi|pl)(\?|$|/)#i', $ruta) && ! preg_match('#^/index\.php#', $ruta)) {
                $motivo = 'busca scripts que aquí no existen';
            }
        } elseif ($req === '' || $req === '-') {
            // 408 = se abrió y no se usó: Chrome abre conexiones por adelantado y Apache las anota así.
            // Varias personas detrás de una misma IP pública juntaban 30 en 5 minutos sin atacar a nadie.
            $motivo = $estado === 408 ? null : 'conexión sin petición';
        } else {
            $motivo = 'petición que no es HTTP';
        }

        return self::evento($t->getTimestamp(), $ip, 'web', $linea,
            fallo: $motivo !== null,
            peticion: true,
            tipo: $metodo,
            motivo: $motivo,
            ruta: $motivo !== null ? self::corto($ruta ?? $req, 120) : null,
            estado: $estado,
        );
    }

    // ------------------------------------------------------------------ SSH (lo que deja el agente)

    /**
     * Un lote de mensajes de sshd ({t, m, p}). Cada «Failed …» es un intento. Los cierres sin
     * contraseña («Connection closed by authenticating user … [preauth]») cuentan solo si esa
     * conexión no tuvo ya un «Failed» (así no se cuenta doble).
     *
     * @param list<array{t?: int, m?: string, p?: int}> $entradas
     */
    public static function ssh(array $entradas): array
    {
        $conFallo = [];
        foreach ($entradas as $e) {
            if (isset($e['p'], $e['m']) && str_starts_with((string) $e['m'], 'Failed ')) {
                $conFallo[(int) $e['p']] = true;
            }
        }
        $out = [];
        foreach ($entradas as $e) {
            $m = is_string($e['m'] ?? null) ? $e['m'] : '';
            $t = (int) ($e['t'] ?? 0);
            if ($m === '' || $t <= 0) {
                continue;
            }
            $ev = null;
            if (preg_match('/^Failed (\S+) for (invalid user )?(.*?) from (\S+) port \d+/', $m, $x)) {
                $ev = ['ip' => $x[4], 'fallo' => true, 'usuario' => $x[3], 'tipo' => $x[1],
                    'motivo' => $x[2] !== '' ? 'usuario que no existe' : ($x[1] === 'publickey' ? 'llave rechazada' : 'contraseña incorrecta')];
            } elseif (preg_match('/^Accepted (\S+) for (\S+) from (\S+) port \d+/', $m, $x)) {
                $ev = ['ip' => $x[3], 'exito' => true, 'usuario' => $x[2], 'tipo' => $x[1], 'motivo' => 'entró al servidor'];
            } elseif (preg_match('/^(?:Connection closed by|Disconnected from) (authenticating|invalid) user (\S*) (\S+) port \d+ \[preauth\]/', $m, $x)) {
                if (! isset($e['p']) || ! isset($conFallo[(int) $e['p']])) {
                    $ev = ['ip' => $x[3], 'fallo' => true, 'usuario' => $x[2], 'tipo' => 'conexión',
                        'motivo' => $x[1] === 'invalid' ? 'usuario que no existe' : 'se fue sin entrar'];
                }
            } elseif (preg_match('/^(?:Did not receive identification string from|banner exchange: Connection from|Unable to negotiate with|Bad protocol version identification .* from) (\S+)/', $m, $x)) {
                $ev = ['ip' => $x[1], 'fallo' => true, 'tipo' => 'escaneo', 'motivo' => 'escaneo del puerto'];
            }
            if ($ev === null || ($ip = Red::normalizar($ev['ip'])) === null) {
                continue;
            }
            $out[] = self::evento($t, $ip, 'ssh', $m,
                fallo: $ev['fallo'] ?? false,
                exito: $ev['exito'] ?? false,
                usuario: self::corto($ev['usuario'] ?? null, 64),
                tipo: $ev['tipo'] ?? null,
                motivo: $ev['motivo'] ?? null,
            );
        }

        return $out;
    }

    // ------------------------------------------------------------------

    private static function evento(int $t, string $ip, string $servicio, string $linea, bool $fallo = false, bool $exito = false,
        bool $peticion = false, ?string $usuario = null, ?string $tipo = null, ?string $motivo = null, ?string $ruta = null, ?int $estado = null): array
    {
        return [
            't'        => $t,
            'ip'       => $ip,
            'servicio' => $servicio,
            'fallo'    => $fallo,
            'exito'    => $exito,
            'peticion' => $peticion,
            'usuario'  => $usuario !== '' ? $usuario : null,
            'tipo'     => $tipo,
            'motivo'   => $motivo,
            'ruta'     => $ruta,
            'estado'   => $estado,
            'linea'    => self::corto(trim(preg_replace('/\e\[[0-9;]*m/', '', $linea)), 400),
        ];
    }

    private static function corto(?string $s, int $max): ?string
    {
        if ($s === null) {
            return null;
        }
        $s = mb_convert_encoding($s, 'UTF-8', 'UTF-8');

        return mb_strlen($s) > $max ? mb_substr($s, 0, $max - 1) . '…' : $s;
    }
}
