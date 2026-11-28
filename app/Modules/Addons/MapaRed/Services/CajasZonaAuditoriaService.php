<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Nomenclatura\NumeroCaja;
use Illuminate\Support\Facades\DB;

/**
 * #1625 — auditoría de SOLO LECTURA del número de caja por zona (cajas de servicio y de empalme).
 * Reporta: cajas sin patrón, números repetidos por zona y zonas que no existen en las zonas PON del site.
 * Solo conteos e ids de capa: nunca nombres ni datos de clientes. No modifica nada.
 */
class CajasZonaAuditoriaService
{
    public function __construct(private ?NumeroCaja $numero = null)
    {
        $this->numero ??= new NumeroCaja();
    }

    /** @return array{total:int, sin_patron:array{n:int,ids:int[]}, repetidos:array{n:int,grupos:array<int,array{zona:int,caja:int,ids:int[]}>}, zona_inexistente:array{n:int,ids:int[],determinado:bool}} */
    public function auditar(?int $siteId = null, int $maxIds = 20): array
    {
        $zonas = $this->zonasValidas($siteId);
        $nombres = [];
        $sinPatron = [];
        $sinZona = [];
        $total = 0;

        $q = DB::table('mapared_layers')->whereIn('dialog', ['service_box', 'junction_box'])->where('type', 'marker')
            ->select('id', 'nombre_gen');
        foreach ($q->orderBy('id')->lazyById(2000) as $caja) {
            $total++;
            $p = $this->numero->reconocer($caja->nombre_gen);
            if ($p === null) {
                $sinPatron[] = (int) $caja->id;
                continue;
            }
            $nombres[(int) $caja->id] = $caja->nombre_gen;
            if ($zonas !== null && ! $this->zonaExiste($zonas, $p)) {
                $sinZona[] = (int) $caja->id;
            }
        }

        $grupos = [];
        foreach ($this->numero->repetidos($nombres) as $clave => $ids) {
            [, $z, $c] = explode('|', $clave);
            $grupos[] = ['zona' => (int) $z, 'caja' => (int) $c, 'ids' => $ids];
        }

        return [
            'total' => $total,
            'sin_patron' => ['n' => count($sinPatron), 'ids' => array_slice($sinPatron, 0, $maxIds)],
            'repetidos' => ['n' => count($grupos), 'grupos' => array_slice($grupos, 0, $maxIds)],
            'zona_inexistente' => ['n' => count($sinZona), 'ids' => array_slice($sinZona, 0, $maxIds), 'determinado' => $zonas !== null],
        ];
    }

    private function zonaExiste(array $zonas, array $p): bool
    {
        if ($p['distrito'] !== '') {
            return isset($zonas[$p['distrito']][$p['zona']]);
        }
        foreach ($zonas as $porDistrito) {
            if (isset($porDistrito[$p['zona']])) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, array<int, true>>|null  [DISTRITO][numero zona] => true, o null si no hay base. */
    private function zonasValidas(?int $siteId): ?array
    {
        $sites = DB::table('mapared_layers')->where('dialog', 'site');
        if ($siteId) {
            $sites->where('id', $siteId);
        }
        $mapa = [];
        foreach ($sites->get(['id', 'data']) as $site) {
            $d = json_decode((string) $site->data, true);
            $codigo = strtoupper((string) ($d['zonas']['codigo'] ?? ''));
            $puertos = DB::table('mapared_devices_ports')->where('type', 'out')->whereNotNull('zone')
                ->whereIn('device_id', DB::table('mapared_devices')->where('layer_id', $site->id)->where('type', 'olt')->select('id'))
                ->pluck('zone');
            foreach ($puertos as $z) {
                if (preg_match('/(\d+)$/', (string) $z, $m)) {
                    $mapa[$codigo][(int) $m[1]] = true;
                }
            }
        }

        return $mapa ?: null;
    }
}
