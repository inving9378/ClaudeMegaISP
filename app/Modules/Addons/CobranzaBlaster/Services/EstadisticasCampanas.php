<?php

namespace App\Modules\Addons\CobranzaBlaster\Services;

use App\Modules\Addons\CobranzaBlaster\Models\VoipConfiguracion;
use App\Modules\Addons\VoIP\Services\HistorialLlamadasService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Estadísticas del Dashboard de Campañas/Blaster (4-dic, pedido de Irving: «se supone que ahí hay
 * estadísticas de las campañas: cuántas contestaron, cuántas no, cuántas realizadas por cada
 * campaña»). Antes el Dashboard listaba todas las llamadas de la central, igual que VoIP.
 *
 * ─── UN INTENTO = CADA VEZ QUE SE MARCÓ ─────────────────────────────────────
 *
 * La fuente es la bitácora de cada llamada de campaña (cobranza_llamada_eventos), que está en la
 * base del sistema y no depende de la central:
 *   - «Originate» = se marcó (lo escribe BlastCampanaJob en cada intento, salga o no).
 *   - ANSWER / BUSY / NOANSWER / FAILED = cómo terminó (cobranza:ami-listener, o el CDR cuando el
 *     listener no se enteró: esos llegan sin Uniqueid y son del último intento de esa llamada).
 *   - DTMF = el cliente marcó «1» (pidió hablar con alguien).
 * Cada evento trae el Uniqueid del canal (cob-<llamada>-<hora>), que es el mismo para todo el
 * intento: así se junta cada resultado con su intento aunque llegue antes que el «Originate».
 *
 * La duración y la grabación salen del CDR de la central (si se puede leer): el linkedid de la
 * llamada es ese mismo Uniqueid.
 *
 * ─── COSTO (6-dic, pedido de Irving: «cuánto tiempo y saldo le consumió cada llamada») ───────
 *
 * El proveedor cobra el tiempo hablado (billsec del CDR), redondeado hacia arriba a su paso de
 * cobro, por la tarifa por minuto de la troncal de Campañas (Config. VoIP). Las que no se
 * contestaron no cuestan. Es un cálculo con la tarifa de hoy, no la factura del proveedor.
 */
class EstadisticasCampanas
{
    /** Tope del rango (son filas de la base del sistema, no del CDR completo). */
    public const MAX_DIAS = 366;

    public const RESULTADOS = ['contestada', 'no_contesto', 'ocupado', 'fallida', 'en_curso', 'sin_dato'];

    /** Si un intento juntó varias señales, gana la primera: contestada > ocupado > sin contestar > falló. */
    private const PRIORIDAD = ['ANSWER' => 'contestada', 'BUSY' => 'ocupado', 'NOANSWER' => 'no_contesto', 'FAILED' => 'fallida'];

    private const EVENTOS = ['Originate', 'ANSWER', 'BUSY', 'NOANSWER', 'FAILED', 'DTMF'];

    public function __construct(private HistorialLlamadasService $historial)
    {
    }

    // ── Lectura ──────────────────────────────────────────────────────────────

    /** Todas las campañas (para elegir y para su color), de la más nueva a la más vieja. */
    public function campanas(): Collection
    {
        return DB::table('cobranza_campanas')
            ->whereNull('deleted_at')   // 4-dic: las eliminadas ya no salen
            ->orderByDesc('id')
            ->get(['id', 'nombre', 'color', 'tipo', 'estado', 'solo_deudores', 'max_intentos', 'fecha_inicio', 'fecha_fin', 'created_at'])
            ->map(fn ($c) => [
                'id'            => (int) $c->id,
                'nombre'        => (string) $c->nombre,
                'color'         => (int) ($c->color ?: 1),
                'tipo'          => $c->tipo,
                'estado'        => $c->estado,
                'solo_deudores' => (bool) $c->solo_deudores,
                'max_intentos'  => (int) ($c->max_intentos ?: 1),
                'fecha_inicio'  => $c->fecha_inicio ? substr((string) $c->fecha_inicio, 0, 10) : null,
                'fecha_fin'     => $c->fecha_fin ? substr((string) $c->fecha_fin, 0, 10) : null,
                'creada'        => $c->created_at ? substr((string) $c->created_at, 0, 10) : null,
            ]);
    }

