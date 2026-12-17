<?php

namespace App\Modules\Addons\CobranzaBlaster\Services\Sip;

use App\Modules\Core\Voice\TextoAsterisk;
use Closure;

/**
 * El intento de llamada de «Probar conexión» de la línea de Blaster (14-dic, pedido de Irving:
 * «que intente autenticarse y enlazar y compruebe que la conexión fue correcta y no hubo rechazo»).
 *
 * El OPTIONS de antes no decía nada: el proveedor lo contesta sin revisar la IP ni la cuenta, y en
 * prod la prueba salía «Lista» mientras cada llamada recibía «401 Unauthorized».
 *
 * Ahora se le manda al proveedor un INVITE a un número que no existe (puros ceros), con el mismo
 * remitente con que llama la línea (la cuenta en el From, como VoiceGateway::configureTrunk). Si
 * pide usuario y contraseña (401/407) y la línea los tiene, se contestan con digest MD5: la
 * contraseña nunca viaja, solo el hash. Lo que conteste decide (ver clasificar()):
 *   - pide la cuenta otra vez, 402 o 403                → rechazada: no reconoce la línea;
 *   - el número no existe (404, 484, 604…), 18x o 2xx   → aceptada: dejó pasar la llamada;
 *   - un error del proveedor (5xx) o 6xx                → no pasó: aceptó la línea pero no deja llamar;
 *   - 3xx u otro 4xx (480, 488…)                        → sin confirmar;
 *   - nada en ESPERA segundos                           → sin respuesta.
 * 14-dic tarde: un «500 Service Unavailable» se tomaba como «solo falló el número». En dev, con la
 * cuenta, el proveedor contestaba eso al número de ceros y la llamada real a Diana falló igual, en
 * 0 s: un 5xx no dice nada del número, dice que el proveedor no deja pasar la llamada.
 * Se corta en cuanto se sabe: ACK a la respuesta final, CANCEL si empieza a sonar y ACK + BYE si
 * alguien contestara. No deja nada abierto.
 */
final class IntentoLlamada
{
    /** El número del intento: no existe en ningún lado, así que no suena nada. */
    public const NUMERO = '0000000000';

    /** Lo más que espera la respuesta del proveedor, con la contraseña incluida (segundos). */
    public const ESPERA = 8.0;

    /** Primera repetición del INVITE si no llega nada (RFC 3261, T1). */
    private const T1 = 0.5;

    /** Lo que espera la confirmación del corte después del CANCEL (segundos). */
    private const ESPERA_CORTE = 2.0;

    /** Respuestas que solo pueden venir de buscar el número: la línea ya pasó (no existe, incompleto…). */
    private const DEL_NUMERO = [404, 410, 484, 485, 604];

    /** Cabeceras SIP en forma corta (RFC 3261 §7.3.3). */
    private const CORTAS = ['i' => 'call-id', 'v' => 'via', 't' => 'to', 'f' => 'from', 'm' => 'contact', 'l' => 'content-length'];

    private Closure $abrir;

    private CanalSip $canal;
    private string $local = '';
    private string $ruri = '';
    private string $from = '';
    private string $to = '';
    private string $callId = '';
    private string $contacto = '';
    private string $sdp = '';
    private ?string $vistoDesde = null;
    /** @var string[] */
    private array $tecnico = [];
    /** @var array<int, array{rama: string, auth: ?array{0: string, 1: string}}> */
    private array $invites = [];

    /**
     * @param  Closure|null  $abrir   fn(string $ip, int $puerto, ?string $origen): CanalSip
     * @param  float         $espera  lo más que espera al proveedor (las pruebas lo acortan)
     */
    public function __construct(?Closure $abrir = null, private float $espera = self::ESPERA)
    {
        $this->abrir = $abrir ?? Closure::fromCallable([CanalUdp::class, 'abrir']);
    }

