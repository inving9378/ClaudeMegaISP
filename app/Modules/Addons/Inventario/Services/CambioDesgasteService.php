<?php

namespace App\Modules\Addons\Inventario\Services;

use App\Http\Controllers\Utils\ComunConstantsController as C;
use App\Models\InventoryItem;
use App\Models\InventoryItemStock;
use App\Models\InventoryReservation;
use App\Models\InventoryStore;
use App\Models\User;
use App\Services\InventoryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * #2542 (E7 de #2516) — Cambio de herramienta por desgaste.
 *  - El colaborador lo solicita («Solicitar cambio por desgaste») o el almacén lo registra directo.
 *  - Al procesarlo: la usada se devuelve y queda DE BAJA como dañada (folio BAJ-, movimiento aceptado que la saca de
 *    la custodia del colaborador; NO entra a la existencia útil del almacén y nada se borra) y la nueva se entrega por
 *    el flujo de #2537 (folio ENT-, nace «pendiente de confirmar» con la existencia apartada).
 *  - Historial: quién, qué, cuándo, motivo y folios de baja y entrega, en inventario_cambios_desgaste.
 * Sin costos ni dinero. Detrás de config('inventario.cambios_desgaste.activo') + entregas_colaborador.activo.
 */
class CambioDesgasteService
{
    public const ESTADOS = ['solicitado' => 'Solicitado', 'completado' => 'Cambiado', 'rechazado' => 'Rechazado'];

    public function __construct(private ?EntregaColaboradorService $entregas = null)
    {
        $this->entregas ??= new EntregaColaboradorService();
    }

    public static function activo(): bool
    {
        return (bool) config('inventario.cambios_desgaste.activo', false) && EntregaColaboradorService::activo();
    }

    private function folio(string $pref, string $col): string
    {
        $n = (int) DB::table('inventario_cambios_desgaste')->whereNotNull($col)->lockForUpdate()->count() + 1;
        do {
            $f = sprintf('%s-%06d', $pref, $n++);
        } while (DB::table('inventario_cambios_desgaste')->where($col, $f)->exists());

        return $f;
    }

    /** Lo que el colaborador tiene a su cargo de ese artículo (menos lo apartado en devoluciones pendientes). */
    public function enCustodia(int $userId, int $itemId): float
    {
        $stock = (float) (InventoryItemStock::where(['inventory_item_id' => $itemId, 'modelable_id' => $userId, 'modelable_type' => User::class])->value('current_stock') ?? 0);
        $reservado = (float) InventoryReservation::where(['inventory_item_id' => $itemId, 'modelable_id' => $userId, 'modelable_type' => User::class])->sum('quantity');

        return max(0, $stock - $reservado);
    }

    private function validar(int $colaboradorId, int $itemId, float $cantidad, string $motivo): void
    {
        if (trim($motivo) === '') {
            throw ValidationException::withMessages(['motivo' => 'Escribe el motivo del cambio.']);
        }
        if ($cantidad <= 0) {
            throw ValidationException::withMessages(['cantidad' => 'La cantidad debe ser mayor a cero.']);
        }
        InventoryItem::findOrFail($itemId);
        if ($this->enCustodia($colaboradorId, $itemId) < $cantidad) {
            throw ValidationException::withMessages(['cantidad' => 'El colaborador no tiene a su cargo esa cantidad del artículo.']);
        }
    }

