<?php

namespace Tests\Unit\VoIP;

use App\Modules\Addons\CobranzaBlaster\Services\CobranzaTtsService;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use PHPUnit\Framework\TestCase;

/**
 * 6-dic: los audios compartidos (slot_*: el mensaje igual para todos y las voces del conmutador) no se
 * borraban nunca. Ahora se borran tras DIAS_AUDIO_COMPARTIDO días sin usarse; usarlo lo renueva. En una
 * carpeta temporal, sin llamar a la voz.
 */
class AudiosCompartidosLimpiezaTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/audios-compartidos-' . bin2hex(random_bytes(4)) . '/';
        mkdir($this->dir);
        $app = new Container();
        Container::setInstance($app);
        $app->instance('config', new Repository(['cobranza' => ['blaster_audio_base_path' => $this->dir]]));
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '*') ?: []);
        rmdir($this->dir);
        Container::setInstance(null);
    }

    private function archivo(string $nombre, int $diasAtras): string
    {
        $ruta = $this->dir . $nombre;
        file_put_contents($ruta, 'RIFF');
        touch($ruta, time() - $diasAtras * 86400);

        return $ruta;
    }

    public function test_borra_lo_viejo_de_cada_tipo_y_deja_lo_demas(): void
    {
        $dias = CobranzaTtsService::DIAS_AUDIO_COMPARTIDO;
        $llamadaVieja = $this->archivo('blaster_10_abc.wav', 4);
        $llamadaNueva = $this->archivo('blaster_11_abc.wav', 1);
        $compartidoViejo = $this->archivo('slot_viejo.wav', $dias + 1);
        $compartidoReciente = $this->archivo('slot_reciente.wav', $dias - 1);
        $ajeno = $this->archivo('grabacion.wav', 400);

        (new CobranzaTtsService())->limpiarAudiosViejos();

        $this->assertFileDoesNotExist($llamadaVieja);
        $this->assertFileExists($llamadaNueva);
        $this->assertFileDoesNotExist($compartidoViejo, 'antes no se borraba nunca');
        $this->assertFileExists($compartidoReciente, 'una campaña que llama a diario lo sigue usando');
        $this->assertFileExists($ajeno, 'solo los audios de Campañas');
    }

    public function test_usar_un_audio_compartido_lo_renueva(): void
    {
        $tts = new CobranzaTtsService();
        // El archivo que el servicio busca para este texto sin voz elegida (no se llama a la voz: ya existe).
        $slug = 'slot_' . md5((new \ReflectionClassConstant(CobranzaTtsService::class, 'VERSION_AUDIO'))->getValue() . '|Para hablar con un asesor, marque 1.');
        $viejo = $this->archivo($slug . '.wav', CobranzaTtsService::DIAS_AUDIO_COMPARTIDO + 5);

        $this->assertSame($viejo, $tts->generateAudioCached('conmutador_menu', 'Para hablar con un asesor, marque 1.', []));
        clearstatcache();
        $this->assertGreaterThan(time() - 60, filemtime($viejo));

        $tts->limpiarAudiosViejos();
        $this->assertFileExists($viejo, 'recién usado: no se borra');
    }
}
