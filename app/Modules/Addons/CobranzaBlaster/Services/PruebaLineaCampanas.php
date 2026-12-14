<?php

namespace App\Modules\Addons\CobranzaBlaster\Services;

use App\Modules\Addons\VoIP\Models\Troncal;
use App\Modules\Core\Voice\AmiClient;
use Closure;

/**
 * «Probar conexión» de la línea de Campañas (Config. VoIP), con datos reales (11-dic).
 *
 * Antes la prueba tomaba el estado del endpoint en ARI. La línea de Campañas no se registra
 * y Asterisk nunca la vigila (su contacto queda «NonQual», porque se cargó sin recargar
 * res_pjsip), así que ARI la daba «online» siempre. La pantalla decía «Registrada con
 * Servnet» con cualquier servidor, usuario o contraseña: en dev, con un servidor que no
 * existe en DNS.
 *
 * Ahora revisa, en orden, lo que de verdad hace falta para que una campaña llame:
 *  1. servidor — el nombre del servidor existe (DNS) o es una IP;
 *  2. contesta — Servnet contesta un OPTIONS SIP desde esta central;
 *  3. central  — Asterisk responde y tiene la línea COMPLETA: el endpoint y la cuenta con que
 *                llama (`pjsip show endpoint` → outbound_auth → `pjsip show auth`), con la
 *                cuenta guardada aquí y con contraseña. Una cuenta sin contraseña Asterisk ni la
 *                carga: pasó en dev el 11-dic al guardar sin escribirla.
 *  4. cuenta   — Asterisk tiene REGISTRADA esa cuenta con Servnet, con la misma contraseña que
 *                usa la línea. Todo se compara contra lo que Asterisk tiene, no contra la base.
 *     Servnet solo deja llamar con una cuenta registrada desde esta IP (5-dic). La línea de
 *     Campañas no registra: lo hace la troncal de VoIP que tiene la misma cuenta.
 *
 * Por IP, sin contraseña (14-dic, Irving): la línea de Blaster es aparte, sale por la IP privada y el
 * NAT la lleva a la IP que reconoce el proveedor. En el paso 3
 * la línea debe estar SIN cuenta (si aún la tiene, no se aplicó); el paso 4 no exige registro y
 * dice la verdad: que el proveedor acepte la IP solo se confirma llamando (Sandbox). Ese paso queda
 * «sin probar» y no cuenta para «Lista para llamar».
 *
 * Sin escribir nada: solo consulta. No hace llamadas.
 */
class PruebaLineaCampanas
{
    /** Cuánto se espera la respuesta del proveedor al OPTIONS (segundos). */
    public const ESPERA_PING = 3.0;

    private AmiClient $ami;
    private Closure $resolver;
    private Closure $ping;
    private Closure $cuentas;

    /**
     * @param  Closure|null  $resolver  fn(string $host): string[]  IPs del host (pruebas)
     * @param  Closure|null  $ping      fn(string $host, string $ip, int $puerto): ?array{codigo:int, texto:string, ms:int}
     * @param  Closure|null  $cuentas   fn(): array<array{id:int, nombre:string, usuario:?string}>  troncales de registro de VoIP
     */
    public function __construct(?AmiClient $ami = null, ?Closure $resolver = null, ?Closure $ping = null, ?Closure $cuentas = null)
    {
        $this->ami      = $ami ?? app(AmiClient::class);
        $this->resolver = $resolver ?? Closure::fromCallable([self::class, 'resolverDns']);
        $this->ping     = $ping ?? Closure::fromCallable([self::class, 'pingSip']);
        $this->cuentas  = $cuentas ?? Closure::fromCallable([self::class, 'troncalesDeRegistro']);
    }

    /**
     * El servidor se escribe solo: nombre o IPv4, sin «sip:», puerto, espacios ni saltos de línea.
     * Va tal cual al contacto `sip:{host}:{puerto}` de Asterisk y al OPTIONS de la prueba.
     */
    public static function hostValido(string $host): bool
    {
        return \App\Modules\Core\Voice\TextoAsterisk::hostValido($host);   // una sola regla para todo VoIP
    }

    /** IPs del host (vacío si no existe). Una IP se devuelve tal cual. */
    public function ipsDe(string $host): array
    {
        $host = trim($host);
        if ($host === '') {
            return [];
        }
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }

        return array_values(array_unique(array_filter((array) ($this->resolver)($host))));
    }

    /**
     * @return array{ok: bool, registrado: bool, listo: bool, titulo: string, texto: string,
     *               pasos: array<int, array{clave: string, ok: ?bool, titulo: string, detalle: string}>, output: string}
     */
    public function probar(string $host, ?int $puerto, string $usuario, ?string $endpoint = null, bool $porIp = false): array
    {
        $host     = trim($host);
        $puerto   = $puerto ?: 5060;
        $usuario  = trim($usuario);
        $endpoint = $endpoint ?? (string) config('voip.trunk_endpoint_id', 'servnet');
        $tecnico  = [];

        // 1) El servidor existe.
        $ips = $this->ipsDe($host);
        $servidor = $ips
            ? self::paso('servidor', true, 'El servidor existe', filter_var($host, FILTER_VALIDATE_IP) ? "{$host} es una IP." : "{$host} existe.")
            : self::paso('servidor', false, 'El servidor no existe', $host === ''
                ? 'Falta el servidor del proveedor.'
                : "No se encuentra «{$host}» en internet (DNS). Revisa que esté completo; por ejemplo, que termine en .mx.");
        $tecnico[] = 'DNS:      ' . ($ips ? implode(', ', $ips) : 'sin respuesta');

        // 2) Servnet contesta (solo si el servidor existe).
        if ($ips) {
            $respuesta = ($this->ping)($host, $ips[0], $puerto);
            $contesta = $respuesta
                ? self::paso('contesta', true, 'El proveedor contesta', "Contestó en {$respuesta['ms']} ms.")
                : self::paso('contesta', false, 'El proveedor no contesta', "{$host}:{$puerto} no contestó en " . (int) self::ESPERA_PING . ' s. Revisa el servidor y el puerto (normalmente 5060), y que esta central tenga salida a internet.');
            $tecnico[] = 'OPTIONS:  ' . ($respuesta ? "{$respuesta['codigo']} {$respuesta['texto']} ({$respuesta['ms']} ms)" : 'sin respuesta');
        } else {
            $contesta = self::paso('contesta', null, 'El proveedor contesta', 'No se probó: primero corrige el servidor.');
        }

        // 3) Asterisk responde y tiene la línea completa: el endpoint y la cuenta con que llama.
        $sinCentral = null;
        $linea = null;   // usuario y contraseña con que llamará la línea, tal como los tiene Asterisk
        try {
            $salida = $this->ami->comando("pjsip show endpoint {$endpoint}");
            $cargada = (bool) preg_match('/^\s*Endpoint:\s+' . preg_quote($endpoint, '/') . '(\/|\s)/m', $salida);
            if (! $cargada) {
                $central = self::paso('central', false, 'Asterisk no tiene la línea', 'Asterisk no tiene cargada la línea de Campañas. Pulsa «Guardar y aplicar».');
                $tecnico[] = "Endpoint: {$endpoint} no está en Asterisk";
            } else {
                $authId = self::authDeLinea($salida);
                if ($porIp) {
                    // Por IP la línea va sin cuenta; si aún la tiene, no se aplicó lo guardado.
                    $tecnico[] = "Endpoint: {$endpoint} cargado · " . ($authId === null ? 'sin cuenta (por IP)' : "con la cuenta {$authId}");
                    $central = $authId === null
                        ? self::paso('central', true, 'Asterisk tiene la línea', 'La línea de Campañas está cargada en Asterisk, por IP (sin contraseña).')
                        : self::paso('central', false, 'La línea todavía lleva contraseña',
                            'Asterisk tiene la línea de Campañas con cuenta y contraseña, no por IP. Pulsa «Guardar y aplicar».');
                } else {
                    $auth = $authId !== null
                        ? self::leerAuth($this->ami->comando("pjsip show auth {$authId}"))
                        : ['usuario' => null, 'password' => null];
                    $tecnico[] = "Endpoint: {$endpoint} cargado · cuenta " . ($authId === null ? 'sin outbound_auth' : $authId . ($auth['usuario'] === null ? ' no está en Asterisk' : ' cargada'));

                    if ($auth['usuario'] === null) {
                        $central = self::paso('central', false, 'Asterisk no tiene la cuenta de la línea',
                            'Asterisk no tiene cargada la cuenta con que llama la línea de Campañas (casi siempre porque quedó sin contraseña). Escribe la contraseña y pulsa «Guardar y aplicar».');
                    } elseif ((string) $auth['password'] === '') {
                        $central = self::paso('central', false, 'La línea no tiene contraseña',
                            'La línea de Campañas no tiene contraseña en Asterisk. Escribe la contraseña y pulsa «Guardar y aplicar».');
                    } elseif ($usuario !== '' && $auth['usuario'] !== $usuario) {
                        $central = self::paso('central', false, 'Asterisk tiene otra cuenta',
                            'Asterisk tiene en la línea de Campañas otra cuenta que la guardada aquí. Pulsa «Guardar y aplicar».');
                    } else {
                        $central = self::paso('central', true, 'Asterisk tiene la línea', 'La línea de Campañas y su cuenta están cargadas en Asterisk.');
                        $linea = $auth;
                    }
                }
            }
        } catch (\Throwable $e) {
            $sinCentral = $e->getMessage();
            $central = self::paso('central', false, 'Asterisk no responde', "No se pudo preguntar a Asterisk: {$sinCentral}");
            $tecnico[] = "Endpoint: sin respuesta de Asterisk ({$sinCentral})";
        }

        // 4) La cuenta está registrada con Servnet desde esta central. Si la línea está mal, se
        //    revisa igual el registro (sin comparar contraseña): así se ven los dos problemas.
        if ($porIp) {
            // Sin registro que revisar. Que Servnet acepte esta IP solo se sabe llamando: no se da por bueno.
            $cuenta = self::paso('cuenta', null, 'Entra por IP',
                'Sin contraseña ni registro: sale por la IP privada y el NAT la lleva a la IP que reconoce el proveedor. Que el proveedor la acepte solo se confirma llamando: haz una llamada de prueba en el Sandbox.');
            $tecnico[] = 'Registro: no aplica (por IP)';
        } elseif ($sinCentral !== null) {
            $cuenta = self::paso('cuenta', null, 'Cuenta registrada', 'No se probó: Asterisk no responde.');
        } elseif ($usuario === '') {
            $cuenta = self::paso('cuenta', false, 'Cuenta sin registrar', 'Falta el usuario de la cuenta.');
        } else {
            [$cuenta, $lineaRegistro] = $this->pasoCuenta($usuario, $linea['password'] ?? null);
            $tecnico[] = 'Registro: ' . $lineaRegistro;
        }

        $pasos = [$servidor, $contesta, $central, $cuenta];
        // Por IP el paso 4 no se puede probar sin llamar: cuentan los tres primeros.
        $falla = collect($porIp ? [$servidor, $contesta, $central] : $pasos)->first(fn ($p) => $p['ok'] !== true);
        $listo = $falla === null;

        return [
            'ok'         => true,
            'registrado' => $listo,   // nombre que ya usaba la pantalla
            'listo'      => $listo,
            'titulo'     => $listo ? ($porIp ? 'Lista para llamar por IP' : 'Lista para llamar') : 'No va a poder llamar',
            'texto'      => $listo
                ? ($porIp
                    ? 'El proveedor contesta y Asterisk tiene la línea, por IP. Confírmalo con una llamada de prueba en el Sandbox.'
                    : 'El proveedor contesta y tiene registrada esta cuenta desde esta central.')
                : $falla['detalle'],
            'pasos'      => $pasos,
            'output'     => implode("\n", $tecnico),
        ];
    }

    /**
     * La cuenta, contra lo que Asterisk tiene: sus registros (`pjsip show registrations`) y el
     * usuario y contraseña con que registra cada uno (`pjsip show auth`). Por la consola, que
     * contesta aunque la central esté saturada (3-dic). La base no sirve para comparar la
     * contraseña: en dev las de las troncales están cifradas con otra llave.
     * `$secret` es la contraseña con que llama la línea según Asterisk; null = no se compara.
     *
     * @return array{0: array, 1: string}  paso + línea técnica
     */
    private function pasoCuenta(string $usuario, ?string $secret): array
    {
        try {
            $registros = self::leerRegistros($this->ami->comando('pjsip show registrations'));
            foreach ($registros as $id => $r) {
                $registros[$id] += self::leerAuth($this->ami->comando("pjsip show auth {$r['auth']}"));
            }
        } catch (\Throwable $e) {
            return [self::paso('cuenta', false, 'Cuenta sin revisar', "No se pudo leer los registros de Asterisk: {$e->getMessage()}"), 'sin respuesta'];
        }

        $troncales = ($this->cuentas)();
        $nombreDe = function (string $registro) use ($troncales): string {
            foreach ($troncales as $t) {
                if ($registro === "trunk_reg_{$t['id']}") {
                    return $t['nombre'] ?: "#{$t['id']}";
                }
            }

            return $registro;
        };

        $conEsaCuenta = array_filter($registros, fn ($r) => ($r['usuario'] ?? null) === $usuario);
        if (! $conEsaCuenta) {
            // ¿Alguna troncal de VoIP la tiene pero Asterisk no la registra? (apagada o sin aplicar)
            foreach ($troncales as $t) {
                if (trim((string) ($t['usuario'] ?? '')) === $usuario) {
                    $nombre = $t['nombre'] ?: "#{$t['id']}";

                    return [self::paso('cuenta', false, 'Cuenta sin registrar',
                        "La troncal «{$nombre}» tiene esta cuenta, pero Asterisk no la tiene registrada: enciéndela o aplícala en VoIP → Troncales."), 'Asterisk no registra esta cuenta'];
                }
            }

            return [self::paso('cuenta', false, 'Cuenta sin registrar',
                'Asterisk no tiene registrada esta cuenta con el proveedor, y con usuario y contraseña solo deja llamar con una cuenta registrada desde esta central. '
                . 'Usa aquí la cuenta de una troncal registrada (VoIP → Troncales) o da de alta una troncal con esta cuenta. '
                . 'Si la línea no tiene contraseña (entra por la IP de esta central), elige «Por IP, sin contraseña».'), 'Asterisk no registra esta cuenta'];
        }

        // Si varios registros usan la cuenta, manda el que esté registrado.
        uasort($conEsaCuenta, fn ($a, $b) => ($b['estado'] === 'Registered') <=> ($a['estado'] === 'Registered'));
        $id = array_key_first($conEsaCuenta);
        $r = $conEsaCuenta[$id];
        $nombre = $nombreDe($id);
        $linea = "{$id} {$r['estado']}" . ($r['vence_en'] !== null ? " (exp. {$r['vence_en']}s)" : '');

        return match ($r['estado']) {
            // Sin contraseña a la vista (p. ej. md5_cred) no se puede comparar: no se da por mala.
            'Registered' => $secret !== null && ($r['password'] ?? '') !== '' && ! hash_equals($r['password'], $secret)
                ? [self::paso('cuenta', false, 'Otra contraseña',
                    "Asterisk registra esta cuenta (troncal «{$nombre}») con otra contraseña: el proveedor rechazaría las llamadas. Escribe aquí la misma contraseña."), $linea . ' · contraseña distinta']
                : [self::paso('cuenta', true, 'Cuenta registrada', "El proveedor tiene registrada esta cuenta (troncal «{$nombre}»)."), $linea],
            'Rejected', 'Stopped' => [self::paso('cuenta', false, 'El proveedor rechazó la cuenta',
                "El proveedor rechazó el registro de esta cuenta (troncal «{$nombre}»): revisa el usuario y la contraseña en VoIP → Troncales."), $linea],
            default => [self::paso('cuenta', false, 'Cuenta registrándose',
                "Asterisk está pidiendo el registro de esta cuenta (troncal «{$nombre}»). Prueba otra vez en un minuto."), $linea],
        };
    }

    /**
     * `pjsip show registrations` → [registro => [servidor, auth, estado, vence_en]].
     *
     * @return array<string, array{servidor: string, auth: string, estado: string, vence_en: ?int}>
     */
    public static function leerRegistros(string $salida): array
    {
        $registros = [];
        foreach (preg_split('/\r?\n/', $salida) as $linea) {
            if (preg_match('/^\s*(\S+?)\/(\S+)\s+(\S+)\s+(Registered|Unregistered|Rejected|Stopped)\b(?:\s+\(exp\.\s*(\d+)s\))?/', $linea, $m)) {
                $registros[$m[1]] = ['servidor' => $m[2], 'auth' => $m[3], 'estado' => $m[4], 'vence_en' => isset($m[5]) ? (int) $m[5] : null];
            }
        }

        return $registros;
    }

    /** `pjsip show endpoint` → la cuenta (outbound_auth) con que el endpoint llama; null si no tiene. */
    public static function authDeLinea(string $salida): ?string
    {
        if (! preg_match('/^[ \t]*outbound_auth[ \t]*:[ \t]*([^\s,]+)/m', $salida, $m)) {
            return null;
        }

        return $m[1];
    }

    /**
     * `pjsip show auth <id>` → usuario y contraseña con que Asterisk se registra.
     *
     * @return array{usuario: ?string, password: ?string}
     */
    public static function leerAuth(string $salida): array
    {
        $valor = fn (string $campo) => preg_match('/^\s*' . $campo . '\s*:[ \t]*(.*?)[ \t]*$/m', $salida, $m) ? $m[1] : null;

        return ['usuario' => $valor('username'), 'password' => $valor('password')];
    }

    private static function paso(string $clave, ?bool $ok, string $titulo, string $detalle): array
    {
        return ['clave' => $clave, 'ok' => $ok, 'titulo' => $titulo, 'detalle' => $detalle];
    }

    /** IPv4 del host por DNS (como VoiceGateway::resolveProviderIps). */
    public static function resolverDns(string $host): array
    {
        $ips = array_column(@dns_get_record($host, DNS_A) ?: [], 'ip');
        if (! $ips) {
            $ips = @gethostbynamel($host) ?: [];
        }

        return $ips;
    }

    /**
     * Un OPTIONS SIP por UDP; cualquier respuesta SIP («SIP/2.0 NNN») cuenta como que el
     * servidor contesta. Es lo mismo que Asterisk manda para vigilar una troncal.
     *
     * @return array{codigo: int, texto: string, ms: int}|null
     */
    public static function pingSip(string $host, string $ip, int $puerto): ?array
    {
        $destino = str_contains($ip, ':') ? "[{$ip}]" : $ip;   // IPv6 va entre corchetes
        $s = @stream_socket_client("udp://{$destino}:{$puerto}", $errno, $error, self::ESPERA_PING);
        if (! $s) {
            return null;
        }
        try {
            $local  = stream_socket_get_name($s, false) ?: '0.0.0.0:0';
            $callId = bin2hex(random_bytes(8)) . '@megaisp';
            $msg = "OPTIONS sip:{$host} SIP/2.0\r\n"
                . 'Via: SIP/2.0/UDP ' . $local . ';branch=z9hG4bK' . bin2hex(random_bytes(6)) . ";rport\r\n"
                . "Max-Forwards: 70\r\n"
                . "From: <sip:prueba@{$local}>;tag=" . bin2hex(random_bytes(4)) . "\r\n"
                . "To: <sip:{$host}>\r\n"
                . "Call-ID: {$callId}\r\n"
                . "CSeq: 1 OPTIONS\r\n"
                . "User-Agent: MegaISP\r\n"
                . "Content-Length: 0\r\n\r\n";

            $inicio = microtime(true);
            if (@fwrite($s, $msg) === false) {
                return null;
            }
            $limite = $inicio + self::ESPERA_PING;
            while (($falta = $limite - microtime(true)) > 0) {
                $leer = [$s];
                $nada = null;
                $otro = null;
                if (! @stream_select($leer, $nada, $otro, (int) $falta, (int) (fmod($falta, 1) * 1_000_000))) {
                    break;
                }
                $r = @fread($s, 8192);
                if (is_string($r) && str_contains($r, $callId) && preg_match('/^SIP\/2\.0 (\d{3}) ?([^\r\n]*)/', $r, $m)) {
                    return ['codigo' => (int) $m[1], 'texto' => $m[2], 'ms' => (int) round((microtime(true) - $inicio) * 1000)];
                }
            }

            return null;
        } finally {
            fclose($s);
        }
    }

    /** @return array<int, array{id: int, nombre: string, usuario: ?string}> */
    public static function troncalesDeRegistro(): array
    {
        if (! class_exists(Troncal::class)) {
            return [];
        }

        try {
            return Troncal::query()->where('tipo', 'registro')->get()
                ->map(fn (Troncal $t) => ['id' => (int) $t->id, 'nombre' => (string) $t->nombre, 'usuario' => $t->usuario])
                ->all();
        } catch (\Throwable) {
            return [];   // sin VoIP instalado: los mensajes usan el nombre del registro en Asterisk
        }
    }
}
