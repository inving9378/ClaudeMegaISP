<?php

namespace App\Modules\Addons\VoIP\Console;

use App\Modules\Addons\VoIP\Models\IaBotConfig;
use App\Modules\Addons\VoIP\Models\IaBotConversation;
use App\Modules\Addons\VoIP\Services\IABotCustomerService;
use App\Modules\Addons\VoIP\Services\Voz\AudioSocketServer;
use App\Modules\Addons\VoIP\Services\Voz\ConversacionBotService;
use App\Modules\Addons\VoIP\Services\Voz\ErrorSinDatos;
use App\Modules\Addons\VoIP\Services\Voz\VoiceSttService;
use App\Modules\Addons\VoIP\Services\Voz\VoiceTtsService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * MegaVoz Fase 6 — servicio AudioSocket de la asistente de voz (systemd: megaisp-bot-voz, lo
 * deja «Instalar dependencias» de VoIP, paso 50). Una llamada = un proceso hijo (pcntl_fork).
 *
 * El plan de marcado de los grupos tipo cola le pasa cada llamada: el candado de pre-vuelo
 * (`TrySystem(nc -z ...)`) la manda directo a la cola si este servicio no escucha, y si aquí
 * se decide no atenderla (piloto, horario, líneas ocupadas) se suelta (AudioSocketServer::
 * soltar(): aviso de colgar y esperar a que Asterisk cierre) y la llamada sigue a la cola igual.
 * 9-dic: antes solo se cerraba el socket y, con audio llegando, Asterisk colgaba la llamada.
 * Ver DialplanGeneratorService::buildColaExten().
 *
 * 27-nov («funcionando al máximo»):
 *  - Sabe quién llama (el número viene en el UUID) y, si es cliente, lo saluda por su nombre y
 *    contesta con su estado, plan y saldo.
 *  - La frase de espera suena mientras se transcribe, se piensa y se genera la respuesta.
 *  - Voz, tono, velocidad y líneas a la vez salen de la pantalla.
 *  - Dos silencios seguidos, o llegar al tope de turnos o de tiempo, pasan a una persona con
 *    aviso (antes preguntaba «¿sigues ahí?» hasta agotar los turnos).
 *  - Al colgar deja el resumen y, si aplica, el lead, ya con la llamada en la cola.
 *  - Tras una actualización (el deploy hace queue:restart) deja de aceptar llamadas, espera a
 *    que terminen las que atiende y sale; systemd lo levanta con el código nuevo. Antes seguía
 *    con el código viejo hasta que alguien lo reiniciara a mano.
 */
class BotVozEscucharCommand extends Command
{
    protected $signature = 'voip:bot-voz-escuchar {--host=} {--port=}';

    protected $description = 'Servicio AudioSocket de la asistente de voz (lo deja corriendo «Instalar dependencias» de VoIP)';

    private const LOG_CHANNEL_PATH = 'logs/megavoz-bot-voz.log';

    /** Cada cuánto revisa si llegó una versión nueva o cambió la voz (segundos). */
    private const REVISAR_CADA = 5;

    /** Cada cuánto se cierran las llamadas que quedaron «en curso» porque su proceso murió (12-dic). */
    private const CERRAR_INTERRUMPIDAS_CADA = 300;

    /**
     * Procesos de llamada a la vez, además de las líneas (12-dic, auditoría del puerto 9099): los que
     * declinan (piloto, horario, líneas ocupadas) también son un proceso un momento. Lo que pase de ahí
     * se suelta sin atender y sigue a la cola. Antes cada conexión abría un proceso sin límite.
     */
    public const MARGEN_PROCESOS = 2;

    /** Lo más que se espera el UUID que Asterisk manda al conectar (segundos). Antes, 30. */
    public const ESPERA_UUID = 2.0;

    /**
     * Lo más que el proceso principal espera a que Asterisk cierre una conexión que suelta sin atender
     * (segundos). Asterisk cierra en cuanto recibe el aviso; el tope es para que nadie lo detenga.
     */
    private const SOLTAR_SIN_ATENDER = 0.5;

    /** Silencio que marca que la persona terminó de hablar (ms). Más corto partía frases en una pausa. */
    private const SILENCIO_FIN_TURNO_MS = 1000;

