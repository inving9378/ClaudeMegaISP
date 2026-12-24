<?php

namespace App\Modules\Addons\Inventario\Services;

use App\Http\Controllers\Utils\ComunConstantsController as C;
use App\Models\InventoryItem;
use App\Models\InventoryItemStock;
use App\Models\InventoryMovement;
use App\Models\InventoryStore;
use App\Models\User;
use App\Services\InventoryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * #2487 — Entrega y devolución de material con folio y confirmación.
 * Reutiliza movimientos pendientes + reserva de InventoryService: no hay saldo propio.
 * ENT: almacén → técnico (el técnico acepta). DEV: técnico → almacén (la recibe el operador).
 */
class EntregaMaterialService
{
    protected const T_USER = User::class;
    protected const T_STORE = InventoryStore::class;

    /** #2607: ver las canceladas (auditoría). No hay permiso de auditoría de Inventario: se usa el de administración («ver todos los almacenes»). */
    public const PERMISO_VER_CANCELADAS = 'inventory_store_view_all';

    public static function habilitado(): bool
    {
        return (bool) config('inventario.entregas_habilitado');
    }

    private function folio(string $tipo): string
    {
        $n = (int) DB::table('inventario_entregas')->where('tipo', $tipo)->lockForUpdate()->count() + 1;
        do {
            $f = sprintf('%s-%06d', $tipo, $n++);
        } while (DB::table('inventario_entregas')->where('folio', $f)->exists());

        return $f;
    }

    /**
     * @param array<int,array{inventory_item_id:int,cantidad:float}> $lineas
     * @param array<string,mixed> $cabecera columnas extra de inventario_entregas (#2537: origen, vence_at, código)
     */
    public function crear(string $tipo, int $storeId, int $tecnicoId, array $lineas, ?User $por, ?string $nota = null, array $cabecera = []): int
    {
        abort_unless(in_array($tipo, ['ENT', 'DEV'], true), 422);
        if (! $lineas) {
            throw ValidationException::withMessages(['lineas' => 'Agrega al menos un artículo.']);
        }
        $store = InventoryStore::findOrFail($storeId);
        User::findOrFail($tecnicoId);
        // Nivel operador en el almacén (no hace nada si el candado está apagado).
        InventoryStore::exigirNivel($por, self::T_STORE, $storeId, 'operador');

        return DB::transaction(function () use ($tipo, $store, $tecnicoId, $lineas, $por, $nota, $cabecera) {
            $svc = new InventoryService();
            [$fromId, $fromT, $toId, $toT] = $tipo === 'ENT'
                ? [$store->id, self::T_STORE, $tecnicoId, self::T_USER]
                : [$tecnicoId, self::T_USER, $store->id, self::T_STORE];
            // #2616: se valida TODO antes de escribir, por artículo y contra el TOTAL (renglones repetidos se suman),
            // y el error dice el nombre del artículo y las cantidades (antes: «artículo #12», un renglón a la vez).
            $this->validarDisponible($lineas, $fromId, $fromT);
            $id = DB::table('inventario_entregas')->insertGetId([
                'folio' => $this->folio($tipo), 'tipo' => $tipo, 'inventory_store_id' => $store->id,
                'tecnico_user_id' => $tecnicoId, 'entregado_por_user_id' => $por?->id, 'estado' => 'pendiente',
                'nota' => $nota, 'created_at' => now(), 'updated_at' => now(),
            ] + $cabecera);
            foreach ($lineas as $l) {
                $cant = (float) $l['cantidad'];
                $mov = $svc->addMovementInventoryItemByType($l['inventory_item_id'], $cant, C::INVENTORY_MOVEMENT_TYPE_ENTRADA,
                    ($tipo === 'ENT' ? 'Entrega ' : 'Devolución ') . DB::table('inventario_entregas')->where('id', $id)->value('folio'),
                    $toId, $toT, $fromId, $fromT, null, false, C::INVENTORY_MOVEMENT_PENDING);
                $svc->reserveStock($l['inventory_item_id'], $cant, $fromId, $fromT, $mov->id);
                DB::table('inventario_entrega_lineas')->insert(['entrega_id' => $id, 'inventory_item_id' => $l['inventory_item_id'],
                    'cantidad' => $cant, 'inventory_movement_id' => $mov->id, 'created_at' => now(), 'updated_at' => now()]
                    + array_intersect_key($l, array_flip(['forma', 'estado_articulo', 'regreso_at'])));
            }

            return $id;
        });
    }

