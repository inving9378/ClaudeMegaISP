<?php

namespace App\Modules\Addons\CobranzaBlaster\Services;

use App\Modules\Addons\CobranzaBlaster\Jobs\BlastCampanaJob;
use App\Modules\Addons\CobranzaBlaster\Models\CobranzaCampana;
use App\Modules\Addons\CobranzaBlaster\Models\CobranzaLlamada;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class CobranzaCampanaService
{
    public function __construct(private AudienciaCampana $audiencia) {}

    /**
     * Activa la campaña con la lista que se revisó (27-nov, pedido de Irving): se llama a los
     * clientes marcados que siguen entrando (la temporal con sus condiciones; la fija, los de su lista
     * con el estado que tengan). El que se marcó pero ya no entra (pagó, cambió de estado o de caja)
     * no se llama, y el que entró después de revisar la lista tampoco: nadie recibe una llamada sin
     * haberse visto. Lo que se quitó a mano queda en `audiencia.quitados` y no se vuelve a cargar.
     *
     * 4-dic: las que cargan cada día (temporales y fijas «cada día») cargan aquí la de hoy solo si
     * hoy les toca y todavía no acaba su horario; si no, la carga la pasada del marcador del día que
     * empiezan (BlastCampanaJob → cargarJornada). Las fijas «una vez» se cargan aquí siempre.
     *
     * Todo o nada: si algo falla a media carga, la campaña queda como estaba.
     *
     * La campaña se bloquea mientras se carga: dos activaciones a la vez no duplican las llamadas.
     *
     * 6-dic: a qué número se le llama (AudienciaCampana::NUMEROS): `$numero` para toda la lista y
     * `$numeros` el de cada cliente que va distinto. Se guardan en la audiencia: las que cargan cada día
     * los vuelven a usar (a quien entra después, el de toda la lista).
     *
     * @param  int[]  $clienteIds  los que se dejaron marcados
     * @param  int[]  $quitados    los que se quitaron a mano
     * @param  array<int, string>  $numeros  client_id => 'telefono' | 'telefono2' | 'ambos'
     * @return array{insertados: int, llamadas: int, sin_telefono: int, ya_no_entran: int, mismo_numero: int, carga: string}
     */
    public function activar(CobranzaCampana $campana, array $filtros, bool $soloDeudores, int $diasVencimiento, array $clienteIds, array $quitados = [], string $numero = AudienciaCampana::NUMERO_POR_OMISION, array $numeros = []): array
    {
        $numero = AudienciaCampana::eleccion($numero);
        $r = DB::transaction(function () use ($campana, $filtros, $soloDeudores, $diasVencimiento, $clienteIds, $quitados, $numero, $numeros) {
            $estado = CobranzaCampana::whereKey($campana->id)->lockForUpdate()->value('estado');
            if (! in_array($estado, ['borrador', 'pausada'], true)) {
                throw ValidationException::withMessages([
                    'estado' => 'La campaña ya se activó (quizá desde otra pestaña). Recarga la lista de campañas.',
                ]);
            }

            $vista = $this->audiencia->vista($campana, $filtros, $soloDeudores, $diasVencimiento, true);

            $marcados = array_flip(array_map('intval', $clienteIds));
            $entran = array_values(array_filter($vista['clientes'], fn ($c) => isset($marcados[$c['id']])));
            if (! $entran && $marcados) {
                throw ValidationException::withMessages([
                    'clientes' => 'Ninguno de los clientes marcados entra ya con estos filtros (pudieron pagar o cambiar de estado). Revisa la lista otra vez.',
                ]);
            }

            $cargaHoy = ! $campana->cargaCadaDia()
                || ($campana->hoyLlama() === 'si' && now()->format('H:i:s') <= (string) $campana->hora_fin);

            $numeros = AudienciaCampana::numerosElegidos($numeros, $numero, array_column($vista['clientes'], 'id'));
            [$llamadas, $repetidos, $insertados] = $cargaHoy ? $this->cargarFilas($campana, $entran, $soloDeudores, $numero, $numeros) : [0, 0, 0];

            // Solo los que se quitaron a mano y siguen en la lista (no los que entraron después).
            $quitados = array_values(array_intersect(array_map('intval', $quitados), array_column($vista['clientes'], 'id')));

            $campana->update([
                'estado'           => 'activa',
                'solo_deudores'    => $soloDeudores,
                'dias_vencimiento' => $diasVencimiento,
                'audiencia'        => $vista['filtros'] + ['quitados' => $quitados, 'numero' => $numero, 'numeros' => $numeros],
            ] + ($cargaHoy ? ['ultima_carga' => now()->toDateString()] : []));

            return [
                'insertados'   => $insertados,
                'llamadas'     => $llamadas,
                'sin_telefono' => $vista['sin_telefono'],
                'ya_no_entran' => count($marcados) - count($entran),
                'mismo_numero' => $repetidos,
                'carga'        => $cargaHoy ? 'hoy' : 'despues',
            ];
        });

        BlastCampanaJob::dispatch($campana->id);

        Log::info("Campaña #{$campana->id} ({$campana->clase}, {$campana->periodo}) activada"
            . ($r['carga'] === 'hoy' ? " con {$r['llamadas']} llamadas cargadas ({$r['insertados']} clientes)" : '; la lista se carga el día que le toca')
            . ($r['ya_no_entran'] ? "; {$r['ya_no_entran']} marcados ya no entraban" : '') . '.');

        return $r;
    }

    /**
     * Activa una de «Calificación de atención» (25-dic): no hay lista que revisar. Cuentan las llamadas que Mostrador
     * conteste desde este momento; por las de antes no se le llama a nadie. Solo puede haber una activa: con dos, el
     * cliente no sabría cuál de los dos mensajes (ni a qué hora) le toca.
     */
    public function activarCalificacion(CobranzaCampana $campana): void
    {
        DB::transaction(function () use ($campana) {
            $fila = CobranzaCampana::whereKey($campana->id)->lockForUpdate()->first();
            if (! $fila || ! in_array($fila->estado, ['borrador', 'pausada'], true)) {
                throw ValidationException::withMessages([
                    'estado' => 'La campaña ya se activó (quizá desde otra pestaña). Recarga la lista de campañas.',
                ]);
            }
            $this->soloUnaCalificacion($fila);
            $fila->update(['estado' => 'activa'] + ($fila->calificacion_hasta ? [] : ['calificacion_hasta' => now()]));
        });
        $campana->refresh();
        BlastCampanaJob::dispatch($campana->id);
        Log::info("Campaña #{$campana->id} (calificación de atención) activada.");
    }

    private function soloUnaCalificacion(CobranzaCampana $campana): void
    {
        if ($campana->esCalificacion() && ($otra = CalificacionAtencion::activa($campana->id))) {
            throw ValidationException::withMessages([
                'estado' => "Ya hay una campaña de calificación activa: «{$otra->nombre}». Ponla en pausa para usar esta.",
            ]);
        }
    }

    /**
     * La lista del día de una campaña que carga cada día (4-dic, pedido de Irving: las temporales
     * llaman cada día a quien cumpla ese día, aunque ya se le haya llamado; las fijas «cada día», a
     * toda su lista). Lo de días anteriores que quedó sin terminar se cierra (cerrarDiasAnteriores) y
     * se carga la de hoy, sin los que se quitaron a mano. Una vez por día: la campaña se bloquea y se
     * anota `ultima_carga`. null si no tocaba (ya se cargó hoy o ya no está activa).
     *
     * @return array{insertados: int, cerradas: int, mismo_numero: int, sin_telefono: int}|null
     */
    public function cargarJornada(CobranzaCampana $campana): ?array
    {
        $hoy = now()->toDateString();

        $r = DB::transaction(function () use ($campana, $hoy) {
            $fila = CobranzaCampana::whereKey($campana->id)->lockForUpdate()->first();
            if (! $fila || $fila->estado !== 'activa' || ! $fila->cargaCadaDia() || $fila->ultima_carga?->toDateString() === $hoy) {
                return null;
            }

            $cerradas = $this->cerrarDiasAnteriores($fila);

            $audiencia = is_array($fila->audiencia) ? $fila->audiencia : [];
            $quitados = array_flip(array_map('intval', $audiencia['quitados'] ?? []));
            $soloDeudores = (bool) $fila->solo_deudores;
            $vista = $this->audiencia->vista($fila, $audiencia, $soloDeudores, (int) $fila->dias_vencimiento, true);
            $entran = array_values(array_filter($vista['clientes'], fn ($c) => ! isset($quitados[$c['id']])));

            [$insertados, $repetidos] = $this->cargarFilas(
                $fila, $entran, $soloDeudores,
                AudienciaCampana::eleccion($audiencia['numero'] ?? null),
                is_array($audiencia['numeros'] ?? null) ? $audiencia['numeros'] : []
            );
            $fila->update(['ultima_carga' => $hoy]);

            return ['insertados' => $insertados, 'cerradas' => $cerradas, 'mismo_numero' => $repetidos, 'sin_telefono' => $vista['sin_telefono']];
        });

        if ($r !== null) {
            $campana->refresh();
            Log::info("Campaña #{$campana->id}: lista del {$hoy} cargada con {$r['insertados']} llamadas"
                . ($r['cerradas'] ? "; {$r['cerradas']} de días anteriores se cerraron" : '') . '.');
        }

        return $r;
    }

    /**
     * Lo de días anteriores que quedó por marcar en una campaña que carga cada día: la que nunca se
     * marcó queda «sin_marcar»; la que esperaba reintento, con lo que pasó en su último intento.
     */
    private function cerrarDiasAnteriores(CobranzaCampana $campana): int
    {
        $viejas = CobranzaLlamada::where('campana_id', $campana->id)->where('prueba', false)
            ->where('estado', 'pendiente')->where('created_at', '<', now()->startOfDay())
            ->get(['id', 'intentos']);
        if ($viejas->isEmpty()) {
            return 0;
        }

        $ultimo = DB::table('cobranza_llamada_eventos')
            ->whereIn('llamada_id', $viejas->pluck('id'))
            ->whereIn('evento', ['NOANSWER', 'BUSY', 'FAILED'])
            ->orderBy('id')
            ->pluck('evento', 'llamada_id');

        $viejas->groupBy(fn ($l) => self::estadoAlCerrar((int) $l->intentos, $ultimo[$l->id] ?? null))
            ->each(fn ($grupo, $estado) => CobranzaLlamada::whereIn('id', $grupo->pluck('id'))->where('estado', 'pendiente')
                ->update(['estado' => $estado, 'proximo_intento_at' => null]));

        return $viejas->count();
    }

    /** Cómo se cierra una llamada de otro día que no terminó. Pura: probada en tests/Unit. */
    public static function estadoAlCerrar(int $intentos, ?string $ultimoEvento): string
    {
        if ($intentos <= 0) {
            return 'sin_marcar';
        }

        return ['BUSY' => 'ocupado', 'FAILED' => 'fallida'][$ultimoEvento] ?? 'no_contesto';
    }

    /**
     * Crea las llamadas de esta carga: una por cada número que se le llama al cliente (6-dic: el
     * «Teléfono», el «Teléfono 2» o los dos, AudienciaCampana::numerosALlamar). Con un mensaje igual
     * para todos, un número compartido por varias fichas (familia, negocio) recibe una sola llamada
     * (29-nov: antes una por ficha, la segunda daba ocupado y se reintentaba). Con «solo los que deben»
     * cada ficha tiene su saldo. No se carga un número que el cliente ya tiene con una llamada abierta en
     * la campaña (marcando o por marcar).
     *
     * @param  array<int, array{id: int, telefono: ?string, telefono2?: ?string, monto: float}>  $entran
     * @param  array<int, string>  $numeros  client_id => elección, los que no van con `$numero`
     * @return array{0: int, 1: int, 2: int} [llamadas cargadas, mismo número, clientes con alguna llamada]
     */
    private function cargarFilas(CobranzaCampana $campana, array $entran, bool $soloDeudores, string $numero = AudienciaCampana::NUMERO_POR_OMISION, array $numeros = []): array
    {
        $abiertas = array_flip(CobranzaLlamada::where('campana_id', $campana->id)->where('prueba', false)
            ->whereIn('estado', ['pendiente', 'marcando'])->get(['client_id', 'telefono'])
            ->map(fn ($l) => (int) $l->client_id . '|' . (CobranzaLlamada::normalizarTelefono($l->telefono) ?? $l->telefono))->all());

        $repetidos = 0;
        $clientes = 0;
        $vistos = [];
        $filas = [];
        $ahora = now();
        foreach ($entran as $c) {
            $eleccion = AudienciaCampana::eleccion($numeros[$c['id']] ?? $numero);
            $cargado = false;
            foreach (AudienciaCampana::numerosALlamar($c['telefono'] ?? null, $c['telefono2'] ?? null, $eleccion) as $telefono) {
                if (isset($abiertas[$c['id'] . '|' . $telefono])) {
                    continue;
                }
                if (! $soloDeudores) {
                    if (isset($vistos[$telefono])) {
                        $repetidos++;
                        continue;
                    }
                    $vistos[$telefono] = true;
                }
                $filas[] = [
                    'campana_id'    => $campana->id,
                    'prueba'        => false,
                    'client_id'     => $c['id'],
                    'telefono'      => $telefono,
                    'monto_vencido' => $soloDeudores ? $c['monto'] : 0,
                    'estado'        => 'pendiente',
                    'created_at'    => $ahora,
                    'updated_at'    => $ahora,
                ];
                $cargado = true;
            }
            $clientes += $cargado ? 1 : 0;
        }

        foreach (array_chunk($filas, 500) as $lote) {
            CobranzaLlamada::insert($lote);
        }

        return [count($filas), $repetidos, $clientes];
    }

    /**
     * Saldo vencido del cliente hoy, con el mismo criterio que la carga. Antes de cada
     * llamada de cobranza se vuelve a ver: el que ya pagó no recibe la llamada.
     */
    public static function adeudoVencido(int $clientId, int $diasVencimiento): float
    {
        return (float) self::facturasVencidas($diasVencimiento)->where('client_id', $clientId)->sum('pending_balance');
    }

    /**
     * Facturas con saldo vencidas hace «días» o más: el criterio único de «los que deben» (la lista,
     * la carga y el «ya pagó» antes de cada llamada). Sin las borradas (27-nov: con SoftDeletes
     * fuera, en dev 1,118 Activos «debían» solo por facturas borradas).
     */
    public static function facturasVencidas(int $diasVencimiento): \Illuminate\Database\Query\Builder
    {
        return DB::table('invoices')
            ->whereNull('deleted_at')
            ->where('due_date', '<=', self::fechaDeCorte($diasVencimiento))
            ->where('pending_balance', '>', 0)
            ->whereNotIn('status', ['paid', 'cancelled']);
    }

    /** Facturas que vencieron en esta fecha o antes (0 días = hasta hoy, como antes). */
    public static function fechaDeCorte(int $diasVencimiento): string
    {
        return now()->subDays(max(0, $diasVencimiento))->toDateString();
    }

    /** Sigue marcando lo que ya tenía cargado (no vuelve a cargar clientes). */
    public function reanudarCampana(CobranzaCampana $campana): void
    {
        $this->soloUnaCalificacion($campana);
        $campana->update(['estado' => 'activa']);
        BlastCampanaJob::dispatch($campana->id);
    }

    public function pausarCampana(CobranzaCampana $campana): void
    {
        $campana->update(['estado' => 'pausada']);
    }

    public function completarCampana(CobranzaCampana $campana): void
    {
        $campana->update(['estado' => 'completada']);
    }

    public function estadisticas(CobranzaCampana $campana): array
    {
        $conteos = $campana->llamadas()
            ->selectRaw('estado, COUNT(*) as total')
            ->groupBy('estado')
            ->pluck('total', 'estado')
            ->toArray();

        $total = array_sum($conteos);

        return [
            'total'           => $total,
            'pendiente'       => $conteos['pendiente']   ?? 0,
            'marcando'        => $conteos['marcando']    ?? 0,
            'contestada'      => $conteos['contestada']  ?? 0,
            'no_contesto'     => $conteos['no_contesto'] ?? 0,
            'ocupado'         => $conteos['ocupado']     ?? 0,
            'fallida'         => $conteos['fallida']     ?? 0,
            'pagada'          => $conteos['pagada']      ?? 0,
            'excluida'        => $conteos['excluida']    ?? 0,
            'porcentaje_completado' => $campana->porcentaje_completado,
        ];
    }
}
