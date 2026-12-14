<?php

namespace App\Modules\Addons\CobranzaBlaster\Services;

use App\Modules\Addons\CobranzaBlaster\Models\VoipConfiguracion;
use Illuminate\Support\Facades\Log;

/**
 * Item #185: la unificación incremental (opción elegida por Irving) agregó
 * VoiceGateway::originate() (app/Modules/Core/Voice/VoiceGateway.php) como la
 * abstracción AMI compartida para originar llamadas. Esta clase NO se migró a
 * ella todavía a propósito: aquí usamos una conexión AMI PERSISTENTE reusada
 * por lote (BlastCampanaJob conecta una vez y origina N llamadas), mientras
 * VoiceGateway::originate() abre/cierra conexión por llamada (vía AmiClient,
 * stateless). Migrar este hot-path de cobranza en vivo a la abstracción
 * stateless es una fase separada que requiere validar contra la troncal real
 * antes de tocarlo.
 */
class AmiConnectionService
{
    protected string $host;
    protected int $port;
    protected string $username;
    protected string $secret;

    /** @var resource|false */
    protected $socket = false;

    /**
     * Segundos para conectar y para esperar cada respuesta. 12-dic: el cron le pregunta a la central con menos
     * (conEspera); marcar conserva estos 5 s.
     */
    protected float $espera = 5.0;

    public function __construct()
    {
        $this->host     = config('voip.ami_host');
        $this->port     = (int) config('voip.ami_port');
        $this->username = config('voip.ami_user');
        $this->secret   = (string) config('voip.ami_pass');

        // Item #280: un default vacío permitía intentar el login AMI sin secret.
        // Fallar ruidoso aquí en vez de dejar que connect() intente con Secret vacío.
        if ($this->secret === '') {
            Log::error('AMI_SECRET no está seteado; AmiConnectionService rehúsa conectar.');
            throw new \RuntimeException(
                'AMI_SECRET no está configurado en .env. Configúralo antes de usar el blaster de cobranza.'
            );
        }
    }

    /**
     * @param bool $eventos false = sesión solo para mandar acciones (el blaster): Asterisk
     *                      no le manda eventos y nada se cuela entre acción y respuesta.
     *                      El listener sí los quiere.
     */
    public function connect(bool $eventos = true): bool
    {
        $this->socket = @fsockopen($this->host, $this->port, $errno, $errstr, $this->espera);

        if (!$this->socket) {
            Log::error("AMI connect failed: [{$errno}] {$errstr}");
            return false;
        }

        stream_set_timeout($this->socket, (int) $this->espera, (int) round(fmod($this->espera, 1) * 1000000));

        // Leer banner de Asterisk
        fgets($this->socket, 1024);

        $loginId = 'login-' . getmypid() . '-' . time();
        $loginAction = "Action: Login\r\nUsername: {$this->username}\r\nSecret: {$this->secret}\r\n"
            . ($eventos ? '' : "Events: off\r\n")
            . "ActionID: {$loginId}\r\n\r\n";
        fwrite($this->socket, $loginAction);

        $response = $this->readResponse($loginId);

        if (!str_contains($response, 'Response: Success')) {
            Log::error('AMI login failed', ['response' => $response]);
            $this->disconnect();
            return false;
        }

        return true;
    }

    public function disconnect(): void
    {
        // is_resource: un socket ya cerrado sigue siendo «verdadero» y fwrite sobre él
        // lanza TypeError (no lo calla la @).
        if (is_resource($this->socket)) {
            @fwrite($this->socket, "Action: Logoff\r\n\r\n");
            @fclose($this->socket);
        }
        $this->socket = false;
    }

    public function isConnected(): bool
    {
        return is_resource($this->socket) && !feof($this->socket);
    }

