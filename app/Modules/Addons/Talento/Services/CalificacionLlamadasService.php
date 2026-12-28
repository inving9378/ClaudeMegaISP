<?php

namespace App\Modules\Addons\Talento\Services;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoEncuestaAtencion;
use App\Modules\Addons\Talento\Support\Actor;
use App\Modules\Addons\VoIP\Services\HistorialLlamadasService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Las llamadas que contestó Mostrador y que se le piden calificar al cliente (25-dic, pedido de Romelio). Quien
 * le llama es la campaña «Calificación de atención» de Campañas/Blaster (CalificacionAtencion); aquí se decide
 * qué llamadas se califican y se guarda la nota, en la misma tabla que las encuestas de los tickets: las dos se
 * promedian juntas en el bono de «Atención al cliente» (EncuestaAtencionService::evaluar).
 *
 * Se califican las mismas llamadas que ya le cuentan a la persona (LlamadasAtendidasService::cuenta: entrante, de
 * grupo y contestada por su extensión) si es de Mostrador con ficha activa y el número es de un cliente.
 */
class CalificacionLlamadasService
{
    /** Una llamada pudo empezar tanto antes de terminar: la central se consulta por la hora de inicio. */
    private const HORAS_LLAMADA_LARGA = 4;

    /** @var array<int, ?array{id: int, nombre: string}> user_id => su ficha de Mostrador (o null) */
    private array $fichas = [];

    public function __construct(private HistorialLlamadasService $historial) {}

    /**
     * Las llamadas que terminaron en (desde, hasta] y se pueden calificar, de la más vieja a la más nueva, y por qué
     * no entraron las demás contestadas de grupo. null si la central no se pudo leer (no es lo mismo que cero).
     *
     * @return array{llamadas: Collection, descartadas: array{corta: int, no_es_mostrador: int, no_es_cliente: int, repetido: int}}|null
     */
    public function porCalificar(Carbon $desde, Carbon $hasta, int $segundosMinimos, int $diasSinRepetir): ?array
    {
        if (! $this->historial->centralDisponible()) {
            return null;
        }
        $de = $desde->toDateTimeString();
        $a = $hasta->toDateTimeString();
        $llamadas = $this->historial->llamadas($desde->copy()->subHours(self::HORAS_LLAMADA_LARGA), $hasta->copy())
            ->filter(fn ($l) => LlamadasAtendidasService::cuenta($l) && $l['fin'] > $de && $l['fin'] <= $a)
            // La más nueva primero: si el cliente habló dos veces, se le pregunta por la última.
            ->sortByDesc('fin');

        $descartadas = ['corta' => 0, 'no_es_mostrador' => 0, 'no_es_cliente' => 0, 'repetido' => 0];
        $yaPreguntados = $this->clientesYaPreguntados($llamadas->pluck('cliente_id')->filter()->unique()->values()->all(), $diasSinRepetir);
        $yaCreadas = TalentoEncuestaAtencion::whereIn('llamada_id', $llamadas->pluck('id'))->pluck('id', 'llamada_id');

        $entran = $llamadas->map(function (array $l) use (&$descartadas, &$yaPreguntados, $yaCreadas, $segundosMinimos, $diasSinRepetir) {
            if (isset($yaCreadas[$l['id']])) {
                return null;
            }
            $motivo = null;
            $ficha = $this->fichaDeMostrador((int) $l['trabajador_id']);
            if (! $ficha) {
                $motivo = 'no_es_mostrador';
            } elseif ((int) $l['segundos'] < $segundosMinimos) {
                $motivo = 'corta';
            } elseif (empty($l['cliente_id'])) {
                $motivo = 'no_es_cliente';
            } elseif ($diasSinRepetir > 0 && isset($yaPreguntados[(int) $l['cliente_id']])) {
                $motivo = 'repetido';
            }
            if ($motivo !== null) {
                $descartadas[$motivo]++;

                return null;
            }
            $yaPreguntados[(int) $l['cliente_id']] = true;

            return [
                'llamada_id'     => (string) $l['id'],
                'colaborador_id' => $ficha['id'],
                'atendio'        => $ficha['nombre'],
                'client_id'      => (int) $l['cliente_id'],
                'telefono'       => (string) $l['numero'],
                'fin'            => Carbon::parse($l['fin']),
            ];
        })->filter()->reverse()->values();

        return ['llamadas' => $entran, 'descartadas' => $descartadas];
    }

