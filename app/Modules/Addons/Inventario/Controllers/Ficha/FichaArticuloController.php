<?php

namespace App\Modules\Addons\Inventario\Controllers\Ficha;

use App\Http\Controllers\Controller;
use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\InventoryStore;
use App\Modules\Addons\Inventario\Services\FichaArticuloService as Svc;
use App\Services\Fotos\FotosPrivadasService;
use App\Http\Controllers\Utils\ComunConstantsController;
use Illuminate\Http\Request;

/**
 * Ficha de artículo en pantalla completa (#2518). Apagada por defecto: clave
 * `inventario.ficha_articulo_completa` (INVENTARIO_FICHA_ARTICULO_COMPLETA); apagada, todo responde 404 y
 * Artículos sigue con el modal de siempre. Reutiliza los permisos existentes de artículos (sin permiso nuevo):
 * ver = inventory_item_view_inventory_item, crear = …_add_…, editar/fotos/ingreso = …_edit_….
 */
class FichaArticuloController extends Controller
{
    /** #2605 — tamaño y presencia aquí; el tipo REAL (finfo) lo revisa el servicio. */
    private const REGLA_ARCHIVO = 'nullable|file|max:' . Svc::ADJUNTO_MAX_KB;

    private const MENSAJES_ARCHIVO = [
        'archivo.max' => 'El archivo pasa de 10 MB.',
        'archivo.file' => 'No se pudo leer el archivo.',
        'archivo.uploaded' => 'El archivo no se pudo subir (¿pasa de 10 MB?).',
    ];

    public function __construct(private Svc $svc)
    {
        $this->middleware(function ($request, $next) {
            abort_unless(Svc::habilitada(), 404, 'Ficha de artículo no habilitada.');

            return $next($request);
        });
    }

    public function nuevo()
    {
        $this->permiso('inventory_item_add_inventory_item');
        InventoryStore::exigirAltaArticulos(auth()->user()); // #3372

        return view('addon-inventario::ficha-articulo', ['articuloId' => 0]);
    }

    public function ver(int $id)
    {
        $this->permiso('inventory_item_view_inventory_item');
        abort_unless(InventoryItem::whereKey($id)->exists(), 404);

        return view('addon-inventario::ficha-articulo', ['articuloId' => $id]);
    }

    public function opciones()
    {
        $this->permiso('inventory_item_view_inventory_item');

        return response()->json($this->svc->opciones() + [
            'puede_editar' => $this->puede('inventory_item_edit_inventory_item'),
            'puede_crear' => $this->puede('inventory_item_add_inventory_item') && InventoryStore::puedeDarDeAltaArticulos(auth()->user()),
            // #2540: con la clave apagada la pestaña «Características» queda como en E3.
            'caracteristicas' => \App\Modules\Addons\Inventario\Services\CaracteristicasArticuloService::habilitada(),
        ]);
    }

    public function zonas(int $almacenId)
    {
        $this->permiso('inventory_item_view_inventory_item');

        return response()->json($this->svc->zonas($almacenId));
    }

    public function general(int $id)
    {
        $this->permiso('inventory_item_view_inventory_item');
        $d = $this->svc->general($id);
        abort_unless($d, 404);

        return response()->json($d);
    }

    public function fotos(int $id)
    {
        $this->permiso('inventory_item_view_inventory_item');

        return response()->json($this->svc->fotos($id));
    }

    public function existencias(int $id)
    {
        $this->permiso('inventory_item_view_inventory_item');

        return response()->json($this->svc->existencias($id));
    }

    public function ingresos(Request $request, int $id)
    {
        $this->permiso('inventory_item_view_inventory_item');

        return response()->json($this->svc->ingresos($id, (int) $request->query('page', 1)));
    }

    public function proveedores(int $id)
    {
        $this->permiso('inventory_item_view_inventory_item');

        return response()->json($this->svc->proveedores($id));
    }

    public function crear(Request $request)
    {
        $this->permiso('inventory_item_add_inventory_item');
        InventoryStore::exigirAltaArticulos(auth()->user()); // #3372
        $item = $this->svc->crear($this->validar($request));

        return response()->json(['success' => true, 'message' => 'Artículo guardado.', 'id' => $item->id]);
    }

    public function actualizar(Request $request, int $id)
    {
        $this->permiso('inventory_item_edit_inventory_item');
        $item = InventoryItem::findOrFail($id);
        $this->svc->actualizar($item, $this->validar($request));

        return response()->json(['success' => true, 'message' => 'Artículo guardado.', 'id' => $item->id]);
    }

    public function subirFotos(Request $request, int $id)
    {
        $this->permiso('inventory_item_edit_inventory_item');
        $request->validate([
            'files' => 'required|array|min:1|max:10',
            'files.*' => 'required|image|mimes:jpeg,jpg,png,gif,webp|max:5120',
        ], ['files.*.image' => 'Solo se aceptan imágenes.', 'files.*.max' => 'Cada foto puede pesar hasta 5 MB.']);

        return response()->json($this->svc->subirFotos(InventoryItem::findOrFail($id), $request->file('files')));
    }

    public function ordenarFotos(Request $request, int $id)
    {
        $this->permiso('inventory_item_edit_inventory_item');
        $d = $request->validate(['ids' => 'required|array', 'ids.*' => 'integer']);

        return response()->json($this->svc->ordenarFotos($id, $d['ids']));
    }

