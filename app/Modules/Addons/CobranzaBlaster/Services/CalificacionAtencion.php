<?php

namespace App\Modules\Addons\CobranzaBlaster\Services;

use App\Modules\Addons\CobranzaBlaster\Models\CobranzaCampana;
use App\Modules\Addons\CobranzaBlaster\Models\CobranzaLlamada;
use App\Modules\Addons\Talento\Models\TalentoEncuestaAtencion;
use App\Modules\Addons\Talento\Services\CalificacionLlamadasService;
use App\Modules\Addons\VoIP\Services\DialplanGeneratorService;
use App\Modules\Core\ModuleManager\Services\ModuleManagerService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Campaña «Calificación de atención» (25-dic, pedido de Romelio): a las horas elegidas de que un cliente habló con
 * alguien de Mostrador se le llama, se le dice con quién habló y marca del 1 al 5. La nota se promedia en el bono de
 * «Atención al cliente» de la regla de desempeño de esa persona (Talento).
 *
 * - No tiene lista: en cada pasada del marcador, cargar() busca las llamadas de Mostrador que ya cumplieron sus horas
 *   (CalificacionLlamadasService) y crea una llamada por cada una, con su encuesta (cobranza_llamadas.encuesta_id).
 *   Solo las que terminaron después de activarla; las que se cumplen fuera de su horario salen al abrir.
 * - La tecla la guarda la central en el registro de la llamada (CDR, userfield «calificacion-N»: el plan de marcado de
 *   Campañas, acción «calificar»). recoger() la lee al colgar. No depende del listener: si estuvo caído, la nota no
 *   se pierde.
 */
class CalificacionAtencion
{
    public const TIPO = 'calificacion';

    public const HORAS = 2;
    public const HORAS_MAX = 72;
    public const DIAS_SIN_REPETIR = 7;
    public const DIAS_SIN_REPETIR_MAX = 90;
    public const SEGUNDOS_MINIMOS = 10;
    public const SEGUNDOS_MINIMOS_MAX = 600;

    /** Una llamada que se cumplió hace más de esto (campaña en pausa, central caída) ya no se pregunta. */
    public const HORAS_DE_ATRASO = 24;

    /** Lo que se cambia en el mensaje: con quién habló, cuándo y el nombre del cliente. */
    public const VARIABLES = ['{atendio}', '{cuando}', '{nombre}'];

    public const PLANTILLA = 'Hola, le llamamos de Meganet Telecomunicaciones. Usted habló {cuando} con {atendio}, '
        . 'de nuestro mostrador. Queremos saber qué tan buena fue la atención que le dio.';

    /** Se dice después del mensaje, siempre igual: el 5 y el 1 no pueden significar otra cosa. Se repite si no marca. */
    public const TEXTO_ESCALA = 'Del uno al cinco, donde cinco es excelente y uno es muy mala, marque el número en su teléfono.';
    public const TEXTO_GRACIAS = 'Gracias por su calificación. Hasta luego.';

    /** Para escuchar el mensaje y para el Sandbox: no es nadie del equipo. */
    public const EJEMPLO = ['atendio' => 'Ana López', 'cuando' => 'hoy', 'nombre' => 'Juan'];

    private const ADDON_TALENTO = 'addon-talento';

    // ── Lo que se captura ───────────────────────────────────────────────────

    /**
     * Lo que llega del formulario (o lo guardado), completo y dentro de sus límites. Pura: probada en tests/Unit.
     *
     * @return array{horas: int, dias_sin_repetir: int, segundos_minimos: int}
     */
    public static function normalizar(mixed $c): array
    {
        $c = is_array($c) ? $c : [];
        $entero = fn (string $campo, int $omision, int $min, int $max) => isset($c[$campo]) && is_numeric($c[$campo])
            ? min($max, max($min, (int) $c[$campo])) : $omision;

        return [
            'horas'            => $entero('horas', self::HORAS, 1, self::HORAS_MAX),
            'dias_sin_repetir' => $entero('dias_sin_repetir', self::DIAS_SIN_REPETIR, 0, self::DIAS_SIN_REPETIR_MAX),
            'segundos_minimos' => $entero('segundos_minimos', self::SEGUNDOS_MINIMOS, 0, self::SEGUNDOS_MINIMOS_MAX),
        ];
    }