    /**
     * Clientes que no hay que volver a molestar: se les llamó para calificar en esos días, o contestaron la encuesta de
     * un ticket. Una de ticket que nadie ha llamado no cuenta: a ese cliente todavía no se le ha preguntado nada.
     *
     * @param  int[]  $clientes
     * @return array<int, true>
     */
    private function clientesYaPreguntados(array $clientes, int $dias): array
    {
        if ($clientes === [] || $dias <= 0) {
            return [];
        }

        return TalentoEncuestaAtencion::whereIn('client_id', $clientes)
            ->where('created_at', '>=', now()->subDays($dias))
            ->where(fn ($q) => $q->where('canal', TalentoEncuestaAtencion::AUTOMATICA)
                ->orWhere('estado', TalentoEncuestaAtencion::RESPONDIDA))
            ->pluck('client_id')->mapWithKeys(fn ($id) => [(int) $id => true])->all();
    }

    /** La encuesta de una llamada, pendiente de que el cliente conteste. */
    public function crear(array $llamada): TalentoEncuestaAtencion
    {
        return TalentoEncuestaAtencion::create([
            'llamada_id'     => $llamada['llamada_id'],
            'atendida_at'    => $llamada['fin'],
            'colaborador_id' => $llamada['colaborador_id'],
            'client_id'      => $llamada['client_id'],
            'canal'          => TalentoEncuestaAtencion::AUTOMATICA,
            'telefono'       => $llamada['telefono'],
            'token'          => Str::random(48),
            'estado'         => TalentoEncuestaAtencion::PENDIENTE,
        ]);
    }

    /** El cliente marcó su calificación en la llamada. $cuando: a qué hora la marcó (para la semana que le toca). */
    public function calificar(TalentoEncuestaAtencion $encuesta, int $calificacion, Carbon $cuando, int $intentos): bool
    {
        if ($calificacion < 1 || $calificacion > 5) {
            return false;
        }

        return (bool) TalentoEncuestaAtencion::whereKey($encuesta->id)->where('estado', TalentoEncuestaAtencion::PENDIENTE)->update([
            'estado'            => TalentoEncuestaAtencion::RESPONDIDA,
            'calificacion'      => $calificacion,
            'respondida_at'     => $cuando,
            'intentos_llamada'  => $intentos,
            'ultimo_intento_at' => $cuando,
            'updated_at'        => now(),
        ]);
    }

    /** Se le llamó y no calificó (no contestó, estaba ocupado o colgó sin marcar). No cuenta para nadie. */
    public function sinRespuesta(TalentoEncuestaAtencion $encuesta, int $intentos, ?Carbon $cuando): void
    {
        TalentoEncuestaAtencion::whereKey($encuesta->id)->where('estado', TalentoEncuestaAtencion::PENDIENTE)->update([
            'estado'            => TalentoEncuestaAtencion::SIN_RESPUESTA,
            'intentos_llamada'  => $intentos,
            'ultimo_intento_at' => $cuando,
            'updated_at'        => now(),
        ]);
    }

