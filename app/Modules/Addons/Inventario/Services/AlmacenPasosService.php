<?php

namespace App\Modules\Addons\Inventario\Services;

use App\Models\InventoryStore;
use App\Models\InventoryStoreMember;
use App\Models\StoreZone;
use Illuminate\Support\Facades\DB;

/**
 * #2536 (E2 de #2516) — Alta y edición de un almacén en tres pasos (identificación, responsable y acceso,
 * zonas) y su vista por zonas. Reutiliza inventory_store_members (#2374) y store_zones; no crea tablas.
 * Editar nunca borra zonas (pueden tener existencias en inventory_item_store_zones): solo agrega las nuevas.
 */
class AlmacenPasosService
{
    public const TIPOS = ['principal' => 'Principal', 'sucursal' => 'Sucursal', 'vehiculo' => 'Vehículo', 'obra' => 'Obra o proyecto', 'otro' => 'Otro'];

    public static function habilitado(): bool
    {
        return (bool) config('inventario.almacen_pasos_habilitado');
    }

    /** Datos del almacén para abrir el editor con lo que ya tiene. */
    public function datos(InventoryStore $store): array
    {
        $miembros = DB::table('inventory_store_members as m')->leftJoin('users as u', 'u.id', '=', 'm.user_id')
            ->where('m.inventory_store_id', $store->id)->orderBy('u.name')
            ->get(['m.user_id', 'm.level', 'u.name', 'u.father_last_name']);
        $responsable = $store->user_id ? DB::table('users')->where('id', $store->user_id)->first(['id', 'name', 'father_last_name']) : null;

        return [
            'id' => (int) $store->id,
            'name' => $store->name,
            'codigo' => $store->codigo,
            'tipo' => $store->tipo,
            'telefono' => $store->telefono,
            'direccion' => $store->direccion,
            'description' => $store->description,
            'responsable' => $responsable ? ['id' => (int) $responsable->id, 'nombre' => $this->nombre($responsable)] : null,
            'miembros' => $miembros->filter(fn ($m) => (int) $m->user_id !== (int) $store->user_id)->map(fn ($m) => [
                'user_id' => (int) $m->user_id, 'nombre' => $this->nombre($m), 'level' => $m->level,
            ])->values()->all(),
            'zonas' => StoreZone::where('store_id', $store->id)->orderBy('id')->get(['id', 'name'])
                ->map(fn ($z) => ['id' => (int) $z->id, 'nombre' => $z->name])->all(),
        ];
    }

    /**
     * Crea (sin $store) o actualiza el almacén con sus tres pasos, en una transacción.
     * $d: name, codigo, tipo, telefono, direccion, description, user_id, miembros[{user_id, level}], zonas[nombre].
     */
    public function guardar(array $d, ?InventoryStore $store = null): InventoryStore
    {
        return DB::transaction(function () use ($d, $store) {
            $store ??= new InventoryStore();
            $store->forceFill([
                'name' => trim($d['name']),
                'codigo' => $this->limpio($d['codigo'] ?? null),
                'tipo' => $this->limpio($d['tipo'] ?? null),
                'telefono' => $this->limpio($d['telefono'] ?? null),
                'direccion' => $this->limpio($d['direccion'] ?? null),
                'description' => $this->limpio($d['description'] ?? null),
                'user_id' => (int) $d['user_id'],
            ])->save();

            $this->sincronizarMiembros($store, (int) $d['user_id'], $d['miembros'] ?? []);
            $this->agregarZonas($store, $d['zonas'] ?? []);

            return $store->refresh();
        });
    }