    /**
     * $origen: la IP local por la que sale Asterisk si su transporte escucha en una sola (null = la
     * de la ruta, como cuando escucha en todas).
     *
     * @return array{resultado: string, codigo: ?int, texto: ?string, con_cuenta: bool, visto_desde: ?string, motivo: ?string, tecnico: string[]}
     *         resultado: aceptada | rechazada | no_paso | sin_confirmar | sin_respuesta
     */
    public function intentar(string $host, string $ip, int $puerto, ?string $deUsuario, ?string $deDominio, ?string $usuario = null, ?string $clave = null, ?string $origen = null): array
    {
        $this->tecnico = [];
        $this->invites = [];
        $this->vistoDesde = null;

        // El servidor va en el INVITE: con algo que no es un nombre o una IP no se manda nada.
        if (! TextoAsterisk::hostValido($host) || ! filter_var($ip, FILTER_VALIDATE_IP) || $puerto < 1 || $puerto > 65535) {
            throw new \InvalidArgumentException("El servidor «{$host}» no es válido para una llamada.");
        }
        $this->canal = ($this->abrir)($ip, $puerto, $origen);
        try {
            $this->preparar($host, $puerto, $deUsuario, $deDominio);

            return $this->conversar($usuario, $clave);
        } finally {
            $this->canal->cerrar();
        }
    }

    /**
     * ¿El proveedor acepta el usuario y la contraseña? (15-dic-2026). El intento de
     * llamada no lo dice: Servnet contesta «503» después de la contraseña aunque esté MAL (probado
     * con una contraseña equivocada a propósito). Un REGISTER sí: con la buena contesta 200, con la
     * mala vuelve a pedirla.
     *
     * Va con «Expires: 0» y el Contact de este puerto de prueba: no da de alta nada ni le quita el
     * registro a nadie (solo pide borrar el de este Contact, que no existe). Nunca «Contact: *».
     * Ojo: el registrador de Servnet borra los registros que llegan desde la MISMA dirección (IP y
     * puerto), sin mirar el Contact. Por eso esto sale siempre de un puerto propio y nuevo: probado
     * el 15-dic con un registro hecho desde otro puerto, que se quedó.
     *
     * @return array{resultado: string, codigo: ?int, texto: ?string, visto_desde: ?string, motivo: ?string, tecnico: string[]}
     *         resultado: aceptada | rechazada | no_soporta | sin_respuesta
     *         no_soporta: el proveedor no valida cuentas así (404, 405, 501…, o acepta sin pedir la contraseña) o
     *         el usuario no cabe en una dirección SIP.
     */
    public function validarCuenta(string $host, string $ip, int $puerto, string $usuario, string $clave, ?string $deDominio = null, ?string $origen = null): array
    {
        $this->tecnico = [];
        $this->vistoDesde = null;
        if (! TextoAsterisk::hostValido($host) || ! filter_var($ip, FILTER_VALIDATE_IP) || $puerto < 1 || $puerto > 65535) {
            throw new \InvalidArgumentException("El servidor «{$host}» no es válido para una llamada.");
        }
        $aor = self::usuarioSip($usuario);
        if ($aor === null || $aor !== $usuario || $clave === '') {
            return ['resultado' => 'no_soporta', 'codigo' => null, 'texto' => null, 'visto_desde' => null,
                'motivo' => 'El usuario no cabe en una dirección SIP o falta la contraseña.', 'tecnico' => []];
        }

        $this->canal = ($this->abrir)($ip, $puerto, $origen);
        try {
            $this->local = $this->canal->local();
            $deDominio = trim((string) $deDominio);
            $dominio = $deDominio !== '' && TextoAsterisk::hostValido($deDominio) ? $deDominio : $host;
            $ruri = 'sip:' . $host . ($puerto !== 5060 ? ":{$puerto}" : '');
            $this->callId = bin2hex(random_bytes(10)) . '@megaisp';
            $this->from = "<sip:{$usuario}@{$dominio}>;tag=" . bin2hex(random_bytes(5));
            $comunes = ['To' => "<sip:{$usuario}@{$dominio}>", 'Contact' => "<sip:{$usuario}@{$this->local}>", 'Expires' => '0'];

            $cseq = 1;
            $conCuenta = false;
            $mensaje = $this->registro($ruri, $cseq, $comunes, null);
            $limite = microtime(true) + $this->espera;
            $intervalo = self::T1;
            $repetir = microtime(true) + $intervalo;

            while (($ahora = microtime(true)) < $limite) {
                $crudo = $this->canal->recibir(max(0.0, min($limite, $repetir) - $ahora));
                if ($crudo === null) {
                    // Sin respuesta final: se repite (UDP), también después de un «Trying» (no es INVITE).
                    if (($ahora = microtime(true)) >= $repetir && $ahora < $limite) {
                        $this->anotar('→ REGISTER (repetido)');
                        $this->canal->enviar($mensaje);
                        $intervalo = min($intervalo * 2, 4.0);
                        $repetir = $ahora + $intervalo;
                    }
                    continue;
                }
                $r = self::leer($crudo);
                if ($r === null || $r['call_id'] !== $this->callId || $r['metodo'] !== 'REGISTER' || $r['cseq'] !== $cseq) {
                    continue;
                }
                $this->vistoDesde ??= $r['recibido'];
                $this->anotar("← {$r['codigo']} {$r['texto']}");
                if ($r['codigo'] < 200) {
                    continue;
                }
                if ($r['codigo'] < 300) {
                    // Sin haber pedido la contraseña no dice nada de ella: que lo diga el intento de llamada.
                    return $conCuenta ? $this->resultadoCuenta('aceptada', $r)
                        : $this->resultadoCuenta('no_soporta', $r, 'El proveedor aceptó sin pedir la contraseña: así no se comprueba.');
                }
                if ($r['codigo'] === 401 || $r['codigo'] === 407) {
                    if ($conCuenta) {
                        return $this->resultadoCuenta('rechazada', $r);
                    }
                    $auth = self::digest($r, $usuario, $clave, $ruri, null, 'REGISTER');
                    if ($auth === null) {
                        return $this->resultadoCuenta('rechazada', $r,
                            'El proveedor pide la contraseña de una forma que esta prueba no sabe contestar (solo digest MD5).');
                    }
                    $conCuenta = true;
                    $mensaje = $this->registro($ruri, ++$cseq, $comunes, $auth);
                    $intervalo = self::T1;
                    $repetir = microtime(true) + $intervalo;
                    continue;
                }

                return $this->resultadoCuenta(in_array($r['codigo'], [402, 403], true) ? 'rechazada' : 'no_soporta', $r);
            }

            return $this->resultadoCuenta('sin_respuesta', null);
        } finally {
            $this->canal->cerrar();
        }
    }