    /**
     * Qué calificó el cliente en cada una de estas llamadas de una persona, para su historial en Rendimiento de
     * Mostrador (28-dic, pedido de Romelio). Sin calificación, dice en qué va:
     *  - por_llamar: la campaña ya la tomó y todavía no se sabe qué contestó;
     *  - sin_respuesta: se le preguntó (o ya no se le pudo preguntar) y no calificó;
     *  - sin_calificar: se puede calificar y nadie la ha calificado;
     *  - no_aplica: no se le pregunta a nadie por ella. Solo se califican las que recibe Mostrador, de un cliente.
     *
     * @param  Collection<int, array>  $llamadas  normalizadas por HistorialLlamadasService
     * @return array<string, array{estado: string, valor: ?int, intentos: int}> id de la llamada => su calificación
     */
    public function deSusLlamadas(int $userId, Collection $llamadas): array
    {
        $encuestas = TalentoEncuestaAtencion::whereIn('llamada_id', $llamadas->pluck('id')->map(fn ($id) => (string) $id))
            ->get(['id', 'llamada_id', 'estado', 'calificacion', 'intentos_llamada'])->keyBy('llamada_id');
        $deMostrador = $this->fichaDeMostrador($userId) !== null;

        return $llamadas->mapWithKeys(function (array $l) use ($encuestas, $deMostrador) {
            $e = $encuestas[(string) $l['id']] ?? null;

            return [(string) $l['id'] => [
                'estado' => match (true) {
                    $e === null => $deMostrador && LlamadasAtendidasService::cuenta($l) && ! empty($l['cliente_id']) ? 'sin_calificar' : 'no_aplica',
                    $e->estado === TalentoEncuestaAtencion::RESPONDIDA => 'calificada',
                    $e->estado === TalentoEncuestaAtencion::PENDIENTE  => 'por_llamar',
                    default => 'sin_respuesta',
                },
                'valor'    => $e?->estado === TalentoEncuestaAtencion::RESPONDIDA ? (int) $e->calificacion : null,
                'intentos' => (int) $e?->intentos_llamada,
            ]];
        })->all();
    }

    /** De estas llamadas, solo las que el cliente calificó. */
    public function soloCalificadas(Collection $llamadas): Collection
    {
        $si = $llamadas->pluck('id')->map(fn ($id) => (string) $id)->chunk(1000)
            ->flatMap(fn (Collection $ids) => TalentoEncuestaAtencion::whereIn('llamada_id', $ids->values())
                ->where('estado', TalentoEncuestaAtencion::RESPONDIDA)->pluck('llamada_id'))->flip();

        return $llamadas->filter(fn (array $l) => isset($si[(string) $l['id']]))->values();
    }

    /**
     * Las personas de Mostrador con ficha activa, con el nombre que se dice en la llamada y si tienen extensión (sin
     * ella, sus llamadas no son de nadie y no se califican).
     *
     * @return array<int, array{nombre: string, extension: bool}>
     */
    public function personas(): array
    {
        $fichas = TalentoColaborador::where('status', 'active')->whereNotNull('user_id')
            ->whereHas('user.roles', fn ($q) => $q->whereIn('name', Actor::ROLES_MOSTRADOR))
            ->with('user:id,name,father_last_name')->get();
        $conExtension = DB::getSchemaBuilder()->hasTable('voip_extensiones')
            ? DB::table('voip_extensiones')->where('activo', true)->whereNotNull('user_id')->pluck('user_id')->flip() : collect();

        return $fichas->filter(fn ($f) => $f->user)
            ->map(fn ($f) => ['nombre' => self::nombreParaVoz($f->user), 'extension' => isset($conExtension[$f->user_id])])
            ->sortBy('nombre')->values()->all();
    }

    /** Nombre y apellido de quien atendió, para decirlo en la llamada. */
    public function nombreDe(TalentoEncuestaAtencion $encuesta): string
    {
        $user = $encuesta->colaborador?->user;

        return $user ? self::nombreParaVoz($user) : '';
    }

    /** @return ?array{id: int, nombre: string} */
    private function fichaDeMostrador(int $userId): ?array
    {
        if (! array_key_exists($userId, $this->fichas)) {
            $ficha = EncuestaAtencionService::deMostrador($userId);
            $this->fichas[$userId] = $ficha ? ['id' => (int) $ficha->id, 'nombre' => self::nombreParaVoz($ficha->user)] : null;
        }

        return $this->fichas[$userId];
    }

    /**
     * «ANA MARÍA LÓPEZ» → «Ana María López»: en mayúsculas o en minúsculas corridas la voz lo lee mal o lo deletrea.
     * Un nombre bien escrito se queda como está. Pura: probada en tests/Unit.
     */
    public static function nombreHablado(?string $nombre, ?string $apellido): string
    {
        $t = trim((string) preg_replace('/\s+/u', ' ', trim((string) $nombre) . ' ' . trim((string) $apellido)));
        if ($t !== '' && ($t === mb_strtoupper($t) || $t === mb_strtolower($t))) {
            $t = mb_convert_case($t, MB_CASE_TITLE);
        }

        return $t;
    }

    private static function nombreParaVoz(User $user): string
    {
        return self::nombreHablado($user->name, $user->father_last_name);
    }
}