    /**
     * Los intentos marcados en el rango, de la más reciente a la más vieja, con su resultado, el
     * cliente y (si hay central) cuánto duró y su grabación.
     */
    public function intentos(Carbon $desde, Carbon $hasta): Collection
    {
        // Sin las llamadas de prueba del Sandbox ni las de campañas eliminadas (4-dic).
        $ids = DB::table('cobranza_llamada_eventos as e')
            ->join('cobranza_llamadas as l', 'l.id', '=', 'e.llamada_id')
            ->join('cobranza_campanas as c', 'c.id', '=', 'l.campana_id')
            ->where('e.evento', 'Originate')
            ->whereBetween('e.ocurrido_at', [$desde->toDateTimeString(), $hasta->toDateTimeString()])
            ->where('l.prueba', false)
            ->whereNull('c.deleted_at')
            ->distinct()
            ->pluck('e.llamada_id');

        if ($ids->isEmpty()) {
            return collect();
        }

        $llamadas = [];
        $eventos  = [];
        foreach ($ids->chunk(1000) as $lote) {
            $filas = DB::table('cobranza_llamadas as l')
                ->leftJoin('client_main_information as cmi', 'cmi.client_id', '=', 'l.client_id')
                ->whereIn('l.id', $lote->all())
                ->get([
                    'l.id', 'l.campana_id', 'l.client_id', 'l.telefono', 'l.estado', 'l.ami_uniqueid', 'l.monto_vencido',
                    DB::raw("TRIM(CONCAT(COALESCE(cmi.name,''), ' ', COALESCE(cmi.father_last_name,''))) as cliente"),
                ]);
            foreach ($filas as $f) {
                $llamadas[(int) $f->id] = (array) $f;
            }

            // Todos los eventos de esas llamadas, también los de otros días: el número de intento
            // cuenta desde el primero.
            $filas = DB::table('cobranza_llamada_eventos')
                ->whereIn('llamada_id', $lote->all())
                ->whereIn('evento', self::EVENTOS)
                ->get([
                    'id', 'llamada_id', 'evento', 'ocurrido_at',
                    DB::raw("JSON_UNQUOTE(COALESCE(JSON_EXTRACT(payload, '$.Uniqueid'), JSON_EXTRACT(payload, '$.uniqueid'))) as uniqueid"),
                    DB::raw("JSON_EXTRACT(payload, '$.success') as exito"),
                ]);
            foreach ($filas as $f) {
                $eventos[] = (array) $f;
            }
        }

        $desdeTxt = $desde->toDateTimeString();
        $hastaTxt = $hasta->toDateTimeString();
        $intentos = collect(self::armarIntentos($eventos, $llamadas))
            ->filter(fn ($i) => $i['inicio'] >= $desdeTxt && $i['inicio'] <= $hastaTxt);

        return $this->conLoDelCdr($intentos)->sortByDesc(fn ($i) => $i['inicio'] . '|' . str_pad((string) $i['llamada_id'], 12, '0', STR_PAD_LEFT))->values();
    }

    /**
     * La tarifa de la troncal de Campañas: pesos por minuto (null = sin tarifa, no se calcula el
     * costo) y de cuántos en cuántos segundos cobra el proveedor.
     *
     * @return array{minuto: ?float, cobro_segundos: int}
     */
    public function tarifa(): array
    {
        try {
            $c = VoipConfiguracion::query()->orderBy('id')->first(['tarifa_minuto', 'tarifa_cobro_segundos']);
        } catch (Throwable) {
            $c = null;   // sin la columna todavía (antes de migrar)
        }

        return [
            'minuto'         => $c?->tarifa_minuto !== null ? (float) $c->tarifa_minuto : null,
            'cobro_segundos' => in_array((int) $c?->tarifa_cobro_segundos, VoipConfiguracion::COBROS, true) ? (int) $c->tarifa_cobro_segundos : 60,
        ];
    }