    /** Arma y manda un REGISTER; devuelve el mensaje para repetirlo igual (misma rama). */
    private function registro(string $ruri, int $cseq, array $comunes, ?array $auth): string
    {
        $cabeceras = ['Via' => $this->via(self::rama()), 'Max-Forwards' => '70', 'From' => $this->from, 'To' => $comunes['To'],
            'Call-ID' => $this->callId, 'CSeq' => "{$cseq} REGISTER", 'Contact' => $comunes['Contact'], 'Expires' => $comunes['Expires']];
        if ($auth !== null) {
            $cabeceras[$auth[0]] = $auth[1];
        }
        $cabeceras['User-Agent'] = 'MegaISP';
        $mensaje = self::armar("REGISTER {$ruri} SIP/2.0", $cabeceras);
        $this->anotar('→ REGISTER ' . $ruri . ' (Expires: 0' . ($auth !== null ? ', con la cuenta' : '') . ')');
        $this->canal->enviar($mensaje);

        return $mensaje;
    }

    private function resultadoCuenta(string $resultado, ?array $r, ?string $motivo = null): array
    {
        return [
            'resultado'   => $resultado,
            'codigo'      => $r['codigo'] ?? null,
            'texto'       => $r['texto'] ?? null,
            'visto_desde' => $this->vistoDesde,
            'motivo'      => $motivo,
            'tecnico'     => $this->tecnico,
        ];
    }

