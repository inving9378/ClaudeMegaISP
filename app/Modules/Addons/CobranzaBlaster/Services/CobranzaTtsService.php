<?php

namespace App\Modules\Addons\CobranzaBlaster\Services;

use App\Modules\Addons\IA\Services\IA;
use App\Modules\Addons\IA\Services\IANoConfigurada;
use App\Modules\Addons\VoIP\Services\Voz\NormalizadorAudio;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Voz de las llamadas de Campañas/Blaster. La llave, la URL y el modelo salen de
 * Integraciones → Módulos IA (clave "cobranza.voz") y se leen en CADA audio:
 * cambiar la llave aplica de inmediato aunque el servicio sea singleton.
 * Sin asignación no hay voz (se registra el motivo y la llamada no se arma).
 *
 * Desde el 24-nov cada campaña elige voz, velocidad y tono, y se escucha desde el alta
 * (muestra()). El tono son instrucciones de habla: solo las entienden los modelos gpt-4o.
 */
class CobranzaTtsService
{
    private const CLAVE_IA = 'cobranza.voz';

    public const VOCES = [
        'nova'    => 'Nova (mujer, recomendada)',
        'shimmer' => 'Shimmer (mujer)',
        'alloy'   => 'Alloy (neutral)',
        'echo'    => 'Echo (hombre)',
        'onyx'    => 'Onyx (hombre, grave)',
        'fable'   => 'Fable (neutral)',
    ];

    public const TONOS = [
        'amable'    => ['Amable', 'Habla en español de México con un tono amable, cálido y cordial, sin prisa.'],
        'formal'    => ['Formal', 'Habla en español de México con un tono formal, profesional y claro.'],
        'firme'     => ['Firme', 'Habla en español de México con un tono firme y serio, respetuoso pero directo.'],
        'alegre'    => ['Alegre', 'Habla en español de México con un tono alegre y entusiasta.'],
        'tranquilo' => ['Tranquilo', 'Habla en español de México con calma y pausado, pronunciando los números con claridad.'],
    ];

    public const VELOCIDAD_DEFECTO = 0.95;
    public const VELOCIDAD_MIN     = 0.5;
    public const VELOCIDAD_MAX     = 1.5;

    /** Mensaje de cobranza de siempre; la nota de la campaña lo reemplaza y puede usar las mismas variables. */
    /** Lo que se cambia por los datos de cada cliente (solo con «Solo los que deben»). */
    public const VARIABLES = ['{nombre}', '{saldo}', '{fecha}', '{numero_cliente}'];

    public static function tieneVariables(?string $texto): bool
    {
        $texto = self::normalizarVariables($texto);

        return str_replace(self::VARIABLES, '', $texto) !== $texto;
    }

    /** «{Nombre}», «{ SALDO }», «{Numero Cliente}» → la variable (29-nov: se leían en voz alta). */
    public static function normalizarVariables(?string $texto): string
    {
        return (string) preg_replace_callback('/\{\s*([\p{L}_ ]{1,30}?)\s*\}/u', function ($m) {
            $variable = '{' . mb_strtolower(str_replace(' ', '_', strtr($m[1], ['ú' => 'u', 'Ú' => 'u']))) . '}';

            return in_array($variable, self::VARIABLES, true) ? $variable : $m[0];
        }, (string) $texto);
    }

    /**
     * Lo que tiene forma de variable ({monto}, {saldo_total}, {Cliente}) y no es una: se leería
     * tal cual en la llamada. Un texto entre llaves («{de 10 a 12}») no cuenta: se lee bien.
     */
    public static function variablesDesconocidas(?string $texto): array
    {
        preg_match_all('/\{\s*[\p{L}_]{2,30}\s*\}/u', self::normalizarVariables($texto), $m);

        return array_values(array_unique(array_diff($m[0], self::VARIABLES)));
    }

    public const PLANTILLA_COBRANZA = 'Estimado {nombre}, le habla Meganet Telecomunicaciones. '
        . 'Su saldo vencido es de {saldo} pesos. '
        . 'Le solicitamos realizar su pago antes del {fecha}. '
        . 'Su número de cliente es {numero_cliente}. '
        . 'Gracias por su atención.';