    /** ¿Se puede leer el CDR de la central? (sin él no hay duración ni grabaciones) */
    public function centralDisponible(): bool
    {
        return $this->historial->centralDisponible();
    }

    /**
     * Cómo están hoy las llamadas de cada campaña (no depende del rango): cuántos clientes tiene,
     * cuántos faltan por marcar, cuántos ya pagaron, etc.
     *
     * @param array<int, int> $campanas
     * @return array<int, array<string, int>> campaña → estado → clientes
     */
    public function estadoActual(array $campanas): array
    {
        if ($campanas === []) {
            return [];
        }

        $res = [];
        // Sin las de prueba; las que cargan cada día, solo la lista de hoy (4-dic).
        $hoy = now()->startOfDay();
        foreach (DB::table('cobranza_llamadas as l')
            ->join('cobranza_campanas as c', 'c.id', '=', 'l.campana_id')
            ->whereIn('l.campana_id', $campanas)
            ->where('l.prueba', false)
            ->where(fn ($w) => $w->where(fn ($x) => $x->where('c.clase', 'fija')->where('c.repetir', 'una_vez'))
                ->orWhere('l.created_at', '>=', $hoy))
            ->selectRaw('l.campana_id, l.estado, COUNT(*) as n')
            ->groupBy('l.campana_id', 'l.estado')
            ->get() as $f) {
            $res[(int) $f->campana_id][(string) $f->estado] = (int) $f->n;
        }

        return $res;
    }

    // ── Intentos (pura: sin BD, probada en tests/Unit) ────────────────────────

    /**
     * @param array<int, array<string, mixed>> $eventos  id, llamada_id, evento, ocurrido_at, uniqueid, exito
     * @param array<int, array<string, mixed>> $llamadas id → campana_id, client_id, cliente, telefono, estado, ami_uniqueid
     * @return array<int, array<string, mixed>>
     */
    public static function armarIntentos(array $eventos, array $llamadas): array
    {
        $porLlamada = [];
        foreach ($eventos as $e) {
            $porLlamada[(int) $e['llamada_id']][] = $e;
        }

        $intentos = [];
        foreach ($porLlamada as $llamadaId => $lista) {
            $l = $llamadas[$llamadaId] ?? null;
            if ($l === null) {
                continue;
            }
            usort($lista, fn ($a, $b) => [(string) $a['ocurrido_at'], (int) $a['id']] <=> [(string) $b['ocurrido_at'], (int) $b['id']]);

            $propios = [];   // clave → índice en $intentos
            $sueltos = [];   // Uniqueid → eventos que llegaron antes que su «Originate»
            $ultimo  = null;
            $numero  = 0;

            foreach ($lista as $e) {
                $uid = self::uid($e['uniqueid'] ?? null);

                if ($e['evento'] === 'Originate') {
                    $clave = $uid ?? 'ev-' . $e['id'];
                    $intentos[] = [
                        'id'           => $clave,
                        'llamada_id'   => $llamadaId,
                        'campana_id'   => (int) $l['campana_id'],
                        'client_id'    => $l['client_id'] !== null ? (int) $l['client_id'] : null,
                        'cliente'      => trim((string) ($l['cliente'] ?? '')) ?: null,
                        'telefono'     => $l['telefono'] ?? null,
                        'saldo'        => isset($l['monto_vencido']) ? (float) $l['monto_vencido'] : null,
                        'inicio'       => substr((string) $e['ocurrido_at'], 0, 19),
                        'numero'       => ++$numero,
                        'salio'        => self::exito($e['exito'] ?? null),
                        'eventos'      => $uid !== null ? ($sueltos[$uid] ?? []) : [],
                        'en_curso'     => $l['estado'] === 'marcando' && $uid !== null && $uid === self::uid($l['ami_uniqueid'] ?? null),
                    ];
                    unset($sueltos[$uid]);
                    $propios[$clave] = array_key_last($intentos);
                    $ultimo = $clave;
                    continue;
                }

                if ($uid !== null && isset($propios[$uid])) {
                    $intentos[$propios[$uid]]['eventos'][] = $e['evento'];
                } elseif ($uid !== null) {
                    $sueltos[$uid][] = $e['evento'];
                } elseif ($ultimo !== null) {
                    // Lo resolvió el marcador con el CDR (sin Uniqueid): es del último intento.
                    $intentos[$propios[$ultimo]]['eventos'][] = $e['evento'];
                }
            }
        }

        return array_map(function (array $i) {
            $i['resultado'] = self::resultado($i['eventos'], $i['salio'], $i['en_curso']);
            $i['marco_1']   = in_array('DTMF', $i['eventos'], true);
            $i['segundos']  = null;
            $i['grabacion'] = null;
            $i['costo']     = null;
            unset($i['eventos'], $i['salio'], $i['en_curso']);

            return $i;
        }, $intentos);
    }