    /** «{Atendió}», «{ CUANDO }» → la variable. Lo que no se reconoce se queda como está. Pura. */
    public static function normalizarMensaje(?string $texto): string
    {
        return trim((string) preg_replace_callback('/\{\s*([\p{L}_ ]{1,30}?)\s*\}/u', function ($m) {
            $variable = '{' . strtr(mb_strtolower(trim($m[1])), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u']) . '}';

            return in_array($variable, self::VARIABLES, true) ? $variable : $m[0];
        }, (string) $texto));
    }

    /** Qué le falta o le sobra al mensaje para poder leerse, o null si está bien. Pura: probada en tests/Unit. */
    public static function problemaDelMensaje(?string $texto): ?string
    {
        $texto = self::normalizarMensaje($texto);
        if ($texto === '') {
            return 'Escribe el mensaje: es lo que escucha el cliente antes de calificar.';
        }
        preg_match_all('/\{\s*[\p{L}_]{2,30}\s*\}/u', $texto, $m);
        $desconocidas = array_values(array_unique(array_diff($m[0], self::VARIABLES)));
        if ($desconocidas !== []) {
            return 'No conozco ' . implode(', ', $desconocidas) . ': se leería tal cual. Las que puedes usar aquí son {atendio}, {cuando} y {nombre}.';
        }
        if (! str_contains($texto, '{atendio}')) {
            return 'Falta {atendio}: ahí se dice el nombre y apellido de quien atendió al cliente.';
        }

        return null;
    }

    // ── Lo que se dice ──────────────────────────────────────────────────────

    /** El mensaje con los datos de esa llamada. Pura: probada en tests/Unit. */
    public static function texto(?string $mensaje, string $atendio, string $cuando, ?string $nombre): string
    {
        $mensaje = self::normalizarMensaje($mensaje) ?: self::PLANTILLA;
        $texto = strtr($mensaje, ['{atendio}' => $atendio, '{cuando}' => $cuando, '{nombre}' => trim((string) $nombre)]);

        // Sin el nombre del cliente, «Hola {nombre}, le llamamos» no se queda en «Hola , le llamamos».
        return trim((string) preg_replace(['/\s+([,.;:!?])/u', '/\s{2,}/u'], ['$1', ' '], $texto));
    }

    /** «hoy», «ayer», «el martes» o, si ya pasó una semana, «el 3 de diciembre». Pura: probada en tests/Unit. */
    public static function cuandoFue(Carbon $fue, Carbon $hoy): string
    {
        $dias = (int) $fue->copy()->startOfDay()->diffInDays($hoy->copy()->startOfDay());

        return match (true) {
            $dias <= 0 => 'hoy',
            $dias === 1 => 'ayer',
            $dias < 7  => 'el ' . $fue->copy()->locale('es')->isoFormat('dddd'),
            default    => 'el ' . $fue->copy()->locale('es')->isoFormat('D [de] MMMM'),
        };
    }

    /** Para «Escuchar» en el formulario: el mensaje de ejemplo y la pregunta. */
    public static function textoDeEjemplo(?string $mensaje): string
    {
        return self::texto($mensaje, self::EJEMPLO['atendio'], self::EJEMPLO['cuando'], self::EJEMPLO['nombre']) . ' ' . self::TEXTO_ESCALA;
    }

    /** La voz de una llamada: la misma persona, el mismo día y sin {nombre} es un solo audio para todos. */
    public function audio(CobranzaLlamada $llamada, TalentoEncuestaAtencion $encuesta, ?string $mensaje, ?string $nombreCliente, CobranzaTtsService $tts, array $voz): string
    {
        $atendio = app(CalificacionLlamadasService::class)->nombreDe($encuesta);
        if ($atendio === '') {
            return '';
        }

        return $tts->generateAudioCached('calificacion_' . $llamada->id,
            self::texto($mensaje, $atendio, self::cuandoFue($encuesta->atendida_at ?? $encuesta->created_at, now()),
                CalificacionLlamadasService::nombreHablado($nombreCliente, null)), $voz);
    }

