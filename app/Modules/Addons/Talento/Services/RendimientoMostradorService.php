<?php

namespace App\Modules\Addons\Talento\Services;

use App\Models\Payment;
use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoEncuestaAtencion;
use App\Modules\Addons\Talento\Support\Actor;
use App\Modules\Addons\VoIP\Services\HistorialLlamadasService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Talento › Rendimiento de Mostrador (21-dic-2026): qué hizo cada persona en el periodo. Solo LEE; nada de aquí
 * se guarda ni cambia el pago. No cuenta nada por su cuenta, junta lo que ya se mide en otros lados:
 *
 * - Llamadas: el registro de la central con HistorialLlamadasService, lo mismo que VoIP › Dashboard. Los puntos,
 *   con LlamadasAtendidasService, los mismos de «Mi dinero» y de la liquidación.
 * - Pagos: los que capturó (payments.add_by), igual que su «Mi progreso» y la regla «Mostrador».
 * - Tickets: los que levantó para clientes (reporter_id). Las calificaciones, de Encuestas de atención.
 *
 * Una fila por persona de Mostrador con ficha activa, aunque no haya hecho nada. Quien contestó llamadas sin ser
 * de Mostrador viene aparte (es_mostrador = false) para que los totales de la central cuadren.
 */
class RendimientoMostradorService
{
    public const LLAMADAS_CONTESTADAS = 'contestadas';

    public const LLAMADAS_PERDIDAS = 'perdidas';

    public const LLAMADAS_SALIENTES = 'salientes';

    /**
     * Llamadas del rango; null si la central no se pudo leer (cero llamadas no querría decir que nadie contestó).
     */
    public function llamadas(Carbon $desde, Carbon $hasta): ?Collection
    {
        if (! class_exists(HistorialLlamadasService::class)) {
            return null;
        }
        try {
            $historial = app(HistorialLlamadasService::class);

            return $historial->centralDisponible() ? $historial->llamadas($desde, $hasta) : null;
        } catch (\Throwable $e) {
            Log::warning('Rendimiento de Mostrador: no se pudo leer la central — ' . $e->getMessage());

            return null;
        }
    }

    /** Todo lo de la pantalla para el rango. */
    /**
     * @param  string|null  $tipo  'semana' | 'semana_anterior' | 'rango': con él, cada persona de Mostrador trae cómo va
     *                             contra la regla de su puesto (AvanceContraReglaService); sin él (el tramo anterior), no.
     */
    public function resumen(Carbon $desde, Carbon $hasta, ?string $tipo = null): array
    {
        $llamadas = $this->llamadas($desde, $hasta);
        $central  = $llamadas !== null;
        $personas = $this->personas($llamadas ?? collect(), $desde, $hasta, $central);
        if ($tipo !== null) {
            $avance   = app(AvanceContraReglaService::class)->deLaLista($personas->where('es_mostrador', true), $desde, $hasta, $tipo);
            $personas = $personas->map(fn (array $p) => $p + ['regla' => $avance[$p['user_id']] ?? null]);
        }
        $equipo   = $personas->where('es_mostrador', true);

        $entrantes = ($llamadas ?? collect())->where('direccion', 'entrante');
        $sinDueno  = $entrantes->where('estado', 'contestada')->whereNull('trabajador_id');
        $idsEquipo = $equipo->pluck('user_id')->all();

        return [
            'central'    => $central,
            'personas'   => $personas->values()->all(),
            'llamadas'   => $central ? app(HistorialLlamadasService::class)->resumen($llamadas) : null,
            'equipo'     => [
                'contestadas'  => $central ? $equipo->sum('contestadas') : null,
                'segundos'     => $central ? $equipo->sum('segundos_total') : null,
                'pagos'        => $equipo->sum('pagos'),
                'monto'        => round($equipo->sum('monto'), 2),
                'tickets'      => $equipo->sum('tickets'),
                'encuestas'    => $equipo->sum('encuestas'),
                'calificacion' => self::promedioPonderado($equipo),
            ],
            // Contestadas que no le cuentan a nadie: la extensión no tiene usuario ligado en VoIP.
            'sin_dueno'  => [
                'llamadas'    => $sinDueno->count(),
                'extensiones' => $sinDueno->pluck('extension')->filter()->unique()->sort()->values()->all(),
            ],
            'por_dia'    => $central ? $this->porDia($llamadas, $entrantes, $idsEquipo, $desde, $hasta) : [],
            'por_hora'   => self::porHora($entrantes, $idsEquipo),
            'minutos_ticket' => class_exists(HistorialLlamadasService::class) ? HistorialLlamadasService::MINUTOS_TICKET : null,
        ];
    }

