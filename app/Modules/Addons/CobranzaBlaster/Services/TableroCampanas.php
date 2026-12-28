<?php

namespace App\Modules\Addons\CobranzaBlaster\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * El Dashboard de Campañas hecho por la base de datos (12-dic, decisión de Irving, auditoría #6).
 *
 * Antes EstadisticasCampanas::intentos() traía a PHP todos los eventos de las llamadas del rango
 * (hasta 366 días), armaba los intentos en memoria y el controlador filtraba, contaba y paginaba en
 * PHP: con un año de campañas la memoria crecía sin tope. Ahora la consulta arma los intentos con las
 * mismas reglas (EstadisticasCampanas::armarIntentos, que se queda como la regla escrita y probada),
 * y los filtros, las cuentas y las páginas salen de SQL. A PHP solo llegan una página, las cuentas ya
 * hechas o, para lo que necesita el CDR de la central (duración, grabación y costo de las contestadas),
 * los contestados de LOTE en LOTE. La respuesta es la misma que antes, número por número
 * (tests/Feature/CobranzaBlaster/DashboardSqlTest).
 *
 * Cómo se arma cada intento (igual que armarIntentos):
 *   - cada «Originate» de una llamada de campaña es un intento; su id es el Uniqueid del canal o
 *     «ev-<id del evento>» si no lo trae;
 *   - un resultado (ANSWER/BUSY/NOANSWER/FAILED/DTMF) con Uniqueid es del último «Originate» anterior
 *     con ese Uniqueid; si llegó antes que cualquier «Originate» con ese Uniqueid, es del primero;
 *   - un resultado sin Uniqueid (lo resolvió el marcador con el CDR) es del último «Originate» anterior;
 *   - el número de intento cuenta los «Originate» de la llamada desde el primero, aunque sea de otro día.
 */
class TableroCampanas
{
    /** Cuántos contestados se leen por vuelta para pedirle al CDR su duración y su grabación. */
    public const LOTE = 500;

    private const CERRADAS = ['no_contesto', 'ocupado', 'fallida'];

    public function __construct(private EstadisticasCampanas $estadisticas)
    {
    }

    // ── Los intentos, como subconsulta ───────────────────────────────────────

    /**
     * Los intentos del rango como la subconsulta «i»: ev_id, llamada_id, campana_id, client_id,
     * telefono, saldo, uid, id, inicio, resultado, marco_1 y, con $detalle, cliente y numero.
     */
    public function intentos(Carbon $desde, Carbon $hasta, bool $detalle = true): Builder
    {
        $uidO  = self::uidDelEvento('o');
        $uidR  = self::uidDelEvento('r');
        $uidO2 = self::uidDelEvento('o2');
        $uidL  = self::uid('l.ami_uniqueid');
        $exito = "CAST(JSON_EXTRACT(o.payload, '$.success') AS CHAR)";
        $otroOriginate = "SELECT 1 FROM cobranza_llamada_eventos o2 WHERE o2.llamada_id = o.llamada_id AND o2.evento = 'Originate'";

        // Qué resultados le tocan a este «Originate» (en bits: 1 contestó, 2 ocupado, 4 no contestó,
        // 8 falló, 16 marcó «1»).
        $resultados = <<<SQL
            (SELECT COALESCE(BIT_OR(CASE r.evento WHEN 'ANSWER' THEN 1 WHEN 'BUSY' THEN 2 WHEN 'NOANSWER' THEN 4
                                                  WHEN 'FAILED' THEN 8 WHEN 'DTMF' THEN 16 ELSE 0 END), 0)
               FROM cobranza_llamada_eventos r
              WHERE r.llamada_id = o.llamada_id
                AND r.evento IN ('ANSWER', 'BUSY', 'NOANSWER', 'FAILED', 'DTMF')
                AND (
                    ({$uidR} IS NULL AND {$this->antes('o', 'r')}
                        AND NOT EXISTS ({$otroOriginate} AND {$this->antes('o', 'o2')} AND {$this->antes('o2', 'r')}))
                    OR ({$uidO} IS NOT NULL AND {$uidR} = {$uidO} AND (
                        ({$this->antes('o', 'r')}
                            AND NOT EXISTS ({$otroOriginate} AND {$uidO2} = {$uidO} AND {$this->antes('o', 'o2')} AND {$this->antes('o2', 'r')}))
                        OR ({$this->antes('r', 'o')}
                            AND NOT EXISTS ({$otroOriginate} AND {$uidO2} = {$uidO} AND {$this->antes('o2', 'o')}))
                    ))
                ))
            SQL;

        $columnas = [
            'o.id AS ev_id', 'o.llamada_id', 'l.campana_id', 'l.client_id', 'l.telefono', 'l.monto_vencido AS saldo',
            "{$uidO} AS uid",
            "DATE_FORMAT(o.ocurrido_at, '%Y-%m-%d %H:%i:%s') AS inicio",
            "(CASE WHEN {$exito} IS NULL OR {$exito} = 'null' OR {$exito} IN ('true', '1') THEN 0 ELSE 1 END) AS no_salio",
            "COALESCE(l.estado = 'marcando' AND {$uidO} IS NOT NULL AND {$uidO} = {$uidL}, 0) AS en_curso",
            "{$resultados} AS banderas",
        ];
        if ($detalle) {
            $columnas[] = <<<'SQL'
                (SELECT NULLIF(NULLIF(CONVERT(TRIM(CONCAT(COALESCE(cmi.name, ''), ' ', COALESCE(cmi.father_last_name, ''))) USING utf8mb4) COLLATE utf8mb4_bin, ''), '0')
                   FROM client_main_information cmi WHERE cmi.client_id = l.client_id ORDER BY cmi.id DESC LIMIT 1) AS cliente
                SQL;
            $columnas[] = "(SELECT COUNT(*) FROM cobranza_llamada_eventos n WHERE n.llamada_id = o.llamada_id AND n.evento = 'Originate'
                AND (n.ocurrido_at < o.ocurrido_at OR (n.ocurrido_at = o.ocurrido_at AND n.id <= o.id))) AS numero";
        }

        // Sin las llamadas de prueba del Sandbox ni las de campañas eliminadas (4-dic).
        $base = DB::table('cobranza_llamada_eventos as o')
            ->join('cobranza_llamadas as l', 'l.id', '=', 'o.llamada_id')
            ->join('cobranza_campanas as c', 'c.id', '=', 'l.campana_id')
            ->where('o.evento', 'Originate')
            ->whereBetween('o.ocurrido_at', [$desde->toDateTimeString(), $hasta->toDateTimeString()])
            ->where('l.prueba', false)
            ->whereNull('c.deleted_at')
            ->selectRaw(implode(",\n", $columnas));

        // Si juntó varias señales gana la primera: contestada > ocupado > no contestó > falló.
        $armado = DB::query()->fromSub($base, 'b')->selectRaw(
            'b.*, COALESCE(b.uid, CONCAT(\'ev-\', b.ev_id)) AS id,
             CASE WHEN b.banderas & 1 THEN \'contestada\' WHEN b.banderas & 2 THEN \'ocupado\'
                  WHEN b.banderas & 4 THEN \'no_contesto\' WHEN b.banderas & 8 THEN \'fallida\'
                  WHEN b.no_salio = 1 THEN \'fallida\' WHEN b.en_curso = 1 THEN \'en_curso\' ELSE \'sin_dato\' END AS resultado,
             IF(b.banderas & 16, 1, 0) AS marco_1'
        );

        return DB::query()->fromSub($armado, 'i');
    }

    /** Las campañas elegidas y la búsqueda (cliente o teléfono), como EstadisticasCampanas::buscar(). */
    public static function filtrar(Builder $q, array $elegidas, string $buscar = ''): Builder
    {
        if ($elegidas) {
            $q->whereIn('i.campana_id', $elegidas);
        }
        $texto = mb_strtolower(trim($buscar));
        if ($texto !== '') {
            $digitos = preg_replace('/\D/', '', $texto);
            $q->where(function (Builder $w) use ($texto, $digitos) {
                $w->whereRaw('INSTR(LOWER(i.cliente), ?) > 0', [$texto]);
                if ($digitos !== '') {
                    $w->orWhereRaw('INSTR(' . self::bin('i.telefono') . ', ?) > 0', [$digitos])
                      ->orWhereRaw('CAST(i.client_id AS CHAR) = ?', [$digitos]);
                }
            });
        }

        return $q;
    }

    // ── Lo que pide cada parte del Dashboard ─────────────────────────────────

    /**
     * Resumen, cada campaña (con lo de hoy), por día y por hora: lo mismo que armaba
     * DashboardController::data() con EstadisticasCampanas::resumen/porCampana/porDia/porHora.
     *
     * @param Collection $campanas como las da EstadisticasCampanas::campanas()
     * @param array<int, int> $elegidas [] = todas
     */
    public function tablero(Carbon $desde, Carbon $hasta, Collection $campanas, array $elegidas): array
    {
        $tarifa = $this->estadisticas->tarifa();
        $todos = $this->intentos($desde, $hasta, false);

        // Por campaña, de todas (sin filtro, para poder elegirlas): cuántas y cómo terminaron.
        $porCampana = [];
        foreach ((clone $todos)->selectRaw(self::cuentasSql())->addSelect('i.campana_id')->groupBy('i.campana_id')->get() as $f) {
            $porCampana[(int) $f->campana_id] = self::cuentas($f);
        }

        $filtrado = self::filtrar(clone $todos, $elegidas);
        $total = self::cuentas((clone $filtrado)->selectRaw(self::cuentasSql())->first());

        // Lo que dice el CDR de cada contestada: duración, grabación y costo, en el orden de antes
        // (el costo se suma en ese orden, igual que antes).
        $this->recorrer((clone $filtrado)->where('i.resultado', 'contestada')->select('i.ev_id', 'i.llamada_id', 'i.campana_id', 'i.id', 'i.inicio'),
            function (Collection $lote) use (&$porCampana, &$total, $tarifa) {
                $cdr = $this->estadisticas->cdrDe($lote->pluck('id')->all());
                foreach ($lote as $f) {
                    if (! isset($cdr[$f->id])) {
                        continue;
                    }
                    $segundos = (int) $cdr[$f->id]['segundos'];
                    $costo = EstadisticasCampanas::costo($segundos, $tarifa['minuto'], $tarifa['cobro_segundos']);
                    $con = $cdr[$f->id]['grabacion'] !== null;
                    self::sumarCdr($total, $segundos, $con, $costo);
                    self::sumarCdr($porCampana[(int) $f->campana_id], $segundos, $con, $costo);
                }
            });

        $campanas = $campanas->map(fn ($c) => $c + ['en_rango' => $porCampana[$c['id']]['realizadas'] ?? 0]);
        // Se muestran las elegidas; sin filtro, las que marcaron en el rango y las activas.
        $visibles = $campanas->filter(fn ($c) => $elegidas
            ? in_array($c['id'], $elegidas, true)
            : ($c['en_rango'] > 0 || $c['estado'] === 'activa'))
            ->sortByDesc(fn ($c) => sprintf('%09d|%09d', $c['en_rango'], $c['id']))
            ->values();
        $estadoHoy = $this->estadisticas->estadoActual($visibles->pluck('id')->all());

        return [
            'campanas'    => $campanas->values(),
            'resumen'     => self::resumen($total, $tarifa),
            'por_campana' => $visibles->map(fn ($c) => $c + [
                'rango' => self::resumen($porCampana[$c['id']] ?? self::cuentas(null), $tarifa),
                'hoy'   => EstadisticasCampanas::hoy($estadoHoy[$c['id']] ?? []),
            ])->all(),
            'por_dia'     => $this->porDia($filtrado, $desde, $hasta),
            'por_hora'    => $this->porHora($filtrado),
        ];
    }

    /**
     * Un renglón por cliente y campaña, como EstadisticasCampanas::porCliente(), con las cuentas
     * de los tres filtros y una página.
     */
    public function clientes(Carbon $desde, Carbon $hasta, array $elegidas, string $buscar, ?string $contesto, int $pagina, int $porPagina): array
    {
        $tarifa = $this->estadisticas->tarifa();
        $grupo = 'CONCAT(' . self::bin('i.campana_id') . ", '|', IF(i.client_id IS NULL, CONCAT('t', COALESCE(" . self::bin('i.telefono') . ", '')), CONCAT('c', " . self::bin('i.client_id') . ')))';
        $conGrupo = self::filtrar($this->intentos($desde, $hasta), $elegidas, $buscar)->selectRaw("i.*, {$grupo} AS grupo");

        // El último intento de cada cliente (el más reciente; si empatan, el de número mayor) y lo del grupo.
        $porGrupo = 'PARTITION BY v.grupo';
        $clientes = DB::query()->fromSub(
            DB::query()->fromSub($conGrupo, 'v')->selectRaw("v.*,
                ROW_NUMBER() OVER ({$porGrupo} ORDER BY v.inicio DESC, v.numero DESC, v.llamada_id DESC, v.ev_id ASC) AS rn,
                COUNT(*) OVER ({$porGrupo}) AS n,
                SUM(v.resultado = 'contestada') OVER ({$porGrupo}) AS nc,
                SUM(v.resultado IN ('no_contesto', 'ocupado', 'fallida')) OVER ({$porGrupo}) AS ncerradas,
                MAX(v.marco_1) OVER ({$porGrupo}) AS m1"),
            'g'
        )->where('g.rn', 1);

        $c = (clone $clientes)->selectRaw('COUNT(*) AS todos, COALESCE(SUM(g.nc > 0), 0) AS contestaron, COALESCE(MAX(g.saldo > 0), 0) AS con_saldo')->first();
        $cuentas = [
            'todos'          => (int) $c->todos,
            'contestaron'    => (int) $c->contestaron,
            'no_contestaron' => (int) $c->todos - (int) $c->contestaron,
        ];
        if ($contesto === 'si') {
            $clientes->where('g.nc', '>', 0);
        } elseif ($contesto === 'no') {
            $clientes->where('g.nc', 0);
        }

        $total  = (clone $clientes)->count();
        $pagina = min(max(1, $pagina), max(1, (int) ceil($total / $porPagina)));
        // El orden de antes: el último intento y luego el id del renglón, comparados tal cual.
        $id = 'CONCAT(' . self::bin('g.campana_id') . ", '-', COALESCE(" . self::bin('g.client_id') . ", CONCAT('t', COALESCE(" . self::bin('g.telefono') . ", ''))))";
        $filas = (clone $clientes)->select('g.*')
            ->orderByRaw('CONCAT(' . self::bin('g.inicio') . ", '|', {$id}) DESC")
            ->offset(($pagina - 1) * $porPagina)->limit($porPagina)
            ->get();

        // Duración y costo de los clientes de la página: sus contestadas, en el orden de antes.
        $contestadas = $filas->isEmpty() ? collect() : DB::query()->fromSub($conGrupo, 'v')
            ->whereIn('v.grupo', $filas->pluck('grupo')->all())
            ->where('v.resultado', 'contestada')
            ->orderBy('v.grupo')->orderByDesc('v.inicio')->orderByDesc('v.numero')->orderByDesc('v.llamada_id')->orderBy('v.ev_id')
            ->get(['v.grupo', 'v.id'])
            ->groupBy('grupo');
        $cdr = $this->estadisticas->cdrDe($contestadas->flatten(1)->pluck('id')->all());

        return [
            'total'      => $total,
            'pagina'     => $pagina,
            'por_pagina' => $porPagina,
            'cuentas'    => $cuentas,
            'con_saldo'  => (bool) $c->con_saldo,
            'clientes'   => $filas->map(fn ($f) => self::cliente($f, $contestadas[$f->grupo] ?? collect(), $cdr, $tarifa))->all(),
        ];
    }

    /**
     * Los intentos del rango con filtros y paginados, como los daba EstadisticasCampanas::intentos()
     * (con «llamada_id»; el controlador lo quita).
     *
     * @param array{resultado?: ?string, marco_1?: bool, dia?: ?string, con_grabacion?: bool, buscar?: string} $filtros
     */
    public function llamadas(Carbon $desde, Carbon $hasta, array $elegidas, array $filtros, int $pagina, int $porPagina): array
    {
        $tarifa = $this->estadisticas->tarifa();
        $q = self::filtrar($this->intentos($desde, $hasta), $elegidas, (string) ($filtros['buscar'] ?? ''));
        $resultado = $filtros['resultado'] ?? null;
        if (in_array($resultado, EstadisticasCampanas::RESULTADOS, true)) {
            $q->where('i.resultado', $resultado);
        } elseif ($resultado === 'no_contestadas') {
            $q->whereIn('i.resultado', self::CERRADAS);
        }
        if (! empty($filtros['marco_1'])) {
            $q->where('i.marco_1', 1);
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($filtros['dia'] ?? ''))) {
            $q->whereRaw('LEFT(i.inicio, 10) = ?', [$filtros['dia']]);
        }

        if (! empty($filtros['con_grabacion'])) {
            return $this->conGrabacion($q, $pagina, $porPagina, $tarifa);
        }

        $total  = (clone $q)->count();
        $pagina = min(max(1, $pagina), max(1, (int) ceil($total / $porPagina)));
        $filas  = self::ordenado(clone $q)->offset(($pagina - 1) * $porPagina)->limit($porPagina)->get();
        $cdr    = $this->estadisticas->cdrDe($filas->where('resultado', 'contestada')->pluck('id')->all());

        return [
            'total'      => $total,
            'pagina'     => $pagina,
            'por_pagina' => $porPagina,
            'llamadas'   => $filas->map(fn ($f) => self::intento($f, $cdr[$f->id] ?? null, $tarifa))->all(),
        ];
    }

    // ── Apoyo ─────────────────────────────────────────────────────────────────

    /**
     * Solo las que tienen grabación: eso lo dice el CDR, así que se recorren los contestados de LOTE
     * en LOTE y se guarda solo la página pedida (y la última, por si la pedida ya no existe).
     */
    private function conGrabacion(Builder $q, int $pagina, int $porPagina, array $tarifa): array
    {
        $quiero = max(1, $pagina);
        $desde  = ($quiero - 1) * $porPagina;
        $total  = 0;
        $pedida = [];
        $ultimas = [];

        $this->recorrer($q->where('i.resultado', 'contestada'), function (Collection $lote) use (&$total, &$pedida, &$ultimas, $desde, $porPagina, $tarifa) {
            $cdr = $this->estadisticas->cdrDe($lote->pluck('id')->all());
            foreach ($lote as $f) {
                if (($cdr[$f->id]['grabacion'] ?? null) === null) {
                    continue;
                }
                $fila = self::intento($f, $cdr[$f->id], $tarifa);
                if ($total >= $desde && $total < $desde + $porPagina) {
                    $pedida[] = $fila;
                }
                $ultimas[] = $fila;
                if (count($ultimas) > $porPagina) {
                    array_shift($ultimas);
                }
                $total++;
            }
        });

        $paginas = max(1, (int) ceil($total / $porPagina));
        $pagina  = min($quiero, $paginas);
        $filas   = $pagina === $quiero ? $pedida : array_slice($ultimas, -($total - ($paginas - 1) * $porPagina));

        return ['total' => $total, 'pagina' => $pagina, 'por_pagina' => $porPagina, 'llamadas' => $filas];
    }

    /** El orden de antes: lo más reciente primero; en el mismo segundo, la llamada mayor; luego por evento. */
    private static function ordenado(Builder $q): Builder
    {
        return $q->orderByDesc('i.inicio')->orderByDesc('i.llamada_id')->orderBy('i.ev_id');
    }

    /** Recorre los intentos en el orden de antes, de LOTE en LOTE (nunca todos a la vez). */
    private function recorrer(Builder $q, callable $hacer): void
    {
        $ultimo = null;
        do {
            $lote = self::ordenado(clone $q)
                ->when($ultimo, fn (Builder $w) => $w->where(fn (Builder $k) => $k
                    ->where('i.inicio', '<', $ultimo->inicio)
                    ->orWhere(fn (Builder $k2) => $k2->where('i.inicio', $ultimo->inicio)->where('i.llamada_id', '<', $ultimo->llamada_id))
                    ->orWhere(fn (Builder $k3) => $k3->where('i.inicio', $ultimo->inicio)->where('i.llamada_id', $ultimo->llamada_id)->where('i.ev_id', '>', $ultimo->ev_id))))
                ->limit(self::LOTE)
                ->get();
            if ($lote->isNotEmpty()) {
                $hacer($lote);
                $ultimo = $lote->last();
            }
        } while ($lote->count() === self::LOTE);
    }

    /** Un intento como lo armaba EstadisticasCampanas (armarIntentos + conLoDelCdr). */
    private static function intento(object $f, ?array $cdr, array $tarifa): array
    {
        $i = [
            'id'         => (string) $f->id,
            'llamada_id' => (int) $f->llamada_id,
            'campana_id' => (int) $f->campana_id,
            'client_id'  => $f->client_id !== null ? (int) $f->client_id : null,
            'cliente'    => trim((string) ($f->cliente ?? '')) ?: null,
            'telefono'   => $f->telefono ?? null,
            'saldo'      => $f->saldo !== null ? (float) $f->saldo : null,
            'inicio'     => (string) $f->inicio,
            'numero'     => (int) $f->numero,
            'resultado'  => (string) $f->resultado,
            'marco_1'    => (bool) $f->marco_1,
            'segundos'   => null,
            'grabacion'  => null,
            'costo'      => null,
        ];
        if ($i['resultado'] === 'contestada' && $cdr !== null) {
            $i['segundos']  = (int) $cdr['segundos'];
            $i['grabacion'] = $cdr['grabacion'];
            // Del 1 al 5, solo en «Calificación de atención» y si marcó (25-dic).
            if (($cdr['calificacion'] ?? null) !== null) {
                $i['calificacion'] = $cdr['calificacion'];
            }
        }
        $i['costo'] = EstadisticasCampanas::costoDelIntento($i, $tarifa);

        return $i;
    }

    /** Un cliente como lo armaba EstadisticasCampanas::porCliente(). */
    private static function cliente(object $f, Collection $contestadas, array $cdr, array $tarifa): array
    {
        $segundos = null;
        $costo = 0.0;
        $conCosto = $tarifa['minuto'] !== null ? (int) $f->ncerradas : 0;
        $faltaCosto = false;
        $calificacion = null;   // del 1 al 5, solo en «Calificación de atención» y si marcó (25-dic)
        foreach ($contestadas as $c) {
            if (! isset($cdr[$c->id])) {
                $faltaCosto = $faltaCosto || $tarifa['minuto'] !== null;   // contestó y no se sabe cuánto
                continue;
            }
            $seg = (int) $cdr[$c->id]['segundos'];
            $segundos = ($segundos ?? 0) + $seg;
            $calificacion ??= $cdr[$c->id]['calificacion'] ?? null;   // la más reciente: vienen de la última a la primera
            $de = EstadisticasCampanas::costo($seg, $tarifa['minuto'], $tarifa['cobro_segundos']);
            if ($de !== null) {
                $costo += $de;
                $conCosto++;
            }
        }
        $clientId = $f->client_id !== null ? (int) $f->client_id : null;
        $contesto = (int) $f->nc > 0;

        return [
            'id'          => $f->campana_id . '-' . ($clientId ?? 't' . $f->telefono),
            'campana_id'  => (int) $f->campana_id,
            'client_id'   => $clientId,
            'cliente'     => trim((string) ($f->cliente ?? '')) ?: null,
            'telefono'    => $f->telefono ?? null,
            'saldo'       => $f->saldo !== null ? (float) $f->saldo : null,
            'intentos'    => (int) $f->n,
            'contesto'    => $contesto,
            'contestadas' => (int) $f->nc,
            'resultado'   => $contesto ? 'contestada' : (string) $f->resultado,
            'ultimo'      => (string) $f->inicio,
            'marco_1'     => (bool) (int) $f->m1,
            'segundos'    => $segundos,
            'costo'       => $conCosto === 0 || $faltaCosto ? null : round($costo, 4),
        ] + ($calificacion !== null ? ['calificacion' => $calificacion] : []);
    }

    private static function cuentasSql(): string
    {
        return "COUNT(*) AS realizadas,
            COALESCE(SUM(i.resultado = 'contestada'), 0) AS contestada,
            COALESCE(SUM(i.resultado = 'no_contesto'), 0) AS no_contesto,
            COALESCE(SUM(i.resultado = 'ocupado'), 0) AS ocupado,
            COALESCE(SUM(i.resultado = 'fallida'), 0) AS fallida,
            COALESCE(SUM(i.resultado = 'en_curso'), 0) AS en_curso,
            COALESCE(SUM(i.resultado = 'sin_dato'), 0) AS sin_dato,
            COALESCE(SUM(i.marco_1), 0) AS marco_1,
            COUNT(DISTINCT NULLIF(i.client_id, 0)) AS clientes,
            COUNT(DISTINCT CASE WHEN i.resultado = 'contestada' THEN NULLIF(i.client_id, 0) END) AS clientes_contestaron";
    }

    /** Las cuentas de un grupo de intentos (o ninguna), más lo del CDR que se va sumando. */
    private static function cuentas(?object $f): array
    {
        $c = [];
        foreach (['realizadas', 'contestada', 'no_contesto', 'ocupado', 'fallida', 'en_curso', 'sin_dato', 'marco_1', 'clientes', 'clientes_contestaron'] as $k) {
            $c[$k] = (int) ($f->{$k} ?? 0);
        }

        return $c + ['seg_suma' => 0, 'seg_n' => 0, 'grabaciones' => 0, 'costo_suma' => 0.0, 'costo_n' => 0];
    }

    private static function sumarCdr(array &$c, int $segundos, bool $conGrabacion, ?float $costo): void
    {
        $c['seg_suma'] += $segundos;
        $c['seg_n']++;
        $c['grabaciones'] += $conGrabacion ? 1 : 0;
        if ($costo !== null) {
            $c['costo_suma'] += $costo;
            $c['costo_n']++;
        }
    }

    /** Lo mismo que EstadisticasCampanas::resumen(), con las cuentas ya hechas. */
    public static function resumen(array $c, array $tarifa): array
    {
        $contestadas = $c['contestada'];
        $terminadas = $c['realizadas'] - $c['en_curso'];
        // Las no contestadas, ocupadas y fallidas cuestan 0 (con tarifa): también cuentan.
        $conCosto = $c['costo_n'] + ($tarifa['minuto'] !== null ? $c['no_contesto'] + $c['ocupado'] + $c['fallida'] : 0);

        return [
            'realizadas'            => $c['realizadas'],
            'contestadas'           => $contestadas,
            'no_contesto'           => $c['no_contesto'],
            'ocupado'               => $c['ocupado'],
            'fallida'               => $c['fallida'],
            'en_curso'              => $c['en_curso'],
            'sin_dato'              => $c['sin_dato'],
            'contestadas_pct'       => $terminadas > 0 ? (int) round($contestadas * 100 / $terminadas) : null,
            'clientes_llamados'     => $c['clientes'],
            'clientes_contestaron'  => $c['clientes_contestaron'],
            'clientes_pct'          => $c['clientes'] > 0 ? (int) round($c['clientes_contestaron'] * 100 / $c['clientes']) : null,
            'marcaron_1'            => $c['marco_1'],
            'segundos_total'        => $c['seg_suma'],
            'duracion_prom'         => $c['seg_n'] === 0 ? null : (int) round($c['seg_suma'] / $c['seg_n']),
            'con_grabacion'         => $c['grabaciones'],
            'costo_total'           => $conCosto === 0 ? null : round($c['costo_suma'], 2),
            'costo_prom'            => $c['costo_n'] === 0 ? null : round($c['costo_suma'] / $c['costo_n'], 2),
            'contestadas_sin_costo' => $contestadas - $c['costo_n'],
        ];
    }

    /** Como EstadisticasCampanas::porDia(): cada campaña en el orden en que aparecía (la más reciente primero). */
    private function porDia(Builder $filtrado, Carbon $desde, Carbon $hasta): array
    {
        $clave = "CONCAT(i.inicio, '|', LPAD(i.llamada_id, 12, '0'))";
        $porFecha = (clone $filtrado)
            ->selectRaw("LEFT(i.inicio, 10) AS fecha, i.campana_id, COUNT(*) AS n,
                SUM(i.resultado = 'contestada') AS nc,
                MAX({$clave}) AS orden,
                MAX(CASE WHEN i.resultado = 'contestada' THEN {$clave} END) AS orden_c")
            ->groupBy('fecha', 'i.campana_id')
            ->get()
            ->groupBy('fecha');

        $dias = [];
        for ($d = $desde->copy()->startOfDay(); $d->lte($hasta); $d->addDay()) {
            $filas = $porFecha[$d->toDateString()] ?? collect();
            $dias[] = [
                'fecha'       => $d->toDateString(),
                'realizadas'  => $filas->sortByDesc('orden')->mapWithKeys(fn ($f) => [(int) $f->campana_id => (int) $f->n])->all(),
                'contestadas' => $filas->filter(fn ($f) => (int) $f->nc > 0)->sortByDesc('orden_c')
                    ->mapWithKeys(fn ($f) => [(int) $f->campana_id => (int) $f->nc])->all(),
            ];
        }

        return $dias;
    }

    /** Como EstadisticasCampanas::porHora(). */
    private function porHora(Builder $filtrado): array
    {
        $porHora = (clone $filtrado)
            ->selectRaw("CAST(SUBSTRING(i.inicio, 12, 2) AS UNSIGNED) AS hora, COUNT(*) AS n,
                SUM(i.resultado = 'contestada') AS nc, SUM(i.resultado <> 'en_curso') AS terminadas")
            ->groupBy('hora')
            ->get()
            ->keyBy('hora');

        return array_map(function (int $h) use ($porHora) {
            $f = $porHora[$h] ?? null;
            $terminadas = (int) ($f->terminadas ?? 0);
            $contestadas = (int) ($f->nc ?? 0);

            return [
                'hora'            => $h,
                'realizadas'      => (int) ($f->n ?? 0),
                'contestadas'     => $contestadas,
                'contestadas_pct' => $terminadas > 0 ? (int) round($contestadas * 100 / $terminadas) : null,
            ];
        }, range(0, 23));
    }

    /** (a antes que b) en el orden de la bitácora: por hora y, en el mismo segundo, por id. */
    private function antes(string $a, string $b): string
    {
        return "({$a}.ocurrido_at < {$b}.ocurrido_at OR ({$a}.ocurrido_at = {$b}.ocurrido_at AND {$a}.id < {$b}.id))";
    }

    /** El Uniqueid que trae un evento (Uniqueid del listener o uniqueid del marcador). */
    private static function uidDelEvento(string $e): string
    {
        return self::uid("JSON_UNQUOTE(COALESCE(JSON_EXTRACT({$e}.payload, '$.Uniqueid'), JSON_EXTRACT({$e}.payload, '$.uniqueid')))");
    }

    /** Vacío, «null» o «<null>» = sin Uniqueid; se compara tal cual (mayúsculas y acentos cuentan). */
    private static function uid(string $expr): string
    {
        return 'NULLIF(NULLIF(NULLIF(' . self::bin("TRIM({$expr})") . ", ''), 'null'), '<null>')";
    }

    /** Como texto que se compara byte por byte, igual que PHP (sin mezclar intercalaciones). */
    private static function bin(string $expr): string
    {
        return "CONVERT({$expr} USING utf8mb4) COLLATE utf8mb4_bin";
    }
}
