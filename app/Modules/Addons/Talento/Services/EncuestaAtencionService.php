<?php

namespace App\Modules\Addons\Talento\Services;

use App\Models\User;
use App\Modules\Addons\Talento\Mail\EncuestaAtencionMail;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoEncuestaAtencion;
use App\Modules\Addons\Talento\Models\TalentoLedgerEntry;
use App\Modules\Addons\Talento\Models\TalentoWeeklyRule;
use App\Modules\Addons\Talento\Support\Actor;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Encuesta de atención de Mostrador (23-nov-2026). Plática de Irving (17-nov): medir la atención al cliente de
 * Mostrador con una encuesta breve al cliente; «todo eso va dentro de las reglas». David: «se envía por correo o
 * llamada».
 *
 * Cada ticket que levanta alguien de Mostrador para un cliente genera, al día siguiente, una encuesta de tres
 * preguntas (cómo lo atendieron de 1 a 5, si se resolvió y un comentario). Si el cliente tiene correo y el envío
 * está encendido (talento.encuesta_atencion.correo) le llega la liga; si no, o si a los días de espera no la
 * contestó, aparece en «Por llamar» y quien llama captura las respuestas. A un cliente no se le encuesta más de
 * una vez por semana. El promedio de la semana paga el bono de atención de la regla del puesto.
 *
 * 25-dic-2026 (decisión de Romelio: «que sigan las dos»): las notas de la campaña «Calificación de atención»
 * (canal «automatica», CalificacionLlamadasService) están en la misma tabla y se promedian juntas.
 */
class EncuestaAtencionService
{
    public const DIAS_SIN_REPETIR = 7;

    public const INTENTOS_MAXIMOS = 3;

    public function __construct(private TalentoWeeklyRuleEvaluationService $reglas) {}

    /** Encuestas de los tickets levantados por Mostrador ese día. Devuelve el conteo de lo que hizo. */
    public function generar(Carbon $dia): array
    {
        $cuenta = ['correo' => 0, 'llamada' => 0, 'no_es_mostrador' => 0, 'repetido' => 0, 'sin_cliente' => 0];

        $tickets = DB::table('tickets')
            ->whereBetween('created_at', [$dia->copy()->startOfDay(), $dia->copy()->endOfDay()])
            ->whereNotNull('customer_lead')
            ->whereNotNull('reporter_id')
            ->where(fn ($q) => $q->whereNull('reporter_type')->orWhere('reporter_type', 'not like', 'portal%'))
            ->where(fn ($q) => $q->whereNull('hidden')->orWhere('hidden', 0))
            ->whereNull('trash')
            ->whereNull('duplicate')
            ->where('estado', '!=', 'Reciclado')
            // Sin las que no tienen ticket (25-dic): con un NULL dentro, «NOT IN» no regresa ningún ticket.
            ->whereNotIn('id', TalentoEncuestaAtencion::whereNotNull('ticket_id')->select('ticket_id'))
            ->orderBy('id')
            ->get(['id', 'customer_lead', 'reporter_id', 'topic', 'created_at']);

        foreach ($tickets as $ticket) {
            $colaborador = self::deMostrador((int) $ticket->reporter_id);
            if (! $colaborador) {
                $cuenta['no_es_mostrador']++;
                continue;
            }
            $cliente = DB::table('client_main_information')->where('client_id', $ticket->customer_lead)
                ->first(['name', 'email', 'phone', 'phone2']);
            if (! $cliente) {
                $cuenta['sin_cliente']++;
                continue;
            }
            $reciente = TalentoEncuestaAtencion::where('client_id', $ticket->customer_lead)
                ->where('created_at', '>=', now()->subDays(self::DIAS_SIN_REPETIR))
                // 25-dic: si la llamada automática no logró la calificación, la del ticket sí se hace.
                ->where(fn ($q) => $q->where('canal', '!=', TalentoEncuestaAtencion::AUTOMATICA)
                    ->orWhere('estado', '!=', TalentoEncuestaAtencion::SIN_RESPUESTA))
                ->exists();
            if ($reciente) {
                $cuenta['repetido']++;
                continue;
            }

            $correo = filter_var(trim((string) $cliente->email), FILTER_VALIDATE_EMAIL) ?: null;
            $encuesta = TalentoEncuestaAtencion::create([
                'ticket_id'      => $ticket->id,
                'colaborador_id' => $colaborador->id,
                'client_id'      => $ticket->customer_lead,
                'canal'          => $correo && config('talento.encuesta_atencion.correo') ? 'correo' : 'llamada',
                'correo'         => $correo,
                'telefono'       => $cliente->phone ?: $cliente->phone2,
                'token'          => Str::random(48),
                'estado'         => TalentoEncuestaAtencion::PENDIENTE,
            ]);
            if ($encuesta->canal === 'correo') {
                $this->enviarCorreo($encuesta, $ticket, (string) $cliente->name);
            }
            $cuenta[$encuesta->canal]++;
        }

        return $cuenta;
    }

    /** Quien levantó el ticket (o contestó la llamada), si es de Mostrador y tiene su ficha activa. */
    public static function deMostrador(int $userId): ?TalentoColaborador
    {
        $user = User::find($userId);
        if (! $user || ! $user->hasAnyRole(Actor::ROLES_MOSTRADOR)) {
            return null;
        }

        return TalentoColaborador::where('user_id', $userId)->where('status', 'active')->first();
    }

