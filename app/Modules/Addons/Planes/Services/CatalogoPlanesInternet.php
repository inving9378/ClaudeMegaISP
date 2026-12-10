<?php

namespace App\Modules\Addons\Planes\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Los planes de Internet que se ofrecen (#2363). Un plan se vende si tiene precio y su casilla
 * «A la venta» está encendida (Planes → Internet). Lo usan JARVIS y los bots de WhatsApp para no
 * ofrecer planes internos (empleados, cortesías).
 */
class CatalogoPlanesInternet
{
    public const CAMPO = 'a_la_venta';

    /** La casilla existe cuando ya corrió la migración del #2363; antes, se vende todo lo que tiene precio. */
    public static function hayInterruptor(): bool
    {
        return Schema::hasColumn('internets', self::CAMPO);
    }

    /** Limita una consulta sobre `internets` a los planes que se pueden ofrecer. */
    public static function soloALaVenta(Builder $consulta): Builder
    {
        $consulta->where('price', '>', 0);
        if (self::hayInterruptor()) {
            $consulta->where(self::CAMPO, true);
        }

        return $consulta;
    }

    /** Las velocidades se guardan en kbps; el plan se anuncia en Mbps. 0 o vacío = sin dato. */
    public static function mbps($kbps): ?float
    {
        $kbps = (int) $kbps;
        if ($kbps <= 0) {
            return null;
        }

        return $kbps > 1000 ? round($kbps / 1024, 1) : (float) $kbps;
    }

    /**
     * Todos los planes: los que se venden con su detalle y los demás aparte, para que quien pregunte
     * «qué vendemos» vea solo los primeros sin perder de vista que los otros existen.
     *
     * @return array{a_la_venta: array, no_se_venden: array, nota: string}
     */
    public function resumen(): array
    {
        $interruptor = self::hayInterruptor();
        $columnas = ['id', 'title', 'price', 'tax_include', 'download_speed', 'upload_speed'];
        if ($interruptor) {
            $columnas[] = self::CAMPO;
        }
        $planes = DB::table('internets')->orderBy('price')->orderBy('title')->get($columnas);
        $clientes = $this->clientesPorPlan($planes->pluck('id')->all());

        $venta = [];
        $otros = [];
        foreach ($planes as $p) {
            $seVende = (float) $p->price > 0 && (!$interruptor || (bool) $p->{self::CAMPO});
            if ($seVende) {
                $venta[] = array_filter([
                    'id'             => (int) $p->id,
                    'plan'           => $p->title,
                    'precio_mensual' => (float) $p->price,
                    'iva_incluido'   => (bool) $p->tax_include,
                    'bajada_mbps'    => self::mbps($p->download_speed),
                    'subida_mbps'    => self::mbps($p->upload_speed),
                    'clientes'       => (int) ($clientes[$p->id] ?? 0),
                ], fn ($v) => $v !== null);
            } else {
                $otros[] = [
                    'id'             => (int) $p->id,
                    'plan'           => $p->title,
                    'precio_mensual' => (float) $p->price,
                    'clientes'       => (int) ($clientes[$p->id] ?? 0),
                ];
            }
        }

        return [
            'a_la_venta'   => $venta,
            'no_se_venden' => $otros,
            'nota'         => $interruptor
                ? 'Si preguntan qué planes se venden u ofrecen, usa solo «a_la_venta». Los de «no_se_venden» son internos o ya no se ofrecen: se marcan en Planes → Internet con la casilla «A la venta».'
                : 'Todavía no se marca qué planes están a la venta: aquí van todos los que tienen precio.',
        ];
    }

    /** @return array<int, int> clientes activos por plan, con la misma cuenta que la lista de la pantalla */
    private function clientesPorPlan(array $ids): array
    {
        if (!$ids) {
            return [];
        }

        return DB::table('client_internet_services as cis')
            ->join('clients as c', fn ($j) => $j->on('c.id', '=', 'cis.client_id')->whereNull('c.deleted_at'))
            ->whereNull('cis.client_bundle_service_id')
            ->whereIn('cis.internet_id', $ids)
            ->groupBy('cis.internet_id')
            ->selectRaw('cis.internet_id, COUNT(DISTINCT cis.client_id) AS total')
            ->pluck('total', 'cis.internet_id')
            ->map(fn ($n) => (int) $n)
            ->all();
    }
}