    // Frases de relleno: suenan mientras se transcribe, se piensa y se genera la voz de la
    // respuesta (entre los tres, varios segundos). Cacheadas: el costo se paga una vez.
    // 27-nov: más largas (~2.5 s): la espera real es de 3 a 5 s y con las de 1 s quedaba un hueco mudo.
    public const FRASES_ESPERA = [
        'Mmm, déjame revisarlo, dame un segundito...',
        'Muy bien, permíteme un momento mientras lo reviso...',
        'Ok, un momento por favor, ya lo estoy viendo...',
        'A ver, déjame checarlo, un segundo por favor...',
    ];

    public const SIGUES_AHI = '¿Sigues ahí? Dime en qué te puedo ayudar.';
    public const NO_TE_ESCUCHE = 'Perdón, no te escuché bien. ¿Me lo repites?';
    public const PASO_A_PERSONA = 'Te comunico con una persona para que te siga atendiendo. Un momento, por favor.';

    /** @var array<int, true> procesos de llamadas y del precalentado que siguen vivos */
    private array $hijos = [];

    /** @var array<int, true> de esos, los que atienden (o declinan) una llamada: los que cuenta el tope */
    private array $llamadas = [];

    /**
     * @var array<int, resource> por cada proceso de llamada, el lado del padre del aviso «ya solté la línea».
     * 12-dic (revisión): el análisis de después de colgar tarda (hasta 80 s o más) y ese proceso seguía
     * contando para el tope; varias llamadas terminando juntas dejaban fuera a las nuevas con líneas libres.
     */
    private array $avisos = [];

    /** @var resource|null en el proceso de la llamada: por dónde avisa al padre que ya soltó la línea */
    private $avisoAlPadre = null;

    private int $ultimoAvisoTope = 0;

    private ?string $ultimaFrase = null;

    public function handle(): int
    {
        // Sin --host/--port explícitos, misma fuente que lee el plan de marcado generado
        // (config/voip.php → bot_voz): un solo lugar donde vive esta dirección.
        $host = (string) ($this->option('host') ?: config('voip.bot_voz.host', '127.0.0.1'));
        $port = (int) ($this->option('port') ?: config('voip.bot_voz.port', 9099));

        if (! extension_loaded('pcntl') || ! extension_loaded('posix')) {
            $this->error('Faltan las extensiones pcntl/posix: son necesarias para atender llamadas simultáneas.');
            return self::FAILURE;
        }

        $server = @stream_socket_server("tcp://{$host}:{$port}", $errno, $errstr);
        if (! $server) {
            $this->error("No se pudo abrir tcp://{$host}:{$port} — {$errstr} ({$errno})");
            return self::FAILURE;
        }

        $this->log("Servicio iniciado en {$host}:{$port}");
        $this->cerrarInterrumpidas();
        $ultimoCierre = time();

        $marcaReinicio = $this->marcaReinicio();
        $lineas = (new IaBotConfig())->lineasEfectivas();
        $firmaVoz = null;
        $ultimaRevision = 0;
        $detener = false;

        pcntl_async_signals(true);
        pcntl_signal(SIGTERM, function () use (&$detener) {
            $detener = true;
        });
        pcntl_signal(SIGINT, function () use (&$detener) {
            $detener = true;
        });

        while (! $detener) {
            if (time() - $ultimaRevision >= self::REVISAR_CADA) {
                $ultimaRevision = time();

                if ($this->marcaReinicio() !== $marcaReinicio) {
                    $this->log('Llegó una versión nueva: ya no se aceptan llamadas; se sale cuando terminen las que están en curso (systemd lo vuelve a levantar).');
                    break;
                }

                $lineas = $this->lineasConfiguradas($lineas);

                if (time() - $ultimoCierre >= self::CERRAR_INTERRUMPIDAS_CADA) {
                    $ultimoCierre = time();
                    $this->cerrarInterrumpidas();
                }

                // La voz o los saludos cambiaron en la pantalla (o recién arrancó): se precalientan
                // en otro proceso para que el saludo y las frases de espera suenen al instante.
                $firma = $this->firmaVoz();
                if ($firma !== null && $firma !== $firmaVoz) {
                    $firmaVoz = $firma;
                    $this->precalentarEnHijo($server);
                }
            }

            $conn = @stream_socket_accept($server, self::REVISAR_CADA, $peer);
            $this->recogerHijos();

            if ($conn) {
                $this->atenderEnHijo($server, $conn, (string) $peer, $lineas);
            }
        }

        @fclose($server);
        while ($this->hijos !== []) {
            $pid = pcntl_waitpid(-1, $estado);
            if ($pid <= 0) {
                break;
            }
            unset($this->hijos[$pid], $this->llamadas[$pid]);
            $this->cerrarAviso($pid);
        }
        $this->log('Servicio detenido.');

        return self::SUCCESS;
    }