    /** Si el correo no sale, la encuesta pasa a la lista de llamadas. */
    private function enviarCorreo(TalentoEncuestaAtencion $encuesta, object $ticket, string $nombre): void
    {
        try {
            Mail::to($encuesta->correo)->send(new EncuestaAtencionMail(
                trim($nombre) ?: 'cliente',
                (string) $ticket->topic,
                Carbon::parse($ticket->created_at),
                url('/encuesta/' . $encuesta->token),
            ));
            $encuesta->update(['enviada_at' => now()]);
        } catch (\Throwable $e) {
            Log::warning('Encuesta de atención: no salió el correo, pasa a llamada', ['encuesta' => $encuesta->id, 'error' => $e->getMessage()]);
            $encuesta->update(['canal' => 'llamada']);
        }
    }

    /** Pendientes para llamar: las de llamada y las de correo que no se contestaron en los días de espera. */
    public function porLlamar(): Collection
    {
        $espera = now()->subDays((int) config('talento.encuesta_atencion.dias_para_llamar', 2));

        return TalentoEncuestaAtencion::where('estado', TalentoEncuestaAtencion::PENDIENTE)
            ->where(fn ($q) => $q->where('canal', 'llamada')->orWhere('enviada_at', '<=', $espera))
            ->orderBy('created_at')
            ->get();
    }

    /** Guarda lo que contestó el cliente (por la liga, $capturadaPor null) o quien le llamó. */
    public function responder(TalentoEncuestaAtencion $encuesta, int $calificacion, string $resuelto, ?string $comentario, ?int $capturadaPor): void
    {
        abort_unless($encuesta->estado === TalentoEncuestaAtencion::PENDIENTE, 422, 'Esta encuesta ya se cerró.');
        // En las automáticas la nota la marca el cliente en su teléfono: nadie la captura por él.
        abort_if($encuesta->canal === TalentoEncuestaAtencion::AUTOMATICA, 422, 'Esta la contesta el cliente en la llamada automática.');
        abort_unless($calificacion >= 1 && $calificacion <= 5, 422, 'La calificación va de 1 a 5.');
        abort_unless(array_key_exists($resuelto, TalentoEncuestaAtencion::RESUELTO), 422, 'Falta decir si se resolvió.');

        $encuesta->update([
            'estado'        => TalentoEncuestaAtencion::RESPONDIDA,
            'calificacion'  => $calificacion,
            'resuelto'      => $resuelto,
            'comentario'    => trim((string) $comentario) !== '' ? Str::limit(trim($comentario), 1000, '') : null,
            'respondida_at' => now(),
            'capturada_por' => $capturadaPor,
        ]);
    }

    /** Se le llamó y no contestó. A los tres intentos se cierra sin respuesta. */
    public function noContesto(TalentoEncuestaAtencion $encuesta): void
    {
        abort_unless($encuesta->estado === TalentoEncuestaAtencion::PENDIENTE, 422, 'Esta encuesta ya se cerró.');
        // En las automáticas la nota la marca el cliente en su teléfono: nadie la captura por él.
        abort_if($encuesta->canal === TalentoEncuestaAtencion::AUTOMATICA, 422, 'Esta la contesta el cliente en la llamada automática.');
        $intentos = $encuesta->intentos_llamada + 1;
        $encuesta->update([
            'intentos_llamada'  => $intentos,
            'ultimo_intento_at' => now(),
            'estado'            => $intentos >= self::INTENTOS_MAXIMOS ? TalentoEncuestaAtencion::SIN_RESPUESTA : TalentoEncuestaAtencion::PENDIENTE,
        ]);
    }

    /** Las que llevan más de los días de vigencia sin contestar se cierran (no cuentan para nadie). */
    public function cerrarVencidas(): int
    {
        return TalentoEncuestaAtencion::where('estado', TalentoEncuestaAtencion::PENDIENTE)
            ->where('created_at', '<', now()->subDays((int) config('talento.encuesta_atencion.dias_vigencia', 7)))
            ->update(['estado' => TalentoEncuestaAtencion::SIN_RESPUESTA, 'updated_at' => now()]);
    }

    /** Bono de la semana por la atención al cliente. Va dentro del cálculo de la liquidación. */
    public function evaluar(TalentoColaborador $colaborador, array $window): void
    {
        TalentoLedgerEntry::where('colaborador_id', $colaborador->id)
            ->where('concept', 'bonus_atencion_cliente')
            ->where('period_start', $window['period_start'])
            ->where('period_end', $window['period_end'])
            ->delete();

        $user = $colaborador->user;
        $regla = $user ? $this->reglas->reglaDePagoPara($this->reglas->rolesDeNegocio($user), $user->login_user) : null;
        if (! $regla || (float) $regla->bono_atencion <= 0) {
            return;
        }

        $notas = TalentoEncuestaAtencion::where('colaborador_id', $colaborador->id)
            ->where('estado', TalentoEncuestaAtencion::RESPONDIDA)
            ->whereBetween('respondida_at', [$window['start_instant'], $window['end_instant']])
            ->pluck('calificacion');
        if ($notas->isEmpty()) {
            return;
        }

        $promedio = round($notas->avg(), 2);
        $minimo = (float) ($regla->atencion_minima ?? 4);
        if ($promedio < $minimo) {
            return;
        }

        TalentoLedgerEntry::registrar([
            'colaborador_id' => $colaborador->id,
            'type'           => 'credit',
            'concept'        => 'bonus_atencion_cliente',
            'amount'         => (float) $regla->bono_atencion,
            'reference_type' => TalentoWeeklyRule::class,
            'reference_id'   => $regla->id,
            'period_start'   => $window['period_start'],
            'period_end'     => $window['period_end'],
            'notes'          => "Atención al cliente: promedio {$promedio} en {$notas->count()} encuestas (mínimo {$minimo}).",
            'created_by'     => User::systemBot()?->id,
        ]);
    }
}