    /**
     * #2616 — fórmula ÚNICA del disponible: existencia del origen menos lo apartado (entregas pendientes de aceptar).
     * La usan crear() al validar y la pantalla (disponibles()) para el aviso de colores: no pueden diferir.
     */
    public function disponible(int $itemId, int $fromId, string $fromT, bool $lock = false): float
    {
        $q = InventoryItemStock::where(['inventory_item_id' => $itemId, 'modelable_id' => $fromId, 'modelable_type' => $fromT]);
        $stock = $lock ? $q->lockForUpdate()->first() : $q->first();
        $reservado = (float) \App\Models\InventoryReservation::where(['inventory_item_id' => $itemId, 'modelable_id' => $fromId, 'modelable_type' => $fromT])->sum('quantity');

        return $stock ? (float) $stock->current_stock - $reservado : 0.0;
    }

    /** #2616: suma renglones repetidos por artículo y exige que el total alcance; lista TODOS los que no alcanzan, con nombre. */
    protected function validarDisponible(array $lineas, int $fromId, string $fromT): void
    {
        $totales = [];
        foreach ($lineas as $l) {
            if ((float) $l['cantidad'] <= 0) {
                throw ValidationException::withMessages(['lineas' => 'La cantidad debe ser mayor a cero.']);
            }
            $iid = (int) $l['inventory_item_id'];
            $totales[$iid] = ($totales[$iid] ?? 0) + (float) $l['cantidad'];
        }
        $faltan = [];
        foreach ($totales as $iid => $pide) {
            $item = InventoryItem::findOrFail($iid);
            $disp = $this->disponible($iid, $fromId, $fromT, true);
            if ($disp < $pide) {
                $faltan[] = 'No se pudo crear la entrega: ' . $item->name . ' no alcanza. Pides ' . self::num($pide) . ', disponible ' . self::num(max(0, $disp)) . '.';
            }
        }
        if ($faltan) {
            throw ValidationException::withMessages(['lineas' => $faltan]);
        }
    }

    private static function num(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
    }

    /**
     * #2616 — disponible por artículo para la pantalla, con la misma fórmula que valida crear().
     * ENT: del almacén (con su mínimo de inventory_stock_levels); DEV: lo que el técnico trae en custodia (sin mínimo).
     *
     * @return array<int,array{disponible:float,minimo:float}>
     */
    public function disponibles(string $tipo, int $storeId, ?int $tecnicoId): array
    {
        [$fromId, $fromT] = $tipo === 'DEV' ? [(int) $tecnicoId, self::T_USER] : [$storeId, self::T_STORE];
        if (! $fromId) {
            return [];
        }
        $minimos = $tipo === 'DEV' ? collect() : DB::table('inventory_stock_levels')->where('inventory_store_id', $storeId)->pluck('minimo', 'inventory_item_id');
        $out = [];
        $ids = InventoryItemStock::where(['modelable_id' => $fromId, 'modelable_type' => $fromT])->pluck('inventory_item_id')
            ->merge($minimos->keys())->unique();
        foreach ($ids as $iid) {
            $out[(int) $iid] = ['disponible' => max(0, $this->disponible((int) $iid, $fromId, $fromT)), 'minimo' => (float) ($minimos[$iid] ?? 0)];
        }

        return $out;
    }

    protected function cargar(int $id): object
    {
        $e = DB::table('inventario_entregas')->where('id', $id)->lockForUpdate()->first();
        abort_unless($e, 404);
        if ($e->estado !== 'pendiente') {
            throw ValidationException::withMessages(['entrega' => 'La entrega ya fue procesada (' . $e->estado . ').']);
        }

        return $e;
    }