    /** Lo que el deploy cambia con queue:restart (el mismo aviso que reinicia los workers). */
    private function marcaReinicio(): ?string
    {
        try {
            $valor = Cache::get('illuminate:queue:restart');
        } catch (\Throwable) {
            return null;
        }

        return $valor === null ? null : (string) $valor;
    }

    /** Lo que cambia los audios cacheados: voz, tono, velocidad, saludos y el modelo de voz. */
    private function firmaVoz(): ?string
    {
        try {
            $c = IaBotConfig::current();
            $firma = md5(json_encode([$c->opcionesVoz(), $c->greeting_lead, $c->greeting_customer, VoiceTtsService::modeloAsignado()]));
        } catch (\Throwable $e) {
            $this->log('No se pudo leer la configuración: ' . ErrorSinDatos::texto($e), 'warning');
            $firma = null;
        }
        // El padre no se queda con la conexión: los hijos nacen sin ella y abren la suya.
        DB::disconnect();

        return $firma;
    }

    /**
     * Las llamadas que quedaron «en curso» porque su proceso murió (un SIGKILL, un reinicio) se cierran
     * como fallidas; nunca una que pueda seguir viva (IaBotConversation::cerrarInterrumpidas).
     */
    protected function cerrarInterrumpidas(): void
    {
        try {
            $cerradas = IaBotConversation::cerrarInterrumpidas();
            if ($cerradas > 0) {
                $this->log("Se cerraron {$cerradas} llamada(s) que quedaron «en curso» porque su proceso se detuvo.", 'warning');
            }
        } catch (\Throwable $e) {
            $this->log('No se pudieron cerrar las llamadas interrumpidas: ' . ErrorSinDatos::texto($e), 'warning');
        } finally {
            // El padre no se queda con la conexión: los hijos nacen sin ella y abren la suya.
            DB::disconnect();
        }
    }

    /** Las líneas de la pantalla; si no se pueden leer, las que ya se tenían. */
    private function lineasConfiguradas(int $antes): int
    {
        try {
            return IaBotConfig::current()->lineasEfectivas();
        } catch (\Throwable) {
            return $antes;
        } finally {
            DB::disconnect();
        }
    }

    private function recogerHijos(): void
    {
        while (($pid = pcntl_waitpid(-1, $estado, WNOHANG)) > 0) {
            unset($this->hijos[$pid], $this->llamadas[$pid]);
            $this->cerrarAviso($pid);
        }
        // Las que ya soltaron su línea (siguen con el análisis) dejan de contar para el tope. Un aviso
        // cerrado sin nada (el proceso murió) también: ya no está en una llamada.
        foreach ($this->avisos as $pid => $aviso) {
            $dato = @fread($aviso, 16);
            if (($dato !== false && $dato !== '') || feof($aviso)) {
                unset($this->llamadas[$pid]);
                $this->cerrarAviso($pid);
            }
        }
    }

    private function cerrarAviso(int $pid): void
    {
        if (isset($this->avisos[$pid])) {
            @fclose($this->avisos[$pid]);
            unset($this->avisos[$pid]);
        }
    }

    /** En el proceso de la llamada: la línea ya quedó libre (lo que sigue es el análisis). */
    protected function lineaLibre(): void
    {
        if (is_resource($this->avisoAlPadre)) {
            @fwrite($this->avisoAlPadre, '1');
            @fclose($this->avisoAlPadre);
        }
        $this->avisoAlPadre = null;
    }

    /**
     * ¿Cabe otra llamada? Las líneas de la pantalla más un margen para las que solo se declinan. Y un
     * techo para todos los procesos juntos (los que siguen analizando también ocupan memoria).
     */
    public static function aceptaOtraLlamada(int $llamadasVivas, int $lineas, int $procesosVivos = 0): bool
    {
        $tope = max(1, $lineas) + self::MARGEN_PROCESOS;

        return $llamadasVivas < $tope && $procesosVivos < $tope * self::VECES_TOPE_PROCESOS;
    }

    /** Cuántas veces el tope de llamadas pueden ser todos los procesos (llamadas + análisis + precalentado). */
    public const VECES_TOPE_PROCESOS = 3;

