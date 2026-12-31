<?php

namespace App\Modules\Addons\Inventario\Controllers\InventoryStore;


use App\Http\Controllers\Controller;
use App\Http\HelpersModule\module\inventory\inventorystore\InventoryStoreDatatableHelper;
use App\Http\Requests\module\inventory\inventory_store\InventoryStoreCreateRequest;
use App\Models\InventoryStore;
use App\Models\InventoryStoreMember;
use App\Modules\Core\Security\Scopes\OwnScopeFilter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class InventoryStoreController extends Controller
{
    protected $helper;
    protected $crudValidationRequest;
    public function __construct(InventoryStoreDatatableHelper $helper)
    {
        $this->crudValidationRequest = new InventoryStoreCreateRequest();
        $this->helper = $helper;

        $this->data['model'] = 'App\Models\InventoryStore';
        $this->data['url'] = 'meganet.module.inventory.inventory_store';
        $this->data['module'] = 'InventoryStore';

        $this->includeLibraryDinamic(Str::after($this->data['model'], "App\\Models\\"));
    }

    public function index()
    {
        $this->data['notifications'] = $this->userNotification();
        return view($this->data['url'] . '.listar', $this->data);
    }

    public function store(Request $request)
    {
        $this->validate($request, $this->crudValidationRequest->storeRules(), $this->crudValidationRequest->storeMessageRules());
        try {
            $this->validateFieldByRulesInTableFiledModules($this->data['module'], $request);
            $input = defined($this->data['model'] . '::MULTIPLE_RELATIONS') ?
                $request->except(collect($this->data['model']::MULTIPLE_RELATIONS)->keys()->toArray()) :
                $request->all();

            $model = $this->data['model']::create($input);
            $this->sincronizarResponsable($model);
            $this->saveRelationMultipleIfExist($this->data['model'], $model, $request);

            return response()->json([
                'success' => true,
                'message' => 'Los datos se ha guardado con éxito.',
                'model' => $model
            ], 200);
        } catch (\Exception $e) {
            Log::info($e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Ocurrió un error al procesar la solicitud',
            ], 500);
        }
    }

    public function update(Request $request, $id)
    {
        $this->validate($request, $this->crudValidationRequest->updateRules(), $this->crudValidationRequest->updateMessageRules());
        try {
            $this->validateFieldByRulesInTableFiledModules($this->data['module'], $request);
            $model = $this->data['model']::find($id);
            $input = defined($this->data['model'] . '::MULTIPLE_RELATIONS') ?
                $request->except(collect($this->data['model']::MULTIPLE_RELATIONS)->keys()->toArray()) :
                $request->all();
            $this->saveRelationMultipleIfExist($this->data['model'], $model, $request, 'sync');
            $model->update($input);
            $this->sincronizarResponsable($model);
            return response()->json([
                'success' => true,
                'message' => 'Los datos se ha actualizado con éxito.',
                'model' => $model
            ], 200);
        } catch (\Exception $e) {
            Log::info($e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Ocurrió un error al procesar la solicitud',
            ], 500);
        }
    }

    public function destroy($id)
    {
        return  $this->data['model']::findOrFail($id)->delete();
    }

    public function table(Request $request)
    {
        return $this->helper->fetch_datatable_data($request);
    }

    public function myStore($id)
    {
        $store = $this->data['model']::find($id);
        if (!$store) {
            return view('meganet.pages.404');
        }
        // #2374: responsable, miembro o permiso general «Ver todos los almacenes»; el rol Administrador ya no entra por defecto.
        if ($store->puedeEntrar(auth()->user())) {
            $this->data['notifications'] = $this->userNotification();
            $this->data['id'] = $id;
            return view($this->data['url'] . '.my_store', $this->data);
        } else {
            return view('meganet.pages.403');
        }
    }

    public function getById($id)
    {
        try {
            $store = $this->data['model']::find($id);
            if (!$store) {
                return response()->json([
                    'success' => false,
                    'message' => 'No se encontro el almacen',
                ], 404);
            }
            return response()->json([
                'success' => true,
                'message' => 'Los datos se ha obtenido con éxito.',
                'model' => $store
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Ocurrió un error al procesar la solicitud',
            ], 500);
        }
    }

    public function getAll()
    {
        $user = auth()->user();

        return InventoryStore::puedeVerTodos($user)
            ? $this->data['model']::all()
            : InventoryStore::accesiblesPara($user)->get();
    }

    /**
     * Item #865 (Fase B) — le dice al frontend si el Global Scope de alcance
     * propio está activo para el usuario actual y si eso lo deja sin
     * almacenes (requisitos c/d: mensaje explícito + ocultar "Crear
     * almacén"). `own_count` usa el modelo con el Global Scope aplicado tal
     * cual (misma query que verá el listado real).
     */
    public function scopeStatus()
    {
        $user = auth()->user();
        $scopeActive = OwnScopeFilter::isActiveFor($user, 'inventory_store_view_inventory_store');

        return response()->json([
            'scope_active' => $scopeActive,
            'has_own_stores' => $scopeActive ? InventoryStore::count() > 0 : true,
            'solo_miembro' => ! InventoryStore::puedeVerTodos($user),
        ]);
    }

    /** El user_id legacy del almacén siempre es responsable en la tabla de miembros (#2374). */
    private function sincronizarResponsable(InventoryStore $store): void
    {
        if ($store->user_id) {
            InventoryStoreMember::updateOrCreate(
                ['inventory_store_id' => $store->id, 'user_id' => $store->user_id],
                ['level' => 'responsable']
            );
        }
    }

    /** Nivel efectivo de quien consulta en este almacén (#2375); la pantalla muestra u oculta botones con él. */
    public function miNivel($id)
    {
        $store = InventoryStore::findOrFail($id);

        // #3372: el alta de artículos no depende de este almacén, sino de ser responsable en alguno.
        return response()->json($store->nivelParaPantalla(auth()->user())
            + ['alta_articulos' => InventoryStore::puedeDarDeAltaArticulos(auth()->user())]);
    }

    /** Personas con acceso al almacén (#2374). Lo ve quien puede entrar; lo administra solo un responsable. */
    public function members($id)
    {
        $store = InventoryStore::findOrFail($id);
        abort_unless($store->puedeEntrar(auth()->user()), 403);

        $miembros = $store->members()->with('user:id,name')->get()->map(fn ($m) => [
            'user_id' => $m->user_id, 'name' => $m->user->name ?? '', 'level' => $m->level,
        ]);

        return response()->json([
            'members' => $miembros,
            'puede_administrar' => $store->puedeAdministrarMiembros(auth()->user()),
            'niveles' => InventoryStoreMember::NIVELES,
        ]);
    }

    public function saveMember(Request $request, $id)
    {
        $store = InventoryStore::findOrFail($id);
        abort_unless($store->puedeAdministrarMiembros(auth()->user()), 403);
        $data = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'level' => 'required|in:' . implode(',', InventoryStoreMember::NIVELES),
        ]);
        if ($this->quedariaSinResponsable($store, (int) $data['user_id'], $data['level'])) {
            return response()->json(['success' => false, 'message' => 'El almacén debe conservar al menos un responsable.'], 422);
        }
        InventoryStoreMember::updateOrCreate(
            ['inventory_store_id' => $store->id, 'user_id' => $data['user_id']],
            ['level' => $data['level']]
        );

        return response()->json(['success' => true, 'message' => 'Acceso guardado.']);
    }

    public function removeMember($id, $userId)
    {
        $store = InventoryStore::findOrFail($id);
        abort_unless($store->puedeAdministrarMiembros(auth()->user()), 403);
        if ($this->quedariaSinResponsable($store, (int) $userId, null)) {
            return response()->json(['success' => false, 'message' => 'El almacén debe conservar al menos un responsable.'], 422);
        }
        $store->members()->where('user_id', $userId)->delete();

        return response()->json(['success' => true, 'message' => 'Acceso quitado.']);
    }

    /** ¿Cambiar a este usuario (a $nivel, o quitarlo si null) dejaría el almacén sin responsables en la tabla? */
    private function quedariaSinResponsable(InventoryStore $store, int $userId, ?string $nivel): bool
    {
        if ($nivel === 'responsable') {
            return false;
        }
        $otros = $store->members()->where('level', 'responsable')->where('user_id', '!=', $userId)->count();

        return $otros === 0 && $store->members()->where('user_id', $userId)->where('level', 'responsable')->exists();
    }

    /** Usuarios que se pueden agregar como miembros. */
    public function candidates(Request $request, $id)
    {
        $store = InventoryStore::findOrFail($id);
        abort_unless($store->puedeAdministrarMiembros(auth()->user()), 403);
        $q = \App\Models\User::query()->select('id', 'name')->orderBy('name')->limit(30);
        if ($request->filled('q')) {
            $q->where('name', 'like', '%' . $request->input('q') . '%');
        }

        return $q->get();
    }
}