    /** La voz de una prueba del Sandbox, con los datos de ejemplo y el nombre del cliente de prueba. */
    public function audioDePrueba(?string $mensaje, string $nombreCliente, CobranzaTtsService $tts, array $voz): string
    {
        return $tts->generateAudioCached('calificacion_prueba',
            self::texto($mensaje, self::EJEMPLO['atendio'], self::EJEMPLO['cuando'], $nombreCliente), $voz);
    }

    /**
     * Lo que lleva cada llamada además del mensaje: la pregunta, las teclas del 1 al 5 y las despedidas. Usa el
     * mismo camino que el conmutador (variables del canal que lee el plan de marcado de Campañas).
     *
     * @return array{ok: bool, variables: array<string, string>, error: ?string, omitidas: string[]}
     */
    public function paraLlamar(CobranzaTtsService $tts, array $voz): array
    {
        $variables = [];
        foreach (['COB_MENU' => self::TEXTO_ESCALA, 'COB_GRACIAS' => self::TEXTO_GRACIAS, 'COB_ADIOS' => ConmutadorCampana::TEXTO_ADIOS] as $variable => $texto) {
            $variables[$variable] = $tts->generateAudioCached('calificacion_' . $variable, $texto, $voz);
            if ($variables[$variable] === '') {
                return ['ok' => false, 'variables' => [], 'omitidas' => [],
                    'error' => 'No se pudo generar la voz de la calificación' . ($tts->ultimoError() ? ': ' . $tts->ultimoError() : '.')];
            }
        }
        for ($i = 1; $i <= 5; $i++) {
            $variables["COB_OP_{$i}"] = 'calificar';
        }

        return ['ok' => true, 'variables' => $variables, 'error' => null, 'omitidas' => []];
    }

    /**
     * ¿La central ya sabe guardar la calificación? Con el plan de marcado de antes, el cliente marcaría y la nota no
     * quedaría en ningún lado: si no se puede asegurar, no se llama. Vuelve a generar el plan si hace falta.
     */
    public function planListo(): bool
    {
        try {
            return app(DialplanGeneratorService::class)->planCampanasAlDia();
        } catch (Throwable $e) {
            Log::error('Calificación de atención: no se pudo preparar el plan de marcado: ' . $e->getMessage());

            return false;
        }
    }

    // ── A quién ─────────────────────────────────────────────────────────────

    /** ¿Está Talento, que es donde viven las personas de Mostrador y sus calificaciones? */
    public static function disponible(): bool
    {
        return class_exists(CalificacionLlamadasService::class) && (new ModuleManagerService())->isActive(self::ADDON_TALENTO);
    }

    /**
     * Desde y hasta cuándo se revisan ahora las llamadas de Mostrador, o null si todavía no toca. $revisado: hasta dónde
     * se llegó la vez pasada. Pura: probada en tests/Unit.
     *
     * @return array{0: Carbon, 1: Carbon}|null
     */
    public static function ventana(Carbon $ahora, int $horas, Carbon $revisado): ?array
    {
        $hasta = $ahora->copy()->subHours($horas);
        $tope = $hasta->copy()->subHours(self::HORAS_DE_ATRASO);
        $desde = $revisado->greaterThan($tope) ? $revisado->copy() : $tope;

        return $hasta->greaterThan($desde) ? [$desde, $hasta] : null;
    }

    /** ¿Ya pasó demasiado para preguntarle? Solo si nunca se le ha llamado: los reintentos siguen su cuenta. */
    public static function yaEsTarde(TalentoEncuestaAtencion $encuesta, int $intentos, int $horas): bool
    {
        return $intentos === 0 && $encuesta->atendida_at !== null
            && $encuesta->atendida_at->lt(now()->subHours($horas + self::HORAS_DE_ATRASO));
    }