    /** «Solicitar cambio por desgaste» del colaborador: queda «solicitado» para que el almacén lo procese. */
    public function solicitar(int $itemId, float $cantidad, string $motivo, User $colaborador): int
    {
        $this->validar($colaborador->id, $itemId, $cantidad, $motivo);
        $pendiente = DB::table('inventario_cambios_desgaste')->where(['colaborador_user_id' => $colaborador->id,
            'inventory_item_id' => $itemId, 'estado' => 'solicitado'])->exists();
        if ($pendiente) {
            throw ValidationException::withMessages(['inventory_item_id' => 'Ya tienes una solicitud de cambio abierta para este artículo.']);
        }

        return DB::transaction(fn () => DB::table('inventario_cambios_desgaste')->insertGetId([
            'folio' => $this->folio('CAM', 'folio'), 'estado' => 'solicitado', 'origen' => 'colaborador',
            'colaborador_user_id' => $colaborador->id, 'inventory_item_id' => $itemId, 'cantidad' => $cantidad,
            'motivo' => trim($motivo), 'solicitado_por_user_id' => $colaborador->id, 'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    /**
     * Puente con «Mi inventario» (#2538): cuando el colaborador pide el cambio desde su pestaña, con E7 encendido se
     * abre también aquí como «solicitado» para que el almacén lo procese. Si ya hay uno abierto, no se duplica.
     */
    public function registrarDesdeMiInventario(int $userId, int $itemId, float $cantidad, string $motivo): ?int
    {
        if (! self::activo()) {
            return null;
        }
        $abierto = DB::table('inventario_cambios_desgaste')->where(['colaborador_user_id' => $userId,
            'inventory_item_id' => $itemId, 'estado' => 'solicitado'])->exists();
        if ($abierto) {
            return null;
        }

        return DB::table('inventario_cambios_desgaste')->insertGetId([
            'folio' => $this->folio('CAM', 'folio'), 'estado' => 'solicitado', 'origen' => 'colaborador',
            'colaborador_user_id' => $userId, 'inventory_item_id' => $itemId, 'cantidad' => $cantidad > 0 ? $cantidad : 1,
            'motivo' => trim($motivo), 'solicitado_por_user_id' => $userId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Al cambiar o rechazar, la solicitud pendiente de «Mi inventario» (#2538) de esa herramienta queda atendida. */
    private function cerrarSolicitudesMiInventario(int $userId, int $itemId, User $por): void
    {
        DB::table('inventario_solicitudes_colaborador')->where(['tipo' => 'cambio_desgaste', 'estado' => 'pendiente',
            'user_id' => $userId, 'inventory_item_id' => $itemId])
            ->update(['estado' => 'atendida', 'atendida_at' => now(), 'atendida_por_user_id' => $por->id, 'updated_at' => now()]);
    }

    /** Desde el almacén, sin solicitud previa: registra y procesa en el mismo acto. */
    public function cambiarDesdeAlmacen(int $storeId, int $colaboradorId, int $itemId, float $cantidad, string $motivo, User $por): int
    {
        User::findOrFail($colaboradorId);
        $this->validar($colaboradorId, $itemId, $cantidad, $motivo);

        return DB::transaction(function () use ($storeId, $colaboradorId, $itemId, $cantidad, $motivo, $por) {
            $id = DB::table('inventario_cambios_desgaste')->insertGetId([
                'folio' => $this->folio('CAM', 'folio'), 'estado' => 'solicitado', 'origen' => 'almacen',
                'colaborador_user_id' => $colaboradorId, 'inventory_item_id' => $itemId, 'cantidad' => $cantidad,
                'motivo' => trim($motivo), 'solicitado_por_user_id' => $por->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->aplicar($id, $storeId, $por);

            return $id;
        });
    }

    /** El almacén procesa una solicitud: baja de la usada + entrega de la nueva (pendiente de confirmar). */
    public function procesar(int $id, int $storeId, User $por): void
    {
        DB::transaction(fn () => $this->aplicar($id, $storeId, $por));
    }

    private function cargar(int $id): object
    {
        $c = DB::table('inventario_cambios_desgaste')->where('id', $id)->lockForUpdate()->first();
        abort_unless($c, 404);
        if ($c->estado !== 'solicitado') {
            throw ValidationException::withMessages(['cambio' => 'El cambio ya fue procesado (' . (self::ESTADOS[$c->estado] ?? $c->estado) . ').']);
        }

        return $c;
    }

    private function aplicar(int $id, int $storeId, User $por): void
    {
        $c = $this->cargar($id);
        $store = InventoryStore::findOrFail($storeId);
        abort_unless($this->entregas->puedeOperar((object) ['inventory_store_id' => $store->id], $por), 403, 'No puedes registrar cambios en este almacén.');
        $cant = (float) $c->cantidad;
        $item = (int) $c->inventory_item_id;
        $colab = (int) $c->colaborador_user_id;

        // 1) Baja de la usada: sale de la custodia del colaborador; queda registrada como devuelta dañada. No suma a la
        //    existencia útil del almacén (está de baja) y el renglón de existencia no se borra.
        $stock = InventoryItemStock::where(['inventory_item_id' => $item, 'modelable_id' => $colab, 'modelable_type' => User::class])->lockForUpdate()->first();
        if (! $stock || $this->enCustodia($colab, $item) < $cant) {
            throw ValidationException::withMessages(['cantidad' => 'El colaborador ya no tiene a su cargo esa cantidad del artículo.']);
        }
        $bajaFolio = $this->folio('BAJ', 'baja_folio');
        $mov = (new InventoryService())->addMovementInventoryItemByType($item, $cant, C::INVENTORY_MOVEMENT_TYPE_SALIDA,
            'Baja por desgaste ' . $bajaFolio . ' (' . $c->folio . ') · condición: dañada · motivo: ' . $c->motivo,
            $store->id, InventoryStore::class, $colab, User::class, null, false, C::INVENTORY_MOVEMENT_ACCEPTED);
        $stock->decrement('current_stock', $cant);

        // 2) La nueva, por el flujo de entrega con confirmación (#2537): nace pendiente con la existencia apartada.
        $entregaId = $this->entregas->entregar($store->id, $colab, [[
            'inventory_item_id' => $item, 'cantidad' => $cant, 'forma' => 'herramienta', 'estado_articulo' => 'nuevo',
        ]], $por, 'Cambio por desgaste ' . $c->folio . ' (baja ' . $bajaFolio . ')');

        DB::table('inventario_cambios_desgaste')->where('id', $id)->update([
            'estado' => 'completado', 'inventory_store_id' => $store->id, 'baja_folio' => $bajaFolio, 'baja_movement_id' => $mov->id,
            'entrega_id' => $entregaId, 'resuelto_por_user_id' => $por->id, 'resuelto_at' => now(), 'updated_at' => now(),
        ]);
        $this->cerrarSolicitudesMiInventario($colab, $item, $por);
    }

    /** El almacén no procede la solicitud (con motivo). No mueve existencias. */
    public function rechazar(int $id, string $motivo, User $por): void
    {
        if (trim($motivo) === '') {
            throw ValidationException::withMessages(['motivo' => 'Escribe el motivo del rechazo.']);
        }
        DB::transaction(function () use ($id, $motivo, $por) {
            $c = $this->cargar($id);
            DB::table('inventario_cambios_desgaste')->where('id', $id)->update(['estado' => 'rechazado', 'motivo_rechazo' => trim($motivo),
                'resuelto_por_user_id' => $por->id, 'resuelto_at' => now(), 'updated_at' => now()]);
            $this->cerrarSolicitudesMiInventario((int) $c->colaborador_user_id, (int) $c->inventory_item_id, $por);
        });
    }

    /** Herramientas que el colaborador tiene a su cargo (para elegir qué cambiar). Una consulta. */
    public function custodiaDe(int $userId): array
    {
        return InventoryItemStock::query()->join('inventory_items as i', 'i.id', '=', 'inventory_item_stocks.inventory_item_id')
            ->where('modelable_type', User::class)->where('modelable_id', $userId)->where('current_stock', '>', 0)
            ->orderBy('i.name')->get(['i.id', 'i.name', 'current_stock'])
            ->map(fn ($r) => ['id' => $r->id, 'nombre' => $r->name, 'cantidad' => (float) $r->current_stock])->all();
    }

    /** Listado paginado en servidor, sin consultas por fila (#2528). */
    public function listar(array $f, int $pagina = 1, int $porPagina = 25): array
    {
        $q = DB::table('inventario_cambios_desgaste as c')
            ->join('inventory_items as i', 'i.id', '=', 'c.inventory_item_id')
            ->leftJoin('inventory_stores as a', 'a.id', '=', 'c.inventory_store_id')
            ->leftJoin('inventario_entregas as e', 'e.id', '=', 'c.entrega_id')
            ->when($f['estado'] ?? null, fn ($q, $v) => $q->where('c.estado', $v))
            ->when($f['colaborador'] ?? null, fn ($q, $v) => $q->where('c.colaborador_user_id', (int) $v))
            ->when($f['folio'] ?? null, function ($q, $v) {
                $v = '%' . str_replace(['%', '_'], '', $v) . '%';
                $q->where(fn ($w) => $w->where('c.folio', 'like', $v)->orWhere('c.baja_folio', 'like', $v)->orWhere('e.folio', 'like', $v));
            });
        $total = (clone $q)->count();
        $filas = $q->orderByDesc('c.id')->forPage(max(1, $pagina), $porPagina)
            ->get(['c.*', 'i.name as articulo', 'a.name as almacen', 'e.folio as entrega_folio', 'e.estado as entrega_estado']);

        return ['total' => $total, 'pagina' => max(1, $pagina), 'por_pagina' => $porPagina, 'filas' => $this->formatear($filas)];
    }

    /** Las solicitudes del propio colaborador (endpoint del panel de Talento). */
    public function mias(int $userId): array
    {
        $filas = DB::table('inventario_cambios_desgaste as c')->join('inventory_items as i', 'i.id', '=', 'c.inventory_item_id')
            ->leftJoin('inventory_stores as a', 'a.id', '=', 'c.inventory_store_id')
            ->leftJoin('inventario_entregas as e', 'e.id', '=', 'c.entrega_id')
            ->where('c.colaborador_user_id', $userId)->orderByDesc('c.id')->limit(50)
            ->get(['c.*', 'i.name as articulo', 'a.name as almacen', 'e.folio as entrega_folio', 'e.estado as entrega_estado']);

        return $this->formatear($filas);
    }

    private function formatear($filas): array
    {
        $ids = array_values(array_unique(array_filter($filas->flatMap(fn ($c) => [$c->colaborador_user_id, $c->solicitado_por_user_id, $c->resuelto_por_user_id])->all())));
        $nombres = $ids ? User::whereIn('id', $ids)->get(['id', 'name', 'father_last_name'])
            ->mapWithKeys(fn ($u) => [$u->id => trim($u->name . ' ' . $u->father_last_name)])->all() : [];

        return $filas->map(fn ($c) => [
            'id' => $c->id, 'folio' => $c->folio, 'estado' => $c->estado, 'estado_txt' => self::ESTADOS[$c->estado] ?? $c->estado,
            'origen' => $c->origen, 'fecha' => $c->created_at, 'articulo' => $c->articulo, 'cantidad' => (float) $c->cantidad,
            'motivo' => $c->motivo, 'colaborador' => $nombres[$c->colaborador_user_id] ?? '', 'solicito' => $nombres[$c->solicitado_por_user_id] ?? '',
            'almacen' => $c->almacen, 'baja_folio' => $c->baja_folio, 'entrega_folio' => $c->entrega_folio, 'entrega_estado' => $c->entrega_estado,
            'resolvio' => $nombres[$c->resuelto_por_user_id] ?? '', 'resuelto_at' => $c->resuelto_at, 'motivo_rechazo' => $c->motivo_rechazo,
        ])->all();
    }
}