    /**
     * Corre $que con otra espera para conectar y para cada respuesta, y deja la de antes al terminar (12-dic).
     * Para preguntarle a la central desde el cron: una central lenta no lo detiene. La espera queda en el
     * socket que se abra dentro: ciérralo dentro.
     *
     * @template T
     * @param callable(self): T $que
     * @return T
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

    /**
     * @param array<string, string> $variables más variables de canal (6-dic: las del conmutador de la
     *        campaña, ConmutadorCampana::paraLlamar). Nombre en MAYÚSCULAS, dígitos y guion bajo.
     */
    public function originate(string $telefono, string $audioPath, int $llamadaId, string $clienteNombre, ?string $channelId = null, array $variables = []): array
    {
        $actionId = 'blaster-' . $llamadaId . '-' . time();
        // ChannelId fija el Uniqueid del canal originado (Asterisk >= 12). Así
        // conocemos el uniqueid ANTES de marcar y podemos correlacionar cada
        // evento (Newstate/Hangup/DTMF) con la fila de cobranza_llamadas sin
        // depender del timing del evento OriginateResponse (que es asíncrono).
        // El blaster lo pasa ya guardado en la fila (25-nov).
        $channelId ??= 'cob-' . $llamadaId . '-' . time();
        // 12-dic: lo que se sepa de la orden aunque algo falle a medio camino (p. ej. escribir en la bitácora). Un
        // error después de escribirla no puede borrar que se escribió: la llamada pudo salir y quien marca no
        // debe volver a marcarle. «enviada» = false solo si seguro no se escribió nada.
        $enviada = false;
        $raw = '';
        $success = false;
        $channel = null;
        try {
            // C5: troncal unificada a PJSIP Realtime (identidad configurable, ver
            // config/voip.php), provisionada por VoiceGateway::configureTrunk. Antes:
            // SIP/servnet-trunk (chan_sip). Item #9990714: el endpoint id ya no viaja
            // hardcodeado aquí — el default vive únicamente en config/voip.php.
            // Siempre la troncal del módulo (Config. VoIP); las campañas ya no eligen otra
            // (pedido de Irving, 23-nov).
            [$host, $puerto] = $this->proveedor();
            $channel   = self::canal((string) config('voip.trunk_endpoint_id'), $telefono, $host, $puerto);

            // #277: sin CallerID configurado, resolveCallerId() ya no cae al placeholder
            // 'Meganet Telecomunicaciones <5551234567>'. Se ABORTA el originate (fallback duro,
            // aprobado por Irving) en vez de dejar salir un número placeholder a un cliente real.
            $callerId = $this->resolveCallerId();

            if ($callerId === null) {
                Log::error('AMI Originate abortado: VoipConfiguracion sin callerid_nombre/callerid_numero configurado; no se llama con un CallerID placeholder.', [
                    'llamada_id' => $llamadaId,
                ]);

                return [
                    'success'   => false,
                    'enviada'   => false,
                    'respondio' => false,
                    'actionid'  => $actionId,
                    'channel'   => $channel,
                    'uniqueid'  => $channelId,
                ];
            }

            $action = implode("\r\n", [
                'Action: Originate',
                'Channel: ' . $channel,
                'ChannelId: ' . $channelId,
                'Context: ' . config('voip.ami_context'),
                'Exten: s',
                'Priority: 1',
                'Timeout: 30000',
                'CallerID: ' . $callerId,
                ...self::lineasVariables([
                    'COBRANZA_LLAMADA_ID' => (string) $llamadaId,
                    'COBRANZA_NOMBRE'     => $clienteNombre,
                    'COBRANZA_AUDIO'      => $audioPath,
                    // El número del cliente (6-dic): al pasarlo a un grupo o extensión, el que contesta ve quién es.
                    'COBRANZA_TELEFONO'   => preg_replace('/\D/', '', $telefono),
                ] + $variables),
                'ActionID: ' . $actionId,
                'Async: true',
                '', '',
            ]);

            // 12-dic (auditoría, doble llamada): quien marca necesita saber si la orden llegó a la central.
            // «enviada» = se escribió completa (sin la línea en blanco final Asterisk no la ejecuta);
            // «respondio» = llegó su respuesta. Enviada y sin respuesta, la llamada pudo salir.
            $enviada = $this->escribir($action);
            $raw = $enviada ? $this->readResponse($actionId) : '';
            $parsed = $this->parseResponse($raw);

            $success = isset($parsed['Response']) && $parsed['Response'] === 'Success';

            if (!$success) {
                Log::warning('AMI Originate falló', ['llamada_id' => $llamadaId, 'enviada' => $enviada, 'response' => $parsed]);
            }

            return [
                'success'   => $success,
                'enviada'   => $enviada,
                'respondio' => $raw !== '',
                'actionid'  => $actionId,
                'channel'   => $channel,
                // Uniqueid determinista: el ChannelId que asignamos arriba.
                'uniqueid'  => $channelId,
            ];
        } catch (\Throwable $e) {
            return [
                'success'   => $success,
                'enviada'   => $enviada,
                'respondio' => $raw !== '',
                'error'     => $e->getMessage(),
                'actionid'  => $actionId,
                'channel'   => $channel,
                'uniqueid'  => $channelId,
            ];
        }
    }