    /**
     * Cómo terminó un intento. Sin ninguna señal: «fallida» si el marcado no salió, «en curso» si
     * es la llamada que se está marcando ahora y «sin dato» si no (se perdió la noticia).
     *
     * @param array<int, string> $eventos
     */
    public static function resultado(array $eventos, ?bool $salio, bool $enCurso): string
    {
        foreach (self::PRIORIDAD as $evento => $resultado) {
            if (in_array($evento, $eventos, true)) {
                return $resultado;
            }
        }
        if ($salio === false) {
            return 'fallida';
        }

        return $enCurso ? 'en_curso' : 'sin_dato';
    }

    // ── Cuentas (puras: probadas en tests/Unit) ────────────────────────────────

    public static function resumen(Collection $intentos): array
    {
        $por = $intentos->countBy('resultado');
        $contestadas = $intentos->where('resultado', 'contestada');
        $terminadas = $intentos->count() - (int) ($por['en_curso'] ?? 0);
        $conDuracion = $contestadas->filter(fn ($i) => $i['segundos'] !== null);
        $clientesLlamados = $intentos->pluck('client_id')->filter()->unique()->count();
        $clientesContestaron = $contestadas->pluck('client_id')->filter()->unique()->count();
        $conCosto = $intentos->filter(fn ($i) => ($i['costo'] ?? null) !== null);
        $contestadasConCosto = $contestadas->filter(fn ($i) => ($i['costo'] ?? null) !== null);

        return [
            'realizadas'           => $intentos->count(),
            'contestadas'          => (int) ($por['contestada'] ?? 0),
            'no_contesto'          => (int) ($por['no_contesto'] ?? 0),
            'ocupado'              => (int) ($por['ocupado'] ?? 0),
            'fallida'              => (int) ($por['fallida'] ?? 0),
            'en_curso'             => (int) ($por['en_curso'] ?? 0),
            'sin_dato'             => (int) ($por['sin_dato'] ?? 0),
            // De las que ya terminaron, cuántas se contestaron.
            'contestadas_pct'      => $terminadas > 0 ? (int) round($contestadas->count() * 100 / $terminadas) : null,
            'clientes_llamados'    => $clientesLlamados,
            'clientes_contestaron' => $clientesContestaron,
            'clientes_pct'         => $clientesLlamados > 0 ? (int) round($clientesContestaron * 100 / $clientesLlamados) : null,
            'marcaron_1'           => $intentos->where('marco_1', true)->count(),
            'segundos_total'       => (int) $conDuracion->sum('segundos'),
            'duracion_prom'        => $conDuracion->isEmpty() ? null : (int) round($conDuracion->avg('segundos')),
            'con_grabacion'        => $intentos->whereNotNull('grabacion')->count(),
            // Con tarifa (6-dic). null = no se pudo calcular ninguna (sin tarifa o sin central).
            'costo_total'          => $conCosto->isEmpty() ? null : round((float) $conCosto->sum('costo'), 2),
            'costo_prom'           => $contestadasConCosto->isEmpty() ? null : round((float) $contestadasConCosto->avg('costo'), 2),
            // Contestadas sin costo: no hay su duración (el CDR no se pudo leer).
            'contestadas_sin_costo' => $contestadas->count() - $contestadasConCosto->count(),
        ];
    }

