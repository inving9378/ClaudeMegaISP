<?php

namespace App\Modules\Addons\Inventario\Services;

use App\Http\Controllers\Utils\ComunConstantsController as C;
use App\Models\InventoryStore;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\User;
use App\Services\InventoryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * #2612 — Compras: material pedido y recibido, abonos y saldo con el proveedor.
 *
 * Reglas de cálculo (todo el dinero en DECIMAL y redondeo a centavos «mitad hacia arriba» POR RENGLÓN antes de sumar):
 *  - Recibido por renglón = recepciones activas + entradas aceptadas ya ligadas al renglón que no vienen de una
 *    recepción (ingresos previos con «Registrar ingreso» o «Distribuir»). Lo «en camino» sin aceptar no cuenta.
 *  - Valor recibido = Σ ROUND(cantidad × precio de recepción, 2); los ingresos previos se valúan al precio pactado.
 *  - Abonado = Σ abonos no cancelados.
 *  - Saldo con el proveedor = valor recibido − abonado. Positivo: «Le debes»; negativo: «A tu favor».
 *  - Pendiente por renglón = max(0, pedido − recibido), salvo que se haya cerrado a mano con motivo (entonces 0).
 *  - Excedente por renglón = max(0, recibido − pedido).
 *
 * Existencias: la recepción usa el MISMO camino que «Registrar ingreso» (InventoryService::addMovementInventoryItemByType
 * aceptado + updateInventoryStock, ligado al renglón). Cancelar una recepción crea la SALIDA inversa, nunca edita
 * existencias a mano. Los abonos son de control: no crean gastos, caja ni facturación.
 */
class CompraSaldoService
{
    public const FORMAS = ['efectivo' => 'Efectivo', 'transferencia' => 'Transferencia', 'otra' => 'Otra'];

    public const POR_PAGINA = 15;

    private const ESTADOS_CERRADOS = ['cancelled', 'denied'];

    public static function habilitado(): bool
    {
        return (bool) config('inventario.compras_saldos_habilitado');
    }

    // ───────────────────────────── Subconsultas de cálculo ─────────────────────────────

    /** Recibido (cantidad y valor) por renglón: recepciones activas + entradas aceptadas previas ligadas. */
    private function recibidoPorRenglon()
    {
        $recepciones = DB::table('inventario_compra_recepcion_renglones as rr')
            ->join('inventario_compra_recepciones as rc', 'rc.id', '=', 'rr.recepcion_id')
            ->whereNull('rc.cancelada_at')
            ->selectRaw('rr.supplier_invoice_item_id as renglon, rr.cantidad as cantidad, ROUND(rr.cantidad * rr.precio_unitario, 2) as valor');

        $previos = DB::table('inventory_movements as m')
            ->join('supplier_invoice_items as si', 'si.id', '=', 'm.supplier_invoice_item_id')
            ->whereNull('m.deleted_at')
            ->where('m.type', C::INVENTORY_MOVEMENT_TYPE_ENTRADA)
            ->where('m.status', C::INVENTORY_MOVEMENT_ACCEPTED)
            ->whereNotExists(fn ($q) => $q->from('inventario_compra_recepcion_renglones as x')->whereColumn('x.inventory_movement_id', 'm.id'))
            // inventory_movements.quantity es DOUBLE: se pasa a DECIMAL antes de multiplicar para no arrastrar flotantes.
            ->selectRaw('m.supplier_invoice_item_id as renglon, CAST(m.quantity AS DECIMAL(15,2)) as cantidad, ROUND(CAST(m.quantity AS DECIMAL(15,2)) * si.store_price, 2) as valor');

        return DB::query()->fromSub($recepciones->unionAll($previos), 'u')
            ->groupBy('renglon')
            ->selectRaw('renglon, SUM(cantidad) as recibido, SUM(valor) as valor');
    }

