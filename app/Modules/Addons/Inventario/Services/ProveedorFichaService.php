<?php

namespace App\Modules\Addons\Inventario\Services;

use App\Http\Controllers\Utils\ComunConstantsController as C;
use App\Models\InventoryStore;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\User;
use App\Services\InventoryService;
use App\Models\InventoryMovement;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * #2539 (E5 de #2516) — Ficha de proveedor: «Por recoger», historial, catálogo, contactos y «Registrar ingreso».
 *
 * Solo LEE el estado de la compra (supplier_invoices.status): no cambia montos, caja, facturación ni saldos.
 * Comprado = cantidad del renglón; recogido = entradas aceptadas ligadas al renglón; en camino = entradas
 * pendientes de aceptar en el almacén (flujo viejo de «Distribuir»); falta = comprado − recogido.
 * Los listados paginan en el servidor y no consultan por fila.
 */
class ProveedorFichaService
{
    /** Estados de compra que cuentan como «por recoger» (Q4 de #2516). */
    public const ESTADOS_POR_RECOGER = ['pending', 'dispatched'];

    public const POR_PAGINA = 10;

    public static function habilitado(): bool
    {
        return (bool) config('inventario.proveedor_ficha_habilitado');
    }

    /** #2541 (E6): pagado/recogido por renglón y ubicación del proveedor. Necesita también la ficha encendida. */
    public static function seguimiento(): bool
    {
        return self::habilitado() && (bool) config('inventario.compras_seguimiento_habilitado');
    }

    /**
     * Recogido efectivo de un renglón en SQL. Con E6 encendido es el mayor entre lo ingresado al almacén y lo
     * marcado a mano (marcar y luego ingresar lo mismo no se cuenta dos veces); apagado, solo lo ingresado.
     */
    private function recogidoSql(): string
    {
        return self::seguimiento()
            ? 'GREATEST(COALESCE(m.recogido, 0), COALESCE(r.recogido_cantidad, 0))'
            : 'COALESCE(m.recogido, 0)';
    }

    public function datos(Supplier $p): array
    {
        $extra = self::seguimiento() ? [
            'latitud' => $p->latitud !== null ? (float) $p->latitud : null,
            'longitud' => $p->longitud !== null ? (float) $p->longitud : null,
        ] : [];

        return $extra + [
            'id' => (int) $p->id,
            'nombre' => $p->name,
            'rfc' => $p->rfc,
            'direccion' => $p->address,
            'telefono' => $p->phone,
            'correo' => $p->email,
            'estado' => $p->status,
            'por_recoger' => $this->resumenPorRecoger($p->id)['compras'],
        ];
    }

    /** Compras por recoger del proveedor y la más antigua (dos consultas, sin importar cuántas compras haya). */
    public function resumenPorRecoger(int $proveedorId): array
    {
        $ids = $this->comprasConFalta($proveedorId);
        $antigua = $ids ? DB::table('supplier_invoices')->whereIn('id', $ids)->orderBy('date')->orderBy('id')
            ->first(['id', 'invoice_number', 'date']) : null;

        $res = [
            'compras' => count($ids),
            'mas_antigua' => $antigua ? ['id' => (int) $antigua->id, 'folio' => $antigua->invoice_number, 'fecha' => $antigua->date] : null,
        ];
        if (self::seguimiento()) {
            $res['pagado_sin_recoger'] = $this->pagadoSinRecoger($ids);
        }

        return $res;
    }

    /** #2541: renglones marcados «pagado» a los que aún les falta algo por recoger (una consulta). */
    private function pagadoSinRecoger(array $compraIds): array
    {
        if (! $compraIds) {
            return ['renglones' => 0, 'compras' => 0];
        }
        $fila = DB::table('supplier_invoice_items as r')
            ->leftJoinSub($this->recogidoPorRenglon(), 'm', 'm.renglon', '=', 'r.id')
            ->whereIn('r.supplier_invoice_id', $compraIds)
            ->where('r.pagado', true)
            ->whereRaw('r.quantity - ' . $this->recogidoSql() . ' > 0.0001')
            ->selectRaw('COUNT(*) as renglones, COUNT(DISTINCT r.supplier_invoice_id) as compras')
            ->first();

        return ['renglones' => (int) ($fila->renglones ?? 0), 'compras' => (int) ($fila->compras ?? 0)];
    }