    private function preparar(string $host, int $puerto, ?string $deUsuario, ?string $deDominio): void
    {
        $this->local = $this->canal->local();
        $ipLocal = substr($this->local, 0, (int) strrpos($this->local, ':')) ?: '0.0.0.0';
        // Sin cuenta Asterisk también sale como «asterisk» (default_from_user).
        $deUsuario = self::usuarioSip($deUsuario) ?? 'asterisk';
        $deDominio = trim((string) $deDominio);
        $deDominio = $deDominio !== '' && TextoAsterisk::hostValido($deDominio) ? $deDominio : $host;

        $this->ruri = 'sip:' . self::NUMERO . "@{$host}:{$puerto}";   // como el canal de Blaster (AmiConnectionService::canal)
        $this->from = "<sip:{$deUsuario}@{$deDominio}>;tag=" . bin2hex(random_bytes(5));
        $this->to = "<{$this->ruri}>";
        $this->callId = bin2hex(random_bytes(10)) . '@megaisp';
        $this->contacto = "<sip:{$deUsuario}@{$this->local}>";
        $sesion = (string) random_int(100000, 999999);
        $this->sdp = "v=0\r\no=MegaISP {$sesion} {$sesion} IN IP4 {$ipLocal}\r\ns=MegaISP\r\nc=IN IP4 {$ipLocal}\r\nt=0 0\r\n"
            . "m=audio 40000 RTP/AVP 0 8 101\r\na=rtpmap:0 PCMU/8000\r\na=rtpmap:8 PCMA/8000\r\n"
            . "a=rtpmap:101 telephone-event/8000\r\na=sendrecv\r\n";
    }

    private function conversar(?string $usuario, ?string $clave): array
    {
        $conCuenta = false;
        $cseq = 1;
        $this->mandarInvite($cseq, null);

        $limite = microtime(true) + $this->espera;
        $intervalo = self::T1;
        $repetir = microtime(true) + $intervalo;
        $provisional = false;

        while (($ahora = microtime(true)) < $limite) {
            $crudo = $this->canal->recibir(max(0.0, ($provisional ? $limite : min($limite, $repetir)) - $ahora));
            if ($crudo === null) {
                // Sin ninguna respuesta todavía: el INVITE pudo perderse (UDP). Se repite, como Asterisk.
                if (! $provisional && ($ahora = microtime(true)) >= $repetir && $ahora < $limite) {
                    $this->enviarInvite($cseq, true);
                    $intervalo = min($intervalo * 2, 4.0);
                    $repetir = $ahora + $intervalo;
                }
                continue;
            }

            $r = self::leer($crudo);
            if ($r === null || $r['call_id'] !== $this->callId || $r['metodo'] !== 'INVITE') {
                continue;
            }
            if ($r['cseq'] !== $cseq) {
                // La respuesta final de un intento anterior, repetida (el 401): se vuelve a confirmar.
                if ($r['codigo'] >= 300 && isset($this->invites[$r['cseq']])) {
                    $this->mandarAck($r);
                }
                continue;
            }
            $this->vistoDesde ??= $r['recibido'];
            $this->anotar("← {$r['codigo']} {$r['texto']}");

            if ($r['codigo'] < 200) {
                $provisional = true;
                if ($r['codigo'] === 100) {
                    continue;   // «Trying» lo manda el proxy antes de revisar nada
                }
                $this->cortar($cseq);   // empezó a sonar: ya aceptó la línea

                return $this->resultado('aceptada', $r, $conCuenta);
            }
            if ($r['codigo'] < 300) {
                $this->colgar($r);

                return $this->resultado('aceptada', $r, $conCuenta);
            }
            $this->mandarAck($r);

            if ($r['codigo'] === 401 || $r['codigo'] === 407) {
                if ($conCuenta || (string) $usuario === '' || (string) $clave === '') {
                    return $this->resultado('rechazada', $r, $conCuenta);
                }
                $auth = self::digest($r, (string) $usuario, (string) $clave, $this->ruri);
                if ($auth === null) {
                    return $this->resultado('rechazada', $r, false,
                        'El proveedor pide la contraseña de una forma que esta prueba no sabe contestar (solo digest MD5).');
                }
                $conCuenta = true;
                $provisional = false;
                $this->mandarInvite(++$cseq, $auth);
                $intervalo = self::T1;
                $repetir = microtime(true) + $intervalo;
                continue;
            }

            return $this->resultado(self::clasificar($r['codigo']), $r, $conCuenta);
        }

        if ($provisional) {
            $this->cortar($cseq);   // solo llegó «Trying»: no se deja el intento abierto
        }

        return $this->resultado('sin_respuesta', null, $conCuenta);
    }

