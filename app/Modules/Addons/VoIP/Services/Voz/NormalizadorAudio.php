<?php

namespace App\Modules\Addons\VoIP\Services\Voz;

use Symfony\Component\Process\Process;

/**
 * Volumen parejo para la voz que sale por teléfono (asistente y Campañas).
 *
 * 29-nov: `loudnorm` de un solo paso dejaba casi en silencio los audios de menos de ~3 s
 * (medido: de 8 oraciones cortas, 4 salieron entre -33 y -55 dB en vez de -16). Como la
 * asistente parte cada respuesta en oraciones, en las llamadas se perdían frases enteras
 * («Gracias por comunicarte con Meganet») y un aviso corto de Campañas salía mudo. Ahora se
 * mide la sonoridad del MP3 y se aplica una ganancia fija con limitador: mismo resultado
 * con 1 s o con 30 s de audio.
 */
final class NormalizadorAudio
{
    /** Sonoridad objetivo (la que daba loudnorm cuando funcionaba). */
    public const LUFS = -16.0;

    /** Techo del limitador: -1.5 dBFS, sin recortar picos. */
    private const LIMITE = 0.841;

    private const GANANCIA_MIN = -10.0;
    private const GANANCIA_MAX = 15.0;

    /** Proceso que mide la sonoridad; su salida se lee con lufsDe(). */
    public static function procesoMedir(string $origen): Process
    {
        $proceso = new Process([
            'ffmpeg', '-hide_banner', '-nostats', '-i', $origen,
            '-af', 'loudnorm=I=' . self::LUFS . ':TP=-1.5:LRA=11:print_format=json',
            '-f', 'null', '-',
        ]);
        $proceso->setTimeout(15);

        return $proceso;
    }

    /** Sonoridad integrada (LUFS) que imprimió procesoMedir(); null si no se pudo medir o no hay voz. */
    public static function lufsDe(Process $medicion): ?float
    {
        $salida = $medicion->getErrorOutput() . $medicion->getOutput();
        if (! preg_match('/"input_i"\s*:\s*"(-?[\d.]+|-?inf)"/', $salida, $m) || ! is_numeric($m[1])) {
            return null;
        }
        $lufs = (float) $m[1];

        return $lufs < -60 ? null : $lufs;
    }

    public static function medir(string $origen): ?float
    {
        $proceso = self::procesoMedir($origen);
        try {
            $proceso->run();
        } catch (\Throwable) {
            return null;
        }

        return self::lufsDe($proceso);
    }

    /** dB que hay que subir (o bajar) para llegar a LUFS; 0 si no se pudo medir. */
    public static function ganancia(?float $lufs): float
    {
        if ($lufs === null) {
            return 0.0;
        }

        return round(max(self::GANANCIA_MIN, min(self::GANANCIA_MAX, self::LUFS - $lufs)), 2);
    }

    /**
     * Filtros de ffmpeg: ganancia fija + limitador. Con $recortar también se quitan los silencios
     * del principio y del final (el MP3 de OpenAI trae ~0.5 s en cada lado: entre dos oraciones
     * pegadas quedaba más de un segundo mudo).
     */
    public static function filtros(float $ganancia, bool $recortar = false): string
    {
        $f = [];
        if ($recortar) {
            $quitar = 'silenceremove=start_periods=1:start_duration=0:start_threshold=-50dB:start_silence=%s';
            $f[] = sprintf($quitar, '0.08');
            $f[] = 'areverse';
            $f[] = sprintf($quitar, '0.12');
            $f[] = 'areverse';
        }
        $f[] = 'volume=' . $ganancia . 'dB';
        $f[] = 'alimiter=limit=' . self::LIMITE . ':attack=5:release=50:level=disabled';

        return implode(',', $f);
    }

    /**
     * Proceso que convierte $origen (MP3) a 8 kHz mono 16 bits normalizado: PCM crudo
     * ('s16le', lo que manda AudioSocket) o WAV ('wav', lo que reproduce Asterisk).
     */
    public static function procesoConvertir(string $origen, string $destino, float $ganancia, bool $recortar = false, string $formato = 's16le'): Process
    {
        $proceso = new Process([
            'ffmpeg', '-y', '-hide_banner', '-loglevel', 'error', '-i', $origen,
            '-af', self::filtros($ganancia, $recortar),
            '-ar', '8000', '-ac', '1', '-f', $formato, '-acodec', 'pcm_s16le',
            $destino,
        ]);
        $proceso->setTimeout(15);

        return $proceso;
    }
}