    /**
     * Las cifras del equipo en el tramo anterior del mismo largo, para saber si va mejor o peor. Si el periodo va a la
     * mitad se compara hasta la misma hora: media semana contra una semana entera siempre saldría peor.
     */
    public function tramoAnterior(Carbon $desde, Carbon $hasta): array
    {
        $dias   = (int) ceil($desde->diffInSeconds($hasta) / 86400);
        $inicio = $desde->copy()->subDays($dias);
        $fin    = (now()->between($desde, $hasta) ? Carbon::parse(now()) : $hasta->copy())->subDays($dias);
        $r      = $this->resumen($inicio, $fin);

        return [
            'desde'    => $inicio->toDateTimeString(),
            'hasta'    => $fin->toDateTimeString(),
            'llamadas' => $r['llamadas'],
            'equipo'   => $r['equipo'],
        ];
    }

    /** Una fila por persona, la que más contestó primero. */
    private function personas(Collection $llamadas, Carbon $desde, Carbon $hasta, bool $central): Collection
    {
        $deLlamadas = $central ? collect(app(HistorialLlamadasService::class)->porTrabajador($llamadas))->keyBy('user_id') : collect();
        $puntos     = LlamadasAtendidasService::contar($llamadas, app(LlamadasAtendidasService::class)->historialPuntos());
        $espera     = $llamadas->where('direccion', 'entrante')->where('estado', 'contestada')
            ->whereNotNull('trabajador_id')->groupBy('trabajador_id')
            ->map(fn (Collection $g) => (int) round($g->avg('espera')));

        $mostrador = $this->usuariosDeMostrador();
        $ids       = $mostrador->keys()->merge($deLlamadas->keys())->unique()->values();
        $usuarios  = User::whereIn('id', $ids)->get(['id', 'name', 'father_last_name', 'login_user', 'photography'])->keyBy('id');
        $fichas    = TalentoColaborador::whereIn('user_id', $ids)->pluck('id', 'user_id');
        $pagos     = $this->pagos($ids, $desde, $hasta);
        $tickets   = $this->tickets($ids, $desde, $hasta);
        $encuestas = $this->encuestas($fichas, $desde, $hasta);

        return $ids->map(function ($id) use ($deLlamadas, $puntos, $espera, $mostrador, $usuarios, $fichas, $pagos, $tickets, $encuestas, $central) {
            $u  = $usuarios[$id] ?? null;
            $ll = $deLlamadas[$id] ?? null;
            $de = fn (string $campo) => $central ? ($ll[$campo] ?? 0) : null;   // sin central no se sabe: no es cero

            return [
                'user_id'        => (int) $id,
                'colaborador_id' => $fichas[$id] ?? null,
                'nombre'         => $u ? trim("{$u->name} {$u->father_last_name}") : "Usuario {$id}",
                'foto'           => self::foto($u),
                'es_mostrador'   => $mostrador->has($id),
                'contestadas'    => $de('contestadas'),
                'perdidas'       => $de('no_contestadas'),
                'salientes'      => $de('salientes'),
                'segundos_total' => $de('segundos_total'),
                'segundos_prom'  => $ll['segundos_prom'] ?? null,
                'espera_prom'    => $espera[$id] ?? null,
                'con_ticket'     => $de('con_ticket'),
                'ticket_pct'     => $ll['ticket_pct'] ?? null,
                'puntos'         => $central ? (float) ($puntos[$id]['puntos'] ?? 0) : null,
                // Las que cuenta la regla «Llamadas»: entrantes de grupo contestadas.
                'llamadas_grupo' => $central ? (int) ($puntos[$id]['llamadas'] ?? 0) : null,
                'pagos'          => (int) ($pagos[$id]->n ?? 0),
                'monto'          => round((float) ($pagos[$id]->monto ?? 0), 2),
                'tickets'        => (int) ($tickets[$id] ?? 0),
                'encuestas'      => (int) ($encuestas[$id]->n ?? 0),
                'calificacion'   => isset($encuestas[$id]) ? round((float) $encuestas[$id]->promedio, 2) : null,
            ];
        })->sort(fn ($a, $b) => [$b['contestadas'], $b['pagos'], $a['nombre']] <=> [$a['contestadas'], $a['pagos'], $b['nombre']])->values();
    }

