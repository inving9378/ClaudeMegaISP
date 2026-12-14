<?php

namespace Tests\Unit\VoIP;

use App\Modules\Addons\VoIP\Console\BotVozEscucharCommand;
use App\Modules\Addons\VoIP\Models\IaBotConfig;
use App\Modules\Addons\VoIP\Services\Voz\ConversacionBotService;
use App\Modules\Addons\VoIP\Services\Voz\AudioSocketServer;
use App\Modules\Addons\VoIP\Services\Voz\ErrorSinDatos;
use Illuminate\Config\Repository;
use Illuminate\Console\OutputStyle;
use Illuminate\Container\Container;
use Illuminate\Foundation\Application;
use Illuminate\Support\DateFactory;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * El servicio del puerto 9099 de la asistente (12-dic, auditoría): cada conexión abría un proceso
 * sin límite, el UUID se esperaba hasta 30 s y, si no se podía abrir el proceso, la llamada se
 * atendía en el principal (y detenía a todas las demás). Sin base de datos, sin la central y sin
 * el puerto de verdad: un par de sockets hace de Asterisk.
 */
class BotVozServicioTest extends TestCase
{
    private string $tmp;

    /** @var resource */
    private $asterisk;

    /** @var resource */
    private $conexion;

    private BufferedOutput $salida;

    protected function setUp(): void
    {
        if (! function_exists('pcntl_fork') || ! function_exists('posix_kill')) {
            $this->markTestSkipped('Requiere pcntl y posix.');
        }
        $this->tmp = sys_get_temp_dir() . '/botvoz-' . uniqid();
        mkdir($this->tmp . '/storage/logs', 0777, true);
        $app = new Application($this->tmp);
        Facade::setFacadeApplication($app);
        $app->instance('config', new Repository(['voip' => ['bot_voz' => ['max_simultaneas' => 2]]]));
        $app->instance('date', new DateFactory());
        $app->instance('db', new class () {
            public function disconnect($nombre = null): void
            {
            }
        });
        $app->instance('log', new class () {
            public function build(array $config): NullLogger
            {
                return new NullLogger();
            }

            public function __call($metodo, $argumentos): void
            {
            }
        });

        [$this->conexion, $this->asterisk] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        stream_set_timeout($this->asterisk, 5);
    }

    protected function tearDown(): void
    {
        Facade::clearResolvedInstances();
        Container::setInstance(null);
        exec('rm -rf ' . escapeshellarg($this->tmp));
    }

    private function servicio(int $resultadoFork): ServicioDePrueba
    {
        $s = new ServicioDePrueba();
        $s->resultadoFork = $resultadoFork;
        $this->salida = new BufferedOutput();
        $s->setOutput(new OutputStyle(new ArrayInput([]), $this->salida));

        return $s;
    }

    private function atender(BotVozEscucharCommand $s, int $lineas): void
    {
        $m = new \ReflectionMethod(BotVozEscucharCommand::class, 'atenderEnHijo');
        $m->invoke($s, null, $this->conexion, 'prueba', $lineas);
    }

    /** Lo que le llegó a «Asterisk», sin esperar. */
    private function recibido(): string
    {
        stream_set_blocking($this->asterisk, false);
        $datos = '';
        while (($t = fread($this->asterisk, 65536)) !== false && $t !== '') {
            $datos .= $t;
        }
        stream_set_blocking($this->asterisk, true);

        return $datos;
    }

    public function test_el_tope_es_las_lineas_mas_un_margen(): void
    {
        $this->assertSame(2, BotVozEscucharCommand::MARGEN_PROCESOS);
        $this->assertTrue(BotVozEscucharCommand::aceptaOtraLlamada(0, 2));
        $this->assertTrue(BotVozEscucharCommand::aceptaOtraLlamada(3, 2));
        $this->assertFalse(BotVozEscucharCommand::aceptaOtraLlamada(4, 2));
        $this->assertFalse(BotVozEscucharCommand::aceptaOtraLlamada(9, 2));
        $this->assertTrue(BotVozEscucharCommand::aceptaOtraLlamada(2, 1));
        $this->assertFalse(BotVozEscucharCommand::aceptaOtraLlamada(3, 1));
        // Todos los procesos juntos (también los que analizan) tienen su techo: 3 veces el tope.
        $this->assertTrue(BotVozEscucharCommand::aceptaOtraLlamada(0, 2, 11));
        $this->assertFalse(BotVozEscucharCommand::aceptaOtraLlamada(0, 2, 12));
    }

