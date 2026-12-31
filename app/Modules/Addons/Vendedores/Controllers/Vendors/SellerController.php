<?php

namespace App\Modules\Addons\Vendedores\Controllers\Vendors;

use App\Models\User;
use App\Models\Seller;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use App\Models\ClientMainInformation;
use App\Modules\Core\CRM\Models\CrmMainInformation;
use App\Modules\Core\CRM\Models\CrmLeadInformation;
use App\Models\Credential;
use App\Models\MediumOfSale;
use App\Models\SellerType;
use App\Models\SellerStatus;
use Illuminate\Support\Facades\DB;
use Intervention\Image\Facades\Image;
use Carbon\Carbon;
use PDF;

class SellerController extends Controller
{
    // ? ********************************************************
    // ? *************** CRUD DE LOS VENDEDORES *****************
    // ? ********************************************************

    public function showView()
    {
        return view('meganet.module.vendors.list');
    }

    /** Filtro de Estado de la lista de Vendedores → nombre en seller_status. */
    private const ESTADOS_LISTA = ['activo' => 'Activo', 'inactivo' => 'Inactivo', 'bloqueado' => 'Bloqueado'];

    /**
     * Sin `estado`, igual que siempre: solo quien tiene el rol Vendedor y tipo (lo usan también
     * Comisiones y el menú de la ficha). Con `estado` (lista de Vendedores, #1199): TODOS los
     * vendedores, también los que quedaron Inactivos al quitarles el check «Añadir rol de
     * vendedor» (ya no tienen el rol, pero sí sus prospectos, ventas y comisiones) y los que no
     * tienen tipo asignado.
     */
    public function index(Request $request)
    {
        $request->validate(['estado' => ['nullable', 'in:todos,' . implode(',', array_keys(self::ESTADOS_LISTA))]]);

        if ($request->filled('estado')) {
            $estado = self::ESTADOS_LISTA[$request->input('estado')] ?? null;
            $sellers = Seller::join('users', 'sellers.user_id', '=', 'users.id')
                ->leftJoin('seller_status', 'sellers.status_id', '=', 'seller_status.id')
                ->leftJoin('seller_types', 'sellers.type_id', '=', 'seller_types.id')
                ->when($estado, fn ($query) => $query->where('seller_status.name', $estado))
                ->select('sellers.id as seller_id', 'users.*', 'seller_status.name as status_seller', 'seller_types.name as type', 'sellers.balance')
                ->orderBy('sellers.id')
                ->get();

            return response()->json($sellers);
        }

        $sellers = Seller::whereHas('user', function ($query) {
            $query->whereHas('roles', function ($query) {
                $query->where('name', 'Vendedor');
            });
        })
            ->join('users', 'sellers.user_id', '=', 'users.id')
            ->join('seller_status', 'sellers.status_id', '=', 'seller_status.id')
            ->join('seller_types', 'sellers.type_id', '=', 'seller_types.id')
            ->select('sellers.id as seller_id', 'users.*', 'seller_status.name as status_seller', 'seller_types.name as type', 'sellers.balance')
            ->get();

        return response()->json($sellers);
    }

    public function edit($seller_id, $user_id)
    {
        $mediums_of_sales = MediumOfSale::select('name')->get();
        $user = User::find($user_id);
        $this->data['notifications'] = $this->userNotification();
        $this->includeLibraryDinamic('Seller');
        $this->data['seller_id'] = $seller_id;
        $this->data['user_id'] = $user_id;
        $this->data['sucursal_id'] = $user->sucursal_id;
        $this->data['is_counter'] = $user->isCounter();
        $this->data['mediums_of_sales'] = $mediums_of_sales;

        // #9990601 — QUIÉN se está viendo y en qué estado. Antes la pantalla entraba directo a las
        // pestañas: no decía el nombre del vendedor ni si estaba inactivo, así que abrir por error
        // el panel de otro vendedor (o de uno dado de baja) se veía EXACTAMENTE igual que un fallo
        // de carga. Caso real del 2026-09-08: se abrió `/vendedores/48/seguimiento-vendedor/4758`
        // —GUADALUPE PADILLA, inactiva, 0 prospectos— creyendo que era GUADALUPE HERNÁNDEZ (#9,
        // 274 prospectos), y las tablas vacías se leyeron como que el módulo estaba roto.
        $this->data['seller_nombre'] = trim(implode(' ', array_filter([
            $user->name, $user->father_last_name, $user->mother_last_name,
        ])));
        // #1199: también cuenta el estado como vendedor (Inactivo al quitarle el check, Bloqueado…):
        // su ficha se sigue consultando con sus prospectos, ventas y comisiones.
        $estadoVendedor = SellerStatus::where('id', Seller::where('id', $seller_id)->value('status_id'))->value('name');
        $this->data['seller_activo'] = ($user->estado ?? null) === 'activo' && in_array($estadoVendedor, [null, 'Activo'], true);
        $this->data['seller_estado'] = ($user->estado ?? null) !== 'activo'
            ? ($user->estado ?? 'desconocido')
            : mb_strtolower($estadoVendedor ?? 'activo');

        // #4380: últimos 20 cambios de estatus/tipo (activity_log, log 'vendedor'), solo lectura.
        $this->data['historial_vendedor'] = $this->historialVendedor((int) $seller_id);

        return view('meganet.module.vendors.menu', $this->data);
    }