    /**
     * Lo que hizo una persona, día por día (los días sin nada también, en cero).
     *
     * @return array{central: bool, dias: array<int, array<string, mixed>>}
     */
    public function diasDe(int $userId, Carbon $desde, Carbon $hasta, ?Collection $llamadas): array
    {
        $dia       = fn ($l) => substr($l['inicio'], 0, 10);
        $suyas     = fn (string $cuales) => self::deLaPersona($llamadas ?? collect(), $userId, $cuales)->groupBy($dia);
        $contesto  = $suyas(self::LLAMADAS_CONTESTADAS);
        $perdidas  = $suyas(self::LLAMADAS_PERDIDAS);
        $salientes = $suyas(self::LLAMADAS_SALIENTES);
        $pagos     = Payment::where('add_by', $userId)->whereBetween('created_at', [$desde, $hasta])
            ->selectRaw('DATE(created_at) as dia, COUNT(*) as n, SUM(amount) as monto')->groupBy('dia')->toBase()->get()->keyBy('dia');
        $tickets   = $this->ticketsBase($desde, $hasta)->where('reporter_id', $userId)
            ->selectRaw('DATE(created_at) as dia, COUNT(*) as n')->groupBy('dia')->pluck('n', 'dia');

        $dias = [];
        for ($d = $desde->copy()->startOfDay(), $fin = self::hastaHoy($desde, $hasta); $d->lte($fin); $d->addDay()) {
            $f = $d->toDateString();
            $c = $contesto[$f] ?? collect();
            $s = $salientes[$f] ?? collect();
            $dias[] = [
                'fecha'       => $f,
                'contestadas' => $llamadas === null ? null : $c->count(),
                'perdidas'    => $llamadas === null ? null : ($perdidas[$f] ?? collect())->count(),
                'salientes'   => $llamadas === null ? null : $s->count(),
                'segundos'    => $llamadas === null ? null : $c->sum('segundos') + $s->sum('segundos'),
                'pagos'       => (int) ($pagos[$f]->n ?? 0),
                'monto'       => round((float) ($pagos[$f]->monto ?? 0), 2),
                'tickets'     => (int) ($tickets[$f] ?? 0),
            ];
        }

        return ['central' => $llamadas !== null, 'dias' => $dias];
    }

    /**
     * Las llamadas de clientes de una persona, con las mismas cuentas que su fila: «perdidas» = le timbraron y
     * nadie las contestó (si la contestó un compañero no es perdida). Las internas y las de campañas no cuentan.
     */
    public static function deLaPersona(Collection $llamadas, int $userId, ?string $cuales = null): Collection
    {
        return $llamadas->filter(function (array $l) use ($userId, $cuales) {
            $tipo = match (true) {
                $l['direccion'] === 'entrante' && $l['estado'] === 'contestada' && (int) $l['trabajador_id'] === $userId => self::LLAMADAS_CONTESTADAS,
                $l['direccion'] === 'entrante' && $l['estado'] === 'no_atendida' && in_array($userId, array_map('intval', $l['timbro_a_ids']), true) => self::LLAMADAS_PERDIDAS,
                $l['direccion'] === 'saliente' && (int) $l['trabajador_id'] === $userId => self::LLAMADAS_SALIENTES,
                default => null,
            };

            return $tipo !== null && ($cuales === null || $tipo === $cuales);
        })->values();
    }

    /** ¿Tiene fila en el periodo? Los de Mostrador siempre; los demás, si usaron el teléfono con clientes. */
    public function saleEnLaLista(int $userId, Collection $llamadas): bool
    {
        return $this->usuariosDeMostrador()->has($userId) || self::deLaPersona($llamadas, $userId)->isNotEmpty();
    }

    /** Su foto de perfil; null si no ha puesto una (la imagen genérica no dice quién es). */
    private static function foto(?User $u): ?string
    {
        $url = $u?->photography ? $u->url_photography : null;

        return $url && ! str_contains($url, 'avatar-1.jpg') ? $url : null;
    }

    /** Las entrantes de cada día, como en VoIP › Dashboard, y cuántas de las contestadas fueron de Mostrador. */
    private function porDia(Collection $llamadas, Collection $entrantes, array $idsMostrador, Carbon $desde, Carbon $hasta): array
    {
        $suyas = $entrantes->filter(fn ($l) => self::laContestoMostrador($l, $idsMostrador))->countBy(fn ($l) => substr($l['inicio'], 0, 10));

        return array_map(
            fn (array $d) => $d + ['mostrador' => $suyas[$d['fecha']] ?? 0],
            app(HistorialLlamadasService::class)->porDia($llamadas, $desde, self::hastaHoy($desde, $hasta))
        );
    }