    /** Crea las llamadas que ya cumplieron sus horas. Devuelve cuántas (null si la central no se pudo leer). */
    public function cargar(CobranzaCampana $campana): ?int
    {
        $c = self::normalizar($campana->calificacion);
        $revisado = $campana->calificacion_hasta;
        if (! $revisado) {
            // Se activó antes de que existiera la marca: cuenta desde ahora, no se llama por lo de días pasados.
            CobranzaCampana::whereKey($campana->id)->update(['calificacion_hasta' => now()]);

            return 0;
        }
        if (! ($ventana = self::ventana(now(), $c['horas'], $revisado))) {
            return 0;
        }
        $servicio = app(CalificacionLlamadasService::class);
        try {
            $r = $servicio->porCalificar($ventana[0], $ventana[1], $c['segundos_minimos'], $c['dias_sin_repetir']);
        } catch (Throwable $e) {
            // En producción la cola es «sync»: una excepción aquí detendría también a las demás campañas de la pasada.
            Log::error('Calificación de atención: falló la lectura de las llamadas: ' . $e->getMessage());
            $r = null;
        }
        if ($r === null) {
            Log::warning("Calificación de atención: no se pudo leer la central; la campaña #{$campana->id} lo intenta en la siguiente pasada.");

            return null;
        }

        $creadas = DB::transaction(function () use ($campana, $servicio, $r, $ventana) {
            // La marca se mueve sola (sin updated_at ni los demás campos): alguien puede estar editando la campaña.
            $mia = DB::table('cobranza_campanas')->where('id', $campana->id)->where('estado', 'activa')
                ->where(fn ($q) => $q->whereNull('calificacion_hasta')->orWhere('calificacion_hasta', '<', $ventana[1]))
                ->update(['calificacion_hasta' => $ventana[1]]);
            if (! $mia) {
                return 0;
            }
            $n = 0;
            foreach ($r['llamadas'] as $l) {
                if (! $telefono = CobranzaLlamada::normalizarTelefono($l['telefono'])) {
                    continue;   // número oculto o del extranjero: no hay a dónde llamarle
                }
                $encuesta = $servicio->crear(['telefono' => $telefono] + $l);
                CobranzaLlamada::create([
                    'campana_id' => $campana->id, 'client_id' => $l['client_id'], 'telefono' => $telefono,
                    'estado' => 'pendiente', 'encuesta_id' => $encuesta->id,
                ]);
                $n++;
            }

            return $n;
        });
        if ($creadas) {
            Log::info("Calificación de atención: campaña #{$campana->id}, {$creadas} llamada(s) por hacer.");
        }

        return $creadas;
    }

    /**
     * Para el formulario: de las llamadas que contestó Mostrador en los últimos días, a cuántas se les habría pedido
     * calificación y por qué no a las demás. null si la central no se puede leer.
     */
    public function vistaPrevia(array $calificacion, int $dias = 7): ?array
    {
        $c = self::normalizar($calificacion);
        try {
            $r = app(CalificacionLlamadasService::class)->porCalificar(now()->subDays($dias), now(), $c['segundos_minimos'], $c['dias_sin_repetir']);
        } catch (Throwable $e) {
            Log::warning('Calificación de atención: no se pudo contar la vista previa: ' . $e->getMessage());

            return null;
        }

        return $r === null ? null : ['dias' => $dias, 'entran' => $r['llamadas']->count(), 'descartadas' => $r['descartadas']];
    }

    // ── Las respuestas ──────────────────────────────────────────────────────

