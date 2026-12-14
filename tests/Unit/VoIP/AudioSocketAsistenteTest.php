<?php

namespace Tests\Unit\VoIP;

use App\Modules\Addons\VoIP\Services\Voz\AudioSocketServer;
use Illuminate\Container\Container;
use Illuminate\Foundation\Application;
use PHPUnit\Framework\TestCase;

/**
 * Protocolo AudioSocket con un par de sockets de verdad (un extremo hace de Asterisk). 27-nov:
 * lo que llega mientras la asistente habla se descarta, la frase de espera suena en otro
 * proceso sin romper los frames, y colgar se nota también mientras habla.
 */
class AudioSocketAsistenteTest extends TestCase
{
    private string $tmp;

    /** @var resource */
    private $asterisk;

    private AudioSocketServer $socket;

    protected function setUp(): void
    {
        if (! function_exists('pcntl_fork') || ! function_exists('posix_kill')) {
            $this->markTestSkipped('Requiere pcntl y posix.');
        }
        $this->tmp = sys_get_temp_dir() . '/audiosocket-' . uniqid();
        mkdir($this->tmp . '/storage/app', 0777, true);
        new Application($this->tmp);

        [$servidor, $this->asterisk] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        stream_set_timeout($servidor, 5);
        stream_set_timeout($this->asterisk, 5);
        $this->socket = new AudioSocketServer($servidor);
    }

    protected function tearDown(): void
    {
        Container::setInstance(null);
        exec('rm -rf ' . escapeshellarg($this->tmp));
    }

    private function frame(int $tipo, string $payload = ''): string
    {
        return chr($tipo) . pack('n', strlen($payload)) . $payload;
    }

    /** 20 ms de un tono con energía de voz (RMS ~ 3000). */
    private function voz(): string
    {
        $pcm = '';
        for ($i = 0; $i < 160; $i++) {
            $pcm .= pack('v', (int) (4000 * sin($i / 3)) & 0xFFFF);
        }
        return $this->frame(0x10, $pcm);
    }

    private function silencio(): string
    {
        return $this->frame(0x10, str_repeat("\x00", 320));
    }

    /** Asterisk manda $datos dentro de $ms, ya con el turno escuchándose (otro proceso). */
    private function mandarDespues(string $datos, int $ms = 150): void
    {
        $pid = pcntl_fork();
        if ($pid === 0) {
            usleep($ms * 1000);
            fwrite($this->asterisk, $datos);
            posix_kill(posix_getpid(), SIGKILL);
        }
    }

    /** @return array<int, array{tipo: int, len: int}> */
    private function leerFramesDelServidor(): array
    {
        stream_set_blocking($this->asterisk, false);
        $datos = '';
        while (($t = fread($this->asterisk, 65536)) !== false && $t !== '') {
            $datos .= $t;
        }
        stream_set_blocking($this->asterisk, true);

        $frames = [];
        for ($p = 0; $p + 3 <= strlen($datos);) {
            $len = unpack('n', substr($datos, $p + 1, 2))[1];
            $this->assertLessThanOrEqual(strlen($datos), $p + 3 + $len, 'frame cortado a la mitad');
            $frames[] = ['tipo' => ord($datos[$p]), 'len' => $len];
            $p += 3 + $len;
        }
        return $frames;
    }

    public function test_lo_que_llego_mientras_hablaba_no_abre_el_turno(): void
    {
        // Eco/ruido acumulado mientras la asistente hablaba: 1 s de «voz».
        fwrite($this->asterisk, str_repeat($this->voz(), 50));
        $this->socket->drenar();

        // Más eco que llega justo antes de escuchar: también se descarta.
        fwrite($this->asterisk, str_repeat($this->voz(), 10));
        // Ahora sí habla el cliente: 0.5 s de voz y 1 s de silencio.
        $this->mandarDespues(str_repeat($this->voz(), 25) . str_repeat($this->silencio(), 50));
        $wav = $this->socket->escucharTurno(800, 10);

        $this->assertNotNull($wav);
        // Cabecera de 44 bytes + 25 frames de voz + los 40 de silencio que cierran el turno.
        $this->assertSame(44 + (25 + 40) * 320, filesize($wav));
        $this->assertFalse($this->socket->vozCorta());
    }

    public function test_un_frame_a_medias_queda_para_la_siguiente_lectura(): void
    {
        $voz = $this->voz();
        fwrite($this->asterisk, $voz . substr($voz, 0, 100));
        $this->socket->drenar();
        $this->mandarDespues(substr($voz, 100) . str_repeat($this->voz(), 20) . str_repeat($this->silencio(), 50));

        $wav = $this->socket->escucharTurno(800, 10);

        // El frame que quedó a medias se completa y cuenta (no se desfasa): 21 de voz + 40 de silencio.
        $this->assertNotNull($wav);
        $this->assertSame(44 + (21 + 40) * 320, filesize($wav));
    }

