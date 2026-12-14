<?php

namespace App\Modules\Core\Voice;

/**
 * Cliente AMI (Asterisk Manager Interface) único y compartido.
 *
 * Socket crudo (fsockopen) — no hay librería AMI en el proyecto (ni pami ni
 * phpari). Login con el usuario del gateway (config voip.ami_*, por defecto
 * `megaisp`). Cada llamada a action()/send() abre, autentica, envía, lee y
 * cierra la conexión (stateless), igual que el patrón previo del que se
 * extrajo: AsteriskProvisioningService::amiSend.
 *
 * Este es el ÚNICO cliente AMI del sistema; VoIP/María y CobranzaBlaster
 * (vía VoiceGateway) deben hablar AMI por aquí, no por sockets propios.
 */
class AmiClient
{
    private string $host;
    private int $port;
    private string $user;
    private string $secret;

    /**
     * Revisión 2 del 12-dic: tope (s) para toda una acción mientras corre conEspera(); null = los plazos de siempre
     * (5 s conectar, 6 s el socket, 4 s cada bloque, 8 s una lista). $fin es el momento límite de la acción en curso.
     */
    private ?float $espera = null;
    private ?float $fin = null;

    public function __construct(?string $host = null, ?int $port = null, ?string $user = null, ?string $secret = null)
    {
        $this->host   = $host   ?? config('voip.ami_host', '127.0.0.1');
        $this->port   = $port   ?? (int) config('voip.ami_port', 5038);
        $this->user   = $user   ?? config('voip.ami_user', 'megaisp');
        $this->secret = $secret ?? config('voip.ami_pass', '');
    }

    /**
     * Envía una acción AMI ya formateada (headers + línea en blanco final) y
     * devuelve la respuesta cruda. Abre y cierra la conexión en cada llamada.
     *
     * @param string $action  "Action: ...\r\n...\r\n\r\n"
     * @param bool   $readAll true para EventList (lee hasta "EventList: Complete")
     */
    public function action(string $action, bool $readAll = false): string
    {
        $this->fin = $this->espera !== null ? microtime(true) + $this->espera : null;
        try {
            return $this->accion($action, $readAll);
        } finally {
            $this->fin = null;
        }
    }

    /**
     * Corre $que con un tope de $segundos para cada acción (conectar, entrar y leer la respuesta), y deja los
     * plazos de siempre al terminar (revisión 2 del 12-dic). Para quien solo necesita un dato de más de la central
     * (la ficha del teléfono a quien ya ve clientes): una central lenta no lo detiene.
     */
    public function conEspera(float $segundos, callable $que): mixed
    {
        $antes = $this->espera;
        $this->espera = $segundos;
        try {
            return $que($this);
        } finally {
            $this->espera = $antes;
        }
    }

    /** Segundos para el siguiente paso: los de siempre o, con conEspera(), lo que le queda a la acción. */
    private function plazo(float $normal): float
    {
        return $this->fin === null ? $normal : max(0.05, min($normal, $this->fin - microtime(true)));
    }

    private function plazoSocket($sock, float $normal): void
    {
        $t = $this->plazo($normal);
        stream_set_timeout($sock, (int) $t, (int) round(fmod($t, 1) * 1000000));
    }

    private function accion(string $action, bool $readAll): string
    {
        $sock = @fsockopen($this->host, $this->port, $errno, $errstr, $this->plazo(5));
        if (!$sock) {
            throw new \RuntimeException("AMI connect failed: [{$errno}] {$errstr}");
        }

        $this->plazoSocket($sock, 6);
        fgets($sock, 1024); // Banner de Asterisk

        // Events: off — la sesión solo recibe la respuesta a lo que pide. Sin esto, con la
        // central bajo ataque (miles de intentos de registro por minuto) los eventos
        // espontáneos llenan el socket y cada acción tardaba todo el plazo de lectura.
        fwrite($sock, "Action: Login\r\nUsername: {$this->user}\r\nSecret: {$this->secret}\r\nEvents: off\r\n\r\n");
        $loginResp = $this->readResponseBlock($sock);
        if (!str_contains($loginResp, 'Response: Success')) {
            @fclose($sock);
            throw new \RuntimeException("AMI login failed: {$loginResp}");
        }

        fwrite($sock, $action);
        // readAll (EventList) drena todo; caso simple: leer LA respuesta, saltando
        // eventos no solicitados (FullyBooted, etc.) que Asterisk inyecta con
        // privilegio 'system' antes del bloque "Response:".
        $response = $readAll ? $this->readUntilComplete($sock) : $this->readResponseBlock($sock);

        @fwrite($sock, "Action: Logoff\r\n\r\n");
        @fclose($sock);

        return $response;
    }

    /**
     * Salida de un comando de la consola de Asterisk (por AMI `Command`), sin encabezados.
     * La consola responde al instante aunque la central esté saturada; las acciones AMI
     * de lista (PJSIPShowRegistrationsOutbound…) pueden no responder en ese caso.
     */
    public function comando(string $comando): string
    {
        $crudo  = $this->send('Command', ['Command' => $comando]);
        $salida = [];
        foreach (preg_split('/\r?\n/', $crudo) as $linea) {
            if (str_starts_with($linea, 'Output: ')) {
                $salida[] = substr($linea, 8);
            }
        }

        return implode("\n", $salida);
    }

