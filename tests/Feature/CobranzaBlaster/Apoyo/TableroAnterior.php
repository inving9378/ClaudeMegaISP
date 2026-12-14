<?php

namespace Tests\Feature\CobranzaBlaster\Apoyo;

use App\Modules\Addons\CobranzaBlaster\Services\EstadisticasCampanas;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * El Dashboard de Campañas como era hasta el 12-dic, copiado tal cual (EstadisticasCampanas::intentos y
 * DashboardController::data/clientes/llamadas): cargaba todos los intentos del rango en memoria y filtraba
 * y paginaba en PHP. Es la referencia de DashboardSqlTest: lo que ahora sale de SQL debe dar lo mismo.
 * No se usa en el sistema.
 */
class TableroAnterior
{
    public function __construct(private EstadisticasCampanas $estadisticas, private bool $puedeEscuchar, private bool $puedeTarifa)
    {
    }

    // ── EstadisticasCampanas::intentos y conLoDelCdr de antes ──────────────────

    public function intentos(Carbon $desde, Carbon $hasta): Collection
    {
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

            $filas = DB::table('cobranza_llamada_eventos')
                ->whereIn('llamada_id', $lote->all())
                ->whereIn('evento', ['Originate', 'ANSWER', 'BUSY', 'NOANSWER', 'FAILED', 'DTMF'])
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
        $intentos = collect(EstadisticasCampanas::armarIntentos($eventos, $llamadas))
            ->filter(fn ($i) => $i['inicio'] >= $desdeTxt && $i['inicio'] <= $hastaTxt);

        return $this->conLoDelCdr($intentos)->sortByDesc(fn ($i) => $i['inicio'] . '|' . str_pad((string) $i['llamada_id'], 12, '0', STR_PAD_LEFT))->values();
    }

    private function conLoDelCdr(Collection $intentos): Collection
    {
        $cdr = $this->estadisticas->cdrDe($intentos->where('resultado', 'contestada')->pluck('id')->all());
        $tarifa = $this->estadisticas->tarifa();

        return $intentos->map(function (array $i) use ($cdr, $tarifa) {
            if ($i['resultado'] === 'contestada' && isset($cdr[$i['id']])) {
                $i['segundos']  = (int) $cdr[$i['id']]['segundos'];
                $i['grabacion'] = $cdr[$i['id']]['grabacion'];
            }
            $i['costo'] = EstadisticasCampanas::costoDelIntento($i, $tarifa);

            return $i;
        });
    }

    // ── DashboardController de antes (lo que devolvía en JSON) ────────────────

    public function data(Carbon $desde, Carbon $hasta, array $pedidas): array
    {
        $campanas = $this->estadisticas->campanas();
        $elegidas = $this->elegidas($pedidas, $campanas);
        $todos    = $this->intentos($desde, $hasta);
        $intentos = $elegidas ? $todos->whereIn('campana_id', $elegidas)->values() : $todos;

        $enRango = $todos->countBy('campana_id');
        $campanas = $campanas->map(fn ($c) => $c + ['en_rango' => (int) ($enRango[$c['id']] ?? 0)]);

        $visibles = $campanas->filter(fn ($c) => $elegidas
            ? in_array($c['id'], $elegidas, true)
            : ($c['en_rango'] > 0 || $c['estado'] === 'activa'))
            ->sortByDesc(fn ($c) => sprintf('%09d|%09d', $c['en_rango'], $c['id']))
            ->values();

        return [
            'desde'       => $desde->toDateString(),
            'hasta'       => $hasta->toDateString(),
            'central'     => $this->estadisticas->centralDisponible(),
            'campanas'    => $campanas->values(),
            'elegidas'    => $elegidas,
            'resumen'     => EstadisticasCampanas::resumen($intentos),
            'por_campana' => EstadisticasCampanas::porCampana(
                $intentos,
                $visibles->all(),
                $this->estadisticas->estadoActual($visibles->pluck('id')->all())
            ),
            'por_dia'     => EstadisticasCampanas::porDia($intentos, $desde, $hasta),
            'por_hora'    => EstadisticasCampanas::porHora($intentos),
            'tarifa'      => $this->estadisticas->tarifa(),
            'puede_tarifa' => $this->puedeTarifa,
        ];
    }