    /** Totales por compra: renglones, piezas pedidas, recibidas, pendientes, excedente y valor recibido. */
    private function totalesPorCompra()
    {
        return DB::table('supplier_invoice_items as r')
            ->leftJoinSub($this->recibidoPorRenglon(), 'x', 'x.renglon', '=', 'r.id')
            ->groupBy('r.supplier_invoice_id')
            ->selectRaw('r.supplier_invoice_id as compra,
                COUNT(*) as renglones,
                SUM(r.quantity) as piezas,
                SUM(ROUND(r.quantity * r.store_price, 2)) as subtotal,
                SUM(COALESCE(x.recibido, 0)) as recibido,
                SUM(CASE WHEN r.pendiente_cerrado_at IS NULL THEN GREATEST(r.quantity - COALESCE(x.recibido, 0), 0) ELSE 0 END) as pendiente,
                SUM(GREATEST(COALESCE(x.recibido, 0) - r.quantity, 0)) as excedente,
                SUM(COALESCE(x.valor, 0)) as valor_recibido');
    }

    private function abonadoPorCompra()
    {
        return DB::table('inventario_compra_abonos')->whereNull('cancelado_at')->groupBy('supplier_invoice_id')
            ->selectRaw('supplier_invoice_id as compra, SUM(monto) as abonado');
    }

    /** Consulta base de compras con sus totales (una consulta, sin importar cuántas compras haya). */
    private function compras()
    {
        return DB::table('supplier_invoices as f')
            ->leftJoin('suppliers as s', 's.id', '=', 'f.supplier_id')
            ->leftJoinSub($this->totalesPorCompra(), 't', 't.compra', '=', 'f.id')
            ->leftJoinSub($this->abonadoPorCompra(), 'a', 'a.compra', '=', 'f.id')
            ->selectRaw('f.id, f.invoice_number, f.date, f.status, f.total, f.supplier_id, s.name as proveedor,
                COALESCE(t.renglones, 0) as renglones, COALESCE(t.piezas, 0) as piezas, COALESCE(t.recibido, 0) as recibido,
                COALESCE(t.pendiente, 0) as pendiente, COALESCE(t.excedente, 0) as excedente,
                COALESCE(t.valor_recibido, 0) as valor_recibido, COALESCE(a.abonado, 0) as abonado,
                COALESCE(t.valor_recibido, 0) - COALESCE(a.abonado, 0) as saldo');
    }

    // ───────────────────────────── Lectura ─────────────────────────────

    /** Lista de compras (paginada en el servidor) con filtros: texto, proveedor, con saldo, con material pendiente. */
    public function lista(array $f): array
    {
        $q = $this->compras();
        $texto = trim((string) ($f['q'] ?? ''));
        if ($texto !== '') {
            $like = '%' . addcslashes($texto, '%_\\') . '%';
            $q->where(fn ($w) => $w->where('f.invoice_number', 'like', $like)->orWhere('s.name', 'like', $like)->orWhere('f.id', $texto));
        }
        if (! empty($f['proveedor_id'])) {
            $q->where('f.supplier_id', (int) $f['proveedor_id']);
        }
        if (! empty($f['con_saldo'])) {
            $q->whereRaw('ABS(COALESCE(t.valor_recibido, 0) - COALESCE(a.abonado, 0)) >= 0.01');
        }
        if (! empty($f['con_pendiente'])) {
            $q->whereNotIn('f.status', self::ESTADOS_CERRADOS)->whereRaw('COALESCE(t.pendiente, 0) > 0.0001');
        }
        $total = DB::query()->fromSub($q, 'c')->count();
        $pagina = max(1, (int) ($f['page'] ?? 1));
        $filas = $q->orderByDesc('f.date')->orderByDesc('f.id')->forPage($pagina, self::POR_PAGINA)->get();

        return [
            'pagina' => $pagina,
            'paginas' => max(1, (int) ceil($total / self::POR_PAGINA)),
            'total' => $total,
            'filas' => $filas->map(fn ($c) => $this->resumenFila($c))->values()->all(),
        ];
    }

    /** Saldos por proveedor: suma de sus compras abiertas (con saldo o con material pendiente). */
    public function saldosPorProveedor(): array
    {
        $abiertas = $this->compras()->whereNotIn('f.status', self::ESTADOS_CERRADOS)
            ->whereRaw('(ABS(COALESCE(t.valor_recibido, 0) - COALESCE(a.abonado, 0)) >= 0.01 OR COALESCE(t.pendiente, 0) > 0.0001)');

        return DB::query()->fromSub($abiertas, 'c')->groupBy('supplier_id', 'proveedor')
            ->selectRaw('supplier_id, proveedor, COUNT(*) as compras, SUM(total) as total, SUM(abonado) as abonado,
                SUM(valor_recibido) as valor_recibido, SUM(saldo) as saldo, SUM(pendiente) as pendiente')
            ->orderByDesc(DB::raw('ABS(SUM(saldo))'))->get()
            ->map(fn ($p) => [
                'proveedor_id' => (int) $p->supplier_id,
                'proveedor' => $p->proveedor ?? '',
                'compras' => (int) $p->compras,
                'total' => self::dinero($p->total),
                'abonado' => self::dinero($p->abonado),
                'valor_recibido' => self::dinero($p->valor_recibido),
                'saldo' => self::dinero($p->saldo),
                'pendiente' => (float) $p->pendiente,
            ])->values()->all();
    }

    /** Detalle de una compra: encabezado, tarjetas, material, recepciones y abonos. */
    public function detalle(int $id): array
    {
        $c = $this->compras()->where('f.id', $id)->first();
        abort_unless($c, 404);
        $p = DB::table('suppliers')->where('id', $c->supplier_id)->first(['id', 'name', 'latitud', 'longitud']);

        $material = DB::table('supplier_invoice_items as r')
            ->leftJoin('inventory_items as i', 'i.id', '=', 'r.inventory_item_id')
            ->leftJoinSub($this->recibidoPorRenglon(), 'x', 'x.renglon', '=', 'r.id')
            ->leftJoin('users as u', 'u.id', '=', 'r.pendiente_cerrado_por')
            ->where('r.supplier_invoice_id', $id)->orderBy('r.id')
            ->get(['r.id', 'r.inventory_item_id', 'i.name', 'i.unidad', 'r.quantity', 'r.store_price', 'x.recibido', 'x.valor',
                'r.pendiente_cerrado_at', 'r.pendiente_cerrado_motivo', 'u.name as cerrado_por', DB::raw('ROUND(r.quantity * r.store_price, 2) as subtotal')])
            ->map(function ($r) {
                $pedido = (float) $r->quantity;
                $recibido = (float) ($r->recibido ?? 0);
                $cerrado = $r->pendiente_cerrado_at !== null;

                return [
                    'id' => (int) $r->id,
                    'articulo_id' => (int) $r->inventory_item_id,
                    'articulo' => $r->name ?? '',
                    'unidad' => $r->unidad,
                    'pedido' => $pedido,
                    'recibido' => $recibido,
                    'pendiente' => $cerrado ? 0.0 : max(0, round($pedido - $recibido, 2)),
                    'excedente' => max(0, round($recibido - $pedido, 2)),
                    'precio' => self::dinero($r->store_price),
                    'subtotal' => self::dinero($r->subtotal),
                    'valor_recibido' => self::dinero($r->valor ?? 0),
                    'cerrado' => $cerrado ? ['fecha' => $r->pendiente_cerrado_at, 'motivo' => $r->pendiente_cerrado_motivo, 'por' => $r->cerrado_por] : null,
                ];
            })->values()->all();

        $recepciones = DB::table('inventario_compra_recepciones as rc')
            ->leftJoin('users as u', 'u.id', '=', 'rc.created_by')
            ->leftJoin('users as uc', 'uc.id', '=', 'rc.cancelada_por')
            ->leftJoin('inventory_stores as al', 'al.id', '=', 'rc.inventory_store_id')
            ->where('rc.supplier_invoice_id', $id)->orderByDesc('rc.fecha')->orderByDesc('rc.id')
            ->get(['rc.id', 'rc.fecha', 'rc.nota', 'rc.created_at', 'u.name as por', 'al.name as almacen', 'rc.cancelada_at', 'uc.name as cancelada_por', 'rc.motivo_cancelacion']);
        $renglonesRec = $recepciones->isEmpty() ? collect() : DB::table('inventario_compra_recepcion_renglones as rr')
            ->join('supplier_invoice_items as r', 'r.id', '=', 'rr.supplier_invoice_item_id')
            ->leftJoin('inventory_items as i', 'i.id', '=', 'r.inventory_item_id')
            ->whereIn('rr.recepcion_id', $recepciones->pluck('id'))
            ->get(['rr.recepcion_id', 'i.name', 'rr.cantidad', 'rr.precio_unitario', DB::raw('ROUND(rr.cantidad * rr.precio_unitario, 2) as valor')])
            ->groupBy('recepcion_id');

        $abonos = DB::table('inventario_compra_abonos as ab')
            ->leftJoin('users as u', 'u.id', '=', 'ab.created_by')
            ->leftJoin('users as uc', 'uc.id', '=', 'ab.cancelado_por')
            ->where('ab.supplier_invoice_id', $id)->orderByDesc('ab.fecha')->orderByDesc('ab.id')
            ->get(['ab.id', 'ab.fecha', 'ab.forma', 'ab.monto', 'ab.nota', 'ab.created_at', 'u.name as por', 'ab.cancelado_at', 'uc.name as cancelado_por', 'ab.motivo_cancelacion']);

        return [
            'compra' => $this->resumenFila($c) + [
                'proveedor_ubicacion' => $p && $p->latitud !== null ? ['lat' => (float) $p->latitud, 'lng' => (float) $p->longitud] : null,
            ],
            'material' => $material,
            'recepciones' => $recepciones->map(fn ($r) => [
                'id' => (int) $r->id,
                'fecha' => $r->fecha,
                'nota' => $r->nota,
                'almacen' => $r->almacen,
                'registrada' => ['por' => $r->por, 'cuando' => (string) $r->created_at],
                'cancelada' => $r->cancelada_at ? ['por' => $r->cancelada_por, 'cuando' => (string) $r->cancelada_at, 'motivo' => $r->motivo_cancelacion] : null,
                'renglones' => ($renglonesRec[$r->id] ?? collect())->map(fn ($x) => [
                    'articulo' => $x->name ?? '', 'cantidad' => (float) $x->cantidad,
                    'precio' => self::dinero($x->precio_unitario), 'valor' => self::dinero($x->valor),
                ])->values()->all(),
            ])->values()->all(),
            'abonos' => $abonos->map(fn ($a) => [
                'id' => (int) $a->id,
                'fecha' => $a->fecha,
                'forma' => $a->forma,
                'forma_nombre' => self::FORMAS[$a->forma] ?? $a->forma,
                'monto' => self::dinero($a->monto),
                'nota' => $a->nota,
                'registrado' => ['por' => $a->por, 'cuando' => (string) $a->created_at],
                'cancelado' => $a->cancelado_at ? ['por' => $a->cancelado_por, 'cuando' => (string) $a->cancelado_at, 'motivo' => $a->motivo_cancelacion] : null,
            ])->values()->all(),
        ];
    }

    private function resumenFila(object $c): array
    {
        $saldo = self::dinero($c->saldo);
        $sinMovimiento = (float) $c->recibido <= 0 && (float) $c->abonado <= 0;

        return [
            'id' => (int) $c->id,
            'operacion' => (int) $c->id,
            'factura' => $c->invoice_number,
            'fecha' => $c->date ? substr((string) $c->date, 0, 10) : null,
            'proveedor_id' => (int) $c->supplier_id,
            'proveedor' => $c->proveedor ?? '',
            'renglones' => (int) $c->renglones,
            'piezas' => (float) $c->piezas,
            'recibido' => (float) $c->recibido,
            'pendiente' => (float) $c->pendiente,
            'excedente' => (float) $c->excedente,
            'total' => self::dinero($c->total),
            'abonado' => self::dinero($c->abonado),
            'valor_recibido' => self::dinero($c->valor_recibido),
            'saldo' => $saldo,
            'saldo_texto' => self::textoSaldo($saldo),
            'estado' => $this->estado($c),
            'estado_original' => $c->status,
            'sin_movimiento' => $sinMovimiento,
        ];
    }

    /**
     * Estado calculado (verde = completo, ámbar = parcial o pendiente, gris = sin movimiento):
     * Pagada y recogida → Pagada → Con material pendiente → Pago parcial → Pendiente. Canceladas/denegadas se respetan.
     */
    private function estado(object $c): array
    {
        if (in_array($c->status, self::ESTADOS_CERRADOS, true)) {
            return ['clave' => $c->status, 'nombre' => $c->status === 'denied' ? 'Denegada' : 'Cancelada', 'color' => 'gris'];
        }
        $total = self::centavos($c->total);
        $abonado = self::centavos($c->abonado);
        $pagada = $total > 0 && $abonado >= $total;
        $recogida = (float) $c->pendiente <= 0.0001 && (float) $c->recibido > 0;
        $recibioAlgo = (float) $c->recibido > 0;

        return match (true) {
            $pagada && $recogida => ['clave' => 'pagada_recogida', 'nombre' => 'Pagada y recogida', 'color' => 'verde'],
            $recibioAlgo && ! $recogida => ['clave' => 'material_pendiente', 'nombre' => 'Con material pendiente', 'color' => 'ambar'],
            $pagada => ['clave' => 'pagada', 'nombre' => 'Pagada', 'color' => 'verde'],
            $abonado > 0 => ['clave' => 'pago_parcial', 'nombre' => 'Pago parcial', 'color' => 'ambar'],
            $recibioAlgo => ['clave' => 'pendiente', 'nombre' => 'Pendiente', 'color' => 'ambar'],
            default => ['clave' => 'pendiente', 'nombre' => 'Pendiente', 'color' => 'gris'],
        };
    }

    // ───────────────────────────── Escritura ─────────────────────────────

    /**
     * Registra una entrega del proveedor. Permite recibir de más (excedente) o de menos (queda pendiente).
     * Cada renglón con cantidad > 0 crea una ENTRADA aceptada al almacén por el camino de «Registrar ingreso».
     */
    public function registrarRecepcion(User $user, int $compraId, array $d): int
    {
        $compra = SupplierInvoice::findOrFail($compraId);
        if (in_array($compra->status, self::ESTADOS_CERRADOS, true)) {
            throw ValidationException::withMessages(['compra' => 'La compra está cancelada o denegada.']);
        }
        $almacen = InventoryStore::find($d['almacen_id']);
        if (! $almacen || ! (InventoryStore::puedeVerTodos($user) || $almacen->puedeEntrar($user))) {
            throw ValidationException::withMessages(['almacen_id' => 'No puedes registrar recepciones en ese almacén.']);
        }
        InventoryStore::exigirNivel($user, InventoryStore::class, $almacen->id, 'operador');
        $zona = ! empty($d['zona_id']) ? (int) $d['zona_id'] : null;
        if ($zona && ! DB::table('store_zones')->where('id', $zona)->where('store_id', (string) $almacen->id)->exists()) {
            throw ValidationException::withMessages(['zona_id' => 'La zona no pertenece al almacén elegido.']);
        }

        $renglones = DB::table('supplier_invoice_items')->where('supplier_invoice_id', $compraId)
            ->get(['id', 'inventory_item_id', 'store_price'])->keyBy('id');
        $lineas = [];
        foreach ($d['renglones'] as $k => $r) {
            $ren = $renglones[(int) $r['renglon_id']] ?? null;
            if (! $ren) {
                throw ValidationException::withMessages(["renglones.$k.renglon_id" => 'El renglón no pertenece a esta compra.']);
            }
            if ((float) $r['cantidad'] <= 0) {
                continue;
            }
            $lineas[] = ['ren' => $ren, 'cantidad' => round((float) $r['cantidad'], 2),
                'precio' => isset($r['precio_unitario']) && $r['precio_unitario'] !== '' ? round((float) $r['precio_unitario'], 2) : (float) $ren->store_price];
        }
        if (! $lineas) {
            throw ValidationException::withMessages(['renglones' => 'Captura al menos una cantidad recibida mayor que cero.']);
        }

        $nota = trim((string) ($d['nota'] ?? ''));
        $desc = mb_substr('Recepción de compra #' . $compra->id . ($compra->invoice_number ? ' (factura ' . $compra->invoice_number . ')' : '')
            . ' del ' . $d['fecha'] . ($nota !== '' ? ' — ' . $nota : ''), 0, 250);
        $svc = new InventoryService();

        return DB::transaction(function () use ($user, $compra, $almacen, $zona, $lineas, $d, $nota, $desc, $svc) {
            $recId = DB::table('inventario_compra_recepciones')->insertGetId([
                'supplier_invoice_id' => $compra->id, 'fecha' => $d['fecha'], 'inventory_store_id' => $almacen->id,
                'store_zone_id' => $zona, 'nota' => $nota !== '' ? mb_substr($nota, 0, 250) : null,
                'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($lineas as $l) {
                $mov = $svc->addMovementInventoryItemByType((int) $l['ren']->inventory_item_id, $l['cantidad'], C::INVENTORY_MOVEMENT_TYPE_ENTRADA,
                    $desc, $almacen->id, InventoryStore::class, (int) $compra->supplier_id, Supplier::class, $zona, false, C::INVENTORY_MOVEMENT_ACCEPTED);
                $mov->update(['supplier_invoice_id' => $compra->id, 'supplier_invoice_item_id' => $l['ren']->id]);
                $svc->updateInventoryStock((int) $l['ren']->inventory_item_id, $l['cantidad'], C::INVENTORY_MOVEMENT_TYPE_ENTRADA,
                    $almacen->id, InventoryStore::class, (int) $compra->supplier_id, Supplier::class, $zona);
                DB::table('inventario_compra_recepcion_renglones')->insert([
                    'recepcion_id' => $recId, 'supplier_invoice_item_id' => $l['ren']->id, 'cantidad' => $l['cantidad'],
                    'precio_unitario' => $l['precio'], 'inventory_movement_id' => $mov->id, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            $this->bitacora($user, $compra->id, 'Recepción registrada', ['recepcion_id' => $recId, 'renglones' => count($lineas)]);

            return $recId;
        });
    }

    /** Cancela una recepción: crea la SALIDA inversa de cada entrada (con registro) y la marca cancelada con motivo. */
    public function cancelarRecepcion(User $user, int $compraId, int $recepcionId, string $motivo): void
    {
        $rec = DB::table('inventario_compra_recepciones')->where('id', $recepcionId)->where('supplier_invoice_id', $compraId)->first();
        abort_unless($rec, 404);
        if ($rec->cancelada_at) {
            throw ValidationException::withMessages(['recepcion' => 'La recepción ya estaba cancelada.']);
        }
        $compra = SupplierInvoice::findOrFail($compraId);
        $svc = new InventoryService();
        $desc = mb_substr('Cancelación de recepción #' . $rec->id . ' de la compra #' . $compraId . ' — ' . $motivo, 0, 250);

        DB::transaction(function () use ($user, $rec, $compra, $svc, $desc, $motivo) {
            $lineas = DB::table('inventario_compra_recepcion_renglones as rr')
                ->join('supplier_invoice_items as r', 'r.id', '=', 'rr.supplier_invoice_item_id')
                ->where('rr.recepcion_id', $rec->id)->whereNull('rr.movimiento_reverso_id')
                ->lockForUpdate()->get(['rr.id', 'rr.cantidad', 'r.id as renglon', 'r.inventory_item_id']);
            foreach ($lineas as $l) {
                try {
                    $svc->updateInventoryStock((int) $l->inventory_item_id, (float) $l->cantidad, C::INVENTORY_MOVEMENT_TYPE_SALIDA,
                        null, null, $rec->inventory_store_id, InventoryStore::class, $rec->store_zone_id);
                } catch (\Throwable $e) {
                    throw ValidationException::withMessages(['recepcion' => 'No se puede cancelar: ese material ya salió del almacén. ' . $e->getMessage()]);
                }
                $mov = $svc->addMovementInventoryItemByType((int) $l->inventory_item_id, (float) $l->cantidad, C::INVENTORY_MOVEMENT_TYPE_SALIDA,
                    $desc, (int) $compra->supplier_id, Supplier::class, $rec->inventory_store_id, InventoryStore::class, $rec->store_zone_id, false, C::INVENTORY_MOVEMENT_ACCEPTED);
                $mov->update(['supplier_invoice_id' => $compra->id, 'supplier_invoice_item_id' => $l->renglon]);
                DB::table('inventario_compra_recepcion_renglones')->where('id', $l->id)->update(['movimiento_reverso_id' => $mov->id, 'updated_at' => now()]);
            }
            DB::table('inventario_compra_recepciones')->where('id', $rec->id)->update([
                'cancelada_at' => now(), 'cancelada_por' => $user->id, 'motivo_cancelacion' => mb_substr($motivo, 0, 250), 'updated_at' => now(),
            ]);
            $this->bitacora($user, $compra->id, 'Recepción cancelada', ['recepcion_id' => $rec->id, 'motivo' => $motivo]);
        });
    }

    public function registrarAbono(User $user, int $compraId, array $d): int
    {
        $compra = SupplierInvoice::findOrFail($compraId);
        if (in_array($compra->status, self::ESTADOS_CERRADOS, true)) {
            throw ValidationException::withMessages(['compra' => 'La compra está cancelada o denegada.']);
        }
        $nota = trim((string) ($d['nota'] ?? ''));
        $id = DB::table('inventario_compra_abonos')->insertGetId([
            'supplier_invoice_id' => $compraId, 'fecha' => $d['fecha'], 'forma' => $d['forma'],
            'monto' => round((float) $d['monto'], 2), 'nota' => $nota !== '' ? mb_substr($nota, 0, 250) : null,
            'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->bitacora($user, $compraId, 'Abono registrado', ['abono_id' => $id, 'monto' => self::dinero($d['monto']), 'forma' => $d['forma']]);

        return $id;
    }

    public function cancelarAbono(User $user, int $compraId, int $abonoId, string $motivo): void
    {
        $a = DB::table('inventario_compra_abonos')->where('id', $abonoId)->where('supplier_invoice_id', $compraId)->first();
        abort_unless($a, 404);
        if ($a->cancelado_at) {
            throw ValidationException::withMessages(['abono' => 'El abono ya estaba cancelado.']);
        }
        DB::table('inventario_compra_abonos')->where('id', $abonoId)->update([
            'cancelado_at' => now(), 'cancelado_por' => $user->id, 'motivo_cancelacion' => mb_substr($motivo, 0, 250), 'updated_at' => now(),
        ]);
        $this->bitacora($user, $compraId, 'Abono cancelado', ['abono_id' => $abonoId, 'monto' => self::dinero($a->monto), 'motivo' => $motivo]);
    }

    /** Cierra a mano el pendiente de un renglón (ya no se espera ese material), con motivo. */
    public function cerrarPendiente(User $user, int $compraId, int $renglonId, string $motivo): void
    {
        $r = DB::table('supplier_invoice_items')->where('id', $renglonId)->where('supplier_invoice_id', $compraId)->first(['id', 'pendiente_cerrado_at']);
        abort_unless($r, 404);
        if ($r->pendiente_cerrado_at) {
            throw ValidationException::withMessages(['renglon' => 'El pendiente de ese renglón ya estaba cerrado.']);
        }
        DB::table('supplier_invoice_items')->where('id', $renglonId)->update([
            'pendiente_cerrado_at' => now(), 'pendiente_cerrado_por' => $user->id, 'pendiente_cerrado_motivo' => mb_substr($motivo, 0, 250),
        ]);
        $this->bitacora($user, $compraId, 'Pendiente cerrado', ['renglon_id' => $renglonId, 'motivo' => $motivo]);
    }

    /** Bitácora (activity_log) de cada movimiento: quién, cuándo y qué. */
    private function bitacora(User $user, int $compraId, string $que, array $props): void
    {
        activity('inventario_compras')->causedBy($user)
            ->performedOn(SupplierInvoice::find($compraId))
            ->withProperties($props)
            ->log($que);
    }

    // ───────────────────────────── Dinero ─────────────────────────────

    /** Decimal de la BD → texto con dos decimales (sin pasar por flotantes al sumar: las sumas las hace MySQL). */
    public static function dinero($v): string
    {
        return number_format(self::centavos($v) / 100, 2, '.', '');
    }

    /** Centavos enteros, redondeo mitad hacia arriba (lejos de cero). */
    public static function centavos($v): int
    {
        $s = trim((string) ($v ?? '0'));
        if ($s === '' || ! is_numeric($s)) {
            return 0;
        }
        $neg = str_starts_with($s, '-');
        $s = ltrim($s, '+-');
        [$ent, $dec] = array_pad(explode('.', $s, 2), 2, '');
        $dec = str_pad($dec, 3, '0');
        $c = (int) $ent * 100 + (int) substr($dec, 0, 2) + ((int) $dec[2] >= 5 ? 1 : 0);

        return $neg ? -$c : $c;
    }

    public static function textoSaldo(string $saldo): array
    {
        $c = self::centavos($saldo);
        $abs = number_format(abs($c) / 100, 2, '.', '');

        return match (true) {
            $c > 0 => ['tipo' => 'debes', 'texto' => 'Le debes', 'monto' => $abs],
            $c < 0 => ['tipo' => 'favor', 'texto' => 'A tu favor', 'monto' => $abs],
            default => ['tipo' => 'cero', 'texto' => 'Sin saldo', 'monto' => '0.00'],
        };
    }
}
