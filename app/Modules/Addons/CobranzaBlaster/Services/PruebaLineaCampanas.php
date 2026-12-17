<?php

namespace App\Modules\Addons\CobranzaBlaster\Services;

use App\Modules\Addons\CobranzaBlaster\Services\Sip\IntentoLlamada;
use App\Modules\Core\Voice\AmiClient;
use App\Modules\Core\Voice\TextoAsterisk;
use Closure;

/**
 * «Probar conexión» de la línea de Blaster (Config. VoIP), con datos reales (11-dic).
 *
 * Antes la prueba tomaba el estado del endpoint en ARI. La línea de Blaster no se registra
 * y Asterisk nunca la vigila (su contacto queda «NonQual», porque se cargó sin recargar
 * res_pjsip), así que ARI la daba «online» siempre: con cualquier servidor, usuario o
 * contraseña, y en dev con un servidor que no existe en DNS.
 *
 * Revisa, en orden, lo que de verdad hace falta para que una campaña llame:
 *  1. servidor — el nombre del servidor existe (DNS) o es una IP;
 *  2. contesta — el proveedor contesta un OPTIONS SIP desde esta central;
 *  3. central  — Asterisk responde y tiene la línea COMPLETA: con usuario y contraseña, el
 *                endpoint y la cuenta con que llama (`pjsip show endpoint` → outbound_auth →
 *                `pjsip show auth`), la misma guardada aquí y con contraseña (una cuenta sin
 *                contraseña Asterisk ni la carga: dev, 11-dic); por IP, el endpoint SIN cuenta;
 *  4. entra    — el proveedor ACEPTA la línea: un intento de llamada de verdad a un número que
 *                no existe (Sip\IntentoLlamada), con la contraseña si la pide. Dice si la aceptó
 *                o la rechazó, y desde qué IP la ve.
 *
 * 14-dic (Irving): la línea de Blaster es aparte y no depende en nada de VoIP. Antes el paso 4
 * buscaba la cuenta registrada en una troncal de VoIP y mandaba a VoIP → Troncales; eso se quitó.
 * Y el OPTIONS solo no basta: el proveedor lo contesta aunque rechace cada llamada (prod, 14-dic:
 * «Lista para llamar por IP» y cada llamada con «401 Unauthorized»).
 *
 * No escribe nada. El único contacto con el proveedor es el intento al número de ceros, que se
 * corta en cuanto contesta: no suena ningún teléfono.
 */
class PruebaLineaCampanas
{
    /** Cuánto se espera la respuesta del proveedor al OPTIONS (segundos). */
    public const ESPERA_PING = 3.0;

    private AmiClient $ami;
    private Closure $resolver;
    private Closure $ping;
    private Closure $intento;
    private Closure $cuenta;