    /**
     * Personas con acceso: el responsable queda fijo como responsable (igual que sincronizarResponsable de #2374);
     * el resto queda exactamente como la tabla del paso 2 (las que se quitaron ahí pierden el acceso).
     */
    private function sincronizarMiembros(InventoryStore $store, int $responsableId, array $miembros): void
    {
        $deseados = [$responsableId => 'responsable'];
        foreach ($miembros as $m) {
            $uid = (int) ($m['user_id'] ?? 0);
            if ($uid && $uid !== $responsableId && in_array($m['level'] ?? null, InventoryStoreMember::NIVELES, true)) {
                $deseados[$uid] = $m['level'];
            }
        }

        $store->members()->whereNotIn('user_id', array_keys($deseados))->delete();
        foreach ($deseados as $uid => $nivel) {
            InventoryStoreMember::updateOrCreate(['inventory_store_id' => $store->id, 'user_id' => $uid], ['level' => $nivel]);
        }
    }

    /** Agrega las zonas que el almacén aún no tiene (por nombre, sin distinguir mayúsculas). Nunca borra. */
    private function agregarZonas(InventoryStore $store, array $nombres): void
    {
        $existentes = StoreZone::where('store_id', $store->id)->pluck('name')->map(fn ($n) => mb_strtolower(trim($n)))->all();
        foreach ($nombres as $n) {
            $n = trim((string) $n);
            if ($n === '' || in_array(mb_strtolower($n), $existentes, true)) {
                continue;
            }
            StoreZone::create(['name' => mb_substr($n, 0, 100), 'store_id' => $store->id]);
            $existentes[] = mb_strtolower($n);
        }
    }

    /**
     * Vista por zonas: zonas paginadas en el servidor y, para la página, sus artículos con cantidad y el total
     * de cada zona. Número fijo de consultas (zonas, totales y artículos), sin consultas por fila.
     */
    public function vistaZonas(InventoryStore $store, int $pagina = 1, int $porPagina = 10): array
    {
        $zonas = StoreZone::where('store_id', $store->id)->orderBy('name')->orderBy('id')
            ->paginate($porPagina, ['id', 'name', 'description'], 'page', max(1, $pagina));
        $ids = collect($zonas->items())->pluck('id')->all();

        $base = fn () => DB::table('inventory_item_store_zones as z')
            ->join('inventory_items as i', 'i.id', '=', 'z.inventory_item_id')
            ->whereNull('i.deleted_at')->where('z.inventory_store_id', $store->id)->whereIn('z.store_zone_id', $ids)
            ->where('z.quantity', '>', 0);

        $totales = $ids ? $base()->groupBy('z.store_zone_id')
            ->selectRaw('z.store_zone_id as zona, COUNT(DISTINCT z.inventory_item_id) as articulos, SUM(z.quantity) as unidades')
            ->get()->keyBy('zona') : collect();

        $articulos = $ids ? $base()->groupBy('z.store_zone_id', 'z.inventory_item_id', 'i.name', 'i.unidad')
            ->selectRaw('z.store_zone_id as zona, z.inventory_item_id as id, i.name as nombre, i.unidad, SUM(z.quantity) as cantidad')
            ->orderBy('i.name')->get()->groupBy('zona') : collect();

        return [
            'almacen' => ['id' => (int) $store->id, 'nombre' => $store->name],
            'zonas' => collect($zonas->items())->map(fn ($z) => [
                'id' => (int) $z->id,
                'nombre' => $z->name,
                'articulos' => (int) ($totales[$z->id]->articulos ?? 0),
                'unidades' => round((float) ($totales[$z->id]->unidades ?? 0), 2),
                'items' => ($articulos[$z->id] ?? collect())->map(fn ($a) => [
                    'id' => (int) $a->id, 'nombre' => $a->nombre, 'unidad' => $a->unidad, 'cantidad' => round((float) $a->cantidad, 2),
                ])->values()->all(),
            ])->all(),
            'pagina' => $zonas->currentPage(),
            'paginas' => $zonas->lastPage(),
            'total' => $zonas->total(),
        ];
    }

    private function nombre($u): string
    {
        return trim(($u->name ?? '') . ' ' . ($u->father_last_name ?? ''));
    }

    private function limpio($v): ?string
    {
        $v = is_string($v) ? trim($v) : $v;

        return $v === '' || $v === null ? null : (string) $v;
    }
}