    /**
     * Lo que cobra el proveedor por una llamada: el tiempo hablado redondeado hacia arriba a su paso
     * de cobro, por la tarifa por minuto. null sin tarifa o sin saber cuánto duró; 0 si no se habló.
     */
    public static function costo(?int $segundos, ?float $tarifaMinuto, int $cobroSegundos = 60): ?float
    {
        if ($tarifaMinuto === null || $segundos === null) {
            return null;
        }
        if ($segundos <= 0) {
            return 0.0;
        }
        $paso = max(1, $cobroSegundos);

        return round((int) ceil($segundos / $paso) * $paso * $tarifaMinuto / 60, 4);
    }

    /**
     * Un renglón por cliente y campaña (6-dic: «todos los clientes que contestaron, que no
     * contestaron»): cuántas veces se le marcó, si contestó alguna, la última vez y cómo terminó,
     * cuánto habló y cuánto costó. Lo más reciente primero. Pura: probada en tests/Unit.
     */
    public static function porCliente(Collection $intentos): Collection
    {
        return $intentos
            ->groupBy(fn ($i) => $i['campana_id'] . '|' . ($i['client_id'] !== null ? 'c' . $i['client_id'] : 't' . $i['telefono']))
            ->map(function (Collection $grupo) {
                $grupo = $grupo->sortByDesc(fn ($i) => $i['inicio'] . '|' . str_pad((string) $i['numero'], 6, '0', STR_PAD_LEFT))->values();
                $ultimo = $grupo->first();
                $contesto = $grupo->contains('resultado', 'contestada');
                $conDuracion = $grupo->filter(fn ($i) => $i['segundos'] !== null);
                $conCosto = $grupo->filter(fn ($i) => $i['costo'] !== null);
                // Una contestada sin su duración: el costo del cliente no se sabe (no es $0).
                $faltaCosto = $conCosto->isEmpty() || $grupo->contains(fn ($i) => $i['resultado'] === 'contestada' && $i['costo'] === null);

                return [
                    'id'         => $ultimo['campana_id'] . '-' . ($ultimo['client_id'] ?? 't' . $ultimo['telefono']),
                    'campana_id' => $ultimo['campana_id'],
                    'client_id'  => $ultimo['client_id'],
                    'cliente'    => $ultimo['cliente'],
                    'telefono'   => $ultimo['telefono'],
                    'saldo'      => $ultimo['saldo'] ?? null,
                    'intentos'   => $grupo->count(),
                    'contesto'   => $contesto,
                    'contestadas' => $grupo->where('resultado', 'contestada')->count(),
                    // Contestó alguna vez: «contestada»; si no, cómo terminó la última.
                    'resultado'  => $contesto ? 'contestada' : $ultimo['resultado'],
                    'ultimo'     => $ultimo['inicio'],
                    'marco_1'    => $grupo->contains('marco_1', true),
                    'segundos'   => $conDuracion->isEmpty() ? null : (int) $conDuracion->sum('segundos'),
                    'costo'      => $faltaCosto ? null : round((float) $conCosto->sum('costo'), 4),
                ];
            })
            ->sortByDesc(fn ($c) => $c['ultimo'] . '|' . $c['id'])
            ->values();
    }