    /** ¿Quién confirma? ENT: el técnico (o quien administra movimientos). DEV: operador del almacén o permiso de movimientos. */
    public function puedeConfirmar(object $e, ?User $u): bool
    {
        if (! $u) {
            return false;
        }
        if ($e->tipo === 'ENT' && (int) $e->tecnico_user_id === (int) $u->id) {
            return true;
        }

        return $u->can('inventory_movement_edit_inventory_movement');
    }

    public function aceptar(int $id, ?User $por): void
    {
        DB::transaction(function () use ($id, $por) {
            $e = $this->cargar($id);
            abort_unless($this->puedeConfirmar($e, $por), 403, 'No puedes confirmar esta entrega.');
            if ($e->tipo === 'DEV') {
                InventoryStore::exigirNivel($por, self::T_STORE, $e->inventory_store_id, 'operador');
            }
            $this->aplicarAceptacion($e, $por, 'portal');
        });
    }

    /** Pasa la existencia apartada al destino (la responsabilidad cambia de dueño) y cierra como «aceptada». */
    protected function aplicarAceptacion(object $e, ?User $por, string $via, array $extra = []): void
    {
        $svc = new InventoryService();
        foreach (DB::table('inventario_entrega_lineas')->where('entrega_id', $e->id)->get() as $l) {
            $m = InventoryMovement::lockForUpdate()->findOrFail($l->inventory_movement_id);
            $svc->transferStock($m->inventory_item_id, $m->quantity, $m->movementable_from_id, $m->movementable_from_type, $m->movementable_to_id, $m->movementable_to_type);
            $svc->releaseReservation($m->id);
            $m->update(['status' => C::INVENTORY_MOVEMENT_ACCEPTED]);
        }
        $this->cerrar($e->id, 'aceptada', $por);
        if (($e->origen ?? null) === 'colaborador') {
            DB::table('inventario_entregas')->where('id', $e->id)->update(['confirmada_via' => $via] + $extra);
        }
    }

    /** Reporta diferencia: libera la reserva (no hay stock fantasma) y deja la entrega «en disputa» para que el operador ajuste. */
    public function reportarDiferencia(int $id, string $nota, ?User $por): void
    {
        DB::transaction(function () use ($id, $nota, $por) {
            $e = $this->cargar($id);
            abort_unless($this->puedeConfirmar($e, $por), 403, 'No puedes reportar diferencia en esta entrega.');
            $this->liberar($id, C::INVENTORY_MOVEMENT_REJECTED, $nota);
            $this->cerrar($id, 'en_disputa', $por, $nota);
        });
    }

    public function cancelar(int $id, ?User $por): void
    {
        DB::transaction(function () use ($id, $por) {
            $e = $this->cargar($id);
            abort_unless($por && $por->can('inventory_movement_edit_inventory_movement'), 403);
            // #2607: el motivo conserva el folio, para que el movimiento siga ligado a la entrega en la bitácora de inventario.
            $this->liberar($id, C::INVENTORY_MOVEMENT_REJECTED, 'Entrega ' . $e->folio . ' cancelada');
            $this->cerrar($id, 'cancelada', $por);
        });
    }

    protected function liberar(int $id, string $status, string $motivo): void
    {
        $svc = new InventoryService();
        foreach (DB::table('inventario_entrega_lineas')->where('entrega_id', $id)->get() as $l) {
            $svc->releaseReservation($l->inventory_movement_id);
            InventoryMovement::where('id', $l->inventory_movement_id)->update(['status' => $status, 'description' => $motivo]);
        }
    }

    protected function cerrar(int $id, string $estado, ?User $por, ?string $notaDif = null): void
    {
        DB::table('inventario_entregas')->where('id', $id)->update(['estado' => $estado, 'nota_diferencia' => $notaDif,
            'resuelta_at' => now(), 'resuelta_por_user_id' => $por?->id, 'updated_at' => now()]);
    }

    public function detalle(int $id): ?array
    {
        return $this->detalles([$id])[0] ?? null;
    }