    public function test_un_dictado_largo_no_se_corta_por_la_espera_inicial(): void
    {
        // Espera de 2 s para empezar; tarda 1.5 s en hablar y luego dicta 3 s sin parar.
        $this->mandarDespues(str_repeat($this->silencio(), 75) . str_repeat($this->voz(), 150) . str_repeat($this->silencio(), 60));

        $wav = $this->socket->escucharTurno(1000, 2);

        $this->assertNotNull($wav);
        // 300 ms (15 frames) de lo que había antes de hablar + 150 de voz + 50 de silencio que cierran el
        // turno. 12-dic: antes entraban los 75 de silencio inicial completos.
        $this->assertSame(44 + (15 + 150 + 50) * 320, filesize($wav));
    }

    /** 20 ms de ruido de línea: con energía, pero bajo el umbral de voz (RMS ~ 200). */
    private function ruido(): string
    {
        $pcm = '';
        for ($i = 0; $i < 160; $i++) {
            $pcm .= pack('v', (int) (280 * sin($i / 3)) & 0xFFFF);
        }
        return $this->frame(0x10, $pcm);
    }

    public function test_de_la_espera_antes_de_hablar_solo_quedan_300_ms(): void
    {
        // 1.7 s de silencio, luego 300 ms de ruido de línea justo antes de hablar, 0.5 s de voz y 1 s de silencio.
        $this->mandarDespues(str_repeat($this->silencio(), 85) . str_repeat($this->ruido(), 15)
            . str_repeat($this->voz(), 25) . str_repeat($this->silencio(), 50));

        $wav = $this->socket->escucharTurno(800, 10);

        $this->assertNotNull($wav);
        $this->assertSame(44 + (15 + 25 + 40) * 320, filesize($wav), 'solo 300 ms de antes de hablar');
        // Y son los ÚLTIMOS 300 ms (el arranque de la palabra), no los primeros: el WAV empieza con el ruido.
        $datos = file_get_contents($wav);
        $ruido = substr($this->ruido(), 3);
        $this->assertSame(str_repeat($ruido, 15), substr($datos, 44, 15 * 320));
        $this->assertSame(substr($this->voz(), 3), substr($datos, 44 + 15 * 320, 320));
    }

    public function test_si_empieza_a_hablar_enseguida_no_se_agrega_nada(): void
    {
        // Solo 100 ms antes de hablar: entran esos 5 frames y nada más.
        $this->mandarDespues(str_repeat($this->silencio(), 5) . str_repeat($this->voz(), 25) . str_repeat($this->silencio(), 50));

        $wav = $this->socket->escucharTurno(800, 10);

        $this->assertNotNull($wav);
        $this->assertSame(44 + (5 + 25 + 40) * 320, filesize($wav));
    }

    public function test_el_fin_del_turno_no_cambia_con_el_recorte(): void
    {
        // Mucha espera y una pausa de 600 ms a media frase (menos que el corte de 800): sigue siendo un turno.
        $this->mandarDespues(str_repeat($this->silencio(), 60) . str_repeat($this->voz(), 20) . str_repeat($this->silencio(), 30)
            . str_repeat($this->voz(), 20) . str_repeat($this->silencio(), 50));

        $wav = $this->socket->escucharTurno(800, 10);

        $this->assertNotNull($wav);
        $this->assertSame(44 + (15 + 20 + 30 + 20 + 40) * 320, filesize($wav));
    }

    public function test_un_si_rapido_no_cuenta_como_silencio(): void
    {
        // 140 ms de voz (menos del mínimo para transcribir) y luego silencio.
        $this->mandarDespues(str_repeat($this->voz(), 7) . str_repeat($this->silencio(), 120));
        $this->assertNull($this->socket->escucharTurno(1000, 2));
        $this->assertTrue($this->socket->vozCorta());

        // Silencio de verdad.
        $this->mandarDespues(str_repeat($this->silencio(), 120));
        $this->assertNull($this->socket->escucharTurno(1000, 2));
        $this->assertFalse($this->socket->vozCorta());
    }

    public function test_un_si_de_200_ms_si_se_transcribe(): void
    {
        $this->mandarDespues(str_repeat($this->voz(), 11) . str_repeat($this->silencio(), 60));

        $this->assertNotNull($this->socket->escucharTurno(1000, 2));
    }

    public function test_colgar_entre_lo_acumulado_se_nota(): void
    {
        fwrite($this->asterisk, str_repeat($this->voz(), 5) . $this->frame(0x00));
        $this->socket->drenar();

        $this->assertTrue($this->socket->colgado());
        $this->assertNull($this->socket->escucharTurno(800, 10));
    }