    /**
     * Las líneas «Variable: NOMBRE=valor» de la orden (6-dic). La orden viaja como texto: un salto de
     * línea en un valor (p. ej. en el nombre de un cliente) escribiría otra línea de la orden, y Asterisk
     * separa las variables de una línea por comas, así que el valor no lleva ninguno de los dos. Tampoco
     * comillas, diagonal invertida, paréntesis, «|», «:» ni «?» (el plan de marcado los usa para separar).
     * Un nombre de variable que no es MAYÚSCULAS, dígitos y guion bajo no se manda. Pura: probada en tests/Unit.
     *
     * @param array<string, string> $variables
     * @return string[]
     */
    public static function lineasVariables(array $variables): array
    {
        $lineas = [];
        foreach ($variables as $nombre => $valor) {
            if (! preg_match('/^[A-Z][A-Z0-9_]*$/', (string) $nombre)) {
                continue;
            }
            $limpio = preg_replace('/[\r\n\x00]+/', ' ', (string) $valor);
            $limpio = trim((string) preg_replace('/[,"\\()|?]+/', ' ', $limpio));
            // Los «:» se quedan en las opciones del conmutador («grupo:3»); en el nombre del cliente no.
            if (! str_starts_with((string) $nombre, 'COB_OP_')) {
                $limpio = trim(str_replace(':', ' ', $limpio));
            }
            $lineas[] = 'Variable: ' . $nombre . '=' . preg_replace('/\s{2,}/', ' ', $limpio);
        }

        return $lineas;
    }

    /**
     * Lee callerid_nombre/callerid_numero de la VoipConfiguracion (BD, config única id=1, mismo
     * patrón que VoipConfiguracionController::first()). Si la config no existe o ambos campos
     * vienen vacíos, devuelve null (#277: sin fallback a placeholder; originate() aborta la
     * llamada en vez de identificarse con un número que no es real).
     */
    /**
     * Canal para marcar un número por la troncal (4-dic). Antes era «PJSIP/servnet/5512345678»:
     * en PJSIP lo que va tras la diagonal es una URI y Asterisk rechazaba TODAS las llamadas
     * («Could not create dialog to invalid URI»); con la central de prueba (canal Local) no se veía.
     * Igual que las salidas del plan de marcado (DialplanGeneratorService::contextoSalida): a la URI
     * del proveedor con la autenticación y el from_user del endpoint; sin host, al número@endpoint.
     * El teléfono va solo con dígitos: viaja dentro de la orden al AMI.
     */
    public static function canal(string $endpoint, string $telefono, ?string $host = null, ?int $puerto = null): string
    {
        $numero = preg_replace('/[^0-9+]/', '', $telefono);
        $host   = trim((string) $host);
        if ($host !== '' && preg_match('/^[A-Za-z0-9.\-]+$/', $host)) {
            return "PJSIP/{$endpoint}/sip:{$numero}@{$host}" . ($puerto ? ":{$puerto}" : '');
        }

        return "PJSIP/{$numero}@{$endpoint}";
    }

    /** Host y puerto del proveedor de la troncal del módulo (Config. VoIP). */
    private function proveedor(): array
    {
        try {
            $cfg = VoipConfiguracion::first();
        } catch (\Throwable $e) {
            return [null, null];
        }

        return [$cfg?->sip_host, $cfg?->sip_port ? (int) $cfg->sip_port : null];
    }

    private function resolveCallerId(): ?string
    {
        try {
            $cfg = VoipConfiguracion::first();
        } catch (\Throwable $e) {
            Log::warning('AMI resolveCallerId: no se pudo leer VoipConfiguracion', ['error' => $e->getMessage()]);
            $cfg = null;
        }

        // Limpio (11-dic): un salto de línea aquí metía otra acción en la conexión AMI.
        return \App\Modules\Core\Voice\TextoAsterisk::callerId($cfg->callerid_nombre ?? null, $cfg->callerid_numero ?? null);
    }

    /**
     * Los canales vivos en la central, solo lectura (12-dic): CoreShowChannels no cambia nada en
     * Asterisk. Cada canal con su Uniqueid, su Linkedid y su estado («Up» = contestado, «Ringing»…).
     * null si no se pudo preguntar (sin conexión, sin respuesta o la lista llegó cortada).
     *
     * @return array<int, array{uniqueid: string, linkedid: ?string, estado: string}>|null
     */
    public function canalesVivos(): ?array
    {
        if (!$this->isConnected()) {
            return null;
        }

        $actionId = $this->nuevoActionId('canales');
        $respuesta = $this->sendRaw("Action: CoreShowChannels\r\nActionID: {$actionId}\r\n\r\n");
        if (!preg_match('/^Response:\s*Success\s*$/mi', $respuesta)) {
            return null;
        }

        $canales = [];
        $limite = microtime(true) + $this->espera;
        while (microtime(true) < $limite) {
            $bloque = $this->leerBloque($limite);
            if ($bloque === null) {
                return null;   // se cerró o ya no llegó nada: la lista no está completa
            }
            $p = $this->parseResponse($bloque);
            if (($p['ActionID'] ?? null) !== $actionId) {
                continue;      // un evento de otra cosa
            }
            if (($p['Event'] ?? '') === 'CoreShowChannelsComplete') {
                return $canales;
            }
            if (($p['Event'] ?? '') === 'CoreShowChannel' && ($p['Uniqueid'] ?? '') !== '') {
                $canales[] = [
                    'uniqueid' => $p['Uniqueid'],
                    'linkedid' => $p['Linkedid'] ?? null,
                    'estado'   => $p['ChannelStateDesc'] ?? '',
                ];
            }
        }

        return null;
    }