    /** Sale del proceso de la llamada (aparte para que las pruebas no corran el cierre de PHPUnit). */
    protected function terminarHijo(): void
    {
        exit(0);
    }

    /** pcntl_fork(), aparte para que las pruebas simulen que falla. */
    protected function bifurcar(): int
    {
        return pcntl_fork();
    }

    private function atenderEnHijo($server, $conn, string $peer, int $lineas): void
    {
        // 12-dic (auditoría): con el tope lleno, o si no se pudo abrir el proceso, la conexión se suelta
        // sin atender (aviso de colgar: Asterisk sigue a la cola, como con «todas las líneas ocupadas»).
        // Nunca se atiende en el proceso principal: una llamada ahí detenía a todas las demás.
        if (! self::aceptaOtraLlamada(count($this->llamadas), $lineas, count($this->hijos))) {
            if (time() - $this->ultimoAvisoTope >= self::REVISAR_CADA) {
                $this->ultimoAvisoTope = time();
                $this->log('Demasiadas conexiones a la vez (' . count($this->llamadas) . ' en llamada, ' . count($this->hijos) . " procesos, {$lineas} líneas): se sueltan sin atender y siguen a la cola.", 'warning');
            }
            AudioSocketServer::soltarConexion($conn, self::SOLTAR_SIN_ATENDER);
            return;
        }

        DB::disconnect();
        // Sin el par (raro), el proceso cuenta para el tope hasta que termine, como antes.
        $par = @stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP) ?: null;
        $pid = $this->bifurcar();

        if ($pid === -1) {
            if ($par) {
                @fclose($par[0]);
                @fclose($par[1]);
            }
            $this->log('pcntl_fork falló: la llamada se suelta sin atender (sigue a la cola).', 'error');
            AudioSocketServer::soltarConexion($conn, self::SOLTAR_SIN_ATENDER);
            return;
        }

        if ($pid === 0) {
            pcntl_signal(SIGTERM, SIG_DFL);
            pcntl_signal(SIGINT, SIG_DFL);
            @fclose($server);
            if ($par) {
                @fclose($par[0]);
                $this->avisoAlPadre = $par[1];
            }
            $this->atenderEnEsteProceso($conn, $peer);
            $this->terminarHijo();
            return;
        }