    public function clientes(Carbon $desde, Carbon $hasta, array $q): array
    {
        $elegidas = $this->elegidas($q['campanas'] ?? [], $this->estadisticas->campanas());
        $intentos = $this->intentos($desde, $hasta);
        if ($elegidas) {
            $intentos = $intentos->whereIn('campana_id', $elegidas);
        }
        if (($q['buscar'] ?? '') !== '') {
            $intentos = EstadisticasCampanas::buscar($intentos, (string) $q['buscar']);
        }

        $clientes = EstadisticasCampanas::porCliente($intentos);
        $cuentas = [
            'todos'          => $clientes->count(),
            'contestaron'    => $clientes->where('contesto', true)->count(),
            'no_contestaron' => $clientes->where('contesto', false)->count(),
        ];
        $conSaldo = $clientes->contains(fn ($c) => $c['saldo'] !== null && $c['saldo'] > 0);
        if (($q['contesto'] ?? null) === 'si') {
            $clientes = $clientes->where('contesto', true);
        } elseif (($q['contesto'] ?? null) === 'no') {
            $clientes = $clientes->where('contesto', false);
        }

        $porPagina = min(100, max(10, (int) ($q['por_pagina'] ?? 25)));
        $total     = $clientes->count();
        $pagina    = min(max(1, (int) ($q['pagina'] ?? 1)), max(1, (int) ceil($total / $porPagina)));

        return [
            'total'      => $total,
            'pagina'     => $pagina,
            'por_pagina' => $porPagina,
            'cuentas'    => $cuentas,
            'con_saldo'  => $conSaldo,
            'clientes'   => $clientes->values()->slice(($pagina - 1) * $porPagina, $porPagina)->values(),
        ];
    }

    public function llamadas(Carbon $desde, Carbon $hasta, array $q): array
    {
        $campanas = $this->estadisticas->campanas();
        $elegidas = $this->elegidas($q['campanas'] ?? [], $campanas);
        $intentos = $this->intentos($desde, $hasta);

        if ($elegidas) {
            $intentos = $intentos->whereIn('campana_id', $elegidas);
        }
        $resultado = $q['resultado'] ?? null;
        if (in_array($resultado, EstadisticasCampanas::RESULTADOS, true)) {
            $intentos = $intentos->where('resultado', $resultado);
        } elseif ($resultado === 'no_contestadas') {
            $intentos = $intentos->whereIn('resultado', ['no_contesto', 'ocupado', 'fallida']);
        }
        if (! empty($q['marco_1'])) {
            $intentos = $intentos->where('marco_1', true);
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($q['dia'] ?? ''))) {
            $dia = $q['dia'];
            $intentos = $intentos->filter(fn ($i) => str_starts_with($i['inicio'], $dia));
        }
        if (! empty($q['con_grabacion'])) {
            $intentos = $intentos->whereNotNull('grabacion');
        }
        if (($q['buscar'] ?? '') !== '') {
            $intentos = EstadisticasCampanas::buscar($intentos, (string) $q['buscar']);
        }

        $porPagina = min(100, max(10, (int) ($q['por_pagina'] ?? 25)));
        $total     = $intentos->count();
        $pagina    = min(max(1, (int) ($q['pagina'] ?? 1)), max(1, (int) ceil($total / $porPagina)));
        $puedeEscuchar = $this->puedeEscuchar;
        $maxIntentos = $campanas->pluck('max_intentos', 'id');

        return [
            'total'      => $total,
            'pagina'     => $pagina,
            'por_pagina' => $porPagina,
            'llamadas'   => $intentos->values()->slice(($pagina - 1) * $porPagina, $porPagina)->values()
                ->map(function (array $i) use ($puedeEscuchar, $maxIntentos) {
                    $i['de_intentos'] = (int) ($maxIntentos[$i['campana_id']] ?? 1);
                    $i['tiene_grabacion'] = $i['grabacion'] !== null;
                    if (! $puedeEscuchar) {
                        $i['grabacion'] = null;
                    }
                    unset($i['llamada_id']);

                    return $i;
                }),
        ];
    }

    private function elegidas(array $pedidas, Collection $campanas): array
    {
        $existen = $campanas->pluck('id')->all();

        return array_values(array_intersect($existen, array_map('intval', array_filter($pedidas, 'is_numeric'))));
    }
}