    private static function laContestoMostrador(array $l, array $idsMostrador): bool
    {
        return $l['estado'] === 'contestada' && in_array((int) $l['trabajador_id'], $idsMostrador, true);
    }

    /** Entrantes por hora del día (0 a 23): para saber a qué hora hace falta gente. */
    public static function porHora(Collection $entrantes, array $idsMostrador = []): array
    {
        $horas = array_map(fn ($h) => ['hora' => $h, 'contestadas' => 0, 'mostrador' => 0, 'asistente' => 0, 'no_atendidas' => 0], range(0, 23));
        $campo = ['contestada' => 'contestadas', 'asistente' => 'asistente', 'no_atendida' => 'no_atendidas'];
        foreach ($entrantes as $l) {
            $h = (int) substr($l['inicio'], 11, 2);
            if (isset($campo[$l['estado']])) {
                $horas[$h][$campo[$l['estado']]]++;
            }
            if (self::laContestoMostrador($l, $idsMostrador)) {
                $horas[$h]['mostrador']++;
            }
        }

        return $horas;
    }

    /** @return Collection<int, int> user_id de quien tiene puesto de Mostrador y ficha activa (sin cuentas demo) */
    private function usuariosDeMostrador(): Collection
    {
        return TalentoColaborador::activos()
            ->whereHas('user.roles', fn ($q) => $q->whereIn('name', Actor::ROLES_MOSTRADOR))
            ->with('user:id,login_user')
            ->get(['id', 'user_id'])
            ->reject(fn ($c) => TalentoWeeklyRuleEvaluationService::esCuentaDemo($c->user?->login_user))
            ->pluck('user_id', 'user_id');
    }

    private function pagos(Collection $ids, Carbon $desde, Carbon $hasta): Collection
    {
        return Payment::whereIn('add_by', $ids)->whereBetween('created_at', [$desde, $hasta])
            ->selectRaw('add_by, COUNT(*) as n, SUM(amount) as monto')->groupBy('add_by')->toBase()->get()->keyBy('add_by');
    }

    private function tickets(Collection $ids, Carbon $desde, Carbon $hasta): Collection
    {
        return $this->ticketsBase($desde, $hasta)->whereIn('reporter_id', $ids)
            ->selectRaw('reporter_id, COUNT(*) as n')->groupBy('reporter_id')->pluck('n', 'reporter_id');
    }

    /** Tickets de clientes que cuentan: mismos filtros que las encuestas de atención (EncuestaAtencionService). */
    private function ticketsBase(Carbon $desde, Carbon $hasta)
    {
        return DB::table('tickets')
            ->whereBetween('created_at', [$desde, $hasta])
            ->whereNotNull('customer_lead')
            ->where(fn ($q) => $q->whereNull('reporter_type')->orWhere('reporter_type', 'not like', 'portal%'))
            ->where(fn ($q) => $q->whereNull('hidden')->orWhere('hidden', 0))
            ->whereNull('trash')
            ->whereNull('duplicate')
            ->where('estado', '!=', 'Reciclado');
    }

    /** @param Collection<int, int> $fichas user_id => colaborador_id */
    private function encuestas(Collection $fichas, Carbon $desde, Carbon $hasta): Collection
    {
        $porFicha = TalentoEncuestaAtencion::whereIn('colaborador_id', $fichas->values())
            ->where('estado', TalentoEncuestaAtencion::RESPONDIDA)
            ->whereBetween('respondida_at', [$desde, $hasta])
            ->selectRaw('colaborador_id, COUNT(*) as n, AVG(calificacion) as promedio')->groupBy('colaborador_id')
            ->toBase()->get()->keyBy('colaborador_id');

        return $fichas->map(fn ($colaboradorId) => $porFicha[$colaboradorId] ?? null)->filter();
    }

    /** Promedio del equipo: cada encuesta pesa igual, no cada persona. */
    private static function promedioPonderado(Collection $personas): ?float
    {
        $n = $personas->sum('encuestas');

        return $n ? round($personas->sum(fn ($p) => (float) $p['calificacion'] * $p['encuestas']) / $n, 2) : null;
    }

    /** La semana de pago termina el sábado: los días que no han llegado no se pintan en cero. */
    private static function hastaHoy(Carbon $desde, Carbon $hasta): Carbon
    {
        $hoy = now()->endOfDay();

        return $hasta->gt($hoy) && $desde->lte($hoy) ? Carbon::parse($hoy) : $hasta->copy();
    }
}
