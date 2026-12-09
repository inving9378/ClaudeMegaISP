<?php

namespace App\Modules\Addons\Inventario\Services;

use App\Http\Controllers\Utils\ComunConstantsController;
use App\Http\HelpersModule\module\inventory\inventoryitemstock\InventoryItemStockDatatableHelper;
use App\Models\InventoryItem;
use App\Models\InventoryItemMedia;
use App\Models\InventoryItemStock;
use App\Models\InventoryItemType;
use App\Models\InventoryMovement;
use App\Models\InventoryStore;
use App\Models\User;
use App\Services\FileUploadService;
use App\Services\Fotos\FotoComunService;
use App\Services\Fotos\FotosPrivadasService;
use App\Services\InventoryService;
use App\Services\LogService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Ficha de artículo en pantalla completa (#2518, E3 de #2516). Una consulta por pestaña, bajo demanda.
 * Solo LEE `inventory_item_types.type` (material/tool) para «Se maneja como»; no corrige `categoria`.
 * Nada se borra salvo la foto que la persona quita a propósito (igual que la galería de siempre).
 */
class FichaArticuloService
{
    public const POR_PAGINA_INGRESOS = 50;

    /** #2605 — «Factura o nota» del ingreso: tipos reales permitidos (finfo) → extensión con que se guarda. */
    public const ADJUNTO_MIMES = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];
    public const ADJUNTO_MAX_KB = 10240;
    public const ADJUNTO_CARPETA = 'inventario/ingresos';

    public static function habilitada(): bool
    {
        return (bool) config('inventario.ficha_articulo_completa', false);
    }

    /** Listas para los selectores (una sola llamada al abrir la pantalla). */
    public function opciones(): array
    {
        return [
            'tipos' => InventoryItemType::orderBy('name')->get(['id', 'name', 'type'])
                ->map(fn ($t) => ['id' => $t->id, 'nombre' => $t->name, 'maneja' => $this->maneja($t->type)])->values(),
            'almacenes' => InventoryStore::orderBy('name')->get(['id', 'name'])
                ->map(fn ($s) => ['id' => $s->id, 'nombre' => $s->name])->values(),
            'proveedores' => DB::table('suppliers')->orderBy('name')->get(['id', 'name'])
                ->map(fn ($s) => ['id' => $s->id, 'nombre' => $s->name])->values(),
            'entregas_url' => config('inventario.entregas_habilitado') ? '/inventory/entregas' : '/inventory/inventory_item_stock',
        ];
    }

    public function zonas(int $almacenId): array
    {
        return DB::table('store_zones')->where('store_id', $almacenId)->orderBy('name')->get(['id', 'name'])
            ->map(fn ($z) => ['id' => $z->id, 'nombre' => $z->name])->values()->all();
    }

    public function general(int $id): ?array
    {
        $i = InventoryItem::query()->with('inventory_item_type:id,name,type')->find($id);
        if (! $i) {
            return null;
        }

        return [
            'id' => $i->id,
            'name' => $i->name,
            'codigo' => 'ART-' . $i->id,
            'inventory_item_type_id' => $i->inventory_item_type_id,
            'tipo_nombre' => $i->inventory_item_type->name ?? '',
            'maneja' => $this->maneja($i->inventory_item_type->type ?? null),
            'unidad' => $i->unidad === 'metro' ? 'metro' : 'pieza',
            'description' => $i->description,
            'middle_limit' => is_numeric($i->middle_limit) ? (float) $i->middle_limit : null,
            'high_limit' => is_numeric($i->high_limit) ? (float) $i->high_limit : null,
            'serial_number_enable' => (bool) $i->serial_number_enable,
            'serial_number' => $i->serial_number,
            'es_personalizado' => (bool) $i->inventory_item_custom_model_id,
            'fotos' => $this->fotos($id),
        ];
    }

    /** Fotos del artículo: las suyas y las de sus existencias (donde las guardaba la galería de siempre). */
    public function fotos(int $id): array
    {
        return $this->consultaFotos($id)->orderByRaw('COALESCE(`order`, 999999)')->orderBy('id')->get(['id', 'url', 'name', 'order'])
            ->map(fn ($m) => ['id' => $m->id, 'url' => asset('storage/' . ltrim((string) $m->url, '/')), 'nombre' => $m->name])
            ->values()->all();
    }

    public function existencias(int $id): array
    {
        $item = InventoryItem::find($id, ['id', 'middle_limit', 'unidad']);
        if (! $item) {
            return [];
        }
        $min = is_numeric($item->middle_limit) ? (float) $item->middle_limit : 0;
        $stocks = (new InventoryItemStockDatatableHelper())->conAlcance(InventoryItemStock::query())
            ->where('inventory_item_id', $id)->get(['id', 'modelable_type', 'modelable_id', 'current_stock', 'condition']);

        $almacenIds = $stocks->where('modelable_type', InventoryStore::class)->pluck('modelable_id')->unique();
        $almacenes = InventoryStore::whereIn('id', $almacenIds)->pluck('name', 'id');
        $usuarios = User::whereIn('id', $stocks->where('modelable_type', User::class)->pluck('modelable_id'))->pluck('name', 'id');
        $zonas = DB::table('inventory_item_store_zones as iz')
            ->join('store_zones as z', 'z.id', '=', 'iz.store_zone_id')
            ->where('iz.inventory_item_id', $id)->whereIn('iz.inventory_store_id', $almacenIds)->where('iz.quantity', '>', 0)
            ->get(['iz.inventory_store_id', 'z.name', 'iz.quantity'])->groupBy('inventory_store_id');

        $filas = [];
        foreach ($stocks as $s) {
            $cantidad = (float) $s->current_stock;
            $estado = $s->condition === 'used' ? 'Usado' : 'Nuevo';
            if ($s->modelable_type === InventoryStore::class) {
                $bajo = $min > 0 && $cantidad <= $min;
                $enZonas = 0;
                foreach ($zonas->get($s->modelable_id, collect()) as $z) {
                    $enZonas += (float) $z->quantity;
                    $filas[] = $this->fila($almacenes[$s->modelable_id] ?? '—', $z->name, (float) $z->quantity, $item->unidad, $estado, $bajo, 'almacen');
                }
                if ($cantidad - $enZonas > 0 || $enZonas == 0) {
                    $filas[] = $this->fila($almacenes[$s->modelable_id] ?? '—', $enZonas > 0 ? 'Sin zona' : '—', $cantidad - $enZonas, $item->unidad, $estado, $bajo, 'almacen');
                }
            } elseif ($s->modelable_type === User::class) {
                $filas[] = $this->fila('A cargo de ' . ($usuarios[$s->modelable_id] ?? '—'), '—', $cantidad, $item->unidad, $estado, false, 'persona');
            }
        }

        return [
            'filas' => $filas,
            'total' => (float) $stocks->sum('current_stock'),
            'minimo' => $min ?: null,
        ];
    }

    public function ingresos(int $id, int $pagina = 1): array
    {
        $p = DB::table('inventory_movements as m')
            ->leftJoin('inventory_stores as s', function ($j) {
                $j->on('s.id', '=', 'm.movementable_to_id')->where('m.movementable_to_type', InventoryStore::class);
            })
            ->leftJoin('suppliers as sp', function ($j) {
                $j->on('sp.id', '=', 'm.movementable_from_id')->where('m.movementable_from_type', 'App\Models\Supplier');
            })
            ->leftJoin('supplier_invoices as si', 'si.id', '=', 'm.supplier_invoice_id')
            ->leftJoin('suppliers as sp2', 'sp2.id', '=', 'si.supplier_id')
            ->leftJoin('store_zones as z', 'z.id', '=', 'm.store_zone_id')
            ->where('m.inventory_item_id', $id)
            ->where('m.type', ComunConstantsController::INVENTORY_MOVEMENT_TYPE_ENTRADA)
            ->where('m.movementable_to_type', InventoryStore::class)
            ->whereNull('m.deleted_at')
            ->orderByDesc('m.id')
            ->select('m.id', 'm.created_at', 'm.quantity', 'm.description', 'm.status', 's.name as almacen', 'z.name as zona',
                'm.adjunto_path', 'm.adjunto_nombre', 'm.adjunto_mime', 'm.adjunto_tamano',
                DB::raw('COALESCE(sp.name, sp2.name) as proveedor'))
            ->paginate(self::POR_PAGINA_INGRESOS, ['*'], 'page', max(1, $pagina));

        return [
            'data' => collect($p->items())->map(fn ($r) => [
                'id' => $r->id,
                'fecha' => $r->created_at ? substr((string) $r->created_at, 0, 10) : null,
                'proveedor' => $r->proveedor ?: '—',
                'almacen' => $r->almacen ?: '—',
                'zona' => $r->zona,
                'cantidad' => (float) $r->quantity,
                'nota' => $r->description,
                'estado' => $r->status,
                'adjunto' => self::adjuntoDe($r),
            ])->values(),
            'pagina' => $p->currentPage(),
            'ultima' => $p->lastPage(),
            'total' => $p->total(),
        ];
    }

    public function proveedores(int $id): array
    {
        $precios = DB::table('supplier_product_prices as p')
            ->join('suppliers as s', 's.id', '=', 'p.supplier_id')
            ->where('p.inventory_item_id', $id)
            ->orderBy('s.name')
            ->get(['p.id', 's.id as proveedor_id', 's.name as proveedor', 'p.base_price', 'p.price', 'p.bulk_price', 'p.bulk_min_quantity', 'p.is_active']);

        $compras = DB::table('supplier_invoice_items as ii')
            ->join('supplier_invoices as i', 'i.id', '=', 'ii.supplier_invoice_id')
            ->join('suppliers as s', 's.id', '=', 'i.supplier_id')
            ->where('ii.inventory_item_id', $id)
            ->orderByDesc('i.date')->orderByDesc('ii.id')
            ->limit(20)
            ->get(['ii.id', 's.name as proveedor', 'i.invoice_number', 'i.date', 'ii.quantity', 'ii.store_price', 'i.status']);

        return [
            'precios' => $precios->map(fn ($r) => [
                'id' => $r->id,
                'proveedor' => $r->proveedor,
                'precio' => $r->price !== null ? (float) $r->price : null,
                'precio_base' => $r->base_price !== null ? (float) $r->base_price : null,
                'precio_mayoreo' => $r->bulk_price !== null ? (float) $r->bulk_price : null,
                'mayoreo_desde' => $r->bulk_min_quantity,
                'activo' => (bool) $r->is_active,
            ])->values(),
            'compras' => $compras->map(fn ($r) => [
                'id' => $r->id,
                'proveedor' => $r->proveedor,
                'factura' => $r->invoice_number,
                'fecha' => $r->date,
                'cantidad' => (float) $r->quantity,
                'precio' => $r->store_price !== null ? (float) $r->store_price : null,
                'estado' => $r->status,
            ])->values(),
        ];
    }

    /** Alta: solo los datos del artículo. Las existencias entran con «Registrar ingreso». */
    public function crear(array $d): InventoryItem
    {
        $item = InventoryItem::create($this->campos($d) + [
            'status_item' => ComunConstantsController::STATUS_ITEM_NEW,
            'initial_stock' => 0,
            // El máximo no se captura aquí (lo usa «Por reabastecer»): queda arriba del mínimo, como pedía el modal.
            'high_limit' => (string) max(2, (float) ($d['middle_limit'] ?? 0) + 1),
        ]);
        (new LogService())->log($item, 'Se ha creado el articulo (ficha completa)');

        return $item;
    }

    public function actualizar(InventoryItem $item, array $d): InventoryItem
    {
        $item->update($this->campos($d));
        (new LogService())->log($item, 'Se ha actualizado el articulo (ficha completa)');

        return $item;
    }

    public function subirFotos(InventoryItem $item, array $archivos): array
    {
        $subidas = new FileUploadService();
        $siguiente = (int) $this->consultaFotos($item->id)->max('order') + 1;
        // La galería de siempre lee por existencia: la foto se liga también a la primera existencia del artículo.
        $stockId = InventoryItemStock::where('inventory_item_id', $item->id)->orderBy('id')->value('id');
        foreach ($archivos as $archivo) {
            $p = $subidas->uploadImageAndReturnProperties($archivo, 'inventory_item/' . $item->id . '/document');
            InventoryItemMedia::create([
                'inventory_item_id' => $item->id,
                'inventory_item_stock_id' => $stockId,
                'url' => $p['path'],
                'name' => $p['name'],
                'type' => $p['type'],
                'size' => $p['size'],
                'order' => $siguiente++,
                'created_by' => auth()->id(),
            ]);
        }

        return $this->fotos($item->id);
    }

    /** La primera del arreglo queda como foto principal (order = 1). */
    public function ordenarFotos(int $id, array $ids): array
    {
        $propias = $this->consultaFotos($id)->pluck('id')->map(fn ($v) => (int) $v)->all();
        $n = 1;
        DB::transaction(function () use ($ids, $propias, &$n) {
            foreach ($ids as $mediaId) {
                if (in_array((int) $mediaId, $propias, true)) {
                    InventoryItemMedia::where('id', $mediaId)->update(['order' => $n++]);
                }
            }
        });

        return $this->fotos($id);
    }

    /**
     * Registrar ingreso con el servicio de entradas de siempre (InventoryService): un movimiento «Entrada»
     * aceptado por renglón y la suma a la existencia del almacén y su zona. Sin lógica nueva de stock.
     */
    public function registrarIngreso(array $d, ?UploadedFile $archivo = null): int
    {
        $adjunto = $archivo ? $this->guardarAdjunto($archivo) : null;
        $svc = new InventoryService();
        $almacenId = (int) $d['inventory_store_id'];
        [$deTipo, $deId] = ! empty($d['supplier_id'])
            ? ['App\Models\Supplier', (int) $d['supplier_id']]
            : [User::class, auth()->id()];
        $nota = trim('Ingreso del ' . $d['fecha'] . (! empty($d['nota']) ? ' · ' . $d['nota'] : ''));

        return DB::transaction(function () use ($svc, $d, $almacenId, $deTipo, $deId, $nota, $adjunto) {
            $n = 0;
            foreach ($d['renglones'] as $r) {
                $zona = ! empty($r['store_zone_id']) ? (int) $r['store_zone_id'] : null;
                $mov = $svc->addMovementInventoryItemByType((int) $r['inventory_item_id'], $r['quantity'], ComunConstantsController::INVENTORY_MOVEMENT_TYPE_ENTRADA,
                    $nota, $almacenId, InventoryStore::class, $deId, $deTipo, $zona, false, ComunConstantsController::INVENTORY_MOVEMENT_ACCEPTED);
                $svc->updateInventoryStock((int) $r['inventory_item_id'], $r['quantity'], ComunConstantsController::INVENTORY_MOVEMENT_TYPE_ENTRADA,
                    $almacenId, InventoryStore::class, $deId, $deTipo, $zona);
                if ($adjunto && $mov instanceof InventoryMovement) {
                    $mov->forceFill(self::columnasAdjunto($adjunto))->save();
                    $this->bitacoraAdjunto($mov, 'Adjuntó la factura o nota del ingreso', $adjunto);
                }
                $n++;
            }

            return $n;
        });
    }

    /**
     * #2605 — valida el tipo REAL (finfo, no la extensión ni el navegador) y el tamaño, y lo guarda en el disco
     * privado de siempre (`fotos_privadas`, fuera de public/). Las fotos se reducen a 1600 px con el servicio común
     * de fotos (#1733/#1736), que las deja en JPEG. Devuelve las columnas del adjunto.
     *
     * @return array{path: string, nombre: string, mime: string, tamano: int}
     */
    public function guardarAdjunto(UploadedFile $archivo): array
    {
        $ruta = $archivo->getRealPath();
        $finfo = $ruta ? finfo_open(FILEINFO_MIME_TYPE) : false;
        $mime = $finfo ? (string) finfo_file($finfo, $ruta) : '';
        if ($finfo) {
            finfo_close($finfo);
        }
        if (! isset(self::ADJUNTO_MIMES[$mime])) {
            throw ValidationException::withMessages(['archivo' => 'El archivo debe ser PDF, JPG o PNG.']);
        }
        if ((int) $archivo->getSize() > self::ADJUNTO_MAX_KB * 1024) {
            throw ValidationException::withMessages(['archivo' => 'El archivo pasa de 10 MB.']);
        }

        $ext = self::ADJUNTO_MIMES[$mime];
        $tmp = tempnam(sys_get_temp_dir(), 'ing');
        copy($ruta, $tmp);
        if ($mime !== 'application/pdf' && FotoComunService::procesar($tmp) !== null) {
            [$mime, $ext] = ['image/jpeg', 'jpg'];
        }

        $path = self::ADJUNTO_CARPETA . '/' . Str::uuid() . '.' . $ext;
        $disco = (new FotosPrivadasService())->disco();
        $stream = fopen($tmp, 'r');
        $disco->put($path, $stream);
        if (is_resource($stream)) {
            fclose($stream);
        }
        $tamano = (int) filesize($tmp);
        @unlink($tmp);

        $nombre = Str::limit(trim((string) $archivo->getClientOriginalName()) ?: 'archivo.' . $ext, 250, '');

        return ['path' => $path, 'nombre' => $nombre, 'mime' => $mime, 'tamano' => $tamano];
    }

    /** #2619 — liga a un movimiento de entrada un archivo ya guardado con guardarAdjunto() y lo deja en la bitácora (ingreso de proveedor). */
    public function vincularAdjunto(InventoryMovement $mov, array $adjunto): void
    {
        $mov->forceFill(self::columnasAdjunto($adjunto))->save();
        $this->bitacoraAdjunto($mov, 'Adjuntó la factura o nota del ingreso', $adjunto);
    }

    /** Cambiar el archivo de un ingreso ya registrado. El anterior se conserva en disco (solo se desvincula, q4). */
    public function cambiarAdjunto(InventoryMovement $mov, UploadedFile $archivo): array
    {
        $adjunto = $this->guardarAdjunto($archivo);
        $anterior = self::adjuntoDe($mov, true);
        $mov->forceFill(self::columnasAdjunto($adjunto))->save();
        $this->bitacoraAdjunto($mov, $anterior ? 'Cambió la factura o nota del ingreso' : 'Adjuntó la factura o nota del ingreso', $adjunto, $anterior);

        return self::adjuntoDe($mov);
    }

    /** Quitar el archivo: se desvincula del ingreso y queda en la bitácora; el archivo NO se borra del disco (q4). */
    public function quitarAdjunto(InventoryMovement $mov): void
    {
        $anterior = self::adjuntoDe($mov, true);
        if (! $anterior) {
            return;
        }
        $mov->forceFill(['adjunto_path' => null, 'adjunto_nombre' => null, 'adjunto_mime' => null, 'adjunto_tamano' => null])->save();
        $this->bitacoraAdjunto($mov, 'Quitó la factura o nota del ingreso', null, $anterior);
    }

    /** Datos del adjunto para la pantalla (sin la ruta en disco, salvo para la bitácora). */
    public static function adjuntoDe(object $r, bool $conRuta = false): ?array
    {
        if (empty($r->adjunto_path)) {
            return null;
        }

        return [
            'nombre' => $r->adjunto_nombre,
            'mime' => $r->adjunto_mime,
            'tamano' => (int) $r->adjunto_tamano,
        ] + ($conRuta ? ['path' => $r->adjunto_path] : []);
    }

    private static function columnasAdjunto(array $a): array
    {
        return ['adjunto_path' => $a['path'], 'adjunto_nombre' => $a['nombre'], 'adjunto_mime' => $a['mime'], 'adjunto_tamano' => $a['tamano']];
    }

    /** Bitácora de inventario: quién adjuntó, cambió o quitó el archivo del ingreso y cuándo (activity_log). */
    private function bitacoraAdjunto(InventoryMovement $mov, string $accion, ?array $nuevo, ?array $anterior = null): void
    {
        $a = activity('inventario')->performedOn($mov);
        if (auth()->check()) {
            $a->causedBy(auth()->user());
        }
        $a->withProperties(array_filter(['nuevo' => $nuevo, 'anterior' => $anterior]))->log($accion);
    }

    private function consultaFotos(int $id)
    {
        return InventoryItemMedia::query()->where(function ($q) use ($id) {
            $q->where('inventory_item_id', $id)
                ->orWhereIn('inventory_item_stock_id', InventoryItemStock::where('inventory_item_id', $id)->select('id'));
        });
    }

    private function campos(array $d): array
    {
        $serie = ! empty($d['serial_number_enable']);

        return [
            'name' => $d['name'],
            'inventory_item_type_id' => (int) $d['inventory_item_type_id'],
            'unidad' => ($d['unidad'] ?? 'pieza') === 'metro' ? 'metro' : 'pieza',
            'description' => $d['description'] ?? null,
            'middle_limit' => (string) ($d['middle_limit'] ?? 0),
            'serial_number_enable' => $serie,
            'serial_number' => $serie ? ($d['serial_number'] ?? null) : null,
        ];
    }

    private function fila(string $lugar, ?string $zona, float $cantidad, ?string $unidad, string $estado, bool $bajo, string $clase): array
    {
        return [
            'lugar' => $lugar,
            'zona' => $zona,
            'cantidad' => $cantidad,
            'cantidad_texto' => InventoryItem::formatearCantidad($cantidad, $unidad),
            'estado' => $estado,
            'bajo_minimo' => $bajo,
            'clase' => $clase,
        ];
    }

    private function maneja(?string $type): string
    {
        return $type === 'tool' ? 'herramienta' : 'material';
    }
}