    /** Ids de las compras pendientes o distribuidas del proveedor a las que aún les falta algo por recoger. */
    private function comprasConFalta(int $proveedorId): array
    {
        return DB::table('supplier_invoices as f')
            ->join('supplier_invoice_items as r', 'r.supplier_invoice_id', '=', 'f.id')
            ->leftJoinSub($this->recogidoPorRenglon(), 'm', 'm.renglon', '=', 'r.id')
            ->where('f.supplier_id', $proveedorId)
            ->whereIn('f.status', self::ESTADOS_POR_RECOGER)
            ->whereRaw('r.quantity - ' . $this->recogidoSql() . ' > 0.0001')
            ->distinct()->pluck('f.id')->map(fn ($v) => (int) $v)->all();
    }

    /** Subconsulta: recogido (aceptado) y en camino (pendiente) por renglón de compra. */
    private function recogidoPorRenglon()
    {
        return DB::table('inventory_movements')
            ->whereNotNull('supplier_invoice_item_id')
            ->whereNull('deleted_at')
            ->whereIn('type', [C::INVENTORY_MOVEMENT_TYPE_ENTRADA, C::INVENTORY_MOVEMENT_TYPE_SALIDA])
            ->groupBy('supplier_invoice_item_id')
            // #2612: una SALIDA ligada al renglón es la cancelación de una recepción; resta de lo recogido.
            ->selectRaw('supplier_invoice_item_id as renglon,
                SUM(CASE WHEN status = ? AND type = ? THEN quantity WHEN status = ? AND type = ? THEN -quantity ELSE 0 END) as recogido,
                SUM(CASE WHEN status = ? AND type = ? THEN quantity ELSE 0 END) as en_camino', [
                C::INVENTORY_MOVEMENT_ACCEPTED, C::INVENTORY_MOVEMENT_TYPE_ENTRADA, C::INVENTORY_MOVEMENT_ACCEPTED, C::INVENTORY_MOVEMENT_TYPE_SALIDA,
                C::INVENTORY_MOVEMENT_PENDING, C::INVENTORY_MOVEMENT_TYPE_ENTRADA]);
    }

    /** Renglones con comprado / recogido / en camino / falta de las compras dadas (una consulta). */
    private function renglones(array $compraIds): array
    {
        if (! $compraIds) {
            return [];
        }

        $seg = self::seguimiento();
        $cols = ['r.id', 'r.supplier_invoice_id', 'r.inventory_item_id', 'r.quantity', 'i.name', 'i.unidad', 'm.recogido', 'm.en_camino'];
        if ($seg) {
            array_push($cols, 'r.pagado', 'r.pagado_fecha', 'r.recogido_cantidad', 'r.recogido_fecha');
        }

        return DB::table('supplier_invoice_items as r')
            ->leftJoin('inventory_items as i', 'i.id', '=', 'r.inventory_item_id')
            ->leftJoinSub($this->recogidoPorRenglon(), 'm', 'm.renglon', '=', 'r.id')
            ->whereIn('r.supplier_invoice_id', $compraIds)
            ->orderBy('r.id')
            ->get($cols)
            ->map(function ($r) use ($seg) {
                $comprado = (float) $r->quantity;
                $ingresado = (float) ($r->recogido ?? 0);
                $marcado = $seg && $r->recogido_cantidad !== null ? (float) $r->recogido_cantidad : null;
                $recogido = max($ingresado, (float) ($marcado ?? 0));
                $enCamino = (float) ($r->en_camino ?? 0);
                $extra = $seg ? [
                    'pagado' => (bool) $r->pagado,
                    'pagado_fecha' => $r->pagado_fecha,
                    'recogido_marcado' => $marcado,
                    'recogido_fecha' => $r->recogido_fecha,
                    'ingresado' => $ingresado,
                ] : [];

                return $extra + [
                    'id' => (int) $r->id,
                    'compra_id' => (int) $r->supplier_invoice_id,
                    'articulo_id' => (int) $r->inventory_item_id,
                    'articulo' => $r->name ?? '',
                    'unidad' => $r->unidad,
                    'comprado' => $comprado,
                    'recogido' => $recogido,
                    'en_camino' => $enCamino,
                    'falta' => max(0, round($comprado - $recogido, 4)),
                    // Lo que aún se puede recoger con «Registrar ingreso»: lo en camino se acepta en el almacén.
                    'por_ingresar' => max(0, round($comprado - $recogido - $enCamino, 4)),
                ];
            })->groupBy('compra_id')->map(fn ($g) => $g->values()->all())->all();
    }

    /** Pestaña «Por recoger»: resumen + compras paginadas con sus renglones. */
    public function porRecoger(int $proveedorId, int $pagina = 1): array
    {
        $ids = $this->comprasConFalta($proveedorId);
        $total = count($ids);
        $compras = $ids ? DB::table('supplier_invoices')->whereIn('id', $ids)->orderBy('date')->orderBy('id')
            ->forPage($pagina, self::POR_PAGINA)->get(['id', 'invoice_number', 'date', 'status']) : collect();
        $renglones = $this->renglones($compras->pluck('id')->all());

        return [
            'resumen' => $this->resumenPorRecoger($proveedorId),
            'pagina' => $pagina,
            'paginas' => max(1, (int) ceil($total / self::POR_PAGINA)),
            'total' => $total,
            'compras' => $compras->map(fn ($f) => [
                'id' => (int) $f->id,
                'folio' => $f->invoice_number,
                'fecha' => $f->date,
                'estado' => $f->status,
                'estado_nombre' => $this->estadoNombre($f->status),
                'renglones' => array_values(array_filter($renglones[$f->id] ?? [], fn ($r) => $r['falta'] > 0)),
            ])->values()->all(),
        ];
    }

    /** Pestaña «Historial de compras»: todas las compras del proveedor, paginadas (dos consultas). */
    public function historial(int $proveedorId, int $pagina = 1): array
    {
        $q = DB::table('supplier_invoices')->where('supplier_id', $proveedorId);
        $total = (clone $q)->count();
        $filas = $q->orderByDesc('date')->orderByDesc('id')->forPage($pagina, self::POR_PAGINA)
            ->get(['id', 'invoice_number', 'date', 'status', 'total']);
        $renglones = $filas->isEmpty() ? collect() : DB::table('supplier_invoice_items')
            ->whereIn('supplier_invoice_id', $filas->pluck('id'))->groupBy('supplier_invoice_id')
            ->selectRaw('supplier_invoice_id, COUNT(*) as n')->pluck('n', 'supplier_invoice_id');

        return [
            'pagina' => $pagina,
            'paginas' => max(1, (int) ceil($total / self::POR_PAGINA)),
            'total' => $total,
            'filas' => $filas->map(fn ($f) => [
                'id' => (int) $f->id,
                'folio' => $f->invoice_number,
                'fecha' => $f->date,
                'estado' => $f->status,
                'estado_nombre' => $this->estadoNombre($f->status),
                'renglones' => (int) ($renglones[$f->id] ?? 0),
                'total' => (float) $f->total,
            ])->values()->all(),
        ];
    }

    /** Pestaña «Catálogo y precios» (solo lectura, paginada, una consulta por página). */
    public function catalogo(int $proveedorId, int $pagina = 1): array
    {
        $q = DB::table('supplier_product_prices as p')->leftJoin('inventory_items as i', 'i.id', '=', 'p.inventory_item_id')
            ->where('p.supplier_id', $proveedorId);
        $total = (clone $q)->count();

        return [
            'pagina' => $pagina,
            'paginas' => max(1, (int) ceil($total / self::POR_PAGINA)),
            'total' => $total,
            'filas' => $q->orderBy('i.name')->forPage($pagina, self::POR_PAGINA)
                ->get(['p.id', 'i.name', 'i.unidad', 'p.price', 'p.bulk_price', 'p.bulk_min_quantity', 'p.is_active'])
                ->map(fn ($r) => [
                    'id' => (int) $r->id,
                    'articulo' => $r->name ?? '',
                    'unidad' => $r->unidad,
                    'precio' => $r->price !== null ? (float) $r->price : null,
                    'precio_mayoreo' => $r->bulk_price !== null ? (float) $r->bulk_price : null,
                    'minimo_mayoreo' => $r->bulk_min_quantity !== null ? (int) $r->bulk_min_quantity : null,
                    'activo' => (bool) $r->is_active,
                ])->values()->all(),
        ];
    }

    /** Pestaña «Contactos»: vendedores del proveedor. */
    public function contactos(int $proveedorId): array
    {
        return DB::table('supplier_vendors')->where('supplier_id', $proveedorId)->orderBy('name')
            ->get(['id', 'name', 'last_name', 'phone', 'email', 'position', 'status'])
            ->map(fn ($v) => [
                'id' => (int) $v->id,
                'nombre' => trim($v->name . ' ' . $v->last_name),
                'puesto' => $v->position,
                'telefono' => $v->phone,
                'correo' => $v->email,
                'activo' => $v->status === 'active',
            ])->values()->all();
    }

    /** Opciones del ingreso: almacenes que la persona puede ver, con sus zonas (dos consultas). */
    public function opcionesIngreso(User $user): array
    {
        $almacenes = InventoryStore::query()->orderBy('inventory_stores.name');
        if (! InventoryStore::puedeVerTodos($user)) {
            $almacenes->accesiblesPara($user);
        }
        $almacenes = $almacenes->get(['inventory_stores.id', 'inventory_stores.name']);
        $zonas = $almacenes->isEmpty() ? collect() : DB::table('store_zones')
            ->whereIn('store_id', $almacenes->pluck('id')->map(fn ($v) => (string) $v))->orderBy('name')
            ->get(['id', 'name', 'store_id'])->groupBy('store_id');

        return [
            'almacenes' => $almacenes->map(fn ($a) => [
                'id' => (int) $a->id,
                'nombre' => $a->name,
                'zonas' => ($zonas[$a->id] ?? collect())->map(fn ($z) => ['id' => (int) $z->id, 'nombre' => $z->name])->values(),
            ])->values()->all(),
            'proveedores' => DB::table('suppliers')->where('status', 'active')->orderBy('name')->get(['id', 'name'])
                ->map(fn ($s) => ['id' => (int) $s->id, 'nombre' => $s->name])->values()->all(),
        ];
    }

    /** Búsqueda de artículos para el ingreso (máximo 20). */
    public function buscarArticulos(string $texto): array
    {
        return DB::table('inventory_items')->whereNull('deleted_at')
            ->when($texto !== '', fn ($q) => $q->where('name', 'like', '%' . addcslashes($texto, '%_\\') . '%'))
            ->orderBy('name')->limit(20)->get(['id', 'name', 'unidad'])
            ->map(fn ($i) => ['id' => (int) $i->id, 'nombre' => $i->name, 'unidad' => $i->unidad])->values()->all();
    }

    /** Renglones de una compra para precargar el ingreso desde «Por recoger». */
    public function precarga(int $renglonId): ?array
    {
        $r = DB::table('supplier_invoice_items as r')->join('supplier_invoices as f', 'f.id', '=', 'r.supplier_invoice_id')
            ->where('r.id', $renglonId)->first(['r.id', 'f.id as compra_id', 'f.supplier_id', 'f.invoice_number']);
        if (! $r) {
            return null;
        }
        $renglon = collect($this->renglones([(int) $r->compra_id])[$r->compra_id] ?? [])->firstWhere('id', (int) $r->id);

        return [
            'proveedor_id' => (int) $r->supplier_id,
            'compra_id' => (int) $r->compra_id,
            'folio' => $r->invoice_number,
            'renglon' => $renglon,
        ];
    }

    /**
     * Registrar ingreso: por cada renglón crea una ENTRADA aceptada al almacén y zona con el flujo de
     * movimientos que ya existe (InventoryService::addMovementInventoryItemByType + updateInventoryStock).
     * Si el renglón viene de una compra, el movimiento queda ligado a ella (eso es lo «recogido»).
     * No crea gastos ni toca montos: el estado de la compra solo se re-lee con syncStatusFromMovements.
     *
     * @return array ids de los movimientos creados
     */
    public function registrarIngreso(User $user, array $d, ?UploadedFile $archivo = null): array
    {
        $almacen = InventoryStore::find($d['almacen_id']);
        if (! $almacen || ! (InventoryStore::puedeVerTodos($user) || $almacen->puedeEntrar($user))) {
            throw ValidationException::withMessages(['almacen_id' => 'No puedes registrar ingresos en ese almacén.']);
        }
        InventoryStore::exigirNivel($user, InventoryStore::class, $almacen->id, 'operador');

        $zonasValidas = DB::table('store_zones')->where('store_id', (string) $almacen->id)->pluck('id')->map(fn ($v) => (int) $v)->all();
        $renglonIds = collect($d['renglones'])->pluck('compra_renglon_id')->filter()->map(fn ($v) => (int) $v)->unique()->values()->all();
        $ligados = [];
        if ($renglonIds) {
            $filas = DB::table('supplier_invoice_items as r')->join('supplier_invoices as f', 'f.id', '=', 'r.supplier_invoice_id')
                ->whereIn('r.id', $renglonIds)->get(['r.id', 'r.inventory_item_id', 'f.id as compra_id', 'f.supplier_id', 'f.status']);
            $estado = [];
            foreach ($this->renglones($filas->pluck('compra_id')->unique()->all()) as $lista) {
                foreach ($lista as $x) {
                    $estado[$x['id']] = $x;
                }
            }
            foreach ($filas as $f) {
                $ligados[(int) $f->id] = ['fila' => $f, 'estado' => $estado[$f->id] ?? null];
            }
        }

        $pedido = [];
        foreach ($d['renglones'] as $k => $r) {
            if (! empty($r['zona_id']) && ! in_array((int) $r['zona_id'], $zonasValidas, true)) {
                throw ValidationException::withMessages(["renglones.$k.zona_id" => 'La zona no pertenece al almacén elegido.']);
            }
            if (! empty($r['compra_renglon_id'])) {
                $l = $ligados[(int) $r['compra_renglon_id']] ?? null;
                if (! $l || (int) $l['fila']->supplier_id !== (int) $d['proveedor_id']
                    || ! in_array($l['fila']->status, self::ESTADOS_POR_RECOGER, true)
                    || (int) $l['fila']->inventory_item_id !== (int) $r['articulo_id']) {
                    throw ValidationException::withMessages(["renglones.$k.compra_renglon_id" => 'El renglón no corresponde a una compra por recoger de este proveedor.']);
                }
                $id = (int) $r['compra_renglon_id'];
                $pedido[$id] = ($pedido[$id] ?? 0) + (float) $r['cantidad'];
                if ($pedido[$id] - ($l['estado']['por_ingresar'] ?? 0) > 0.0001) {
                    throw ValidationException::withMessages(["renglones.$k.cantidad" => 'La cantidad pasa de lo que falta por recoger (' . ($l['estado']['por_ingresar'] ?? 0) . ').']);
                }
            }
        }

        // #2619: «Factura o nota» con archivo — mismo guardado que la ficha de artículo (#2605): tipo real, 10 MB, disco privado, 1600 px.
        $fichaArticulo = app(FichaArticuloService::class);
        $adjunto = $archivo ? $fichaArticulo->guardarAdjunto($archivo) : null;

        $svc = new InventoryService();
        $tipoAlmacen = InventoryStore::class;
        $tipoProveedor = Supplier::class;
        $nota = trim((string) ($d['nota'] ?? ''));
        $desc = 'Ingreso de proveedor del ' . $d['fecha'] . ($nota !== '' ? ' — ' . $nota : '');

        return DB::transaction(function () use ($d, $svc, $tipoAlmacen, $tipoProveedor, $desc, $ligados, $almacen, $adjunto, $fichaArticulo) {
            $creados = [];
            $compras = [];
            foreach ($d['renglones'] as $r) {
                $zona = ! empty($r['zona_id']) ? (int) $r['zona_id'] : null;
                $mov = $svc->addMovementInventoryItemByType((int) $r['articulo_id'], (float) $r['cantidad'], C::INVENTORY_MOVEMENT_TYPE_ENTRADA,
                    mb_substr($desc, 0, 250), $almacen->id, $tipoAlmacen, (int) $d['proveedor_id'], $tipoProveedor, $zona, false, C::INVENTORY_MOVEMENT_ACCEPTED);
                if (! empty($r['compra_renglon_id'])) {
                    $l = $ligados[(int) $r['compra_renglon_id']];
                    $mov->update(['supplier_invoice_id' => $l['fila']->compra_id, 'supplier_invoice_item_id' => $l['fila']->id]);
                    $compras[$l['fila']->compra_id] = true;
                }
                $svc->updateInventoryStock((int) $r['articulo_id'], (float) $r['cantidad'], C::INVENTORY_MOVEMENT_TYPE_ENTRADA,
                    $almacen->id, $tipoAlmacen, (int) $d['proveedor_id'], $tipoProveedor, $zona);
                if ($adjunto && $mov instanceof InventoryMovement) {
                    $fichaArticulo->vincularAdjunto($mov, $adjunto);
                }
                $creados[] = (int) $mov->id;
            }
            // Solo re-lee el estado con la regla que ya existe (distribuida → recibida cuando todo se aceptó).
            foreach (array_keys($compras) as $id) {
                SupplierInvoice::find($id)?->syncStatusFromMovements();
            }

            return $creados;
        });
    }

    /**
     * #2541: marca o desmarca «pagado» en un renglón. SOLO informativo: no crea pagos, gastos ni movimientos
     * de caja, y no toca montos, facturación ni saldos.
     */
    public function marcarPagado(int $renglonId, bool $pagado, ?string $fecha): array
    {
        $r = DB::table('supplier_invoice_items')->where('id', $renglonId)->first(['id']);
        if (! $r) {
            abort(404);
        }
        DB::table('supplier_invoice_items')->where('id', $renglonId)->update([
            'pagado' => $pagado,
            'pagado_fecha' => $pagado ? ($fecha ?: now()->toDateString()) : null,
            'updated_at' => now(),
        ]);

        return $this->renglonActual($renglonId);
    }

    /**
     * #2541: marca a mano cuánto se recogió de un renglón y cuándo (0 o vacío lo quita). No crea movimientos de
     * inventario: para meter la mercancía al almacén sigue estando «Registrar ingreso».
     */
    public function marcarRecogido(int $renglonId, ?float $cantidad, ?string $fecha): array
    {
        $r = DB::table('supplier_invoice_items')->where('id', $renglonId)->first(['id', 'quantity']);
        if (! $r) {
            abort(404);
        }
        if ($cantidad !== null && $cantidad - (float) $r->quantity > 0.0001) {
            throw ValidationException::withMessages(['cantidad' => 'La cantidad recogida no puede pasar de lo comprado (' . (float) $r->quantity . ').']);
        }
        $quitar = $cantidad === null || $cantidad <= 0;
        DB::table('supplier_invoice_items')->where('id', $renglonId)->update([
            'recogido_cantidad' => $quitar ? null : $cantidad,
            'recogido_fecha' => $quitar ? null : ($fecha ?: now()->toDateString()),
            'updated_at' => now(),
        ]);

        return $this->renglonActual($renglonId);
    }

    /** #2541: guarda (o quita, con null) la ubicación del proveedor elegida a mano en el mapa. */
    public function guardarUbicacion(Supplier $p, ?float $lat, ?float $lng): array
    {
        $quitar = $lat === null || $lng === null;
        DB::table('suppliers')->where('id', $p->id)->update([
            'latitud' => $quitar ? null : round($lat, 7),
            'longitud' => $quitar ? null : round($lng, 7),
            'updated_at' => now(),
        ]);

        return ['latitud' => $quitar ? null : round($lat, 7), 'longitud' => $quitar ? null : round($lng, 7)];
    }

    private function renglonActual(int $renglonId): array
    {
        $compraId = (int) DB::table('supplier_invoice_items')->where('id', $renglonId)->value('supplier_invoice_id');

        return collect($this->renglones([$compraId])[$compraId] ?? [])->firstWhere('id', $renglonId) ?? [];
    }

    private function estadoNombre(?string $s): string
    {
        return match ($s) {
            'pending' => 'Pendiente',
            'dispatched' => 'Distribuida',
            'received' => 'Recibida',
            'cancelled' => 'Cancelada',
            'denied' => 'Denegada',
            default => (string) $s,
        };
    }
}