    /**
     * Qué dice una respuesta final. El proveedor decide quién llama ANTES de buscar el número: o
     * pide la cuenta (401/407), o lo prohíbe (403), o no deja por saldo (402). Solo cuando ya buscó
     * el número contesta que no existe (404, 484, 604…): eso sí prueba que la llamada pasó. Un error
     * del proveedor (5xx) o un 6xx no es del número: no deja pasar la llamada (dev, 14-dic: con la
     * cuenta, «500 Service Unavailable» al número de ceros, y la llamada real falló igual en 0 s).
     * El resto (3xx, 480, 488…) no dice ni una cosa ni la otra.
     */
    public static function clasificar(int $codigo): string
    {
        return match (true) {
            in_array($codigo, [401, 402, 403, 407], true)  => 'rechazada',
            in_array($codigo, self::DEL_NUMERO, true)      => 'aceptada',
            $codigo >= 500                                 => 'no_paso',
            default                                        => 'sin_confirmar',
        };
    }

    private function mandarInvite(int $cseq, ?array $auth): void
    {
        $this->invites[$cseq] = ['rama' => self::rama(), 'auth' => $auth];
        $this->enviarInvite($cseq, false);
    }

    private function enviarInvite(int $cseq, bool $repetido): void
    {
        $i = $this->invites[$cseq];
        $cabeceras = [
            'Via'          => $this->via($i['rama']),
            'Max-Forwards' => '70',
            'From'         => $this->from,
            'To'           => $this->to,
            'Call-ID'      => $this->callId,
            'CSeq'         => "{$cseq} INVITE",
            'Contact'      => $this->contacto,
        ];
        if ($i['auth'] !== null) {
            $cabeceras[$i['auth'][0]] = $i['auth'][1];
        }
        $cabeceras += ['Allow' => 'INVITE, ACK, CANCEL, BYE, OPTIONS', 'User-Agent' => 'MegaISP', 'Content-Type' => 'application/sdp'];

        $this->anotar('→ INVITE ' . $this->ruri . ($i['auth'] !== null ? ' (con la cuenta)' : '') . ($repetido ? ' (repetido)' : ''));
        $this->canal->enviar(self::armar("INVITE {$this->ruri} SIP/2.0", $cabeceras, $this->sdp));
    }

    /** ACK de una respuesta final de error: misma rama que su INVITE (RFC 3261 §17.1.1.3). */
    private function mandarAck(array $r): void
    {
        $this->enviar("ACK {$this->ruri} SIP/2.0", [
            'Via'          => $this->via($this->invites[$r['cseq']]['rama']),
            'Max-Forwards' => '70',
            'From'         => $this->from,
            'To'           => $r['to'],
            'Call-ID'      => $this->callId,
            'CSeq'         => "{$r['cseq']} ACK",
        ]);
    }

    /** CANCEL del intento que empezó a sonar; se espera su 487 para confirmarlo. */
    private function cortar(int $cseq): void
    {
        $cancel = self::armar("CANCEL {$this->ruri} SIP/2.0", [
            'Via'          => $this->via($this->invites[$cseq]['rama']),
            'Max-Forwards' => '70',
            'From'         => $this->from,
            'To'           => $this->to,
            'Call-ID'      => $this->callId,
            'CSeq'         => "{$cseq} CANCEL",
            'User-Agent'   => 'MegaISP',
        ]);
        $this->anotar('→ CANCEL');
        $this->canal->enviar($cancel);

        $limite = microtime(true) + self::ESPERA_CORTE;
        $repetir = microtime(true) + self::T1;
        $confirmado = false;
        while (($ahora = microtime(true)) < $limite) {
            $crudo = $this->canal->recibir(max(0.0, ($confirmado ? $limite : min($limite, $repetir)) - $ahora));
            if ($crudo === null) {
                if (! $confirmado && microtime(true) >= $repetir) {
                    $this->canal->enviar($cancel);
                    $repetir = microtime(true) + self::T1;
                }
                continue;
            }
            $r = self::leer($crudo);
            if ($r === null || $r['call_id'] !== $this->callId || $r['cseq'] !== $cseq) {
                continue;
            }
            if ($r['metodo'] === 'CANCEL') {
                $confirmado = true;
                continue;
            }
            if ($r['metodo'] !== 'INVITE' || $r['codigo'] < 200) {
                continue;
            }
            $this->anotar("← {$r['codigo']} {$r['texto']}");
            if ($r['codigo'] < 300) {
                $this->colgar($r);   // contestó justo antes del corte
            } else {
                $this->mandarAck($r);
            }

            return;
        }
    }