    /**
     * @param  Closure|null  $resolver  fn(string $host): string[]  IPs del host (pruebas)
     * @param  Closure|null  $ping      fn(string $host, string $ip, int $puerto, ?string $origen): ?array{codigo:int, texto:string, ms:int}
     * @param  Closure|null  $intento   fn(string $host, string $ip, int $puerto, ?string $deUsuario, ?string $deDominio,
     *                                     ?string $usuario, ?string $clave, ?string $origen): array  el de Sip\IntentoLlamada::intentar
     * @param  Closure|null  $cuenta    fn(string $host, string $ip, int $puerto, string $usuario, string $clave, ?string $deDominio,
     *                                     ?string $origen): array  el de Sip\IntentoLlamada::validarCuenta
     */
    public function __construct(?AmiClient $ami = null, ?Closure $resolver = null, ?Closure $ping = null, ?Closure $intento = null, ?Closure $cuenta = null)
    {
        $this->ami      = $ami ?? app(AmiClient::class);
        $this->resolver = $resolver ?? Closure::fromCallable([self::class, 'resolverDns']);
        $this->ping     = $ping ?? Closure::fromCallable([self::class, 'pingSip']);
        $this->intento  = $intento ?? fn (...$datos) => (new IntentoLlamada())->intentar(...$datos);
        $this->cuenta   = $cuenta ?? fn (...$datos) => (new IntentoLlamada())->validarCuenta(...$datos);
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
     * $usuario y $clave: la cuenta guardada (con usuario y contraseña). $deUsuario y $deDominio: el
     * remitente con que llama la línea (From User o, si no hay, la cuenta; From Domain), como
     * VoiceGateway::configureTrunk.
     *
     * @return array{ok: bool, registrado: bool, listo: bool, sin_confirmar: bool, titulo: string, texto: string,
     *               pasos: array<int, array{clave: string, ok: ?bool, titulo: string, detalle: string}>, output: string}
     */
    public function probar(
        string $host, ?int $puerto, string $usuario, ?string $endpoint = null, bool $porIp = false,
        ?string $clave = null, ?string $deUsuario = null, ?string $deDominio = null, ?string $proxy = null,
        ?string $transporte = null,
    ): array {
        $host     = trim($host);
        $puerto   = $puerto ?: 5060;
        $usuario  = trim($usuario);
        $endpoint = $endpoint ?? (string) config('voip.trunk_endpoint_id', 'servnet');
        $tecnico  = [];

        // 17-dic: primero se le pregunta a Asterisk por la línea, para saber por qué IP sale (la de su
        // transporte, si escucha en una sola). Los pings al proveedor y al proxy salen de esa IP: con
        // la línea por la IP pública, el proveedor tiene que contestarle a esa, no a la privada.
        $salida = '';
        $errorAmi = null;
        $origen = null;  // la IP por la que sale Asterisk, si su transporte escucha en una sola
        try {
            $salida = $this->ami->comando("pjsip show endpoint {$endpoint}");
        } catch (\Throwable $e) {
            $errorAmi = $e;
        }
        $cargada = $errorAmi === null && (bool) preg_match('/^\s*Endpoint:\s+' . preg_quote($endpoint, '/') . '(\/|\s)/m', $salida);
        if ($cargada) {
            $origen = $this->origenDe($salida);
        }

        // 1) El servidor existe.
        $ips = $this->ipsDe($host);
        $servidor = $ips
            ? self::paso('servidor', true, 'El servidor existe', filter_var($host, FILTER_VALIDATE_IP) ? "{$host} es una IP." : "{$host} existe.")
            : self::paso('servidor', false, 'El servidor no existe', $host === ''
                ? 'Falta el servidor del proveedor.'
                : "No se encuentra «{$host}» en internet (DNS). Revisa que esté completo; por ejemplo, que termine en .mx.");
        $tecnico[] = 'DNS:      ' . ($ips ? implode(', ', $ips) : 'sin respuesta');

        // 2) El proveedor contesta (solo si el servidor existe).
        $respuesta = null;
        if ($ips) {
            $respuesta = ($this->ping)($host, $ips[0], $puerto, $origen);
            $contesta = $respuesta
                ? self::paso('contesta', true, 'El proveedor contesta', "Contestó en {$respuesta['ms']} ms.")
                : self::paso('contesta', false, 'El proveedor no contesta', "{$host}:{$puerto} no contestó en " . (int) self::ESPERA_PING . ' s. Revisa el servidor y el puerto (normalmente 5060), y que esta central tenga salida a internet.'
                    . ($origen !== null ? " La línea sale por la IP {$origen}: revisa que el proveedor la tenga autorizada." : ''));
            $tecnico[] = 'OPTIONS:  ' . ($respuesta ? "{$respuesta['codigo']} {$respuesta['texto']} ({$respuesta['ms']} ms)" : 'sin respuesta');
        } else {
            $contesta = self::paso('contesta', null, 'El proveedor contesta', 'No se probó: primero corrige el servidor.');
        }

        // 2b) 15-dic: el proxy de salida contesta (si la línea tiene uno). Servnet: el proxy solo deja
        //     pasar las IPs que tiene autorizadas; no pide contraseña (la pide el servidor de la cuenta).
        $pasoProxy = null;
        $proxyTexto = trim((string) $proxy);
        $proxyPartes = $proxyTexto !== '' ? TextoAsterisk::hostYPuerto($proxyTexto) : null;
        $proxyIps = $proxyPartes ? $this->ipsDe($proxyPartes[0]) : [];
        if ($proxyTexto !== '') {
            if ($proxyPartes === null) {
                $pasoProxy = self::paso('proxy', false, 'El proxy de salida no es válido',
                    "«{$proxyTexto}» no es un nombre o IP de servidor. Escribe solo el nombre del proxy o su IP, y si hace falta el puerto.");
            } elseif (! $proxyIps) {
                $pasoProxy = self::paso('proxy', false, 'El proxy de salida no existe',
                    "No se encuentra «{$proxyPartes[0]}» en internet (DNS). Revisa que esté completo.");
            } else {
                $alProxy = ($this->ping)($proxyPartes[0], $proxyIps[0], $proxyPartes[1], $origen);
                $pasoProxy = $alProxy
                    ? self::paso('proxy', true, 'El proxy de salida contesta', "{$proxyPartes[0]} contestó en {$alProxy['ms']} ms.")
                    : self::paso('proxy', false, 'El proxy de salida no contesta',
                        "{$proxyPartes[0]}:{$proxyPartes[1]} no contestó en " . (int) self::ESPERA_PING . ' s. Revisa el nombre y el puerto, y que el proveedor tenga autorizada la IP desde la que sales.');
                $tecnico[] = 'Proxy:    ' . implode(', ', $proxyIps) . ' · ' . ($alProxy ? "{$alProxy['codigo']} {$alProxy['texto']} ({$alProxy['ms']} ms)" : 'sin respuesta');
            }
        }

        // 3) Asterisk responde y tiene la línea completa: el endpoint y la cuenta con que llama.
        $linea = null;   // usuario y contraseña con que llamará la línea, tal como los tiene Asterisk
        try {
            if ($errorAmi !== null) {
                throw $errorAmi;
            }
            if (! $cargada) {
                $central = self::paso('central', false, 'Asterisk no tiene la línea', 'Asterisk no tiene cargada la línea de Blaster. Pulsa «Guardar y aplicar».');
                $tecnico[] = "Endpoint: {$endpoint} no está en Asterisk";
            } else {
                $authId = self::authDeLinea($salida);
                if ($porIp) {
                    // Por IP la línea va sin cuenta; si aún la tiene, no se aplicó lo guardado.
                    $tecnico[] = "Endpoint: {$endpoint} cargado · " . ($authId === null ? 'sin cuenta (por IP)' : "con la cuenta {$authId}");
                    $central = $authId === null
                        ? self::paso('central', true, 'Asterisk tiene la línea', 'La línea de Blaster está cargada en Asterisk, por IP (sin contraseña).')
                        : self::paso('central', false, 'La línea todavía lleva contraseña',
                            'Asterisk tiene la línea de Blaster con cuenta y contraseña, no por IP. Pulsa «Guardar y aplicar».');
                } else {
                    $auth = $authId !== null
                        ? self::leerAuth($this->ami->comando("pjsip show auth {$authId}"))
                        : ['usuario' => null, 'password' => null];
                    $tecnico[] = "Endpoint: {$endpoint} cargado · cuenta " . ($authId === null ? 'sin outbound_auth' : $authId . ($auth['usuario'] === null ? ' no está en Asterisk' : ' cargada'));

                    if ($auth['usuario'] === null) {
                        $central = self::paso('central', false, 'Asterisk no tiene la cuenta de la línea',
                            'Asterisk no tiene cargada la cuenta con que llama la línea de Blaster (casi siempre porque quedó sin contraseña). Escribe la contraseña y pulsa «Guardar y aplicar».');
                    } elseif ((string) $auth['password'] === '') {
                        $central = self::paso('central', false, 'La línea no tiene contraseña',
                            'La línea de Blaster no tiene contraseña en Asterisk. Escribe la contraseña y pulsa «Guardar y aplicar».');
                    } elseif ($usuario !== '' && $auth['usuario'] !== $usuario) {
                        $central = self::paso('central', false, 'Asterisk tiene otra cuenta',
                            'Asterisk tiene en la línea de Blaster otra cuenta que la guardada aquí. Pulsa «Guardar y aplicar».');
                    } else {
                        $central = self::paso('central', true, 'Asterisk tiene la línea', 'La línea de Blaster y su cuenta están cargadas en Asterisk.');
                        $linea = $auth;
                    }
                }
            }
            // 15-dic: el proxy de salida de Asterisk tiene que ser el de la pantalla.
            // Un proxy mal escrito ya lo dice su paso: aquí no se compara.
            if ($cargada && $central['ok'] === true && ($proxyTexto === '' || $proxyPartes !== null)) {
                $enAsterisk = self::proxyDeLinea($salida);
                $esperado = $proxyPartes ? strtolower("{$proxyPartes[0]}:{$proxyPartes[1]}") : null;
                $tecnico[] = 'Proxy en Asterisk: ' . ($enAsterisk ?? 'ninguno');
                if ($enAsterisk !== $esperado) {
                    $central = self::paso('central', false, $esperado === null ? 'Asterisk todavía manda por un proxy' : 'Asterisk no tiene el proxy de salida',
                        ($esperado === null
                            ? 'Asterisk manda las llamadas de Blaster por un proxy que ya no está en la pantalla.'
                            : 'Asterisk no manda las llamadas de Blaster por el proxy de salida de la pantalla.') . ' Pulsa «Guardar y aplicar».');
                }
            }
            // 17-dic: la línea tiene que salir por la IP elegida en la pantalla (su transporte).
            if ($cargada && $central['ok'] === true && $transporte !== null) {
                $enAsterisk = preg_match('/^\s*transport\s*:\s*(\S+)\s*$/mi', $salida, $t) ? $t[1] : null;
                $tecnico[] = 'Transporte: ' . ($enAsterisk ?? 'el general') . ($origen !== null ? " ({$origen})" : '');
                if (($enAsterisk ?? 'transport-udp') !== $transporte) {
                    // Si la central perdió su IP pública, «Guardar y aplicar» con ella no se puede: va a la privada.
                    $central = self::paso('central', false, 'Asterisk no sale por la IP elegida',
                        'La línea de Blaster no sale en Asterisk por la IP elegida en la pantalla. Pulsa «Guardar y aplicar».'
                        . ($transporte !== 'transport-udp' ? ' Si la pantalla dice que esta central ya no tiene IP pública, elige «IP privada».' : ''));
                } elseif ($transporte !== 'transport-udp' && $origen === null) {
                    // 17-dic (revisión): la IP pública tiene que estar levantada en Asterisk. Un transporte nuevo
                    // a veces solo se levanta al reiniciar Asterisk, y mientras tanto rechaza cada llamada
                    // («Unable to retrieve PJSIP transport») aunque el proveedor conteste.
                    $central = self::paso('central', false, 'Asterisk no tiene levantada la IP pública',
                        'La línea sale por la IP pública, pero Asterisk todavía no la tiene levantada (se levanta al reiniciar Asterisk): las llamadas fallarían. Mientras tanto elige «IP privada».');
                }
            }
        } catch (\Throwable $e) {
            $central = self::paso('central', false, 'Asterisk no responde', "No se pudo preguntar a Asterisk: {$e->getMessage()}");
            $tecnico[] = "Endpoint: sin respuesta de Asterisk ({$e->getMessage()})";
        }

        // 4) El proveedor acepta la línea. Sale aunque Asterisk esté mal (paso 3): así se ven los dos
        //    problemas.
        //    - Por IP: un intento de llamada sin contraseña a un número que no existe. Si no pide
        //      contraseña, reconoce la IP.
        //    - Con usuario y contraseña (15-dic, tras probar con una contraseña MALA a propósito): el
        //      intento no sirve, Servnet contesta 503 aunque la contraseña esté mal. Se valida con un
        //      REGISTER que no da de alta nada (Sip\IntentoLlamada::validarCuenta); si el proveedor no
        //      valida cuentas así, se cae al intento. Usa la cuenta de Asterisk si la tiene completa;
        //      si no, la guardada aquí.
        $visto = null;
        if (! $ips || ! $respuesta) {
            $entra = self::paso('entra', null, 'El proveedor acepta la línea', 'No se probó: primero el proveedor tiene que contestar.');
        } else {
            $cuentaUsuario = $linea['usuario'] ?? ($usuario !== '' ? $usuario : null);
            $cuentaClave = $linea['password'] ?? $clave;
            $tecnico[] = 'Sale por: ' . ($origen ?? 'la IP de la ruta (Asterisk escucha en todas)');
            try {
                $validada = null;
                if (! $porIp && (string) $cuentaUsuario !== '' && (string) $cuentaClave !== '') {
                    $validada = ($this->cuenta)($host, $ips[0], $puerto, (string) $cuentaUsuario, (string) $cuentaClave, $deDominio, $origen);
                    $visto = $validada['visto_desde'] ?? null;
                    $tecnico[] = 'Cuenta:   ' . implode(' · ', $validada['tecnico'] ?? []);
                }
                if ($validada !== null && ($validada['resultado'] ?? null) !== 'no_soporta') {
                    $entra = self::pasoCuenta($validada);
                } else {
                    // Con proxy de salida el intento va al proxy, dirigido al servidor (como Asterisk).
                    // La dirección de la llamada lleva el puerto al que se manda: con proxy y servidor
                    // en puertos distintos sería el del proxy (Servnet usa 5060 en los dos).
                    [$ipDestino, $puertoDestino] = $proxyPartes && $proxyIps ? [$proxyIps[0], $proxyPartes[1]] : [$ips[0], $puerto];
                    $intento = ($this->intento)($host, $ipDestino, $puertoDestino, $deUsuario ?: ($usuario !== '' ? $usuario : null), $deDominio,
                        $porIp ? null : $cuentaUsuario, $porIp ? null : $cuentaClave, $origen);
                    $visto ??= $intento['visto_desde'] ?? null;
                    $entra = self::pasoEntra($intento, $porIp, $proxyPartes !== null);
                    $tecnico[] = 'Intento:  ' . implode(' · ', $intento['tecnico'] ?? []);
                }
                $tecnico[] = 'Te ve en: ' . ($visto ?? 'no lo dijo');
            } catch (\Throwable $e) {
                $entra = self::paso('entra', false, 'No se pudo probar con el proveedor', "No se pudo hacer la prueba con el proveedor: {$e->getMessage()}");
                $tecnico[] = "Prueba:   falló ({$e->getMessage()})";
            }
        }

        $pasos = array_values(array_filter([$servidor, $contesta, $pasoProxy, $central, $entra]));
        $falla = collect($pasos)->first(fn ($p) => $p['ok'] === false);
        $duda  = collect($pasos)->first(fn ($p) => $p['ok'] === null);
        $listo = $falla === null && $duda === null;

        return [
            'ok'            => true,
            'registrado'    => $listo,   // nombre que ya usaba la pantalla
            'listo'         => $listo,
            'sin_confirmar' => $falla === null && $duda !== null,
            // 15-dic: «Conexión correcta» y no «Lista para llamar»: la prueba dice si el proveedor acepta la
            // línea; si la llamada llega al teléfono solo lo dice una llamada (con la cuenta aceptada,
            // Servnet contestaba 500 a una llamada real).
            'titulo'        => $listo ? 'Conexión correcta' : ($falla ? 'No va a poder llamar' : 'Sin confirmar'),
            'texto'         => $listo
                ? 'El proveedor acepta ' . ($porIp ? 'la IP, sin contraseña' : 'el usuario y la contraseña') . ($visto ? " (te ve desde la IP {$visto})" : '')
                    . ($proxyPartes ? ' y el proxy de salida contesta' : '')
                    . '. Que las llamadas lleguen a los teléfonos se confirma con una llamada de prueba en el Sandbox.'
                : ($falla ?? $duda)['detalle'],
            'pasos'         => $pasos,
            'output'        => implode("\n", $tecnico),
        ];
    }

    /** El paso 4 con usuario y contraseña, a partir de la validación de la cuenta (Sip\IntentoLlamada::validarCuenta). */
    private static function pasoCuenta(array $v): array
    {
        $codigo = $v['codigo'] ?? null;
        $dijo   = $codigo !== null ? trim("{$codigo} " . ($v['texto'] ?? '')) : '';
        $desde  = ! empty($v['visto_desde']) ? " (te ve desde la IP {$v['visto_desde']})" : '';

        return match ($v['resultado'] ?? null) {
            'aceptada' => self::paso('entra', true, 'El proveedor acepta el usuario y la contraseña',
                "Se le pidió al proveedor validar la cuenta, sin dar de alta nada, y la aceptó (contestó «{$dijo}»){$desde}."),
            'rechazada' => match (true) {
                ! empty($v['motivo'])               => self::paso('entra', false, 'No se pudo contestar al proveedor', $v['motivo']),
                $codigo === 401 || $codigo === 407 => self::paso('entra', false, 'El proveedor rechazó la cuenta',
                    "Se le pidió al proveedor validar el usuario y la contraseña y los rechazó (los volvió a pedir: «{$dijo}»){$desde}. Revisa el usuario y la contraseña."),
                default => self::paso('entra', false, 'El proveedor rechazó la cuenta',
                    "Se le pidió al proveedor validar la cuenta y contestó «{$dijo}»{$desde}: no deja usarla. Revisa con el proveedor que la cuenta esté activa."),
            },
            default => self::paso('entra', false, 'El proveedor no contestó',
                'El proveedor contesta las consultas, pero no contestó la validación de la cuenta en ' . (int) IntentoLlamada::ESPERA . ' s.'),
        };
    }

    /** El paso 4 a partir de lo que contestó el proveedor al intento (Sip\IntentoLlamada). */
    private static function pasoEntra(array $intento, bool $porIp, bool $conProxy = false): array
    {
        $codigo = $intento['codigo'] ?? null;
        $dijo   = $codigo !== null ? trim("{$codigo} " . ($intento['texto'] ?? '')) : '';
        $visto  = $intento['visto_desde'] ?? null;
        $desde  = $visto ? " (te ve desde la IP {$visto})" : '';
        $conCuenta = (bool) ($intento['con_cuenta'] ?? false);

        switch ($intento['resultado'] ?? null) {
            case 'aceptada':
            case 'no_paso':
            case 'sin_confirmar':
                if ($porIp) {
                    // No pidió contraseña: reconoce la IP. Lo que conteste al número de ceros no dice más
                    // (Servnet contesta 5xx a ese número aun con una cuenta buena).
                    return self::paso('entra', true, 'El proveedor reconoce la IP',
                        "Hizo un intento de llamada sin contraseña a un número que no existe y el proveedor no pidió contraseña{$desde}: reconoce la IP. "
                        . ($codigo !== null && $codigo < 300 ? "Contestó «{$dijo}» y se cortó en ese momento." : "Al número de prueba contestó «{$dijo}»."));
                }
                // Con la cuenta: aquí se llega solo si el proveedor no valida cuentas sin llamar, o si la
                // línea no tiene contraseña que usar.
                $con = $conCuenta ? 'con el usuario y la contraseña' : 'y el proveedor no pidió contraseña';
                if (($intento['resultado'] ?? null) === 'aceptada') {
                    return self::paso('entra', true, 'El proveedor acepta la línea',
                        "Hizo un intento de llamada a un número que no existe {$con}{$desde}, y el proveedor "
                        . ($codigo !== null && $codigo < 300 ? "empezó a enrutarla (contestó «{$dijo}»; se cortó en ese momento)." : 'buscó el número (contestó «' . $dijo . '»)' . ($conCuenta ? ': aceptó la cuenta.' : '.')));
                }

                return self::paso('entra', null, 'Sin confirmar',
                    "Hizo un intento de llamada a un número que no existe {$con}{$desde}, y el proveedor contestó «{$dijo}», que no dice si acepta la línea"
                    . ($conCuenta ? ' (y no deja comprobar la contraseña sin llamar)' : '') . '. Confírmalo con una llamada de prueba en el Sandbox.');

            case 'rechazada':
                if (! empty($intento['motivo'])) {
                    return self::paso('entra', false, 'No se pudo contestar al proveedor', $intento['motivo']);
                }
                if ($codigo === 401 || $codigo === 407) {
                    return match (true) {
                        $conCuenta => self::paso('entra', false, 'El proveedor rechazó la cuenta',
                            "Hizo un intento de llamada con el usuario y la contraseña, y el proveedor los rechazó (los volvió a pedir: «{$dijo}»). Revisa el usuario y la contraseña."),
                        // 15-dic (Servnet): el proxy de salida no autentica; la contraseña la pide el
                        // servidor de la cuenta, también para las llamadas que pasan por el proxy.
                        $porIp && $conProxy => self::paso('entra', false, 'El proveedor pide la contraseña',
                            "Hizo un intento de llamada por el proxy de salida y el proveedor pidió usuario y contraseña (contestó «{$dijo}»){$desde}. "
                            . 'El proxy no autentica: la contraseña la pide el servidor de la cuenta. Elige «Con usuario y contraseña» y escribe la cuenta de la troncal.'),
                        $porIp => self::paso('entra', false, 'El proveedor no reconoce la IP',
                            "Hizo un intento de llamada y el proveedor pidió usuario y contraseña (contestó «{$dijo}»): no tiene autorizada la IP desde la que salen las llamadas{$desde}. "
                            . 'Pide al proveedor que autorice esa IP para la cuenta.'),
                        default => self::paso('entra', false, 'Falta la contraseña',
                            "El proveedor pidió usuario y contraseña (contestó «{$dijo}») y la línea no tiene una contraseña que se pueda usar. Escríbela y pulsa «Guardar y aplicar»."),
                    };
                }
                if ($codigo === 402) {
                    return self::paso('entra', false, 'El proveedor no deja llamar',
                        "Hizo un intento de llamada y el proveedor contestó «{$dijo}»: la cuenta no tiene saldo o crédito.");
                }

                return self::paso('entra', false, 'El proveedor rechazó la llamada',
                    "Hizo un intento de llamada y el proveedor la prohibió (contestó «{$dijo}»)"
                    . ($conCuenta ? ' con el usuario y la contraseña: revisa que la cuenta pueda hacer llamadas.' : ": no reconoce la IP{$desde} o la cuenta no puede llamar."));

            default:   // sin_respuesta
                return self::paso('entra', false, 'El proveedor no contestó el intento',
                    'El proveedor contesta las consultas, pero no contestó el intento de llamada en ' . (int) IntentoLlamada::ESPERA . ' s: '
                    . 'las llamadas no van a salir. Puede que no reconozca la IP o que algo en la red lo bloquee.');
        }
    }

    /**
     * La IP local por la que sale la línea: la del transporte del endpoint (`pjsip show transport`).
     * null si escucha en todas (0.0.0.0 / ::), así el intento sale por la ruta, igual que Asterisk.
     * Sin esto, con ASTERISK_BIND_SIP en una IP, el intento saldría por otra y la regla de NAT de
     * la línea no le aplicaría igual.
     */
    private function origenDe(string $endpoint): ?string
    {
        if (! preg_match('/^\s*transport\s*:\s*(\S+)\s*$/mi', $endpoint, $t) || ! preg_match('/^[A-Za-z0-9_.-]+$/', $t[1])) {
            return null;
        }
        try {
            $salida = $this->ami->comando("pjsip show transport {$t[1]}");
        } catch (\Throwable) {
            return null;
        }
        if (! preg_match('/^\s*bind\s*:\s*(\S+)\s*$/mi', $salida, $b)) {
            return null;
        }
        $ip = preg_match('/^\[([^\]]+)\](?::\d+)?$/', $b[1], $v6) ? $v6[1] : preg_replace('/:\d+$/', '', $b[1]);

        return filter_var($ip, FILTER_VALIDATE_IP) && ! in_array($ip, ['0.0.0.0', '::'], true) ? $ip : null;
    }

    /** `pjsip show endpoint` → el proxy de salida como «servidor:puerto» en minúsculas; null si no tiene. */
    public static function proxyDeLinea(string $salida): ?string
    {
        if (! preg_match('/^[ \t]*outbound_proxy[ \t]*:[ \t]*<?sips?:([^\s;>]+)/mi', $salida, $m)) {
            return null;
        }
        $partes = TextoAsterisk::hostYPuerto($m[1]);

        return $partes ? strtolower("{$partes[0]}:{$partes[1]}") : strtolower($m[1]);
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
    public static function pingSip(string $host, string $ip, int $puerto, ?string $origen = null): ?array
    {
        $destino = str_contains($ip, ':') ? "[{$ip}]" : $ip;   // IPv6 va entre corchetes
        // 17-dic: desde la IP por la que sale la línea (la de su transporte), como CanalUdp.
        $contexto = stream_context_create($origen !== null ? ['socket' => ['bindto' => (str_contains($origen, ':') ? "[{$origen}]" : $origen) . ':0']] : []);
        $s = @stream_socket_client("udp://{$destino}:{$puerto}", $errno, $error, self::ESPERA_PING, STREAM_CLIENT_CONNECT, $contexto);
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
}
