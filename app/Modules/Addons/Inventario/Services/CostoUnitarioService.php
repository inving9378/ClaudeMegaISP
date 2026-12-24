<?php

namespace App\Modules\Addons\Inventario\Services;

use Illuminate\Support\Facades\DB;

/** #2492 — costo unitario con historial. Vigente por fecha: último costo con vigente_desde <= fecha. Sin costo → null. */
class CostoUnitarioService
{
    public static function habilitado(): bool
    {
        return (bool) config('inventario.costos_habilitado', false);
    }

    /** @return array{costo:float,unidad:string,vigente_desde:string}|null */
    public function costoVigenteA(int $articuloId, $fecha = null): ?array
    {
        $f = $fecha ? date('Y-m-d', strtotime((string) $fecha)) : date('Y-m-d');
        $r = DB::table('inventario_costos_historial')
            ->where('inventory_item_id', $articuloId)
            ->where('vigente_desde', '<=', $f)
            ->orderByDesc('vigente_desde')->orderByDesc('id')->first();

        return $r ? ['costo' => (float) $r->costo, 'unidad' => $r->unidad, 'vigente_desde' => (string) $r->vigente_desde] : null;
    }

    /**
     * Igual que costoVigenteA() pero para muchos renglones con UNA sola consulta (sin N+1).
     * @param array<int,array{0:int,1:mixed}> $pares lista de [articuloId, fecha]; conserva las mismas llaves
     * @return array<int,array{costo:float,unidad:string,vigente_desde:string}|null>
     */
    public function costosVigentesA(array $pares): array
    {
        if (!$pares) {
            return [];
        }
        $ids = array_values(array_unique(array_map(fn ($p) => (int) $p[0], $pares)));
        $porArticulo = [];
        foreach (DB::table('inventario_costos_historial')->whereIn('inventory_item_id', $ids)
            ->orderByDesc('vigente_desde')->orderByDesc('id')->get() as $r) {
            $porArticulo[(int) $r->inventory_item_id][] = $r;
        }
        $out = [];
        foreach ($pares as $k => [$articuloId, $fecha]) {
            $f = $fecha ? date('Y-m-d', strtotime((string) $fecha)) : date('Y-m-d');
            $out[$k] = null;
            foreach ($porArticulo[(int) $articuloId] ?? [] as $r) {
                if ((string) $r->vigente_desde <= $f) {
                    $out[$k] = ['costo' => (float) $r->costo, 'unidad' => $r->unidad, 'vigente_desde' => (string) $r->vigente_desde];
                    break;
                }
            }
        }

        return $out;
    }

    public function registrar(int $articuloId, float $costo, string $unidad, string $vigenteDesde, ?string $motivo, ?int $userId): int
    {
        return DB::table('inventario_costos_historial')->insertGetId([
            'inventory_item_id' => $articuloId, 'costo' => round($costo, 4), 'unidad' => $unidad,
            'vigente_desde' => date('Y-m-d', strtotime($vigenteDesde)), 'motivo' => $motivo,
            'created_by' => $userId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function historial(int $articuloId): array
    {
        return DB::table('inventario_costos_historial')->where('inventory_item_id', $articuloId)
            ->orderByDesc('vigente_desde')->orderByDesc('id')->get()->all();
    }
}