    /** ActionID para una acción: único en esta conexión. */
    protected function nuevoActionId(string $prefijo): string
    {
        return $prefijo . '-' . getmypid() . '-' . time() . '-' . mt_rand(1000, 9999);
    }

    public function sendRaw(string $action): string
    {
        if (!$this->escribir($action)) {
            return '';
        }

        return $this->readResponse(preg_match('/^ActionID:\s*(\S+)/mi', $action, $m) ? $m[1] : null);
    }

    /**
     * Escribe la acción completa en la conexión (12-dic). false si no hay conexión o no se pudo escribir
     * toda (la conexión se cayó): Asterisk no ejecuta una acción sin su línea en blanco final. Antes un
     * tubo roto lanzaba un error y no se distinguía de una orden que sí salió.
     *
     * Si quedó a medias se cierra la conexión sin despedirse: lo siguiente que se escribiera completaría
     * esa orden cortada.
     */
    private function escribir(string $action): bool
    {
        if (!$this->isConnected()) {
            return false;
        }

        try {
            $escritos = fwrite($this->socket, $action);
        } catch (\Throwable $e) {
            Log::warning('AMI: no se pudo escribir en la conexión: ' . $e->getMessage());
            $escritos = false;
        }

        if ($escritos === strlen($action)) {
            return true;
        }
        @fclose($this->socket);
        $this->socket = false;

        return false;
    }

    /**
     * La respuesta a la acción que se mandó, no lo primero que llegue (25-nov). Antes se
     * leía un solo bloque: tras el login llega el evento FullyBooted y, en una sesión con
     * eventos, Newchannel y compañía, así que cada Originate leía lo de la acción anterior.
     * La mitad de las llamadas quedaban como fallidas mientras timbraban y se volvían a
     * marcar. Ahora se saltan los eventos y se espera la respuesta con el mismo ActionID.
     */
    private function readResponse(?string $actionId = null, ?float $segundos = null): string
    {
        $limite = microtime(true) + ($segundos ?? $this->espera);

        while (microtime(true) < $limite) {
            $bloque = $this->leerBloque($limite);
            if ($bloque === null) {
                break;
            }
            if (!preg_match('/^Response:/mi', $bloque)) {
                continue;   // un evento, no la respuesta
            }
            if ($actionId === null
                || preg_match('/^ActionID:\s*' . preg_quote($actionId, '/') . '\s*$/mi', $bloque)) {
                return $bloque;
            }
        }

        return '';
    }

    /** Un bloque AMI (líneas hasta la línea en blanco); null si el socket se cerró o no llegó nada. */
    private function leerBloque(float $limite): ?string
    {
        $bloque = '';

        while (microtime(true) < $limite) {
            $linea = fgets($this->socket, 8192);
            if ($linea === false) {
                return $bloque === '' ? null : $bloque;
            }
            if ($linea === "\r\n" || $linea === "\n") {
                if ($bloque === '') {
                    continue;
                }

                return $bloque;
            }
            $bloque .= $linea;
        }

        return $bloque === '' ? null : $bloque;
    }

    private function parseResponse(string $raw): array
    {
        $result = [];
        foreach (explode("\n", $raw) as $line) {
            $line = trim($line);
            if (str_contains($line, ': ')) {
                [$key, $value] = explode(': ', $line, 2);
                $result[trim($key)] = trim($value);
            }
        }
        return $result;
    }

    /**
     * Lee un único bloque (evento o respuesta) del stream AMI.
     *
     * Devuelve el bloque parseado como array asociativo, o null si no llegó
     * nada dentro de $timeoutSeconds (para que el daemon pueda revisar señales
     * o reconectar). Pensado para el listener persistente cobranza:ami-listener.
     */
    public function readEvent(int $timeoutSeconds = 1): ?array
    {
        if (!$this->isConnected()) {
            return null;
        }

        // Esperar actividad sin bloquear indefinidamente.
        $read   = [$this->socket];
        $write  = $except = [];
        $ready  = @stream_select($read, $write, $except, $timeoutSeconds);

        if ($ready === false || $ready === 0) {
            return null;
        }

        $raw   = '';
        $first = true;

        // Cada mensaje AMI termina en una línea en blanco (\r\n).
        while (($line = fgets($this->socket, 4096)) !== false) {
            if ($line === "\r\n" || $line === "\n") {
                break;
            }
            $raw .= $line;
            // Tras la primera línea ya hay datos; si el socket se vacía paramos.
            $first = false;
        }

        if ($raw === '' && $first) {
            return null;
        }

        return $this->parseResponse($raw);
    }
}
