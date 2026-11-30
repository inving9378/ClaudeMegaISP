<?php

namespace Tests\Unit\VoIP;

use App\Modules\Addons\VoIP\Services\Voz\NormalizadorAudio;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * Volumen de la voz que sale por teléfono (29-nov). El loudnorm de un solo paso dejaba casi
 * mudos los audios de menos de ~3 s; con ganancia medida + limitador sale parejo.
 */
class NormalizadorAudioTest extends TestCase
{
    private string $tmp;

    protected function setUp(): void
    {
        $this->tmp = sys_get_temp_dir() . '/normalizador-' . uniqid();
        mkdir($this->tmp);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->tmp));
    }

    /** Un MP3 con medio segundo de silencio, $segundos de tono a -20 dB (como el MP3 de OpenAI) y otro medio de silencio. */
    private function mp3(float $segundos): string
    {
        $mp3 = "{$this->tmp}/tono-{$segundos}.mp3";
        (new Process(['ffmpeg', '-y', '-loglevel', 'error',
            '-f', 'lavfi', '-i', 'anullsrc=r=24000:cl=mono:d=0.5',
            '-f', 'lavfi', '-i', "sine=frequency=300:sample_rate=24000:duration={$segundos}",
            '-f', 'lavfi', '-i', 'anullsrc=r=24000:cl=mono:d=0.5',
            '-filter_complex', '[1]volume=0.9[t];[0][t][2]concat=n=3:v=0:a=1', $mp3]))->mustRun();

        return $mp3;
    }

    private function volumenMedio(string $pcm): float
    {
        $p = new Process(['ffmpeg', '-hide_banner', '-f', 's16le', '-ar', '8000', '-ac', '1', '-i', $pcm, '-af', 'volumedetect', '-f', 'null', '-']);
        $p->run();
        preg_match('/mean_volume: (-?[\d.]+) dB/', $p->getErrorOutput(), $m);

        return (float) $m[1];
    }

    public function test_un_audio_corto_sale_con_el_mismo_volumen_que_uno_largo(): void
    {
        $sonoridad = [];
        foreach (['1.2', '2', '6'] as $segundos) {
            $mp3 = $this->mp3((float) $segundos);
            $wav = "{$this->tmp}/{$segundos}.wav";
            NormalizadorAudio::procesoConvertir($mp3, $wav, NormalizadorAudio::ganancia(NormalizadorAudio::medir($mp3)), false, 'wav')->mustRun();
            $sonoridad[$segundos] = NormalizadorAudio::medir($wav);
        }

        foreach ($sonoridad as $segundos => $lufs) {
            $this->assertNotNull($lufs, "{$segundos} s salió mudo");
            $this->assertEqualsWithDelta(NormalizadorAudio::LUFS, $lufs, 2.0, "{$segundos} s quedó en {$lufs} LUFS");
        }
    }

    public function test_la_conversion_cruda_es_lo_que_manda_audiosocket(): void
    {
        $mp3 = $this->mp3(1.0);
        $pcm = "{$this->tmp}/crudo.pcm";
        NormalizadorAudio::procesoConvertir($mp3, $pcm, 3.0)->mustRun();

        // 8 kHz, 16 bits, mono, sin cabecera: 2 s = 32,000 bytes (±1 frame de 20 ms).
        $this->assertEqualsWithDelta(32000, filesize($pcm), 320);
        $this->assertGreaterThan(-30, $this->volumenMedio($pcm));
    }

    public function test_recortar_quita_los_silencios_de_las_orillas(): void
    {
        $mp3 = $this->mp3(1.0);
        $con = "{$this->tmp}/con.pcm";
        $sin = "{$this->tmp}/sin.pcm";
        NormalizadorAudio::procesoConvertir($mp3, $con, 0.0)->mustRun();
        NormalizadorAudio::procesoConvertir($mp3, $sin, 0.0, true)->mustRun();

        $this->assertGreaterThan(1.8, filesize($con) / 16000);
        $this->assertLessThan(1.4, filesize($sin) / 16000);
    }

    public function test_ganancia_acotada_y_sin_medicion_no_se_toca(): void
    {
        $this->assertSame(4.0, NormalizadorAudio::ganancia(-20.0));
        $this->assertSame(15.0, NormalizadorAudio::ganancia(-50.0));
        $this->assertSame(-10.0, NormalizadorAudio::ganancia(5.0));
        $this->assertSame(0.0, NormalizadorAudio::ganancia(null));
    }

    public function test_sin_voz_no_hay_medicion(): void
    {
        $mp3 = "{$this->tmp}/silencio.mp3";
        (new Process(['ffmpeg', '-y', '-loglevel', 'error', '-f', 'lavfi', '-i', 'anullsrc=r=24000:cl=mono:d=1', $mp3]))->mustRun();

        $this->assertNull(NormalizadorAudio::medir($mp3));
    }
}