    public function test_la_llamada_que_ya_solto_la_linea_deja_de_contar_aunque_siga_analizando(): void
    {
        // 12-dic (revisión): el análisis de después de colgar seguía contando para el tope.
        $s = new ServicioConHijoReal();
        $s->setOutput(new OutputStyle(new ArrayInput([]), new BufferedOutput()));
        $llamadas = new \ReflectionProperty(BotVozEscucharCommand::class, 'llamadas');
        $hijos = new \ReflectionProperty(BotVozEscucharCommand::class, 'hijos');
        $recoger = new \ReflectionMethod(BotVozEscucharCommand::class, 'recogerHijos');

        $t0 = microtime(true);
        // Con un «puerto» de verdad: el hijo lo cierra (fclose(null) tronaría dentro del proceso hijo).
        (new \ReflectionMethod(BotVozEscucharCommand::class, 'atenderEnHijo'))
            ->invoke($s, fopen('php://memory', 'r'), $this->conexion, 'prueba', 2);
        $pid = array_key_first($llamadas->getValue($s));
        $this->assertNotNull($pid, 'abrió el proceso de la llamada');
        try {
            // Mientras habla, cuenta.
            $recoger->invoke($s);
            $this->assertArrayHasKey($pid, $llamadas->getValue($s));

            // Suelta la línea a los 0.4 s y se queda analizando 1.5 s más: deja de contar, sigue vivo.
            while ($llamadas->getValue($s) !== [] && microtime(true) - $t0 < 1.5) {
                usleep(50_000);
                $recoger->invoke($s);
            }
            $this->assertSame([], $llamadas->getValue($s), 'ya no cuenta para el tope');
            $this->assertArrayHasKey($pid, $hijos->getValue($s), 'pero el proceso sigue (analizando)');
            $this->assertGreaterThanOrEqual(0.3, microtime(true) - $t0);
            $this->assertTrue(BotVozEscucharCommand::aceptaOtraLlamada(count($llamadas->getValue($s)), 1, count($hijos->getValue($s))));
        } finally {
            posix_kill($pid, SIGKILL);
            pcntl_waitpid($pid, $estado);
        }
    }

    public function test_con_el_tope_lleno_la_conexion_se_suelta_sin_abrir_otro_proceso(): void
    {
        $s = $this->servicio(12345);
        (new \ReflectionProperty(BotVozEscucharCommand::class, 'llamadas'))->setValue($s, [101 => true, 102 => true, 103 => true, 104 => true]);

        $t0 = microtime(true);
        $this->atender($s, 2);

        $this->assertSame(0, $s->forks, 'no abre otro proceso');
        $this->assertSame("\x00\x00\x00", $this->recibido(), 'aviso de colgar: Asterisk sigue a la cola');
        $this->assertFalse(is_resource($this->conexion), 'y la cierra');
        $this->assertLessThan(1.5, microtime(true) - $t0);
    }

    public function test_con_lugar_se_abre_el_proceso_de_la_llamada_y_cuenta_para_el_tope(): void
    {
        $s = $this->servicio(12345);   // «el padre»: el proceso hijo tiene ese pid
        $this->atender($s, 2);

        $this->assertSame(1, $s->forks);
        $this->assertSame([12345 => true], (new \ReflectionProperty(BotVozEscucharCommand::class, 'llamadas'))->getValue($s));
        $this->assertSame('', $this->recibido(), 'el padre no le dice nada a Asterisk: lo atiende el hijo');
    }

    public function test_si_no_se_puede_abrir_el_proceso_se_suelta_y_no_se_atiende_en_el_principal(): void
    {
        $s = $this->servicio(-1);

        // Asterisk no ha mandado nada: atenderla aquí se quedaría esperando el UUID.
        $t0 = microtime(true);
        $this->atender($s, 2);

        $this->assertSame(1, $s->forks);
        $this->assertLessThan(2.0, microtime(true) - $t0, 'el proceso principal no se queda con la llamada');
        $this->assertSame("\x00\x00\x00", $this->recibido());
        $this->assertFalse(is_resource($this->conexion));
        $this->assertSame([], (new \ReflectionProperty(BotVozEscucharCommand::class, 'llamadas'))->getValue($s));
    }

    public function test_el_uuid_tiene_que_llegar_completo_a_tiempo(): void
    {
        $uuid = random_bytes(16);
        $frame = "\x01\x00\x10" . $uuid;

        // Llega de golpe: se lee.
        fwrite($this->asterisk, $frame);
        $this->assertSame(bin2hex($uuid), (new AudioSocketServer($this->conexion))->leerUuid(BotVozEscucharCommand::ESPERA_UUID));

        // Llega byte por byte, despacio: aunque cada byte llegue antes del plazo del socket, no se espera más del tope.
        [$conexion, $lento] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        stream_set_timeout($conexion, 30);
        $pid = pcntl_fork();
        if ($pid === 0) {
            foreach (str_split($frame) as $byte) {
                @fwrite($lento, $byte);
                usleep(300_000);
            }
            posix_kill(posix_getpid(), SIGKILL);
        }
        $t0 = microtime(true);
        $this->assertNull((new AudioSocketServer($conexion))->leerUuid(1.0));
        $tardo = microtime(true) - $t0;
        posix_kill($pid, SIGKILL);
        pcntl_waitpid($pid, $estado);

        $this->assertGreaterThanOrEqual(0.9, $tardo);
        $this->assertLessThan(1.6, $tardo);
        $this->assertSame(2.0, BotVozEscucharCommand::ESPERA_UUID);
    }