    /** Últimos 20 cambios de estatus/tipo del vendedor: usuario, fecha y anterior → nuevo. */
    private function historialVendedor(int $sellerId): array
    {
        $estados = SellerStatus::pluck('name', 'id');
        $tipos = SellerType::pluck('name', 'id');

        return \Spatie\Activitylog\Models\Activity::with('causer:id,name,father_last_name')
            ->where('log_name', 'vendedor')
            ->where('subject_type', (new Seller)->getMorphClass())
            ->where('subject_id', $sellerId)
            ->latest('id')
            ->limit(20)
            ->get()
            ->flatMap(function ($act) use ($estados, $tipos) {
                $nuevo = $act->properties['attributes'] ?? [];
                $viejo = $act->properties['old'] ?? [];
                $filas = [];
                foreach (['status_id' => ['Estatus', $estados], 'type_id' => ['Tipo', $tipos]] as $campo => [$etiqueta, $mapa]) {
                    if (!array_key_exists($campo, $nuevo)) {
                        continue;
                    }
                    $filas[] = [
                        'fecha' => optional($act->created_at)->format('d/m/Y H:i'),
                        'usuario' => trim(($act->causer->name ?? '') . ' ' . ($act->causer->father_last_name ?? '')) ?: '—',
                        'campo' => $etiqueta,
                        'anterior' => $mapa[$viejo[$campo] ?? null] ?? '—',
                        'nuevo' => $mapa[$nuevo[$campo]] ?? '—',
                    ];
                }
                return $filas;
            })
            ->take(20)
            ->values()
            ->all();
    }

    public function showPanel()
    {
        $user = auth()->user();
        $this->data['notifications'] = $this->userNotification();
        $this->includeLibraryDinamic('Seller');

        if ($user->hasRole('Vendedor')) {
            $seller = Seller::where('user_id', $user->id)->first();

            if ($seller) {
                $seller_id = $seller->id;
                $user_id = $user->id;
                $this->data['seller_id'] = $seller_id;
                $this->data['user_id'] = $user_id;
                $this->data['sucursal_id'] = $user->sucursal_id;
                $this->data['is_counter'] = $user->isCounter();
                return view('meganet.module.vendors.panel', $this->data);
            }
        }

        $error = 'No hay nada que mostrar, este usuario no tiene rol de vendedor';
        return view('meganet.module.vendors.panel', compact('error'));
    }

    public function getTypesSeller()
    {
        $types = SellerType::all();
        return response()->json($types);
    }

    public function getStatusSeller()
    {
        $status = SellerStatus::all();
        return response()->json($status);
    }

    public function getDataById($id)
    {
        $seller = Seller::join('users', 'sellers.user_id', '=', 'users.id')
            ->select('sellers.id as seller_id', 'sellers.type_id', 'sellers.status_id', 'users.*')
            ->find($id);

        return response()->json($seller);
    }

    public function update($id, Request $request)
    {
        $this->validate($request, [
            'status_id' => 'required',
            'type_id' => 'required',
        ]);

        $seller = Seller::find($id);

        $seller->status_id = $request->status_id;
        $seller->type_id = $request->type_id;

        $seller->save();

        return response()->json(['status' => 200, 'message' => 'Vendedor actualizado correctamente']);
    }

    public function pdf($id)
    {
        $seller = Seller::join('users', 'sellers.user_id', '=', 'users.id')
            ->select('sellers.id as seller_id', 'sellers.type_id', 'sellers.status_id', 'users.*')
            ->find($id);

        $front_image_name = Credential::where('type', 'frontal')->select('name')->first();
        $back_image_name = Credential::where('type', 'reverso')->select('name')->first();
        $logo_image_name = Credential::where('type', 'logo')->select('name')->first();
        //$seller = Seller::find($id);
        $pdf = PDF::loadView('meganet.module.vendors.pdf', compact('seller', 'front_image_name', 'back_image_name', 'logo_image_name'));
        return $pdf->stream();
        //return $pdf->download('credencial.pdf');
    }

    public function show()
    {
        return view('livewire.vendors.menu-details');
    }
}
