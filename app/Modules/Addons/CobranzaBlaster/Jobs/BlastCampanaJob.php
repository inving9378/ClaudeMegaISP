<?php

namespace App\Modules\Addons\CobranzaBlaster\Jobs;

use App\Modules\Addons\CobranzaBlaster\Models\CobranzaCampana;
use App\Modules\Addons\CobranzaBlaster\Models\CobranzaLlamada;
use App\Modules\Addons\CobranzaBlaster\Models\CobranzaLlamadaEvento;
use App\Modules\Addons\CobranzaBlaster\Models\VoipConfiguracion;
use App\Modules\Addons\CobranzaBlaster\Services\AmiConnectionService;
use App\Modules\Addons\CobranzaBlaster\Services\CobranzaCampanaService;
use App\Modules\Addons\CobranzaBlaster\Services\CobranzaTtsService;
use App\Modules\Addons\CobranzaBlaster\Services\ConmutadorCampana;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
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

    /** Si la voz falla tantas veces seguidas en una pasada, se deja para la siguiente. */
    private const FALLAS_DE_VOZ_SEGUIDAS = 3;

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

    /** Antes del siguiente envío del cron (cada 5 min): no se juntan pases de la misma campaña. */
    public function retryUntil(): \DateTimeInterface
    {
        return now()->addMinutes(4);
    }

    public function handle(AmiConnectionService $ami, CobranzaTtsService $tts): void
    {
        $campana = CobranzaCampana::find($this->campanaId);

        if (!$campana || $campana->estado !== 'activa') {
            return;
        }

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

        $ahora = now()->format('H:i:s');
        if ($ahora < $campana->hora_inicio || $ahora > $campana->hora_fin) {
            return;
        }

        self::recuperarSinNoticias();

        // La lista del día (4-dic): las temporales y las fijas «cada día» cargan la de hoy en la
        // primera pasada dentro de su horario (quien cumpla hoy; lo de ayer sin terminar se cierra).
        if ($campana->cargaCadaDia() && $campana->ultima_carga?->toDateString() !== now()->toDateString()) {
            app(CobranzaCampanaService::class)->cargarJornada($campana);
            $campana->refresh();
        }

        // Canales simultáneos: los de la campaña o, si no se fijaron, el tope por omisión
        // (antes salían hasta 50 a la vez y la troncal rechazaba las que no cabían). Se
        // cuentan las llamadas en curso de TODAS las campañas: la troncal es una sola.
        $tope    = (int) ($campana->max_canales_simultaneos ?: config('cobranza.canales_por_defecto', 10));
        $enCurso = CobranzaLlamada::where('estado', 'marcando')->count();
        $lote    = max(0, $tope - $enCurso);
        if ($lote === 0) {
            return;
        }

        $llamadas = self::porMarcar($this->campanaId, $lote);

        if ($llamadas->isEmpty()) {
            // Nadie esperando turno ni en curso: la campaña terminó. Las que cargan cada día solo
            // terminan así si son de un solo día; las de rango o diario esperan la lista de mañana.
            $acaba = ! $campana->cargaCadaDia() || $campana->periodo === 'dia';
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
        if ($config?->estado !== 'activa') {
            Log::warning("BlastCampanaJob: la troncal de Campañas/Blaster no está aplicada (Config. VoIP); campaña #{$this->campanaId} en espera.");
            return;
        }
        if (trim((string) $config->callerid_nombre) === '' && trim((string) $config->callerid_numero) === '') {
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
        if (! $campana->solo_deudores) {
            $audioComun = $tts->generateAudioCached('campana_' . $campana->id, (string) ($nota ?? $campana->audio_mensaje), $voz);
            if ($audioComun === '') {
                Log::error("BlastCampanaJob: no se pudo generar la voz de la campaña #{$campana->id}; no se marca a nadie hasta que se pueda.");
                return;
            }
        }

        // El conmutador (6-dic): las mismas opciones para todas las llamadas de la campaña. Sin su voz
        // no se marca: el cliente oiría el mensaje sin saber qué tecla marcar.
        $conmutador = app(ConmutadorCampana::class)->paraLlamar($campana->conmutador, $tts, $voz);
        if (! $conmutador['ok']) {
            Log::error("BlastCampanaJob: campaña #{$campana->id}: {$conmutador['error']} No se marca a nadie hasta que se pueda.");
            return;
        }
        if ($conmutador['omitidas']) {
            Log::warning("BlastCampanaJob: campaña #{$campana->id}: las teclas " . implode(', ', $conmutador['omitidas'])
                . ' del conmutador pasan a un grupo o extensión que ya no está activo; no se ofrecen.');
        }
        if ($conmutador['variables']) {
            app(ConmutadorCampana::class)->asegurarPlan();
        }

        if (!$ami->connect(false)) {
            Log::error("BlastCampanaJob: no se pudo conectar al AMI para campaña #{$this->campanaId}");
            return;
        }

        $fallasDeVoz = 0;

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

            if ($campana->solo_deudores) {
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
                $result = ['success' => false, 'error' => $e->getMessage()];
            }

            // Se cayó la conexión: la llamada no salió. Vuelve a la fila sin gastar intento.
            if (!$result['success'] && !$ami->isConnected()) {
                CobranzaLlamada::whereKey($llamada->id)->update([
                    'estado' => 'pendiente', 'intentos' => $previos, 'ami_uniqueid' => null, 'proximo_intento_at' => null,
                ]);
                Log::error("BlastCampanaJob: se perdió la conexión con el AMI al marcar la llamada #{$llamada->id}; vuelve a la fila.");
                break;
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
     * cliente tiene dos llamadas y no suenan a la vez: se salta a quien ya se le está marcando y, del
     * lote, va una por cliente; la otra sale en otra pasada.
     */
    public static function porMarcar(int $campanaId, int $lote): \Illuminate\Support\Collection
    {
        return CobranzaLlamada::where('campana_id', $campanaId)
            ->where('prueba', false)
            ->where('estado', 'pendiente')
            ->where(fn ($q) => $q->whereNull('proximo_intento_at')
                ->orWhere('proximo_intento_at', '<=', now()))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('cobranza_llamadas as en_curso')
                ->whereColumn('en_curso.campana_id', 'cobranza_llamadas.campana_id')
                ->whereColumn('en_curso.client_id', 'cobranza_llamadas.client_id')
                ->where('en_curso.prueba', false)
                ->where('en_curso.estado', 'marcando'))
            ->with('client.client_main_information')
            ->orderBy('id')
            ->limit($lote * 2)
            ->get()
            ->unique('client_id')
            ->take($lote)
            ->values();
    }

    /**
     * Llamadas «marcando» sin noticias de Asterisk, de CUALQUIER campaña (29-nov: antes solo las
     * de la campaña en turno; las de una campaña pausada o terminada se quedaban «marcando» para
     * siempre y, como el tope de canales cuenta todas, las demás campañas dejaban de marcar).
     *
     * @param bool $soloPruebas solo las del Sandbox (4-dic): su pantalla las resuelve al
     *        consultarse, porque esto solo corre con una campaña activa en su horario y, sin ella,
     *        una de prueba se quedaba «marcando» para siempre (y su cliente de prueba no se podía borrar).
     */
    public static function recuperarSinNoticias(bool $soloPruebas = false): void
    {
        $ahora = now();
        $candidatas = CobranzaLlamada::where('estado', 'marcando')
            ->where('ultimo_intento_at', '<', $ahora->copy()->subSeconds(self::SEGUNDOS_PARA_EL_LISTENER))
            ->when($soloPruebas, fn ($q) => $q->where('prueba', true))
            ->with('campana')
            ->get();

        $perdidas = collect();
        foreach ($candidatas as $llamada) {
            // Lo que dice el CDR de Asterisk: si ya está, la llamada ya terminó y se toma de ahí;
            // si se contestó (y el listener no se enteró, p. ej. mientras se reiniciaba), queda
            // contestada. Sin CDR puede seguir timbrando o en curso: se espera los 10 minutos.
            $filas = self::filasCdr((string) $llamada->ami_uniqueid);
            if (! self::resolverYa($filas !== [], $llamada->ultimo_intento_at, $ahora)) {
                continue;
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
        }

        if ($perdidas->isNotEmpty()) {
            Log::warning("BlastCampanaJob: {$perdidas->count()} llamada(s) de las campañas #" . $perdidas->pluck('campana_id')->unique()->implode(', #')
                . ' sin noticias del listener; se resolvieron con el CDR. ¿Está corriendo el servicio megaisp-campanas-ami?');
        }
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