    /** Datos de ejemplo para escuchar la nota desde el alta (no son de ningún cliente). */
    public const EJEMPLO = ['nombre' => 'Juan Pérez', 'monto' => 350.0, 'numero_cliente' => '12345'];

    /**
     * Sube cuando cambia cómo se procesa el audio (27-nov: volumen normalizado; 29-nov:
     * NormalizadorAudio): así las campañas en curso vuelven a generar su audio en vez de
     * reusar el de antes.
     */
    private const VERSION_AUDIO = 3;

    protected string $audioBasePath;
    protected string $voice;

    /** Por qué no salió la última voz, en palabras de la pantalla (null = salió). */
    protected ?string $ultimoError = null;

    public function __construct()
    {
        $this->voice         = (string) config('cobranza.blaster_tts_voice', 'nova');
        $this->audioBasePath = (string) config('cobranza.blaster_audio_base_path');
    }

    /**
     * Por qué generateAudio()/generateAudioCached() devolvieron '' (4-dic: el Sandbox solo decía
     * «No se pudo generar la voz» y el motivo, p. ej. la carpeta de audios, quedaba en el log).
     */
    public function ultimoError(): ?string
    {
        return $this->ultimoError;
    }

    /**
     * ¿Se puede dejar la voz en la carpeta de audios? null = sí (la crea si puede); si no, qué
     * pasa y qué hacer. La carpeta la deja «Instalar dependencias» de VoIP (paso 55).
     */
    public static function problemaCarpeta(string $dir): ?string
    {
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            return "Falta la carpeta de audios del servidor ({$dir}). La crea «Instalar dependencias» de VoIP.";
        }
        if (!is_writable($dir)) {
            return "No se puede escribir en la carpeta de audios del servidor ({$dir}). Lo arregla «Instalar dependencias» de VoIP.";
        }