    /**
     * Una fila por campaña: sus datos, lo del rango y cómo va hoy.
     *
     * @param array<int, array<string, mixed>> $campanas  como las da campanas(), en el orden en que se muestran
     * @param array<int, array<string, int>>   $estadoHoy como lo da estadoActual()
     */
    public static function porCampana(Collection $intentos, array $campanas, array $estadoHoy): array
    {
        $grupos = $intentos->groupBy('campana_id');

        return array_values(array_map(function (array $c) use ($grupos, $estadoHoy) {
            $hoy = $estadoHoy[$c['id']] ?? [];
            $total = array_sum($hoy);
            $porMarcar = ($hoy['pendiente'] ?? 0) + ($hoy['marcando'] ?? 0);

            return $c + [
                'rango' => self::resumen($grupos[$c['id']] ?? collect()),
                'hoy'   => [
                    'clientes'     => $total,
                    'por_marcar'   => $porMarcar,
                    'contestaron'  => $hoy['contestada'] ?? 0,
                    'no_contesto'  => ($hoy['no_contesto'] ?? 0) + ($hoy['ocupado'] ?? 0) + ($hoy['fallida'] ?? 0),
                    'pagaron'      => $hoy['pagada'] ?? 0,
                    'excluidos'    => $hoy['excluida'] ?? 0,
                    'avance_pct'   => $total > 0 ? (int) floor(($total - $porMarcar) * 100 / $total) : null,
                ],
            ];
        }, $campanas));
    }

    /**
     * Por día del rango (también los días sin llamadas): realizadas y contestadas de cada campaña.
     *
     * @return array<int, array{fecha: string, realizadas: array<int, int>, contestadas: array<int, int>}>
     */
    public static function porDia(Collection $intentos, Carbon $desde, Carbon $hasta): array
    {
        $porFecha = $intentos->groupBy(fn ($i) => substr($i['inicio'], 0, 10));
        $dias = [];
        for ($d = $desde->copy()->startOfDay(); $d->lte($hasta); $d->addDay()) {
            $grupo = $porFecha[$d->toDateString()] ?? collect();
            $dias[] = [
                'fecha'       => $d->toDateString(),
                'realizadas'  => $grupo->countBy('campana_id')->map(fn ($n) => (int) $n)->all(),
                'contestadas' => $grupo->where('resultado', 'contestada')->countBy('campana_id')->map(fn ($n) => (int) $n)->all(),
            ];
        }

        return $dias;
    }

    /** Por hora del día (0–23): cuántas se marcaron, cuántas terminaron y cuántas se contestaron. */
    public static function porHora(Collection $intentos): array
    {
        $porHora = $intentos->groupBy(fn ($i) => (int) substr($i['inicio'], 11, 2));

        return array_map(function (int $h) use ($porHora) {
            $grupo = $porHora[$h] ?? collect();
            $terminadas = $grupo->where('resultado', '!=', 'en_curso')->count();
            $contestadas = $grupo->where('resultado', 'contestada')->count();

            return [
                'hora'            => $h,
                'realizadas'      => $grupo->count(),
                'contestadas'     => $contestadas,
                'contestadas_pct' => $terminadas > 0 ? (int) round($contestadas * 100 / $terminadas) : null,
            ];
        }, range(0, 23));
    }

    /** Cliente o teléfono (por dígitos). */
    public static function buscar(Collection $intentos, string $texto): Collection
    {
        $q = mb_strtolower(trim($texto));
        if ($q === '') {
            return $intentos;
        }
        $digitos = preg_replace('/\D/', '', $q);

        return $intentos->filter(fn ($i) => str_contains(mb_strtolower((string) $i['cliente']), $q)
            || ($digitos !== '' && (str_contains((string) $i['telefono'], $digitos) || (string) $i['client_id'] === $digitos)))->values();
    }