    // ── C5: si la base falla a media llamada, pasa a una persona con la frase de siempre ───────

    public function test_si_la_base_no_contesta_al_preparar_la_respuesta_pasa_a_una_persona(): void
    {
        // Aquí no hay base de datos: leer la configuración o la base de conocimiento truena, como con
        // la base caída a media llamada. Antes eso salía de responder() y la llamada se cortaba sin aviso.
        $cerebro = new IaQueNoDebeLlamarse();

        $sinConfig = $cerebro->responder([], '¿Tienen cobertura en mi colonia?');
        $this->assertTrue($sinConfig['transferir']);
        $this->assertStringContainsString('Te comunico con una persona', $sinConfig['texto_hablado']);

        $conConfig = $cerebro->responder([], '¿Tienen cobertura en mi colonia?', null, new IaBotConfig(['temperature' => 0.5]));
        $this->assertTrue($conConfig['transferir']);
        $this->assertStringContainsString('Te comunico con una persona', $conConfig['texto_hablado']);
        $this->assertSame(0, $cerebro->llamadas, 'ni se le preguntó a la IA');
    }

    // ── El log no lleva el mensaje crudo del error (12-dic) ─────────────────────────────────

    public function test_si_la_llamada_truena_el_log_no_lleva_los_datos_del_error(): void
    {
        // Un error de la base como los de verdad: el mensaje trae el SQL con sus valores.
        $pdo = new class ("SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '5500000009' for key 'telefono'") extends \PDOException {
            public function __construct(string $mensaje)
            {
                parent::__construct($mensaje);
                $this->code = '23000';
            }
        };
        $s = $this->servicio(0);
        $s->falla = new \Illuminate\Database\QueryException(
            'mysql',
            'insert into ia_bot_conversations (phone_number, customer_name) values (?, ?)',
            ['5500000009', 'Juan Carlos Pérez López'],
            $pdo
        );
        $this->assertStringContainsString('5500000009', $s->falla->getMessage(), 'el mensaje crudo sí trae los datos');

        (new \ReflectionMethod(BotVozEscucharCommand::class, 'atenderEnEsteProceso'))->invoke($s, $this->conexion, 'prueba');

        $log = $this->salida->fetch();
        $this->assertStringContainsString('ERROR en llamada prueba: falló la base de datos (QueryException 23000 en BotVozServicioTest.php:', $log);
        foreach (['5500000009', 'Pérez', 'insert into', 'Duplicate'] as $dato) {
            $this->assertStringNotContainsString($dato, $log);
        }
        // Y la conexión se soltó con el aviso de colgar: la llamada sigue a la cola.
        $this->assertStringStartsWith(chr(0x00) . pack('n', 0), $this->recibido());
    }

    public function test_el_error_sin_datos_dice_que_tipo_de_falla_fue_y_donde(): void
    {
        $this->assertSame('error inesperado', ErrorSinDatos::motivo(new \RuntimeException('cliente 5500000009')));
        $this->assertSame('llegó una respuesta con formato inválido', ErrorSinDatos::motivo(new \JsonException('x')));
        $this->assertSame('falló la conexión con un servicio externo', ErrorSinDatos::motivo(new \Illuminate\Http\Client\ConnectionException('cURL error 28 para 5500000009')));

        $linea = __LINE__ + 1;
        $texto = ErrorSinDatos::texto(new \RuntimeException('cliente Juan Carlos 5500000009'));
        $this->assertSame("error inesperado (RuntimeException en BotVozServicioTest.php:{$linea})", $texto);
    }
}

/** La asistente sin IA: si se le llegara a preguntar, la prueba lo nota. */
class IaQueNoDebeLlamarse extends ConversacionBotService
{
    public int $llamadas = 0;

    protected function enviar(string $texto, string $instrucciones, array $historial, array $opciones): array
    {
        $this->llamadas++;

        return ['texto' => 'Claro.'];
    }
}

/** El servicio con pcntl_fork() simulado: dice cuántas veces se intentó y qué «regresó». */
class ServicioDePrueba extends BotVozEscucharCommand
{
    public int $forks = 0;

    public int $resultadoFork = -1;

    /** Si trae algo, la llamada truena con eso. */
    public ?\Throwable $falla = null;

    protected function atenderLlamada($conn, string $peer): void
    {
        if ($this->falla) {
            throw $this->falla;
        }
        parent::atenderLlamada($conn, $peer);
    }

    protected function bifurcar(): int
    {
        $this->forks++;

        return $this->resultadoFork;
    }
}

/** El servicio con un proceso de llamada de verdad: habla 0.4 s, suelta la línea y «analiza» 1.5 s. */
class ServicioConHijoReal extends BotVozEscucharCommand
{
    protected function atenderLlamada($conn, string $peer): void
    {
        usleep(400_000);
        $this->lineaLibre();
        usleep(1_500_000);
    }

    protected function terminarHijo(): void
    {
        // Sin el cierre de PHPUnit en el proceso hijo.
        posix_kill(posix_getpid(), SIGKILL);
    }
}