    public function registrarIngreso(Request $request)
    {
        $this->permiso('inventory_item_edit_inventory_item');
        // #2605: con archivo el formulario llega como multipart y los renglones como JSON.
        if (is_string($request->input('renglones'))) {
            $request->merge(['renglones' => json_decode($request->input('renglones'), true) ?: []]);
        }
        $d = $request->validate([
            'archivo' => self::REGLA_ARCHIVO,
            'inventory_store_id' => 'required|integer|exists:inventory_stores,id',
            'supplier_id' => 'nullable|integer|exists:suppliers,id',
            'fecha' => 'required|date',
            'nota' => 'nullable|string|max:255',
            'renglones' => 'required|array|min:1',
            'renglones.*.inventory_item_id' => 'required|integer|exists:inventory_items,id',
            'renglones.*.store_zone_id' => 'nullable|integer|exists:store_zones,id',
            'renglones.*.quantity' => 'required|integer|min:1',
        ], [
            'inventory_store_id.required' => 'Elige el almacén.',
            'renglones.required' => 'Agrega al menos un artículo.',
            'renglones.*.quantity.min' => 'La cantidad debe ser 1 o más.',
            'renglones.*.quantity.integer' => 'Las existencias no admiten decimales.',
        ] + self::MENSAJES_ARCHIVO);
        // #2375: entrar al almacén exige nivel operador (solo si el candado por nivel está encendido).
        InventoryStore::exigirNivel(auth()->user(), InventoryStore::class, $d['inventory_store_id'], 'operador');
        $n = $this->svc->registrarIngreso($d, $request->file('archivo'));

        return response()->json(['success' => true, 'message' => "Ingreso registrado ({$n} renglón" . ($n === 1 ? '' : 'es') . ').']);
    }

    /** #2605 — abre la factura o nota del ingreso desde el disco privado, con permiso de ver artículos. */
    public function descargarAdjunto(int $movId)
    {
        $this->permiso('inventory_item_view_inventory_item');
        $mov = $this->ingreso($movId);
        abort_unless($mov->adjunto_path, 404, 'Este ingreso no tiene archivo.');
        $nombre = str_replace(['"', '\\', '/', "\r", "\n"], '', (string) $mov->adjunto_nombre) ?: 'archivo';
        $ascii = preg_replace('/[^A-Za-z0-9._ -]/', '_', \Illuminate\Support\Str::ascii($nombre)) ?: 'archivo';
        $resp = (new FotosPrivadasService())->responder('inventario.ingreso', $mov->adjunto_path, FotosPrivadasService::DISCO, ['movimiento_id' => $mov->id]);
        $resp->headers->set('Content-Type', (string) $mov->adjunto_mime);
        $resp->headers->set('Content-Disposition', \Symfony\Component\HttpFoundation\HeaderUtils::makeDisposition('inline', $nombre, $ascii));
        $resp->headers->set('X-Content-Type-Options', 'nosniff');

        return $resp;
    }

    public function cambiarAdjunto(Request $request, int $movId)
    {
        $this->permiso('inventory_item_edit_inventory_item');
        $request->validate(['archivo' => 'required|' . self::REGLA_ARCHIVO], ['archivo.required' => 'Elige un archivo.'] + self::MENSAJES_ARCHIVO);

        return response()->json(['success' => true, 'adjunto' => $this->svc->cambiarAdjunto($this->ingreso($movId), $request->file('archivo'))]);
    }

    public function quitarAdjunto(int $movId)
    {
        $this->permiso('inventory_item_edit_inventory_item');
        $this->svc->quitarAdjunto($this->ingreso($movId));

        return response()->json(['success' => true, 'message' => 'Archivo quitado del ingreso.']);
    }

    private function ingreso(int $movId): InventoryMovement
    {
        $mov = InventoryMovement::query()->whereKey($movId)
            ->where('type', ComunConstantsController::INVENTORY_MOVEMENT_TYPE_ENTRADA)
            ->where('movementable_to_type', InventoryStore::class)
            ->first();
        abort_unless($mov, 404, 'Ingreso no encontrado.');

        return $mov;
    }

    private function validar(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:255',
            'inventory_item_type_id' => 'required|integer|exists:inventory_item_types,id',
            'unidad' => 'nullable|in:pieza,metro',
            'description' => 'nullable|string',
            'middle_limit' => 'required|numeric|min:0',
            'serial_number_enable' => 'nullable|boolean',
            'serial_number' => 'nullable|required_if:serial_number_enable,true,1|string|max:255',
        ], [
            'name.required' => 'El nombre es obligatorio.',
            'inventory_item_type_id.required' => 'Elige el tipo de artículo.',
            'middle_limit.required' => 'Indica el mínimo antes de avisar.',
            'serial_number.required_if' => 'Escribe el número de serie o desactívalo.',
        ]);
    }

    private function puede(string $permiso): bool
    {
        $u = auth()->user();

        return (bool) ($u && ($u->isAdmin() || $u->isDevelopment() || $u->isSuperAdmin() || $u->can($permiso)));
    }

    private function permiso(string $permiso): void
    {
        abort_unless($this->puede($permiso), 403, 'No tienes permiso para esta acción.');
    }
}