    // ── Apoyo ─────────────────────────────────────────────────────────────────

    /**
     * Duración y grabación de los contestados, del CDR (si se puede leer), y lo que costó cada
     * intento con la tarifa (6-dic).
     */
    private function conLoDelCdr(Collection $intentos): Collection
    {
        $cdr = $this->cdrDe($intentos->where('resultado', 'contestada')->pluck('id')->all());
        $tarifa = $this->tarifa();

        return $intentos->map(function (array $i) use ($cdr, $tarifa) {
            if ($i['resultado'] === 'contestada' && isset($cdr[$i['id']])) {
                $i['segundos']  = (int) $cdr[$i['id']]['segundos'];
                $i['grabacion'] = $cdr[$i['id']]['grabacion'];
            }
            $i['costo'] = self::costoDelIntento($i, $tarifa);

            return $i;
        });
    }

    /**
     * Contestada: lo que duró (sin su duración, null). No contestada, ocupado o falló: 0, el
     * proveedor no cobra. Marcando o sin dato: null (todavía no se sabe).
     *
     * @param array{minuto: ?float, cobro_segundos: int} $tarifa
     */
    public static function costoDelIntento(array $intento, array $tarifa): ?float
    {
        return match ($intento['resultado']) {
            'contestada'                         => self::costo($intento['segundos'], $tarifa['minuto'], $tarifa['cobro_segundos']),
            'no_contesto', 'ocupado', 'fallida'  => self::costo(0, $tarifa['minuto'], $tarifa['cobro_segundos']),
            default                              => null,
        };
    }

    /**
     * Lo que dice el CDR de estas llamadas de campaña (uniqueid «cob-…»): cuánto duraron y su
     * grabación. [] si la central no se puede leer. También lo usa el Sandbox.
     *
     * @param  array<int, string>  $uniqueids
     * @return array<string, array{segundos: int, grabacion: ?string}>
     */
    public function cdrDe(array $uniqueids): array
    {
        $uids = collect($uniqueids)->filter(fn ($id) => str_starts_with((string) $id, 'cob-'))->unique()->values();
        if ($uids->isEmpty() || ! $this->historial->centralDisponible()) {
            return [];
        }

        $troncal  = (string) config('voip.trunk_endpoint_id', 'servnet');
        $contexto = (string) config('voip.ami_context', 'cobranza-blaster');
        $cdr = [];
        try {
            foreach ($uids->chunk(1000) as $lote) {
                DB::connection('asterisk_rt')->table('voip_llamadas')
                    ->whereIn('linkedid', $lote->all())
                    ->orderBy('start')->orderBy('id')
                    ->get(['id', 'uniqueid', 'linkedid', 'src', 'dst', 'dcontext', 'channel', 'dstchannel',
                           'lastapp', 'disposition', 'duration', 'billsec', 'grabacion', 'start', 'answer', 'end'])
                    ->map(fn ($f) => (array) $f)
                    ->groupBy('linkedid')
                    ->each(function (Collection $filas, $linkedid) use (&$cdr, $troncal, $contexto) {
                        $cdr[$linkedid] = HistorialLlamadasService::normalizar($filas->values()->all(), $troncal, $contexto);
                    });
            }
        } catch (Throwable $e) {
            return [];
        }

        return array_map(fn ($c) => ['segundos' => (int) $c['segundos'], 'grabacion' => $c['grabacion']], $cdr);
    }

    private static function uid(mixed $valor): ?string
    {
        $v = trim((string) $valor);

        return $v === '' || $v === 'null' || $v === '<null>' ? null : $v;
    }

    /** El «success» del Originate: true, false o null si no lo trae. */
    private static function exito(mixed $valor): ?bool
    {
        if ($valor === null || $valor === '' || $valor === 'null') {
            return null;
        }
        if (is_bool($valor)) {
            return $valor;
        }

        return in_array(strtolower(trim((string) $valor)), ['true', '1'], true);
    }
}