    /**
     * Cierra las encuestas cuya llamada ya terminó: con la calificación que marcó el cliente o sin respuesta. La corre
     * el cron cada minuto; sin encuestas esperando, es una sola consulta. Devuelve cuántas calificaciones guardó.
     */
    public function recoger(): int
    {
        $terminadas = DB::table('talento_encuestas_atencion as e')
            ->join('cobranza_llamadas as l', 'l.encuesta_id', '=', 'e.id')
            ->join('cobranza_campanas as c', 'c.id', '=', 'l.campana_id')
            ->where('e.estado', TalentoEncuestaAtencion::PENDIENTE)
            ->where('e.canal', TalentoEncuestaAtencion::AUTOMATICA)
            ->where(fn ($q) => $q->whereNotIn('l.estado', ['pendiente', 'marcando'])
                // Su campaña ya terminó o se eliminó: esa llamada ya no va a salir.
                ->orWhere(fn ($w) => $w->where('l.estado', 'pendiente')
                    ->where(fn ($x) => $x->whereNotNull('c.deleted_at')->orWhere('c.estado', 'completada'))))
            ->orderBy('l.id')->limit(500)
            ->get(['e.id as encuesta_id', 'l.estado', 'l.intentos', 'l.ultimo_intento_at', 'l.ami_uniqueid']);
        if ($terminadas->isEmpty()) {
            return 0;
        }

        $cdr = self::marcadas($terminadas->pluck('ami_uniqueid')->filter()->values()->all());
        $servicio = app(CalificacionLlamadasService::class);
        $encuestas = TalentoEncuestaAtencion::whereIn('id', $terminadas->pluck('encuesta_id'))->get()->keyBy('id');
        $calificadas = 0;
        foreach ($terminadas as $t) {
            if (! $encuesta = $encuestas[$t->encuesta_id] ?? null) {
                continue;
            }
            $intento = $t->ultimo_intento_at ? Carbon::parse($t->ultimo_intento_at) : null;
            $registro = $t->ami_uniqueid ? ($cdr[$t->ami_uniqueid] ?? null) : null;
            if ($cdr === null) {
                break;   // la central no se pudo leer: la calificación puede estar ahí, se espera
            }
            // Si marcó, cuenta, aunque la llamada haya quedado anotada como «falló» (el aviso de que contestó se perdió).
            if ($registro && $registro['calificacion'] !== null) {
                $calificadas += $servicio->calificar($encuesta, $registro['calificacion'], $registro['fin'], (int) $t->intentos) ? 1 : 0;
                continue;
            }
            // Contestada y sin su registro: sigue en la línea (la central lo escribe al colgar). A la hora ya no va a llegar.
            if ($t->estado === 'contestada' && ! $registro && $intento && $intento->gt(now()->subMinutes(CobranzaLlamada::MINUTOS_MAX_EN_LINEA))) {
                continue;
            }
            $servicio->sinRespuesta($encuesta, (int) $t->intentos, $intento);
        }

        return $calificadas;
    }

    /**
     * Lo que marcó el cliente en cada llamada que ya colgó, del registro de la central. null si no se pudo leer.
     *
     * @param  string[]  $uniqueids
     * @return array<string, array{calificacion: ?int, fin: Carbon}>|null
     */
    public static function marcadas(array $uniqueids): ?array
    {
        if ($uniqueids === []) {
            return [];
        }
        try {
            $filas = DB::connection('asterisk_rt')->table('voip_llamadas')->whereIn('uniqueid', $uniqueids)
                ->orderBy('id')->get(['uniqueid', 'userfield', 'start', 'end']);
        } catch (Throwable $e) {
            Log::warning('Calificación de atención: no se pudo leer el registro de llamadas: ' . $e->getMessage());

            return null;
        }

        return $filas->groupBy('uniqueid')->map(fn (Collection $g) => [
            'calificacion' => $g->map(fn ($f) => self::calificacionDe($f->userfield))->first(fn ($n) => $n !== null),
            'fin'          => Carbon::parse($g->last()->end ?? $g->last()->start),
        ])->all();
    }

    /** «calificacion-4» → 4; cualquier otra cosa → null. Pura: probada en tests/Unit. */
    public static function calificacionDe(?string $userfield): ?int
    {
        return preg_match('/^' . preg_quote(DialplanGeneratorService::MARCA_CALIFICACION, '/') . '([1-5])$/', trim((string) $userfield), $m) ? (int) $m[1] : null;
    }

    /** La campaña de calificación que está activa (sin contar $excepto), o null. Solo puede haber una. */
    public static function activa(?int $excepto = null): ?CobranzaCampana
    {
        return CobranzaCampana::where('tipo', self::TIPO)->where('estado', 'activa')
            ->when($excepto, fn ($q) => $q->where('id', '!=', $excepto))->orderBy('id')->first();
    }

    /**
     * Cuántos calificaron en cada campaña y con qué promedio.
     *
     * @param  int[]  $campanas
     * @return array<int, array{n: int, promedio: float}>
     */
    public static function resumenPorCampana(array $campanas): array
    {
        if ($campanas === []) {
            return [];
        }

        return DB::table('cobranza_llamadas as l')->join('talento_encuestas_atencion as e', 'e.id', '=', 'l.encuesta_id')
            ->whereIn('l.campana_id', $campanas)->where('e.estado', TalentoEncuestaAtencion::RESPONDIDA)
            ->groupBy('l.campana_id')->selectRaw('l.campana_id, COUNT(*) as n, AVG(e.calificacion) as promedio')->get()
            ->mapWithKeys(fn ($f) => [(int) $f->campana_id => ['n' => (int) $f->n, 'promedio' => round((float) $f->promedio, 2)]])->all();
    }
}