    /**
     * Recarga UN módulo de Asterisk y dice qué pasó: 'ok', 'ocupado' (hay otra recarga en
     * curso; Asterisk solo hace una a la vez) o 'error'. Si está ocupado reintenta unas
     * veces antes de rendirse.
     *
     * Por qué importa (2026-12-03): con un ataque SIP, una recarga completa de res_pjsip.so
     * tardó 9 minutos en dev y en ese tiempo Asterisk contestó «A reload is in progress» a
     * todas las demás; el código lo tomaba como hecho y la troncal nunca se cargaba.
     *
     * @return array{estado: string, mensaje: string}
     */
    public function recargar(string $modulo, int $intentos = 2, int $esperaMs = 1000): array
    {
        $mensaje = '';
        for ($i = 1; $i <= max(1, $intentos); $i++) {
            try {
                $crudo = $this->send('Reload', ['Module' => $modulo]);
            } catch (\Throwable $e) {
                return ['estado' => 'error', 'mensaje' => $e->getMessage()];
            }
            if (! str_contains($crudo, 'Response:')) {
                // Asterisk contesta el Reload hasta terminarlo. Sin respuesta en el tiempo del socket
                // la recarga sigue corriendo: con la central saturada, dar de alta un registro tardó
                // ~2 min en dev el 3-dic (quitarlo, 0.03 s). No es un error: se está aplicando.
                return ['estado' => 'aplicando', 'mensaje' => 'Asterisk recibió la recarga y la sigue aplicando'];
            }
            $mensaje = preg_match('/Message: (.*)/', $crudo, $m) ? trim($m[1]) : trim($crudo);
            if (str_contains($crudo, 'Response: Success')) {
                return ['estado' => 'ok', 'mensaje' => $mensaje];
            }
            if (! str_contains(strtolower($mensaje), 'reload is in progress')) {
                return ['estado' => 'error', 'mensaje' => $mensaje];
            }
            if ($i < $intentos) {
                usleep($esperaMs * 1000);
            }
        }

        return ['estado' => 'ocupado', 'mensaje' => $mensaje];
    }

    /**
     * Construye la acción a partir de nombre + params y la envía.
     *
     * @param array<string,scalar> $params
     */
    public function send(string $actionName, array $params = [], bool $readAll = false): string
    {
        $str = "Action: {$actionName}\r\n";
        foreach ($params as $k => $v) {
            $str .= "{$k}: {$v}\r\n";
        }
        $str .= "\r\n";

        return $this->action($str, $readAll);
    }

    /**
     * Lee bloques saltando eventos NO solicitados hasta el que trae "Response:"
     * (la respuesta real a la acción). Evita que un `Event: FullyBooted` u otro
     * evento espontáneo se confunda con la respuesta.
     */
    public function readResponseBlock($sock, int $maxBlocks = 8): string
    {
        $block = '';
        for ($i = 0; $i < $maxBlocks; $i++) {
            $block = $this->readBlock($sock);
            if ($block === '') {
                break;
            }
            if (str_contains($block, 'Response:')) {
                return $block;
            }
        }
        return $block;
    }

    /** Lee un único bloque (termina en línea en blanco \r\n\r\n). */
    public function readBlock($sock, int|float|null $timeout = null): string
    {
        $timeout = $this->plazo($timeout ?? 4);
        if ($this->fin !== null) {
            $this->plazoSocket($sock, 6);
        }
        $buf      = '';
        $deadline = microtime(true) + $timeout;
        while (microtime(true) < $deadline) {
            $line = @fgets($sock, 4096);
            if ($line === false) {
                break;
            }
            $buf .= $line;
            if (str_ends_with(rtrim($buf, "\n"), "\r\n\r\n") || str_ends_with($buf, "\r\n\r\n")) {
                break;
            }
        }
        return $buf;
    }

    /** Lee hasta "EventList: Complete" (para acciones tipo EventList). */
    public function readUntilComplete($sock, int|float|null $timeout = null): string
    {
        $timeout = $this->plazo($timeout ?? 8);
        if ($this->fin !== null) {
            $this->plazoSocket($sock, 6);
        }
        $buf      = '';
        $deadline = microtime(true) + $timeout;
        while (microtime(true) < $deadline) {
            $line = @fgets($sock, 4096);
            if ($line === false) {
                if (feof($sock)) {
                    break;
                }
                continue;
            }
            $buf .= $line;
            if (str_contains($buf, 'EventList: Complete')) {
                break;
            }
        }
        return $buf;
    }

    /**
     * Parsea una respuesta cruda AMI en bloques (array de arrays clave=>valor).
     *
     * @return array<int,array<string,string>>
     */
    public static function parseEvents(string $raw): array
    {
        $events = [];
        $block  = [];
        foreach (explode("\r\n", $raw) as $line) {
            if ($line === '') {
                if (!empty($block)) {
                    $events[] = $block;
                    $block    = [];
                }
            } elseif (str_contains($line, ': ')) {
                [$key, $val] = explode(': ', $line, 2);
                $block[$key] = $val;
            }
        }
        if (!empty($block)) {
            $events[] = $block;
        }
        return $events;
    }
}