    /** Alguien contestó (no debería: el número no existe). ACK y BYE en ese instante. */
    private function colgar(array $r): void
    {
        $destino = $r['contacto'] ?? $this->ruri;
        $ruta = $r['rutas'] ? ['Route' => implode(', ', array_reverse($r['rutas']))] : [];
        $comunes = ['Max-Forwards' => '70', 'From' => $this->from, 'To' => $r['to'], 'Call-ID' => $this->callId];

        $this->enviar("ACK {$destino} SIP/2.0", ['Via' => $this->via(self::rama())] + $ruta + $comunes + ['CSeq' => "{$r['cseq']} ACK"]);
        $this->enviar("BYE {$destino} SIP/2.0", ['Via' => $this->via(self::rama())] + $ruta + $comunes + ['CSeq' => ($r['cseq'] + 1) . ' BYE', 'User-Agent' => 'MegaISP']);
    }

    private function enviar(string $inicio, array $cabeceras): void
    {
        $this->anotar('→ ' . strtok($inicio, ' '));
        $this->canal->enviar(self::armar($inicio, $cabeceras));
    }

    private function via(string $rama): string
    {
        return "SIP/2.0/UDP {$this->local};branch={$rama};rport";
    }

    private function anotar(string $linea): void
    {
        $this->tecnico[] = $linea;
    }

    private function resultado(string $resultado, ?array $r, bool $conCuenta, ?string $motivo = null): array
    {
        return [
            'resultado'   => $resultado,
            'codigo'      => $r['codigo'] ?? null,
            'texto'       => $r['texto'] ?? null,
            'con_cuenta'  => $conCuenta,
            'visto_desde' => $this->vistoDesde,
            'motivo'      => $motivo,
            'tecnico'     => $this->tecnico,
        ];
    }

    private static function armar(string $inicio, array $cabeceras, string $cuerpo = ''): string
    {
        $texto = $inicio . "\r\n";
        foreach ($cabeceras as $nombre => $valor) {
            $texto .= "{$nombre}: {$valor}\r\n";
        }

        return $texto . 'Content-Length: ' . strlen($cuerpo) . "\r\n\r\n" . $cuerpo;
    }

    private static function rama(): string
    {
        return 'z9hG4bK' . bin2hex(random_bytes(8));
    }

    /** El usuario del From, con la misma regla que VoiceGateway: con @, # o espacios no va. */
    private static function usuarioSip(?string $usuario): ?string
    {
        $usuario = trim((string) $usuario);

        return $usuario !== '' && preg_match("/^[A-Za-z0-9\\-._~%!$&'()*+,;=:]+$/", $usuario) ? $usuario : null;
    }

    /**
     * Una respuesta SIP → lo que hace falta de ella. null si no es una respuesta.
     *
     * @return array{codigo: int, texto: string, call_id: string, cseq: int, metodo: string, to: string,
     *               recibido: ?string, rutas: string[], contacto: ?string, desafios: array<string, string[]>}|null
     */
    public static function leer(string $crudo): ?array
    {
        $cabeza = preg_split('/\r?\n\r?\n/', $crudo, 2)[0];
        $lineas = preg_split('/\r?\n/', $cabeza);
        if (! preg_match('/^SIP\/2\.0 (\d{3})(?: ([^\r\n]*))?$/', (string) array_shift($lineas), $m)) {
            return null;
        }

        $campos = [];
        foreach ($lineas as $linea) {
            if ($linea === '') {
                continue;
            }
            if (($linea[0] === ' ' || $linea[0] === "\t") && $campos) {
                $campos[count($campos) - 1][1] .= ' ' . trim($linea);   // cabecera partida en dos líneas
                continue;
            }
            $dos = strpos($linea, ':');
            if ($dos === false) {
                continue;
            }
            $nombre = strtolower(trim(substr($linea, 0, $dos)));
            $campos[] = [self::CORTAS[$nombre] ?? $nombre, trim(substr($linea, $dos + 1))];
        }
        $todos = fn (string $n) => array_values(array_map(fn ($c) => $c[1], array_filter($campos, fn ($c) => $c[0] === $n)));
        $uno = fn (string $n) => $todos($n)[0] ?? null;

        if (! preg_match('/^(\d+)\s+([A-Za-z]+)/', (string) $uno('cseq'), $cseq)) {
            return null;
        }
        $via = explode(',', (string) $uno('via'))[0];
        $recibido = preg_match('/;\s*received=([0-9A-Fa-f.:]+)/i', $via, $v) && filter_var($v[1], FILTER_VALIDATE_IP) ? $v[1] : null;

        $rutas = [];
        foreach ($todos('record-route') as $rr) {
            preg_match_all('/<[^>]*>[^,]*/', $rr, $partes);
            foreach ($partes[0] as $p) {
                $rutas[] = trim($p);
            }
        }
        $contacto = $uno('contact');
        $contacto = $contacto !== null && preg_match('/<([^>]+)>/', $contacto, $c) ? $c[1] : ($contacto !== null ? trim(explode(';', $contacto)[0]) : null);

        // El texto lo escribe el proveedor y se muestra en pantalla: sin caracteres de control y corto.
        $texto = mb_substr(trim((string) preg_replace('/[\x00-\x1F\x7F]/', '', $m[2] ?? '')), 0, 80);

        return [
            'codigo'   => (int) $m[1],
            'texto'    => $texto,
            'call_id'  => (string) $uno('call-id'),
            'cseq'     => (int) $cseq[1],
            'metodo'   => strtoupper($cseq[2]),
            'to'       => (string) $uno('to'),
            'recibido' => $recibido,
            'rutas'    => $rutas,
            'contacto' => $contacto !== '' ? $contacto : null,
            'desafios' => ['www-authenticate' => $todos('www-authenticate'), 'proxy-authenticate' => $todos('proxy-authenticate')],
        ];
    }