    /** #2959: detalle de varias entregas con consultas fijas (entregas, usuarios, almacenes, líneas), sin consultas por fila. Conserva el orden de $ids. */
    public function detalles(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $entregas = DB::table('inventario_entregas')->whereIn('id', $ids)->get()->keyBy('id');
        $uids = $entregas->pluck('tecnico_user_id')->merge($entregas->pluck('entregado_por_user_id'))->filter()->unique()->values();
        $usuarios = User::whereIn('id', $uids)->get()->keyBy('id');
        $almacenes = InventoryStore::whereIn('id', $entregas->pluck('inventory_store_id')->filter()->unique()->values())->get()->keyBy('id');
        $lineas = DB::table('inventario_entrega_lineas as l')->join('inventory_items as i', 'i.id', '=', 'l.inventory_item_id')
            ->whereIn('l.entrega_id', $ids)->orderBy('l.id')
            ->get(['l.entrega_id', 'i.id as inventory_item_id', 'i.name as articulo', 'l.cantidad'])
            ->groupBy('entrega_id');
        $nombre = fn ($uid) => ($u = $uid ? ($usuarios[$uid] ?? null) : null) ? trim($u->name . ' ' . $u->father_last_name) : '';

        $out = [];
        foreach ($ids as $id) {
            $e = $entregas[$id] ?? null;
            if (! $e) {
                continue;
            }
            $out[] = [
                'id' => $e->id, 'folio' => $e->folio, 'tipo' => $e->tipo, 'estado' => $e->estado, 'fecha' => $e->created_at,
                'almacen' => $almacenes[$e->inventory_store_id]->name ?? '',
                'tecnico_id' => $e->tecnico_user_id, 'tecnico' => $nombre($e->tecnico_user_id),
                'entrega' => $nombre($e->entregado_por_user_id), 'nota' => $e->nota, 'nota_diferencia' => $e->nota_diferencia,
                'resuelta_at' => $e->resuelta_at,
                // #2607: solo la entrega aceptada tiene comprobante; una cancelada nunca se concretó.
                'tiene_comprobante' => self::tieneComprobante($e->estado),
                'lineas' => ($lineas[$id] ?? collect())->map(fn ($x) => [
                    'inventory_item_id' => $x->inventory_item_id, 'articulo' => $x->articulo, 'cantidad' => $x->cantidad,
                ])->all(),
            ];
        }

        return $out;
    }

    /** Custodia: lo que trae cada técnico (saldo real = stock del usuario) con sus entregas/devoluciones como historial. */
    public function custodia(?int $tecnicoId = null): array
    {
        $q = InventoryItemStock::query()->where('modelable_type', self::T_USER)->where('current_stock', '>', 0)
            ->join('inventory_items as i', 'i.id', '=', 'inventory_item_stocks.inventory_item_id')
            ->when($tecnicoId, fn ($q) => $q->where('modelable_id', $tecnicoId))
            ->get(['modelable_id', 'i.name as articulo', 'current_stock']);
        $nombres = User::whereIn('id', $q->pluck('modelable_id')->unique())->get()->keyBy('id');

        return $q->map(fn ($r) => [
            'tecnico_id' => $r->modelable_id,
            'tecnico' => ($u = $nombres[$r->modelable_id] ?? null) ? trim($u->name . ' ' . $u->father_last_name) : '#' . $r->modelable_id,
            'articulo' => $r->articulo, 'saldo' => $r->current_stock,
        ])->sortBy('tecnico')->values()->all();
    }

    public static function tieneComprobante(?string $estado): bool
    {
        return $estado === 'aceptada';
    }

    /** #2607: sin filtro de estado, las canceladas no se listan (se ven solo pidiendo estado=cancelada). */
    public function lista(?int $tecnicoId = null, ?string $estado = null): array
    {
        return DB::table('inventario_entregas')
            ->when($tecnicoId, fn ($q) => $q->where('tecnico_user_id', $tecnicoId))
            ->when($estado, fn ($q) => $q->where('estado', $estado), fn ($q) => $q->where('estado', '!=', 'cancelada'))
            ->orderByDesc('id')->limit(200)->pluck('id')->pipe(fn ($ids) => $this->detalles($ids->all()));
    }
}