        return null;
    }

    /** Audio de una llamada (uno por llamada: el texto lleva los datos del cliente). */
    public function generateAudio(int $llamadaId, string $texto, array $voz = []): string
    {
        $this->ultimoError = null;
        // El nombre lleva el texto: si entre intentos cambia el saldo, se genera de nuevo
        // (antes se reusaba el primer audio con el saldo viejo).
        $cacheKey   = "blaster_{$llamadaId}_" . substr(md5(self::VERSION_AUDIO . '|' . $texto . '|' . json_encode($voz)), 0, 10);
        $outputPath = $this->audioBasePath . $cacheKey . '.wav';

        if (file_exists($outputPath)) {
            // Se reusa (11-dic, auditoría): con la fecha al día, la limpieza no lo borra mientras timbra.
            @touch($outputPath);
            return $outputPath;
        }
        foreach (glob($this->audioBasePath . "blaster_{$llamadaId}_*.wav") ?: [] as $anterior) {
            @unlink($anterior);
        }

        $mp3Path = sys_get_temp_dir() . "/{$cacheKey}.mp3";
        $success = $this->callOpenAiTts($texto, $mp3Path, $voz);

        if (!$success) {
            Log::error("CobranzaTtsService: falló TTS para llamada #{$llamadaId}");
            return '';
        }

        $this->convertToWav($mp3Path, $outputPath);
        @unlink($mp3Path);

        return file_exists($outputPath) ? $outputPath : '';
    }

    /** Un solo audio para todas las llamadas con el mismo texto y la misma voz. */
    public function generateAudioCached(string $slot, string $texto, array $voz = []): string
    {
        $this->ultimoError = null;
        $voz        = $voz === [] ? [] : $this->normalizarVoz($voz);
        $slug       = 'slot_' . md5(self::VERSION_AUDIO . '|' . ($voz === [] ? $texto : $texto . '|' . json_encode($voz)));
        $outputPath = $this->audioBasePath . $slug . '.wav';

        if (file_exists($outputPath)) {
            @touch($outputPath);   // en uso: limpiarAudiosViejos() no lo borra
            return $outputPath;
        }

        $mp3Path = sys_get_temp_dir() . "/{$slug}.mp3";
        $success = $this->callOpenAiTts($texto, $mp3Path, $voz);

        if (!$success) {
            return '';
        }

        $this->convertToWav($mp3Path, $outputPath);
        @unlink($mp3Path);

        return file_exists($outputPath) ? $outputPath : '';
    }

    /**
     * Texto de una llamada de cobranza: la nota de la campaña (o el mensaje de siempre si no
     * hay nota) con {nombre}, {saldo}, {fecha} y {numero_cliente} del cliente.
     *
     * 27-nov: el saldo y la fecha van como se dicen («350 pesos con 50 centavos», «30 de
     * noviembre»): antes se leía «350.00» y «30/11/2026». Sin fecha fin, «antes del {fecha}»
     * queda «a la brevedad» (antes decía «antes del la brevedad posible»).
     *
     * @param ?string $fecha la fecha ya hablada (fechaParaVoz()); null = la campaña no tiene fecha fin
     */
    public function textoCobranza(?string $nota, string $nombre, float $monto, ?string $fecha, string $numCliente): string
    {
        $plantilla = trim((string) $nota) !== '' ? self::normalizarVariables(trim((string) $nota)) : self::PLANTILLA_COBRANZA;

        $fecha = trim((string) $fecha);
        if ($fecha === '') {
            $plantilla = preg_replace('/\s*\b(?:antes del?|a más tardar el|para el|el)\s+\{fecha\}/iu', ' a la brevedad', $plantilla);
            $fecha = 'a la brevedad';
        }

        $plantilla = preg_replace('/\{saldo\}(\s+pesos\b)?/u', self::montoParaVoz($monto), $plantilla);

        return strtr($plantilla, [
            '{nombre}'         => $nombre,
            '{fecha}'          => $fecha,
            '{numero_cliente}' => $this->separarDigitos($numCliente),
        ]);
    }

    /** «1234.5» → «1,234 pesos con 50 centavos»; «350» → «350 pesos»; «1» → «1 peso». */
    public static function montoParaVoz(float $monto): string
    {
        $centavos = (int) round(abs($monto) * 100);
        $pesos = intdiv($centavos, 100);
        $resto = $centavos % 100;

        $texto = number_format($pesos) . ($pesos === 1 ? ' peso' : ' pesos');
        if ($resto > 0) {
            $texto .= ' con ' . $resto . ($resto === 1 ? ' centavo' : ' centavos');
        }

        return $texto;
    }

    /** «2026-11-30» → «30 de noviembre» (con el año si no es el actual); null sin fecha. */
    public static function fechaParaVoz($fecha): ?string
    {
        if ($fecha === null || $fecha === '') {
            return null;
        }
        try {
            $f = Carbon::parse($fecha)->locale('es');
        } catch (\Throwable) {
            return null;
        }

        return $f->isoFormat($f->year === Carbon::now()->year ? 'D [de] MMMM' : 'D [de] MMMM [de] YYYY');
    }

    /**
     * La nota con los datos de ejemplo, para escucharla desde el alta. Las variables solo se llenan
     * cuando la campaña es «solo los que deben» (27-nov: antes, cuando el tipo era cobranza).
     */
    public function textoDeEjemplo(string $nota, bool $soloDeudores, ?string $fecha): string
    {
        if (! $soloDeudores) {
            return trim($nota);
        }

        return $this->textoCobranza($nota, self::EJEMPLO['nombre'], self::EJEMPLO['monto'], $fecha, self::EJEMPLO['numero_cliente']);
    }

    /**
     * MP3 para escuchar desde el navegador.
     *
     * @return array{ok: true, mp3: string}|array{ok: false, error: string}
     */
    public function muestra(string $texto, array $voz): array
    {
        return $this->pedirAudio($texto, $voz);
    }

    /** Lo que el alta necesita para armar los controles de voz. */
    public function opciones(): array
    {
        $modelo = null;
        $motivo = null;
        try {
            $modelo = (string) IA::credencialesPara(self::CLAVE_IA)['modelo'];
        } catch (IANoConfigurada $e) {
            $motivo = $e->getMessage();
        } catch (\Throwable $e) {
            $motivo = 'No se pudo leer la voz asignada en Asistente IA → Base de conocimiento → Hijas.';
        }

        return [
            'asignada'     => $modelo !== null,
            'motivo'       => $motivo,
            'modelo'       => $modelo,
            'soporta_tono' => self::soportaTono($modelo),
            'voces'        => collect(self::VOCES)->map(fn ($e, $id) => ['id' => $id, 'etiqueta' => $e])->values()->all(),
            'tonos'        => collect(self::TONOS)->map(fn ($t, $id) => ['id' => $id, 'etiqueta' => $t[0]])->values()->all(),
            'voz'          => array_key_exists($this->voice, self::VOCES) ? $this->voice : 'nova',
            'velocidad'    => ['defecto' => self::VELOCIDAD_DEFECTO, 'min' => self::VELOCIDAD_MIN, 'max' => self::VELOCIDAD_MAX],
            'plantilla'    => self::PLANTILLA_COBRANZA,
        ];
    }

    /** El tono (instrucciones de habla) solo lo entienden los modelos gpt-4o; tts-1 no. */
    public static function soportaTono(?string $modelo): bool
    {
        return $modelo !== null && str_starts_with($modelo, 'gpt-4o');
    }

    /** Cuerpo de /audio/speech con la voz de la campaña. */
    public function cuerpo(string $texto, string $modelo, array $voz): array
    {
        $voz    = $this->normalizarVoz($voz);
        $cuerpo = [
            'model'           => $modelo,
            'input'           => $texto,
            'voice'           => $voz['voz'],
            'response_format' => 'mp3',
            'speed'           => $voz['velocidad'],
        ];

        if ($voz['tono'] !== null && self::soportaTono($modelo)) {
            $cuerpo['instructions'] = self::TONOS[$voz['tono']][1];
        }

        return $cuerpo;
    }

    /** @return array{voz: string, velocidad: float, tono: ?string} */
    private function normalizarVoz(array $voz): array
    {
        $nombre    = $voz['voz'] ?? null;
        $velocidad = isset($voz['velocidad']) && is_numeric($voz['velocidad']) ? (float) $voz['velocidad'] : self::VELOCIDAD_DEFECTO;
        $tono      = $voz['tono'] ?? null;

        return [
            'voz'       => is_string($nombre) && array_key_exists($nombre, self::VOCES) ? $nombre : $this->voice,
            'velocidad' => round(min(self::VELOCIDAD_MAX, max(self::VELOCIDAD_MIN, $velocidad)), 2),
            'tono'      => is_string($tono) && array_key_exists($tono, self::TONOS) ? $tono : null,
        ];
    }

    private function separarDigitos(string $valor): string
    {
        // "12345" → "1 2 3 4 5" para que TTS pronuncie dígito a dígito
        return implode(' ', str_split(preg_replace('/\D/', '', $valor)));
    }

    private function callOpenAiTts(string $texto, string $destino, array $voz = []): bool
    {
        $r = $this->pedirAudio($texto, $voz);
        if (!$r['ok']) {
            $this->ultimoError = $r['error'];
            return false;
        }

        @mkdir(dirname($destino), 0755, true);
        file_put_contents($destino, $r['mp3']);

        return true;
    }

    /** @return array{ok: true, mp3: string}|array{ok: false, error: string} */
    private function pedirAudio(string $texto, array $voz): array
    {
        try {
            $c = IA::credencialesPara(self::CLAVE_IA);
        } catch (IANoConfigurada $e) {
            Log::error('CobranzaTtsService: ' . $e->getMessage());
            return ['ok' => false, 'error' => $e->getMessage()];
        }

        try {
            $response = Http::withToken((string) $c['llave'])
                ->timeout(30)
                ->post($c['base'] . '/audio/speech', $this->cuerpo($texto, (string) $c['modelo'], $voz));

            if (!$response->successful()) {
                Log::error('OpenAI TTS error', ['status' => $response->status(), 'body' => $response->body()]);
                return ['ok' => false, 'error' => "El servicio de voz respondió {$response->status()}: "
                    . ($response->json('error.message') ?? 'sin detalle')];
            }

            // tts-1: $0.015 / 1000 caracteres (tts-1-hd el doble)
            $costo = (mb_strlen($texto) / 1000) * ($c['modelo'] === 'tts-1-hd' ? 0.030 : 0.015);
            IA::registrarUsoIntegracion($c['integracion'], self::CLAVE_IA, round($costo, 6));

            return ['ok' => true, 'mp3' => $response->body()];

        } catch (\Throwable $e) {
            Log::error('OpenAI TTS excepción', ['error' => $e->getMessage()]);
            return ['ok' => false, 'error' => 'El servicio de voz no contestó. Revisa la IA «Voz de Campañas» en Asistente IA → Base de conocimiento → Hijas.'];
        }
    }

    private function convertToWav(string $mp3, string $wav): void
    {
        // Asterisk requiere WAV 8kHz mono 16-bit (ulaw compatible). La carpeta la crea
        // «Instalar dependencias» (grupo asterisk, con escritura para la app); si no está
        // o no se puede escribir, se dice en el log en vez de fallar callado (25-nov).
        if ($problema = self::problemaCarpeta(dirname($wav))) {
            $this->ultimoError = $problema;
            Log::error("CobranzaTtsService: {$problema}");
            return;
        }

        // Volumen parejo (NormalizadorAudio, igual que la voz de la asistente). 29-nov: el loudnorm
        // de antes dejaba casi muda una nota corta («Gracias por su pago.» salía a -35 dB).
        // A un archivo temporal y luego en su lugar (11-dic, auditoría): un worker que muere a media
        // conversión dejaba un WAV cortado con el nombre final, y ese se reusaba (el compartido, siempre).
        $tmp = dirname($wav) . '/.tmp-' . getmypid() . '-' . basename($wav);
        $proceso = NormalizadorAudio::procesoConvertir($mp3, $tmp, NormalizadorAudio::ganancia(NormalizadorAudio::medir($mp3)), false, 'wav');
        try {
            $proceso->run();
        } catch (\Throwable $e) {
            Log::error('CobranzaTtsService: ffmpeg no terminó — ' . $e->getMessage());
        }
        if (! $proceso->isSuccessful() || ! is_file($tmp) || filesize($tmp) === 0 || ! @rename($tmp, $wav)) {
            @unlink($tmp);
            $this->ultimoError = 'No se pudo convertir la voz para la central (ffmpeg). El detalle quedó en el log; ffmpeg lo instala «Instalar dependencias» de VoIP.';
            Log::error('CobranzaTtsService: ffmpeg no pudo convertir la voz a WAV (código ' . $proceso->getExitCode() . ')', [
                'salida' => mb_substr($proceso->getErrorOutput(), -500),
            ]);
            return;
        }
        // Asterisk lo lee por el grupo de la carpeta.
        @chmod($wav, 0644);
    }

    /**
     * Borra los audios de llamadas de más de $dias días (25-nov): sale uno por llamada y
     * sin esto llenaban el disco. Si una llamada vieja se reintenta, se genera de nuevo.
     */
    /** Días sin usarse tras los que se borra un audio compartido (slot_*: mensaje igual para todos, conmutador). */
    public const DIAS_AUDIO_COMPARTIDO = 30;

    /**
     * Borra los audios por llamada de hace más de $dias días y los compartidos sin usarse en
     * DIAS_AUDIO_COMPARTIDO días (6-dic: antes los compartidos no se borraban nunca; cada texto o voz
     * nueva de una campaña o de su conmutador dejaba uno más). Uno compartido que se vuelve a usar se
     * genera de nuevo.
     */
    public function limpiarAudiosViejos(int $dias = 3): void
    {
        // .tmp-*: lo que dejó una conversión cortada (11-dic).
        foreach (['blaster_*.wav' => $dias, 'slot_*.wav' => self::DIAS_AUDIO_COMPARTIDO, '.tmp-*.wav' => 1] as $patron => $d) {
            $limite = time() - $d * 86400;
            foreach (glob($this->audioBasePath . $patron) ?: [] as $archivo) {
                if (@filemtime($archivo) < $limite) {
                    @unlink($archivo);
                }
            }
        }
    }
}