    /**
     * La cabecera con que se contesta el 401/407 (digest MD5, RFC 2617, con o sin qop=auth).
     * null si el proveedor pide otra cosa o si el usuario no cabe en la cabecera.
     *
     * @return array{0: string, 1: string}|null  [nombre de la cabecera, valor]
     */
    public static function digest(array $r, string $usuario, string $clave, string $uri, ?string $cnonce = null, string $metodo = 'INVITE'): ?array
    {
        if (preg_match('/["\\\\\x00-\x1F\x7F]/', $usuario)) {
            return null;
        }
        $proxy = $r['codigo'] === 407;

        foreach ($r['desafios'][$proxy ? 'proxy-authenticate' : 'www-authenticate'] ?? [] as $desafio) {
            if (! preg_match('/^\s*Digest\s+(.*)$/is', $desafio, $m)) {
                continue;
            }
            preg_match_all('/([A-Za-z0-9_-]+)\s*=\s*(?:"([^"]*)"|([^\s,]+))/', $m[1], $pares, PREG_SET_ORDER);
            $p = [];
            foreach ($pares as $par) {
                $p[strtolower($par[1])] = ($par[3] ?? '') !== '' ? $par[3] : $par[2];
            }
            if (strtoupper($p['algorithm'] ?? 'MD5') !== 'MD5' || ! isset($p['realm'], $p['nonce'])) {
                continue;
            }

            $ha1 = md5("{$usuario}:{$p['realm']}:{$clave}");
            $ha2 = md5("{$metodo}:{$uri}");
            $partes = ["username=\"{$usuario}\"", "realm=\"{$p['realm']}\"", "nonce=\"{$p['nonce']}\"", "uri=\"{$uri}\""];
            if (in_array('auth', array_map('trim', explode(',', strtolower($p['qop'] ?? ''))), true)) {
                $cnonce ??= bin2hex(random_bytes(8));
                $partes[] = 'response="' . md5("{$ha1}:{$p['nonce']}:00000001:{$cnonce}:auth:{$ha2}") . '"';
                $partes[] = 'algorithm=MD5';
                $partes[] = "cnonce=\"{$cnonce}\"";
                $partes[] = 'qop=auth';
                $partes[] = 'nc=00000001';
            } else {
                $partes[] = 'response="' . md5("{$ha1}:{$p['nonce']}:{$ha2}") . '"';
                $partes[] = 'algorithm=MD5';
            }
            if (isset($p['opaque'])) {
                $partes[] = "opaque=\"{$p['opaque']}\"";
            }

            return [$proxy ? 'Proxy-Authorization' : 'Authorization', 'Digest ' . implode(', ', $partes)];
        }

        return null;
    }
}