    public function test_la_frase_de_espera_suena_en_otro_proceso_y_luego_silencio(): void
    {
        $pcm = $this->tmp . '/frase.pcm';
        file_put_contents($pcm, str_repeat("\x11\x22", 160 * 10)); // 10 frames

        $fondo = $this->socket->reproducirDeFondo($pcm);
        $this->assertNotNull($fondo);
        usleep(400_000); // mientras tanto, «se piensa la respuesta»
        $this->socket->detenerFondo($fondo);

        $frames = $this->leerFramesDelServidor();
        $this->assertFalse($this->socket->colgado());
        $this->assertGreaterThanOrEqual(10, count($frames), 'la frase completa');
        $this->assertGreaterThan(10, count($frames), 'y silencio después, para mantener viva la línea');
        $this->assertSame([0x10], array_values(array_unique(array_column($frames, 'tipo'))));
        $this->assertSame([320], array_values(array_unique(array_column($frames, 'len'))));
    }

    public function test_detener_deja_terminar_la_frase(): void
    {
        $pcm = $this->tmp . '/frase.pcm';
        file_put_contents($pcm, str_repeat("\x11\x22", 160 * 25)); // 0.5 s

        $fondo = $this->socket->reproducirDeFondo($pcm);
        $this->socket->detenerFondo($fondo); // de inmediato

        $this->assertGreaterThanOrEqual(25, count($this->leerFramesDelServidor()));
    }

    public function test_si_cuelgan_mientras_suena_el_fondo_se_nota(): void
    {
        $fondo = $this->socket->reproducirDeFondo(null);
        usleep(100_000);
        // shutdown y no fclose: el proceso de fondo heredó este extremo y lo mantendría abierto.
        stream_socket_shutdown($this->asterisk, STREAM_SHUT_RDWR);
        usleep(100_000);
        $this->socket->detenerFondo($fondo);

        $this->assertTrue($this->socket->colgado());
    }

    public function test_colgar_mientras_habla_corta_la_respuesta(): void
    {
        $pcm = $this->tmp . '/respuesta.pcm';
        file_put_contents($pcm, str_repeat("\x00\x01", 160 * 100)); // 2 s
        fwrite($this->asterisk, $this->frame(0x00));

        $t0 = microtime(true);
        $this->socket->enviarAudio($pcm);

        $this->assertTrue($this->socket->colgado());
        $this->assertLessThan(1.0, microtime(true) - $t0, 'no termina de decir los 2 s');
    }

    public function test_colgar_al_despedirse_manda_silencio_y_luego_el_aviso_de_error(): void
    {
        $t0 = microtime(true);
        $this->socket->colgarLlamada();

        $frames = $this->leerFramesDelServidor();
        $this->assertGreaterThanOrEqual(0.35, microtime(true) - $t0, 'deja terminar la despedida');
        $this->assertSame(0xff, end($frames)['tipo'], 'el aviso de error hace que Asterisk cuelgue en vez de seguir a la cola');
        $this->assertCount(20, array_filter($frames, fn ($f) => $f['tipo'] === 0x10));
    }

    public function test_si_ya_colgaron_no_se_manda_nada(): void
    {
        fwrite($this->asterisk, $this->frame(0x00));
        $this->socket->drenar();
        $this->socket->colgarLlamada();

        $this->assertSame([], $this->leerFramesDelServidor());
    }

    // ── Soltar la llamada a la cola (9-dic) ──────────────────────────────────────────────────
    // Al pasar a un grupo desde el conmutador de Campañas, el bot declinó (fuera de horario) y
    // la llamada se colgó en vez de seguir a la cola. Cerrar con audio sin leer manda RST, y
    // Asterisk lo toma como error. Estas pruebas van por TCP de verdad, como Asterisk.

