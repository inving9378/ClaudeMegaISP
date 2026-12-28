<?php

namespace App\Modules\Addons\CobranzaBlaster\Jobs;

use App\Modules\Addons\CobranzaBlaster\Models\CobranzaCampana;
use App\Modules\Addons\CobranzaBlaster\Models\CobranzaLlamada;
use App\Modules\Addons\CobranzaBlaster\Models\CobranzaLlamadaEvento;
use App\Modules\Addons\CobranzaBlaster\Models\VoipConfiguracion;
use App\Modules\Addons\CobranzaBlaster\Services\AmiConnectionService;
use App\Modules\Addons\CobranzaBlaster\Services\AudienciaCampana;
use App\Modules\Addons\CobranzaBlaster\Services\CalificacionAtencion;
use App\Modules\Addons\CobranzaBlaster\Services\CobranzaCampanaService;
use App\Modules\Addons\CobranzaBlaster\Services\CobranzaTtsService;
use App\Modules\Addons\CobranzaBlaster\Services\ConmutadorCampana;
use App\Modules\Addons\Talento\Models\TalentoEncuestaAtencion;
use App\Modules\Core\ModuleManager\Services\ModuleManagerService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Una pasada del blaster por una campaña activa (el cron cobranza:blast-activas la
 * dispara cada 5 minutos): marca a los que les toca, hasta el tope de canales.
 */
class BlastCampanaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 120;

    /** Una excepción y se da por fallido; esperar el turno (abajo) no cuenta como intento. */
    public int $maxExceptions = 1;

    /**
     * Una llamada «marcando» sin noticias de Asterisk en este tiempo se perdió (el
     * listener estuvo caído): se trata como no contestada para que no se quede ahí ni
     * ocupe un canal para siempre. El Originate se rinde a los 30 s.
     */
    public const MINUTOS_SIN_NOTICIAS = 10;

    /**
     * Si la central ya escribió el CDR de la llamada (ya colgó) y el listener no la resolvió en
     * este tiempo, se toma del CDR sin esperar los 10 minutos (5-dic: en dev, con el listener
     * caído, el Sandbox se quedaba «marcando» 10 minutos con llamadas que ya habían terminado).
     */
    public const SEGUNDOS_PARA_EL_LISTENER = 60;

    /**
     * Sin CDR y sin poder preguntarle a la central si sigue viva (12-dic), una llamada «marcando» espera
     * hasta este tiempo; después se resuelve como antes (no contestada).
     */
    public const HORAS_SIN_CENTRAL = 2;

    /**
     * Espera (segundos) para conectar y para cada respuesta cuando el cron le pregunta a la central qué llamadas
     * siguen vivas (12-dic): una central lenta no detiene al cron. Marcar conserva la suya.
     */
    public const SEGUNDOS_CENTRAL_DESDE_EL_CRON = 2.0;

    /** Si la voz falla tantas veces seguidas en una pasada, se deja para la siguiente. */
    private const FALLAS_DE_VOZ_SEGUIDAS = 3;

    /** Llamadas por pasada cuando cada una lleva su audio (ver handle). */
    public const LOTE_CON_AUDIO_POR_LLAMADA = 15;

    /** El add-on de Campañas/Blaster en /admin/modules. */
    public const ADDON = 'addon-cobranza-blaster';

    public function __construct(public int $campanaId)
    {
        $this->onQueue('cobranza');
    }

    /**
     * Un solo pase del blaster a la vez, de cualquier campaña (25-nov, segunda revisión).
     * Dos pases juntos (el de la activación y el del cron, o dos campañas en los dos
     * workers) tomaban las mismas llamadas y le marcaban dos veces al mismo cliente, y
     * se saltaban el tope de canales de la troncal.
     *
     * 29-nov: el que no consigue el turno espera 15 s y lo vuelve a intentar (hasta
     * retryUntil). Antes se descartaba, y con dos campañas activas el cron las mandaba
     * juntas a los dos workers: una se descartaba cada vez y casi no marcaba.
     */
    public function middleware(): array
    {
        // El candado vence poco después del tope del pase (120 s): si un worker muere a media pasada,
        // los que esperan turno lo consiguen antes de su retryUntil.
        // 4-dic: el candado es compartido con las pruebas del Sandbox (ProbarCampanaJob): las dos
        // marcan por la misma troncal y cuentan los mismos canales.
        return [(new WithoutOverlapping('blaster'))->shared()->releaseAfter(15)->expireAfter(180)];
    }

    /**
     * El mismo candado del middleware (mismo nombre y vencimiento), para quien marca fuera de la cola
     * (12-dic: cobranza:llamada-prueba). Quien lo tome debe soltarlo.
     */
    public static function candado(): \Illuminate\Contracts\Cache\Lock
    {
        $job = new self(0);
        $mw = $job->middleware()[0];

        return Cache::lock($mw->getLockKey($job), $mw->expiresAfter);
    }

    /** Antes del siguiente envío del cron (cada 5 min): no se juntan pases de la misma campaña. */
    public function retryUntil(): \DateTimeInterface
    {
        return now()->addMinutes(4);
    }

    public function handle(AmiConnectionService $ami, CobranzaTtsService $tts): void
    {
        // 11-dic (auditoría de llamadas): con el add-on apagado no se marca. Antes el cron seguía
        // llamando y, sin sus pantallas, nadie podía pausar la campaña.
        if (! self::addonEncendido()) {
            return;
        }

        $campana = CobranzaCampana::find($this->campanaId);

        if (!$campana || $campana->estado !== 'activa') {
            return;
        }

        // Antes de ver fechas y horario (11-dic): las «marcando» de una campaña que ya terminó su
        // día se quedaban así hasta que otra campaña entrara a su horario.
        self::recuperarSinNoticias(ami: $ami);

        // Fechas de la campaña (25-nov: antes no se revisaban). Pasado su último día, termina.
        // 4-dic: según su periodo (un día, rango o diario; el diario no termina solo).
        $fechas = $campana->hoyLlama();
        if ($fechas === 'termino') {
            $campana->update(['estado' => 'completada']);
            Log::info("BlastCampanaJob: campaña #{$campana->id} completada (pasó su fecha fin).");
            return;
        }
        if ($fechas === 'no_empieza') {
            return;
        }

        if (! self::enHorario($campana)) {
            return;
        }

        // La lista del día (4-dic): las temporales y las fijas «cada día» cargan la de hoy en la
        // primera pasada dentro de su horario (quien cumpla hoy; lo de ayer sin terminar se cierra).
        if ($campana->cargaCadaDia() && $campana->ultima_carga?->toDateString() !== now()->toDateString()) {
            app(CobranzaCampanaService::class)->cargarJornada($campana);
            $campana->refresh();
        }

        // Calificación de atención (25-dic): su lista son las llamadas que contestó Mostrador y ya cumplieron las
        // horas elegidas. Las que se cumplieron con el horario cerrado entran aquí, al abrir.
        $calificacion = null;
        if ($campana->esCalificacion()) {
            if (! CalificacionAtencion::disponible()) {
                Log::warning("BlastCampanaJob: Talento está apagado en Módulos; la campaña de calificación #{$campana->id} espera.");
                return;
            }
            $calificacion = app(CalificacionAtencion::class);
            $calificacion->cargar($campana);
        }

        // Canales simultáneos: los de la campaña o, si no se fijaron, el tope por omisión
        // (antes salían hasta 50 a la vez y la troncal rechazaba las que no cabían). Se
        // cuentan las llamadas en curso de TODAS las campañas: la troncal es una sola. 12-dic: también
        // las contestadas que siguen en la línea (antes solo las «marcando»).
        $tope    = (int) ($campana->max_canales_simultaneos ?: config('cobranza.canales_por_defecto', 10));
        $enCurso = CobranzaLlamada::canalesEnUso();
        $lote    = max(0, $tope - $enCurso);
        // Con un audio por llamada (11-dic, auditoría): cada uno tarda segundos (la IA de voz y ffmpeg)
        // y con un tope alto la pasada pasaba de los 120 s; el worker la cortaba a la mitad.
        if ($campana->solo_deudores || $calificacion) {
            $lote = min($lote, self::LOTE_CON_AUDIO_POR_LLAMADA);
        }
        if ($lote === 0) {
            return;
        }

        $llamadas = self::porMarcar($this->campanaId, $lote);

        if ($llamadas->isEmpty()) {
            // Nadie esperando turno ni en curso: la campaña terminó. Las que cargan cada día solo
            // terminan así si son de un solo día; las de rango o diario esperan la lista de mañana. La de calificación
            // espera la siguiente llamada de Mostrador: solo termina al pasar su último día.
            $acaba = ! $calificacion && (! $campana->cargaCadaDia() || $campana->periodo === 'dia');
            if ($acaba && !CobranzaLlamada::where('campana_id', $this->campanaId)->where('prueba', false)->whereIn('estado', ['pendiente', 'marcando'])->exists()) {
                $campana->update(['estado' => 'completada']);
                Log::info("BlastCampanaJob: campaña #{$campana->id} completada (ya no quedan llamadas).");
            }
            return;
        }

        // Todas las campañas salen por la troncal del módulo (Config. VoIP), sin elegir
        // otra (pedido de Irving, 23-nov). Si no está aplicada, no se marca ni se gastan
        // intentos: las llamadas esperan a que se configure.
        $config = VoipConfiguracion::first();
        if ($motivo = VoipConfiguracion::motivoSinLinea($config)) {
            Log::warning("BlastCampanaJob: {$motivo} Campaña #{$this->campanaId} en espera.");
            return;
        }
        // Con la misma limpieza que el Originate (11-dic): un «N/A» pasaba aquí, el Originate no salía
        // y cada llamada gastaba un intento sin marcar.
        if (\App\Modules\Core\Voice\TextoAsterisk::callerId($config->callerid_nombre, $config->callerid_numero) === null) {
            Log::warning("BlastCampanaJob: falta el identificador de llamada (Config. VoIP); campaña #{$this->campanaId} en espera.");
            return;
        }

        // Lo que se lee es la nota de la campaña, con su voz, velocidad y tono (pedido de
        // Irving, 24-nov). Con «solo los que deben» (27-nov; antes era el tipo cobranza) la
        // nota lleva {nombre}, {saldo}, {fecha} y {numero_cliente} y sale un audio por llamada;
        // sin eso el texto es el mismo para todos y se genera una sola vez. Las campañas de antes (sin voz
        // elegida) siguen con su mensaje de siempre: la plantilla o audio_mensaje.
        $voz  = $campana->opcionesVoz();
        $nota = $campana->hablaLaNota() ? $campana->notas : null;

        // Antes de generar las voces (6-dic): un audio compartido que se borre por viejo se vuelve a
        // generar aquí mismo, en vez de marcar con un archivo que ya no está.
        $tts->limpiarAudiosViejos();

        // Sin voz no se marca (25-nov): antes la llamada salía igual y el cliente
        // contestaba a una llamada muda.
        $audioComun = null;
        if (! $campana->solo_deudores && ! $calificacion) {
            $audioComun = $tts->generateAudioCached('campana_' . $campana->id, (string) ($nota ?? $campana->audio_mensaje), $voz);
            if ($audioComun === '') {
                Log::error("BlastCampanaJob: no se pudo generar la voz de la campaña #{$campana->id}; no se marca a nadie hasta que se pueda.");
                return;
            }
        }

        // El conmutador (6-dic): las mismas opciones para todas las llamadas de la campaña. Sin su voz
        // no se marca: el cliente oiría el mensaje sin saber qué tecla marcar.
        // La de calificación lleva sus propias teclas: del 1 al 5.
        $conmutador = $calificacion ? $calificacion->paraLlamar($tts, $voz)
            : app(ConmutadorCampana::class)->paraLlamar($campana->conmutador, $tts, $voz);
        if (! $conmutador['ok']) {
            Log::error("BlastCampanaJob: campaña #{$campana->id}: {$conmutador['error']} No se marca a nadie hasta que se pueda.");
            return;
        }
        if ($conmutador['omitidas']) {
            Log::warning("BlastCampanaJob: campaña #{$campana->id}: las teclas " . implode(', ', $conmutador['omitidas'])
                . ' del conmutador pasan a un grupo o extensión que ya no está activo; no se ofrecen.');
        }
        if ($calificacion) {
            if (! $calificacion->planListo()) {
                Log::error("BlastCampanaJob: campaña #{$campana->id}: la central no tiene el plan que guarda la calificación; no se llama a nadie. Lo deja «Instalar dependencias» de VoIP.");
                return;
            }
        } elseif ($conmutador['variables']) {
            app(ConmutadorCampana::class)->asegurarPlan();
        }

        if (!$ami->connect(false)) {
            Log::error("BlastCampanaJob: no se pudo conectar al AMI para campaña #{$this->campanaId}");
            return;
        }

        $fallasDeVoz = 0;
        $encuestas = $calificacion
            ? TalentoEncuestaAtencion::with('colaborador.user')->whereIn('id', $llamadas->pluck('encuesta_id'))->get()->keyBy('id') : collect();

        foreach ($llamadas as $llamada) {
            if (!$ami->isConnected()) {
                Log::error("BlastCampanaJob: se perdió la conexión con el AMI a media pasada (campaña #{$campana->id}); las que faltan esperan a la siguiente.");
                break;
            }
            $cmi      = $llamada->client?->client_main_information;
            $telefono = CobranzaLlamada::normalizarTelefono($llamada->telefono);

            if (!$cmi || $telefono === null) {
                $llamada->update(['estado' => 'excluida', 'proximo_intento_at' => null]);
                continue;
            }
            // El número se copió al cargar la lista (puede ser de hace días) y el nombre y el saldo se
            // leen hoy (11-dic, auditoría): si el número ya no está en su ficha, ya no es del cliente y
            // otra persona oiría su nombre y su adeudo. La de calificación va al número desde el que habló hace unas
            // horas, que puede ser su tercer teléfono, y no dice datos suyos.
            if (! $calificacion && ! in_array($telefono, AudienciaCampana::telefonosDe($cmi->phone, $cmi->phone2), true)) {
                $llamada->update(['estado' => 'excluida', 'proximo_intento_at' => null]);
                Log::info("BlastCampanaJob: llamada #{$llamada->id} (campaña #{$campana->id}) excluida: su número ya no está en la ficha del cliente.");
                continue;
            }

            if ($calificacion) {
                $encuesta = $encuestas[$llamada->encuesta_id] ?? null;
                if (! $encuesta || $encuesta->estado !== TalentoEncuestaAtencion::PENDIENTE
                    || CalificacionAtencion::yaEsTarde($encuesta, (int) $llamada->intentos, CalificacionAtencion::normalizar($campana->calificacion)['horas'])) {
                    // La encuesta se cerró mientras esperaba, o la campaña estuvo en pausa y ya pasó más de un día de más:
                    // preguntarle ahora por aquella llamada ya no tiene caso.
                    $llamada->update(['estado' => 'excluida', 'proximo_intento_at' => null]);
                    continue;
                }
                $audioPath = $calificacion->audio($llamada, $encuesta, $nota, $cmi->name, $tts, $voz);
                if ($audioPath === '') {
                    $llamada->update(['proximo_intento_at' => now()->addMinutes(15)]);
                    if (++$fallasDeVoz >= self::FALLAS_DE_VOZ_SEGUIDAS) {
                        Log::error("BlastCampanaJob: la voz falló {$fallasDeVoz} veces seguidas en la campaña #{$campana->id}; se deja para la siguiente pasada.");
                        break;
                    }
                    continue;
                }
                $fallasDeVoz = 0;
            } elseif ($campana->solo_deudores) {
                // El que ya pagó no recibe la llamada (25-nov: antes nada marcaba «pagada»
                // y se le seguía llamando). El saldo que se dice es el de hoy.
                $adeudo = CobranzaCampanaService::adeudoVencido((int) $llamada->client_id, (int) $campana->dias_vencimiento);
                if ($adeudo <= 0) {
                    $llamada->update(['estado' => 'pagada', 'proximo_intento_at' => null]);
                    continue;
                }
                if (abs($adeudo - (float) $llamada->monto_vencido) >= 0.01) {
                    $llamada->update(['monto_vencido' => $adeudo]);
                }

                $audioPath = $tts->generateAudio(
                    $llamada->id,
                    $tts->textoCobranza(
                        $nota,
                        $cmi->name,
                        $adeudo,
                        CobranzaTtsService::fechaParaVoz($campana->fecha_fin),
                        (string) $llamada->client_id
                    ),
                    $voz
                );

                if ($audioPath === '') {
                    // Sin gastar intento: se vuelve a probar en un rato.
                    $llamada->update(['proximo_intento_at' => now()->addMinutes(15)]);
                    if (++$fallasDeVoz >= self::FALLAS_DE_VOZ_SEGUIDAS) {
                        Log::error("BlastCampanaJob: la voz falló {$fallasDeVoz} veces seguidas en la campaña #{$campana->id}; se deja para la siguiente pasada.");
                        break;
                    }
                    continue;
                }
                $fallasDeVoz = 0;
            } else {
                $audioPath = $audioComun;
            }

            // Justo antes de marcar (14-dic, revisión): la voz de cada llamada tarda unos segundos y, si en ese
            // rato apagan el add-on o la línea, o pausan la campaña, esta llamada ya no sale ni gasta intento.
            if ($motivo = self::motivoParaParar($campana, $config)) {
                Log::warning("BlastCampanaJob: campaña #{$campana->id}: {$motivo} Las que faltan de esta pasada esperan.");
                break;
            }

            // Primero la fila y después el Originate: si Asterisk avisa (ocupado, rechazada)
            // antes de que regrese la respuesta, el listener ya encuentra la llamada. Se
            // aparta con un UPDATE condicionado: si otra cosa ya la tomó, no se marca.
            $uniqueid       = 'cob-' . $llamada->id . '-' . time();
            $previos        = (int) $llamada->intentos;
            $nuevosIntentos = $previos + 1;
            $tomada = CobranzaLlamada::whereKey($llamada->id)->where('estado', 'pendiente')->update([
                'estado'             => 'marcando',
                'telefono'           => $telefono,
                'ultimo_intento_at'  => now(),
                'intentos'           => $nuevosIntentos,
                'ami_uniqueid'       => $uniqueid,
                'proximo_intento_at' => null,
            ]);
            if ($tomada === 0) {
                continue;
            }

            try {
                $result = $ami->originate($telefono, $audioPath, $llamada->id, $cmi->name, $uniqueid, $conmutador['variables']);
            } catch (\Throwable $e) {
                // 12-dic: no se sabe si la orden se escribió (el servicio ya regresa lo que sabe; esto es lo que se le
                // escape). Antes, con la conexión viva, se tomaba como intento fallido y volvía a la fila: si la
                // llamada sí salió, al cliente se le marcaba otra vez.
                $result = ['success' => false, 'enviada' => null, 'respondio' => null, 'error' => $e->getMessage(), 'uniqueid' => $uniqueid];
            }

            if (!$result['success']) {
                $conectado = $ami->isConnected();
                // La orden no llegó a la central (no había conexión o no se pudo escribir completa): la
                // llamada no salió. Vuelve a la fila sin gastar intento.
                if (($result['enviada'] ?? null) === false) {
                    CobranzaLlamada::whereKey($llamada->id)->update([
                        'estado' => 'pendiente', 'intentos' => $previos, 'ami_uniqueid' => null, 'proximo_intento_at' => null,
                    ]);
                    Log::error("BlastCampanaJob: la orden de la llamada #{$llamada->id} no llegó a la central; vuelve a la fila.");
                    if (!$conectado) {
                        break;
                    }
                    continue;
                }
                // 12-dic (decisión de Irving): se escribió y no llegó respuesta, o se cayó la conexión (o falló
                // algo) sin saber si se escribió. La llamada pudo salir: se queda «marcando» con su uniqueid y la
                // resuelven el listener, el CDR o la central (recuperarSinNoticias). Antes volvía a la fila
                // sin uniqueid y la pasada siguiente le marcaba otra vez al cliente. Una respuesta de error
                // sí dice que no salió: sigue abajo como intento fallido.
                $respondio = $result['respondio'] ?? null;   // null: no se sabe (falló antes de saberlo)
                if ($respondio !== true) {
                    CobranzaLlamadaEvento::create([
                        'llamada_id'  => $llamada->id,
                        'evento'      => 'Originate',
                        // Sin saber si salió: ni «salió» ni «falló» (el Dashboard la ve en curso).
                        'payload'     => ['success' => null, 'sin_respuesta' => true] + $result,
                        'ocurrido_at' => now(),
                    ]);
                    Log::warning("BlastCampanaJob: la central no respondió a la orden de la llamada #{$llamada->id}; pudo salir, se queda marcando hasta saber qué pasó.");
                    if (!$conectado) {
                        break;
                    }
                    continue;
                }
            }

            $llamada->refresh();
            if ($result['success']) {
                $llamada->update(['ami_channel' => $result['channel'] ?? null]);
            } else {
                $puedeReintentar = $nuevosIntentos < $campana->max_intentos;
                $llamada->update([
                    'estado'             => $puedeReintentar ? 'pendiente' : 'fallida',
                    'ami_channel'        => $result['channel'] ?? null,
                    'proximo_intento_at' => $puedeReintentar ? now()->addMinutes($campana->minutos_entre_intentos) : null,
                ]);
            }

            CobranzaLlamadaEvento::create([
                'llamada_id'  => $llamada->id,
                'evento'      => 'Originate',
                'payload'     => $result,
                'ocurrido_at' => now(),
            ]);
        }

        $ami->disconnect();
    }

    /**
     * ¿Toca marcar hoy? 'si', 'no_empieza' (antes de la fecha inicio) o 'termino' (pasó la
     * fecha fin, que cuenta completa). Es el periodo «rango» de CobranzaCampana::diaDeLlamada.
     * Pura: probada en tests/Unit.
     */
    public static function enFechas(?Carbon $inicio, ?Carbon $fin, Carbon $hoy): string
    {
        return CobranzaCampana::diaDeLlamada('rango', $inicio, $fin, $hoy);
    }

    /**
     * Las llamadas de la campaña que ya toca marcar, hasta `$lote`. Con «los dos números» (6-dic) el
     * cliente tiene dos llamadas y no suenan a la vez: se salta a quien tiene una llamada en la línea y,
     * del lote, va una por cliente; la otra sale en otra pasada. 12-dic: «en la línea» también es una
     * contestada que sigue hablando (CobranzaLlamada::condicionEnLinea); antes solo se veían las
     * «marcando» y se le marcaba al otro número mientras hablaba por el primero.
     *
     * 14-dic (revisión): «en la línea» en cualquier campaña o prueba, por cliente o por número. Antes solo
     * se veía la misma campaña y el mismo cliente: con dos campañas activas a la vez, la segunda le marcaba
     * a los mismos clientes mientras la primera seguía sonando, y una ficha con el número de otra que estaba
     * hablando sonaba en la pasada siguiente (ocupado: gastaba un intento). Las pasadas van una tras otra
     * (candado «blaster»), así que lo que se lee aquí no cambia hasta que marca la siguiente.
     */
    public static function porMarcar(int $campanaId, int $lote): \Illuminate\Support\Collection
    {
        $enLinea  = CobranzaLlamada::query()->enLinea()->get(['client_id', 'telefono']);
        $clientes = $enLinea->pluck('client_id')->filter()->unique()->values()->all();
        $numeros  = $enLinea->map(fn ($l) => CobranzaLlamada::normalizarTelefono($l->telefono))->filter()->unique()->values()->all();

        return CobranzaLlamada::where('campana_id', $campanaId)
            ->where('prueba', false)
            ->where('estado', 'pendiente')
            ->where(fn ($q) => $q->whereNull('proximo_intento_at')
                ->orWhere('proximo_intento_at', '<=', now()))
            ->when($clientes !== [], fn ($q) => $q->whereNotIn('client_id', $clientes))
            ->when($numeros !== [], fn ($q) => $q->whereNotIn('telefono', $numeros))
            ->with('client.client_main_information')
            ->orderBy('id')
            ->limit($lote * 2)
            ->get()
            // Filas de antes de que el número se guardara limpio (25-nov): se comparan ya normalizados.
            ->reject(fn ($l) => in_array(CobranzaLlamada::normalizarTelefono($l->telefono), $numeros, true))
            ->unique('client_id')
            // Dos fichas con el mismo teléfono (11-dic): no suena dos veces a la vez; una salía ocupada
            // y gastaba un intento.
            ->unique(fn ($l) => CobranzaLlamada::normalizarTelefono($l->telefono) ?? 'sin-' . $l->id)
            ->take($lote)
            ->values();
    }

    /**
     * ¿Se para la pasada? El motivo, o null para seguir. Se revisa antes de cada llamada (BlastCampanaJob
     * handle). 11-dic: desactivar la línea, «Pausar», «Completar» o eliminar la campaña, o que se acabe su
     * horario, detiene las que faltan sin gastar intento. 14-dic (revisión): también apagar el add-on en
     * Módulos; antes solo se revisaba al empezar y el resto del lote seguía marcando.
     */
    private static function motivoParaParar(CobranzaCampana $campana, VoipConfiguracion $config): ?string
    {
        if (! self::addonEncendido()) {
            return 'Campañas/Blaster se apagó en Módulos a media pasada.';
        }
        if ($motivo = VoipConfiguracion::motivoSinLinea(VoipConfiguracion::find($config->id))) {
            return $motivo;
        }
        $campana->estado = CobranzaCampana::whereKey($campana->id)->value('estado');
        if ($campana->estado !== 'activa' || ! self::enHorario($campana)) {
            return 'Se pausó, se completó o se eliminó, o se acabó su horario, a media pasada.';
        }

        return null;
    }

    /** ¿Está encendido el add-on? Sin la caché del proceso: el worker vive horas. */
    public static function addonEncendido(): bool
    {
        return (new ModuleManagerService())->isActive(self::ADDON);
    }

    private static function enHorario(CobranzaCampana $campana): bool
    {
        $ahora = now()->format('H:i:s');

        return $ahora >= $campana->hora_inicio && $ahora <= $campana->hora_fin;
    }

    /**
     * Qué se sabe de una orden de marcar por lo que regresó AmiConnectionService::originate (12-dic; 14-dic también
     * para el Sandbox y la prueba del técnico): 'salio' (la central la aceptó); 'no_salio' (no llegó a la central o
     * la central respondió que no); 'sin_saber' (se escribió, o no se sabe, y no llegó respuesta: pudo salir).
     */
    public static function queSeSabeDeLaOrden(array $result): string
    {
        if (! empty($result['success'])) {
            return 'salio';
        }
        if (($result['enviada'] ?? null) === false) {
            return 'no_salio';
        }

        return ($result['respondio'] ?? null) === true ? 'no_salio' : 'sin_saber';
    }

    /**
     * Llamadas «marcando» sin noticias de Asterisk, de CUALQUIER campaña (29-nov: antes solo las
     * de la campaña en turno; las de una campaña pausada o terminada se quedaban «marcando» para
     * siempre y, como el tope de canales cuenta todas, las demás campañas dejaban de marcar).
     *
     * @param bool $soloPruebas solo las del Sandbox (4-dic): su pantalla las resuelve al
     *        consultarse, porque esto solo corre con una campaña activa en su horario y, sin ella,
     *        una de prueba se quedaba «marcando» para siempre (y su cliente de prueba no se podía borrar).
     * @param AmiConnectionService|null $ami con qué preguntarle a la central si una llamada sigue viva
     *        (12-dic). Si ya está conectado se usa esa conexión. Sin él no se le pregunta: la pantalla del
     *        Sandbox consulta cada 4 s y no debe quedarse esperando a la central; las que lo necesitan esperan
     *        al pase del blaster o del cron (recuperarDesdeElCron), como si no se hubiera podido preguntar.
     */
    public static function recuperarSinNoticias(bool $soloPruebas = false, ?AmiConnectionService $ami = null): void
    {
        $ahora = now();
        $candidatas = CobranzaLlamada::where('estado', 'marcando')
            ->where('ultimo_intento_at', '<', $ahora->copy()->subSeconds(self::SEGUNDOS_PARA_EL_LISTENER))
            ->when($soloPruebas, fn ($q) => $q->where('prueba', true))
            ->with('campana')
            ->get();

        $perdidas = collect();
        $preguntado = false;
        $canales = null;
        foreach ($candidatas as $llamada) {
            // Lo que dice el CDR de Asterisk: si ya está, la llamada ya terminó y se toma de ahí;
            // si se contestó (y el listener no se enteró, p. ej. mientras se reiniciaba), queda
            // contestada. Sin CDR puede seguir timbrando o en curso: se espera los 10 minutos.
            $filas = self::filasCdr((string) $llamada->ami_uniqueid);
            if (! self::resolverYa($filas !== [], $llamada->ultimo_intento_at, $ahora)) {
                continue;
            }
            // Sin CDR a los 10 minutos (12-dic, decisión de Irving): antes de darla por no contestada se le
            // pregunta a la central si sigue viva (solo lectura, una vez por vuelta). El CDR se escribe al
            // colgar: una llamada contestada de más de 10 minutos con el listener caído se tomaba como «no
            // contestó» y al cliente se le volvía a marcar.
            if ($filas === []) {
                if (! $preguntado && $ami) {
                    $preguntado = true;
                    $canales = self::canalesDeLaCentral($ami);
                    if ($canales === null) {
                        Log::warning('BlastCampanaJob: no se pudo preguntar a la central por las llamadas en curso; las que no tienen CDR esperan (hasta '
                            . self::HORAS_SIN_CENTRAL . ' horas).');
                    }
                }
                $que = self::sinCdr($canales, (string) $llamada->ami_uniqueid, $llamada->ultimo_intento_at, $ahora);
                if ($que === 'esperar') {
                    continue;
                }
                if ($que === 'contestada') {
                    self::sigueContestada($llamada);
                    continue;
                }
                // 12-dic: el CDR se leyó antes de preguntarle a la central. Si colgó entre las dos lecturas (la
                // central quita el canal un poco antes de escribir el CDR), ya no estaba en la central ni tenía
                // CDR y se tomaba como no contestada: se le volvía a marcar. Se lee otra vez antes de decidir.
                $filas = self::filasCdr((string) $llamada->ami_uniqueid);
            }
            $campana = $llamada->campana;
            $evento = self::eventoSegunCdr($filas);
            // Una campaña que ya terminó (o se eliminó) no vuelve a marcar, ni una llamada de prueba
            // del Sandbox (un solo intento): su llamada queda en un estado final.
            $sigueViva = $campana && $campana->estado !== 'completada' && ! $llamada->prueba;
            $cambio = ProcessCallResultJob::siguienteEstado(
                $evento, 'marcando', (int) $llamada->intentos, $sigueViva ? (int) $campana->max_intentos : (int) $llamada->intentos
            );
            // Solo si sigue «marcando»: el listener (o la lista del Sandbox abierta en otra pestaña)
            // pudo resolverla en este momento y no se le pisa el resultado.
            $tomada = CobranzaLlamada::whereKey($llamada->id)->where('estado', 'marcando')->update([
                'estado'             => $cambio['estado'],
                'proximo_intento_at' => $cambio['reintentar'] ? now()->addMinutes((int) ($campana->minutos_entre_intentos ?? 30)) : null,
            ]);
            if ($tomada === 0) {
                continue;
            }
            $perdidas->push($llamada);
            CobranzaLlamadaEvento::create([
                'llamada_id'  => $llamada->id,
                'evento'      => $evento,
                'payload'     => $filas !== []
                    ? ['motivo' => 'el listener no la registró; se tomó del CDR']
                    : ['motivo' => 'sin noticias de Asterisk ni CDR; se tomó como no contestada', 'minutos' => self::MINUTOS_SIN_NOTICIAS],
                'ocurrido_at' => now(),
            ]);
            // Con CDR la llamada ya colgó (12-dic): una contestada así ya no ocupa canal.
            if ($filas !== []) {
                self::anotarQueColgo($llamada->id, 'colgó; se tomó del CDR');
            }
        }

        // Contestadas que siguen ocupando un canal sin su «HANGUP» (12-dic): el listener no se enteró de que
        // colgaron (p. ej. se reinició a media llamada). Si el CDR ya está, colgaron: se anota y el canal se
        // libera ya, sin esperar la hora de CobranzaLlamada::canalesEnUso.
        $sinColgar = CobranzaLlamada::where('estado', 'contestada')
            ->where('ultimo_intento_at', '>=', $ahora->copy()->subMinutes(CobranzaLlamada::MINUTOS_MAX_EN_LINEA))
            ->where('ultimo_intento_at', '<', $ahora->copy()->subSeconds(self::SEGUNDOS_PARA_EL_LISTENER))
            ->when($soloPruebas, fn ($q) => $q->where('prueba', true))
            ->whereNotExists(fn ($e) => $e->selectRaw('1')->from('cobranza_llamada_eventos as fin')
                ->whereColumn('fin.llamada_id', 'cobranza_llamadas.id')
                ->where('fin.evento', 'HANGUP')
                ->whereColumn('fin.ocurrido_at', '>=', 'cobranza_llamadas.ultimo_intento_at'))
            ->get(['id', 'ami_uniqueid']);
        foreach ($sinColgar as $llamada) {
            if (self::filasCdr((string) $llamada->ami_uniqueid) !== []) {
                self::anotarQueColgo($llamada->id, 'colgó; el listener no se enteró, lo dice el CDR');
            }
        }

        if ($perdidas->isNotEmpty()) {
            Log::warning("BlastCampanaJob: {$perdidas->count()} llamada(s) de las campañas #" . $perdidas->pluck('campana_id')->unique()->implode(', #')
                . ' sin noticias del listener; se resolvieron con el CDR. ¿Está corriendo el servicio megaisp-campanas-ami?');
        }
    }

    /**
     * Sin CDR y pasados los 10 minutos, qué hacer con una llamada «marcando» según la central (12-dic):
     * - 'contestada': su canal sigue vivo y contestado (el listener no se enteró);
     * - 'esperar': sigue viva sin contestar, o no se pudo preguntar, y no han pasado 2 horas;
     * - 'resolver': ya no está en la central, o pasaron 2 horas sin contestar ni poder preguntar: no
     *   contestada, como antes.
     * Su canal es el de su Uniqueid (cob-…) o uno ligado a él (Linkedid). Pura: probada en tests.
     *
     * @param array<int, array{uniqueid: string, linkedid: ?string, estado: string}>|null $canales null = no se pudo preguntar
     */
    public static function sinCdr(?array $canales, string $uniqueid, ?Carbon $ultimoIntento, Carbon $ahora): string
    {
        $segundos = $ultimoIntento ? $ahora->getTimestamp() - $ultimoIntento->getTimestamp() : PHP_INT_MAX;
        $vencida = $segundos >= self::HORAS_SIN_CENTRAL * 3600;

        if ($canales === null) {
            return $vencida ? 'resolver' : 'esperar';
        }

        $suyos = $uniqueid === '' ? [] : array_filter($canales, fn ($c) => ($c['uniqueid'] ?? null) === $uniqueid
            || ($c['linkedid'] ?? null) === $uniqueid);
        if ($suyos === []) {
            return 'resolver';
        }
        foreach ($suyos as $c) {
            if (strcasecmp((string) ($c['estado'] ?? ''), 'Up') === 0) {
                return 'contestada';
            }
        }

        // Viva sin contestar, con el mismo tope de 2 horas (12-dic): un canal que se quedó colgado en la central
        // la dejaba «marcando» para siempre (ocupaba un canal, frenaba el otro número del cliente y no dejaba
        // eliminar ni terminar la campaña).
        return $vencida ? 'resolver' : 'esperar';
    }

    /** La central dice que sigue en la línea y contestada: queda contestada (sigue ocupando su canal). */
    private static function sigueContestada(CobranzaLlamada $llamada): void
    {
        $tomada = CobranzaLlamada::whereKey($llamada->id)->where('estado', 'marcando')
            ->update(['estado' => 'contestada', 'proximo_intento_at' => null]);
        if ($tomada === 0) {
            return;
        }
        CobranzaLlamadaEvento::create([
            'llamada_id'  => $llamada->id,
            'evento'      => 'ANSWER',
            'payload'     => ['motivo' => 'el listener no la registró; la central dice que sigue en la línea, contestada'],
            'ocurrido_at' => now(),
        ]);
        Log::info("BlastCampanaJob: llamada #{$llamada->id} sigue en la línea según la central; queda contestada.");
    }

    /**
     * Las «marcando» sin noticias desde el cron, sin campañas activas (12-dic): le pregunta a la central con
     * espera corta (SEGUNDOS_CENTRAL_DESDE_EL_CRON) para que una central lenta no detenga al cron. Sin AMI
     * configurado se resuelve lo que no necesita preguntarle.
     */
    public static function recuperarDesdeElCron(): void
    {
        try {
            $ami = app(AmiConnectionService::class);
        } catch (\Throwable $e) {
            self::recuperarSinNoticias();

            return;
        }

        $ami->conEspera(self::SEGUNDOS_CENTRAL_DESDE_EL_CRON, fn (AmiConnectionService $ami) => self::recuperarSinNoticias(ami: $ami));
    }

    /**
     * Los canales vivos según la central (solo lectura), o null si no se pudo preguntar. Con una conexión
     * ya abierta se usa esa; si no, abre una y la cierra.
     */
    private static function canalesDeLaCentral(AmiConnectionService $ami): ?array
    {
        try {
            $propia = ! $ami->isConnected();
            if ($propia && ! $ami->connect(false)) {
                return null;
            }
            try {
                return $ami->canalesVivos();
            } finally {
                if ($propia) {
                    $ami->disconnect();
                }
            }
        } catch (\Throwable $e) {
            Log::warning('BlastCampanaJob: no se pudo preguntar a la central: ' . $e->getMessage());

            return null;
        }
    }

    /** El «HANGUP» en la bitácora de la llamada: ya no ocupa canal (CobranzaLlamada::canalesEnUso). */
    private static function anotarQueColgo(int $llamadaId, string $motivo): void
    {
        CobranzaLlamadaEvento::create([
            'llamada_id'  => $llamadaId,
            'evento'      => 'HANGUP',
            'payload'     => ['motivo' => $motivo],
            'ocurrido_at' => now(),
        ]);
    }

    /**
     * ¿Ya se resuelve sin el listener? Con CDR (la llamada ya colgó), pasado el margen del
     * listener; sin CDR, a los 10 minutos. Pura: probada en tests/Unit.
     */
    public static function resolverYa(bool $hayCdr, ?Carbon $ultimoIntento, Carbon $ahora): bool
    {
        $segundos = $ultimoIntento ? $ahora->getTimestamp() - $ultimoIntento->getTimestamp() : PHP_INT_MAX;

        return $segundos >= ($hayCdr ? self::SEGUNDOS_PARA_EL_LISTENER : self::MINUTOS_SIN_NOTICIAS * 60);
    }

    /** Filas del CDR de esa llamada: disposición y duración ([] si no hay CDR o no se pudo leer). */
    private static function filasCdr(string $uniqueid): array
    {
        if ($uniqueid === '') {
            return [];
        }
        try {
            return DB::connection('asterisk_rt')->table('voip_llamadas')
                ->where('uniqueid', $uniqueid)
                ->get(['disposition', 'duration'])
                ->map(fn ($f) => ['disposition' => $f->disposition, 'duration' => (int) $f->duration])
                ->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Evento que corresponde a lo que dejó el CDR. Sin CDR se toma como no contestada.
     * Cada fila es la disposición o ['disposition' => …, 'duration' => …]. Si ninguna duró ni un
     * segundo, el proveedor la rechazó sin timbrar: es fallida, no «no contestó» (5-dic).
     * Pura: probada en tests/Unit.
     */
    public static function eventoSegunCdr(array $filas): string
    {
        $d = [];
        $sinDuracion = $filas !== [];
        foreach ($filas as $f) {
            $d[] = strtoupper(trim((string) (is_array($f) ? ($f['disposition'] ?? '') : $f)));
            if (! is_array($f) || ! array_key_exists('duration', $f) || (int) $f['duration'] > 0) {
                $sinDuracion = false;
            }
        }

        return match (true) {
            in_array('ANSWERED', $d, true)                       => 'ANSWER',
            in_array('BUSY', $d, true)                           => 'BUSY',
            in_array('FAILED', $d, true), in_array('CONGESTION', $d, true) => 'FAILED',
            $sinDuracion                                         => 'FAILED',
            default                                              => 'NOANSWER',
        };
    }
}