        $this->hijos[$pid] = true;
        $this->llamadas[$pid] = true;
        if ($par) {
            @fclose($par[1]);
            stream_set_blocking($par[0], false);
            $this->avisos[$pid] = $par[0];
        }
        @fclose($conn);
    }

    private function precalentarEnHijo($server): void
    {
        $pid = pcntl_fork();
        if ($pid === -1) {
            return;
        }
        if ($pid === 0) {
            pcntl_signal(SIGTERM, SIG_DFL);
            pcntl_signal(SIGINT, SIG_DFL);
            // Sin el puerto: si el padre lo cierra para reiniciarse, que de verdad deje de aceptar.
            @fclose($server);
            try {
                $this->precalentar();
            } catch (\Throwable $e) {
                $this->log('No se pudo precalentar la caché de audio: ' . ErrorSinDatos::texto($e), 'warning');
            }
            exit(0);
        }
        $this->hijos[$pid] = true;
    }

    /** Genera y guarda los audios fijos con la voz de la pantalla. */
    private function precalentar(): void
    {
        $config = IaBotConfig::current();
        $voz = $config->opcionesVoz();
        $tts = app(VoiceTtsService::class);

        $fijas = array_merge(
            [self::saludo($config, null), self::SIGUES_AHI, self::NO_TE_ESCUCHE, self::PASO_A_PERSONA],
            self::FRASES_ESPERA
        );
        if (! str_contains((string) $config->greeting_customer, '[nombre]')) {
            $fijas[] = self::saludo($config, ['found' => true, 'nombre_pila' => '']);
        }

        $tts->purgarCache();

        $fallas = 0;
        foreach (array_unique(array_filter($fijas)) as $frase) {
            $r = $tts->sintetizarCacheado($frase, $voz);
            if (! ($r['success'] ?? false)) {
                $fallas++;
                $this->log("Caché de audio FALLÓ («{$frase}»): " . ($r['error'] ?? '?'), 'warning');
            }
        }
        $this->log($fallas ? "Caché de audio con {$fallas} fallas" : 'Caché de audio lista (saludo y frases fijas)');
    }

    /** El saludo: con nombre si es cliente y el saludo de clientes lo pide; si no, el general. */
    public static function saludo(IaBotConfig $config, ?array $cliente): string
    {
        $esCliente = $cliente && ! empty($cliente['found']) && trim((string) $config->greeting_customer) !== '';
        $plantilla = $esCliente ? (string) $config->greeting_customer : (string) $config->greeting_lead;
        // Con un número adicional de la ficha (puede ser un familiar) no se saluda por nombre.
        $porNombre = $esCliente && ($cliente['coincidencia'] ?? 'principal') === 'principal';
        $nombre = $porNombre ? trim((string) ($cliente['nombre_pila'] ?? '')) : '';

        $texto = str_replace('[nombre]', $nombre, $plantilla);
        // «Hola , bienvenido» / «Hola  bienvenido» cuando no hay nombre.
        $texto = preg_replace('/\s+([,.!?])/u', '$1', $texto);
        $texto = preg_replace('/([¡¿])\s+/u', '$1', $texto);
        $texto = preg_replace('/,(\s*,)+/u', ',', $texto);

        return trim(preg_replace('/\s{2,}/u', ' ', $texto));
    }

    /**
     * Toma una de las líneas de la asistente (archivo con flock). null = todas ocupadas.
     * El recurso devuelto debe seguir vivo mientras dure la llamada.
     *
     * @return resource|null
     */
    private function tomarLinea(int $max)
    {
        $dir = storage_path('app/megavoz-lineas');
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        for ($i = 1; $i <= $max; $i++) {
            $fh = @fopen("{$dir}/linea-{$i}.lock", 'c');
            if ($fh && flock($fh, LOCK_EX | LOCK_NB)) {
                return $fh;
            }
            if ($fh) {
                fclose($fh);
            }
        }

        return null;
    }

    private function identificar(?string $numero): ?array
    {
        if ($numero === null) {
            return null;
        }
        try {
            $clientes = app(IABotCustomerService::class);
            $cliente = $clientes->identificarParaAsistente($numero);
            if (! empty($cliente['ambiguo'])) {
                $this->log(self::oculto($numero) . " está en {$cliente['fichas']} fichas de personas distintas: se atiende sin datos de ninguna.");
            }
            if (empty($cliente['found'])) {
                return null;
            }

            return $cliente + $clientes->contextoParaBot((int) $cliente['id']);
        } catch (\Throwable $e) {
            $this->log('No se pudo identificar al cliente: ' . ErrorSinDatos::texto($e), 'warning');
            return null;
        }
    }

    protected function atenderLlamada($conn, string $peer): void
    {
        $socket = new AudioSocketServer($conn);

        // Asterisk manda el UUID al conectar: si en ESPERA_UUID segundos no llegó, no es una llamada.
        $uuid = $socket->leerUuid(self::ESPERA_UUID);
        if (! $uuid) {
            $this->log("{$peer}: no llegó UUID — cerrando.", 'warning');
            return;
        }
        stream_set_timeout($conn, 30);

        $config = IaBotConfig::current();

        // El piloto (%) y el horario se deciden AQUÍ, por llamada. Si no le toca, se suelta sin
        // decir nada y el plan de marcado sigue a la cola. No se crea conversación:
        // solo ensuciaría la lista con llamadas que la asistente nunca atendió.
        if (! $config->debeAtenderAhora()) {
            $this->log(self::idCorto($uuid) . ": fuera del piloto/horario, se declina (sigue a la cola).");
            $socket->soltar();
            return;
        }

        // Una línea por llamada: con todas ocupadas, esta pasa a la cola con una persona.
        // El candado se suelta solo si el proceso truena.
        $linea = $this->tomarLinea($config->lineasEfectivas());
        if ($linea === null) {
            $this->log(self::idCorto($uuid) . ": todas las líneas ocupadas ({$config->lineasEfectivas()}), pasa a la cola.");
            $socket->soltar();
            return;
        }

        $numero = AudioSocketServer::numeroQueLlama($uuid);
        $cliente = $this->identificar($numero);
        $voz = $config->opcionesVoz();

        $this->log(self::idCorto($uuid) . ": inicia — " . ($numero ? 'llama ' . self::oculto($numero) : 'sin número') . ($cliente ? ", cliente #{$cliente['id']}" : ''));

        $saludo = self::saludo($config, $cliente);
        // 12-dic: nace «en curso» y al final queda completed / transferred / failed. Antes nacía como
        // completed y, si algo tronaba a media llamada, se quedaba así, sin fin ni transferencia.
        $conversacion = IaBotConversation::create([
            'call_id'           => $uuid,
            'phone_number'      => $numero ? substr($numero, -20) : null,
            'customer_id'       => $cliente['id'] ?? null,
            'customer_name'     => $cliente['name'] ?? null,
            'customer_email'    => $cliente['email'] ?? null,
            // 12-dic: si el número es de un cliente, empieza sin verificar; turno() lo marca al decir el
            // nombre del titular. Así la persona que la recibe sabe si se confirmó quién es.
            'titular_verificado' => $cliente ? false : null,
            'conversation_type' => $cliente ? 'customer_support' : 'sales_lead',
            'started_at'        => now(),
            'status'            => 'in_progress',
            // El saludo va en la conversación: así la IA no vuelve a saludar en su primera respuesta.
            'transcript'        => $saludo !== '' ? [['rol' => 'assistant', 'contenido' => $saludo]] : [],
        ]);

        $stt     = app(VoiceSttService::class);
        $tts     = app(VoiceTtsService::class);
        $cerebro = app(ConversacionBotService::class);

        $turno = 0;
        $silencios = 0;
        $colgar = false;
        $sinVoz = false;
        $inicio = time();
        $fondo = null;   // la frase de espera que está sonando: se detiene pase lo que pase
        $falla = null;

        try {
            // Sin voz no hay conversación: si ni el saludo sale, la llamada sigue directo a la cola.
            $transferido = ! $this->decir($socket, $tts, $saludo, $voz, $conversacion, true);
            $sinVoz = $transferido;

            while (! $transferido && ! $socket->colgado() && $turno < $config->max_turns && (time() - $inicio) < $config->max_duration_seconds) {
                $wav = $socket->escucharTurno(self::SILENCIO_FIN_TURNO_MS, (int) $config->timeout_seconds);
                if ($socket->colgado()) {
                    if ($wav) {
                        @unlink($wav);
                    }
                    break;
                }

                if (! $wav && $socket->vozCorta()) {
                    // Dijo algo muy corto o con mucho ruido: no es silencio, se le pide que lo repita.
                    $this->decir($socket, $tts, self::NO_TE_ESCUCHE, $voz, $conversacion, true);
                    $turno++;
                    continue;
                }
                if (! $wav) {
                    // Silencio total: una vez se pregunta si sigue ahí; la segunda pasa a una persona.
                    if (++$silencios >= 2) {
                        $transferido = true;
                        break;
                    }
                    $this->decir($socket, $tts, self::SIGUES_AHI, $voz, $conversacion, true);
                    $turno++;
                    continue;
                }
                $silencios = 0;

                // La frase de espera arranca YA y suena mientras se transcribe, se piensa y se
                // genera la voz de la respuesta.
                $finDelCliente = microtime(true);
                $fondo = $socket->reproducirDeFondo($tts->sintetizarCacheadoSiExiste($this->fraseDeEspera(), $voz));

                $r = $stt->transcribir($wav, (string) $config->language);
                @unlink($wav);
                $msStt = (int) round((microtime(true) - $finDelCliente) * 1000);
                $texto = trim((string) ($r['texto'] ?? ''));

                if (! ($r['success'] ?? false)) {
                    // El oído falló (sin IA, sin saldo, sin red): no tiene caso seguir preguntando.
                    $socket->detenerFondo($fondo);
                    $fondo = null;
                    $this->log(self::idCorto($uuid) . ": falló la transcripción, pasa a una persona — " . ($r['error'] ?? '?'), 'warning');
                    $transferido = true;
                    break;
                }
                if ($texto === '') {
                    $socket->detenerFondo($fondo);
                    $fondo = null;
                    $this->log(self::idCorto($uuid) . ": no se entendió el turno (silencio/ruido) — STT={$msStt}ms");
                    $this->decir($socket, $tts, self::NO_TE_ESCUCHE, $voz, $conversacion, true);
                    $turno++;
                    continue;
                }

                $t0 = microtime(true);
                $respuesta = $cerebro->turno($conversacion, $texto, $cliente);
                $msLlm = (int) round((microtime(true) - $t0) * 1000);

                $t0 = microtime(true);
                $audio = $respuesta['texto_hablado'] !== '' ? $tts->sintetizarFrases($respuesta['texto_hablado'], $voz) : ['success' => false];
                $msTts = (int) round((microtime(true) - $t0) * 1000);

                $socket->detenerFondo($fondo);
                $fondo = null;
                $msEspera = (int) round((microtime(true) - $finDelCliente) * 1000);

                // Sin lo que se dijo (11-dic, auditoría): traía nombres, saldos y referencias. La plática queda
                // en el historial de la IA (/ia/chats), con sus permisos.
                $this->log(self::idCorto($uuid) . ": turno de " . mb_strlen($texto) . ' → ' . mb_strlen((string) $respuesta['texto_hablado']) . ' caracteres'
                    . ($respuesta['transferir'] ? ' [TRANSFERIR]' : '') . (($respuesta['colgar'] ?? false) ? ' [COLGAR]' : '')
                    . " — STT={$msStt}ms IA={$msLlm}ms voz={$msTts}ms, espera total={$msEspera}ms");

                if ($audio['success'] ?? false) {
                    $this->sumarCosto($conversacion, (float) ($audio['costo_usd'] ?? 0));
                    $socket->enviarAudio($audio['pcm_path']);
                    @unlink($audio['pcm_path']);
                } else {
                    // Sin voz no puede contestar: mejor una persona que una línea muda.
                    $this->log(self::idCorto($uuid) . ": la voz de la respuesta falló, pasa a una persona — " . ($audio['error'] ?? '?'), 'warning');
                    $transferido = true;
                    break;
                }

                if ($respuesta['transferir']) {
                    $transferido = true;
                    break;
                }
                if ($respuesta['colgar'] ?? false) {
                    $colgar = true;
                    break;
                }

                $turno++;
            }

            // Se acabaron los turnos o el tiempo, o dos silencios: se avisa antes de pasar a la cola.
            if (! $socket->colgado() && ! $transferido && ! $colgar) {
                $transferido = true;
            }
            if ($transferido && ! $socket->colgado() && ! $conversacion->escalated) {
                if (! $sinVoz) {
                    $this->decir($socket, $tts, self::PASO_A_PERSONA, $voz, $conversacion, true);
                }
                $conversacion->escalated = true;
                $conversacion->transferred_at = now();
            }

            $conversacion->status = ($socket->colgado() || $colgar) ? 'completed' : 'transferred';
        } catch (\Throwable $e) {
            // 12-dic: algo tronó a media llamada (la base, la voz, el oído…). Queda como fallida y, si
            // sigue en la línea, pasa a una persona con el aviso de siempre.
            $falla = $e;
            $colgar = false;
            $conversacion->status = 'failed';
            $this->log(self::idCorto($uuid) . ': falló a media llamada, pasa a una persona — ' . ErrorSinDatos::texto($e), 'error');
        } finally {
            // Pase lo que pase, la frase de espera deja de sonar antes de volver a usar la llamada.
            $socket->detenerFondo($fondo);
            $fondo = null;

            if ($falla !== null && ! $socket->colgado() && ! $conversacion->escalated) {
                try {
                    if (! $sinVoz) {
                        $this->decir($socket, $tts, self::PASO_A_PERSONA, $voz, $conversacion, true);
                    }
                } catch (\Throwable) {
                    // Sin el aviso: igual sigue a la cola.
                }
                $conversacion->escalated = true;
                $conversacion->transferred_at = now();
            }

            $conversacion->ended_at = now();
            $conversacion->duration = time() - $inicio;
            try {
                $conversacion->save();
            } catch (\Throwable $e) {
                $this->log(self::idCorto($uuid) . ': no se pudo guardar cómo terminó — ' . ErrorSinDatos::texto($e), 'error');
            }
        }

        // Primero se suelta la llamada (sigue a la cola sin esperar, o se cuelga si se despidió)
        // y la línea; luego el análisis.
        if ($colgar && ! $socket->colgado()) {
            $socket->colgarLlamada();
        } else {
            $socket->soltar();   // pasa a la cola (con aviso), o ya colgaron y solo se cierra
        }
        flock($linea, LOCK_UN);
        fclose($linea);
        $this->lineaLibre();

        $this->log(self::idCorto($uuid) . ": termina — {$conversacion->status}" . ($colgar ? ' (se despidió y colgó)' : '') . ", {$turno} turnos, $" . number_format((float) $conversacion->cost_usd, 6));

        try {
            // Resuelta solo si se despidió y colgó ella (12-dic): no lo decide la IA del análisis.
            $cerebro->analizar($conversacion, $colgar);
        } catch (\Throwable $e) {
            $this->log(self::idCorto($uuid) . ': no se pudo analizar: ' . ErrorSinDatos::texto($e), 'warning');
        }
    }

    /** Lo que corre en el proceso de la llamada: atenderla y, pase lo que pase, soltar la conexión. */
    protected function atenderEnEsteProceso($conn, string $peer): void
    {
        try {
            $this->atenderLlamada($conn, $peer);
        } catch (\Throwable $e) {
            // Sin el mensaje (12-dic): el de un error de la base trae el SQL con sus valores (número,
            // nombre, lo que se dijo). Queda el tipo de falla, la clase y dónde pasó.
            $this->log("ERROR en llamada {$peer}: " . ErrorSinDatos::texto($e), 'error');
        } finally {
            // Si quedó abierta (declinó, falló o tronó), se suelta para que siga a la cola: un
            // fclose() sin más, con audio llegando, colgaba la llamada (9-dic). Si atenderLlamada()
            // ya la cerró, no hace nada.
            AudioSocketServer::soltarConexion($conn);
        }
    }

    /** Una frase de espera distinta a la anterior. */
    private function fraseDeEspera(): string
    {
        $opciones = array_values(array_diff(self::FRASES_ESPERA, [$this->ultimaFrase]));
        $this->ultimaFrase = $opciones[array_rand($opciones)];

        return $this->ultimaFrase;
    }

    /**
     * Dice $texto. Si el audio no está hecho, mientras se genera suena silencio en otro proceso
     * (AudioSocket cuelga si el servidor pasa ~2 s sin mandar audio).
     */
    /** @return bool false si la voz falló (no se dijo nada). */
    private function decir(AudioSocketServer $socket, VoiceTtsService $tts, string $texto, array $voz, IaBotConversation $conversacion, bool $cacheable): bool
    {
        $texto = trim($texto);
        if ($texto === '' || $socket->colgado()) {
            return true;
        }

        $listo = $cacheable ? $tts->sintetizarCacheadoSiExiste($texto, $voz) : null;
        if ($listo !== null) {
            $socket->enviarAudio($listo);
            return true;
        }

        $fondo = $socket->reproducirDeFondo(null);
        try {
            $audio = $cacheable ? $tts->sintetizarCacheado($texto, $voz) : $tts->sintetizar($texto, $voz);
        } finally {
            // 12-dic: también si la voz truena; si no, el silencio seguía sonando sobre la llamada.
            $socket->detenerFondo($fondo);
        }

        if (! ($audio['success'] ?? false)) {
            $this->log('La voz falló: ' . ($audio['error'] ?? '?'), 'warning');
            return false;
        }
        $this->sumarCosto($conversacion, (float) ($audio['costo_usd'] ?? 0));
        $socket->enviarAudio($audio['pcm_path']);
        if (! $cacheable) {
            @unlink($audio['pcm_path']);
        }

        return true;
    }

    private function sumarCosto(IaBotConversation $conversacion, float $costo): void
    {
        if ($costo <= 0) {
            return;
        }
        $conversacion->cost_usd = (float) $conversacion->cost_usd + $costo;
        $conversacion->save();
    }

    /**
     * La llamada en el log: solo la parte al azar del UUID. El resto lleva el número de quien llama
     * (lo arma el plan de marcado para que la asistente lo sepa) y se habría visto completo.
     */
    public static function idCorto(string $uuid): string
    {
        return substr(str_replace('-', '', $uuid), 0, 12);
    }

    /** Para el log basta saber los últimos 4 dígitos. */
    public static function oculto(string $numero): string
    {
        return str_repeat('•', max(0, strlen($numero) - 4)) . substr($numero, -4);
    }

    private function log(string $message, string $level = 'info'): void
    {
        $pid = function_exists('posix_getpid') ? posix_getpid() : getmypid();
        $this->line('[' . now()->format('Y-m-d H:i:s') . "] [{$pid}] {$message}");
        try {
            // Un archivo por día y 14 días (11-dic, auditoría): antes era uno solo que crecía para siempre.
            Log::build(['driver' => 'daily', 'path' => storage_path(self::LOG_CHANNEL_PATH), 'days' => 14])->{$level}($message);
        } catch (\Throwable) {
            Log::{$level}('[megavoz-bot-voz] ' . $message);
        }
    }
}