    /**
     * Un «Asterisk» en otro proceso: se conecta, manda el UUID y audio cada 20 ms, y anota cómo
     * terminó: HANGUP (llegó el aviso de colgar: sigue al plan de marcado), RESET (error: cuelga)
     * o EOF (cierre normal).
     *
     * @return array{0: resource, 1: int, 2: string} [conexión del lado del bot, pid, archivo del resultado]
     */
    private function asteriskPorTcp(): array
    {
        $servidor = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        $this->assertNotFalse($servidor, $errstr);
        $puerto = (int) substr(strrchr(stream_socket_get_name($servidor, false), ':'), 1);
        $resultado = $this->tmp . '/asterisk-' . uniqid() . '.txt';

        $pid = pcntl_fork();
        if ($pid === 0) {
            // Con la extensión sockets para ver el errno exacto (PHP lo esconde en fread). Igual que
            // app_audiosocket: si no puede mandar el audio del canal o leer, es error y cuelga (RESET);
            // el aviso de colgar (HANGUP) o un cierre normal (EOF) siguen al plan de marcado.
            $c = socket_create(AF_INET, SOCK_STREAM, SOL_TCP);
            socket_connect($c, '127.0.0.1', $puerto);
            socket_write($c, $this->frame(0x01, random_bytes(16)));
            $esperar = fn ($errno) => $errno === SOCKET_EAGAIN || $errno === SOCKET_EWOULDBLOCK;
            $fin = 'TIEMPO';
            $limite = microtime(true) + 3;
            while (microtime(true) < $limite) {
                if (@socket_send($c, $this->silencio(), 323, MSG_DONTWAIT) === false) {
                    $errno = socket_last_error($c);
                    socket_clear_error($c);
                    if (! $esperar($errno)) {
                        $fin = 'RESET';   // «Failed to forward channel frame to AudioSocket»
                        break;
                    }
                }
                $buf = '';
                $n = @socket_recv($c, $buf, 8192, MSG_DONTWAIT);
                if ($n === false) {
                    $errno = socket_last_error($c);
                    socket_clear_error($c);
                    if (! $esperar($errno)) {
                        $fin = 'RESET';   // «Failed to read header from AudioSocket»
                        break;
                    }
                } elseif ($n === 0) {
                    $fin = 'EOF';
                    break;
                } elseif (str_starts_with($buf, "\x00\x00\x00")) {
                    $fin = 'HANGUP';
                    break;
                }
                usleep(20_000);
            }
            file_put_contents($resultado, $fin);
            @socket_close($c);
            posix_kill(posix_getpid(), SIGKILL);
        }

        $conn = stream_socket_accept($servidor, 3);
        fclose($servidor);
        stream_set_timeout($conn, 5);

        return [$conn, $pid, $resultado];
    }

    private function comoTermino(int $pid, string $resultado): string
    {
        pcntl_waitpid($pid, $estado);
        return is_file($resultado) ? (string) file_get_contents($resultado) : 'SIN RESULTADO';
    }

    public function test_cerrar_con_audio_sin_leer_le_llega_a_asterisk_como_error(): void
    {
        // Así declinaba el bot: lee el UUID y cierra, con audio ya en camino. Esto es lo que colgaba.
        [$conn, $pid, $resultado] = $this->asteriskPorTcp();
        $this->assertNotNull((new AudioSocketServer($conn))->leerUuid());
        usleep(150_000);   // llega audio mientras el bot decide
        fclose($conn);

        $this->assertSame('RESET', $this->comoTermino($pid, $resultado));
    }

    public function test_soltar_avisa_de_colgar_y_espera_a_que_asterisk_cierre(): void
    {
        [$conn, $pid, $resultado] = $this->asteriskPorTcp();
        $socket = new AudioSocketServer($conn);
        $this->assertNotNull($socket->leerUuid());
        usleep(150_000);

        $t0 = microtime(true);
        $socket->soltar();

        $this->assertSame('HANGUP', $this->comoTermino($pid, $resultado), 'Asterisk recibe el aviso y sigue al plan de marcado');
        $this->assertLessThan(1.5, microtime(true) - $t0, 'suelta en cuanto Asterisk cierra');
        $this->assertFalse(is_resource($conn), 'la conexión queda cerrada');
    }

    public function test_soltar_conexion_sin_envolver_tambien_avisa(): void
    {
        // Lo que usa el proceso hijo si atenderLlamada() regresa sin cerrar o truena.
        [$conn, $pid, $resultado] = $this->asteriskPorTcp();
        usleep(150_000);
        AudioSocketServer::soltarConexion($conn);

        $this->assertSame('HANGUP', $this->comoTermino($pid, $resultado));
        AudioSocketServer::soltarConexion($conn);   // ya cerrada: no hace nada ni truena
    }

    public function test_soltar_si_ya_colgaron_solo_cierra(): void
    {
        fwrite($this->asterisk, $this->frame(0x00));
        $this->socket->drenar();
        $this->socket->soltar();

        $this->assertSame([], $this->leerFramesDelServidor());
    }

    public function test_soltar_no_espera_mas_del_limite_si_asterisk_no_cierra(): void
    {
        $t0 = microtime(true);
        $this->socket->soltar(0.3);
        $tardo = microtime(true) - $t0;

        $this->assertGreaterThanOrEqual(0.25, $tardo);
        $this->assertLessThan(1.0, $tardo);
        $frames = $this->leerFramesDelServidor();
        $this->assertSame([['tipo' => 0x00, 'len' => 0]], $frames, 'solo el aviso de colgar');
    }
}
