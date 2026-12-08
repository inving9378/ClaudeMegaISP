<?php

namespace App\Modules\Core\Usuarios\Controllers;

use App\Http\Controllers\Controller;
use App\Http\HelpersModule\module\administration\rol\RolDatatableHelper;
use App\Http\HelpersModule\module\administration\rol\RolModelHelper;
use App\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Models\Role;


class RolController extends Controller
{
    private $helper, $model_helper;
    public function __construct(RolModelHelper $model_helper, RolDatatableHelper $helper)
    {
        $this->data['url'] = 'meganet.module.administration.rol';
        $this->model_helper = $model_helper;
        $this->data['fields'] = $this->model_helper::FIELDS;
        $this->data['columns'] = ['data' => $this->model_helper::DATATABLE_FIELDS];
        $this->data['module'] = 'Role';
        $this->helper = $helper;
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $this->data['notifications'] = $this->userNotification();
        $this->includeLibraryDinamic('Role');
        return view($this->data['url'] . '.listar',$this->data);
    }

    /**
     * 7-dic-2026: la lista trae cuántos permisos y usuarios tiene cada rol, y si el sistema lo usa por su nombre
     * (esos no se renombran ni se borran desde la pantalla).
     */
    public function get()
    {
        $roles = Role::withCount(['permissions', 'users'])->orderBy('name')->get();

        return response()->json($roles->map(fn (Role $role) => $role->toArray() + [
            'del_sistema' => in_array($role->name, self::ROLES_DEL_SISTEMA, true),
        ])->values());
    }

    public function store(Request $request)
    {
        $this->validate($request, [
            'name' => 'required|string|max:255|unique:roles,name',
            'descripcion' => 'nullable|string|max:500',
        ], [
            'name.required' => 'Escribe el nombre del rol.',
            'name.unique' => 'Ya existe un rol con ese nombre.',
            'descripcion.max' => 'La descripción admite hasta 500 letras.',
        ]);

        // 8-dic-2026: «Para qué es» (opcional) y el id, para que la pantalla abra los permisos del rol nuevo.
        $role = Role::create(['name' => $request->input('name')] + $this->descripcion($request));

        return response()->json(['status' => 200, 'message' => 'Rol creado correctamente', 'id' => $role->id]);
    }


    public function table(Request $request)
    {
        return $this->helper->fetch_datatable_data($request);
    }

    public function edit($id)
    {
        $role = Role::find($id);
        return response()->json($role);
    }

    public function updateRole(Request $request, $id)
    {
        $role = Role::find($id);
        if (!$role) {
            abort(404, 'Rol no encontrado');
        }

        $request->validate([
            'name' => 'required|string|max:255|unique:roles,name,' . $role->id,
            'descripcion' => 'nullable|string|max:500',
        ], [
            'name.required' => 'Escribe el nombre del rol.',
            'name.unique' => 'Ya existe un rol con ese nombre.',
            'descripcion.max' => 'La descripción admite hasta 500 letras.',
        ]);

        // 7-dic-2026: el sistema busca estos roles por su nombre; renombrarlo le quitaría funciones a sus usuarios.
        if ($role->name !== $request->input('name') && in_array($role->name, self::ROLES_DEL_SISTEMA, true)) {
            abort(422, 'El sistema usa el rol «' . $role->name . '» por su nombre y no se puede renombrar. Crea un rol nuevo si necesitas otro nombre.');
        }

        $role->name = $request->input('name');
        // 8-dic-2026: la descripción sí se edita en los roles del sistema (solo el nombre queda fijo).
        $role->fill($this->descripcion($request));
        $role->save();

        return response()->json(['status' => 200, 'message' => 'Rol actualizado correctamente']);
    }


    public function update(Request $request, $rol){
        $this->validateFieldByRulesInTableFiledModules($this->data['module'],$request);
        $role = Role::find($rol);
        foreach ($request->all() as $key => $val){
            $val == true ? $role->givePermissionTo($key) : $role->revokePermissionTo($key);
        }
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
        return true;
    }

    /* public function store(Request $request){
        $this->validateFieldByRulesInTableFiledModules($this->data['module'],$request);
        return Role::create($request->all());
    } */

    /**
     * Roles estructurales que jamás se pueden eliminar (lockout / rotura de módulos que
     * dependen de ellos, ej. portal cliente sobre el rol "client"). Ver Hoja de Ruta #220.
     */
    private const PROTECTED_ROLES = ['super-administrator', 'DESARROLLADOR', 'ADMINISTRADOR_COMPLETO', 'client'];

    /**
     * 7-dic-2026: roles que el código busca por su nombre (permisos de pantallas, listas de técnicos, Mostrador,
     * Solo lectura, portal cliente…). Renombrarlos o borrarlos rompe esas funciones sin avisar, así que la pantalla
     * no lo permite. Sus permisos sí se editan. Un rol creado desde la pantalla no está aquí.
     */
    private const ROLES_DEL_SISTEMA = [
        'super-administrator', 'Super Administrador', 'DESARROLLADOR', 'ADMINISTRADOR_COMPLETO', 'Administrador',
        'client', 'Mostrador', 'SUPERVISOR_MOSTRADOR', 'Almacen', 'Solo lectura', 'Supervisor de área',
        'TECNICO', 'TECNICO_INSTALADOR', 'TECNICO_PLANTA', 'Vendedor',
    ];

    /** «Para qué es» del rol, solo si la pantalla la mandó (vacía = sin descripción). */
    private function descripcion(Request $request): array
    {
        if (!$request->has('descripcion')) {
            return [];
        }
        $texto = trim((string) $request->input('descripcion'));

        return ['descripcion' => $texto === '' ? null : $texto];
    }

    public function destroy($id)
    {
        $role = Role::find($id);

        if (!$role) {
            abort(404, 'Rol no encontrado');
        }

        if (in_array($role->name, self::PROTECTED_ROLES, true) || in_array($role->name, self::ROLES_DEL_SISTEMA, true)) {
            abort(422, 'El sistema usa el rol «' . $role->name . '» y no se puede eliminar.');
        }

        if (\App\Models\User::role($role->name)->exists()) {
            abort(422, 'El rol tiene usuarios asignados y no se puede eliminar. Cámbialos de rol primero.');
        }

        $permissions = $role->permissions;

        $role->revokePermissionTo($permissions);

        $role->delete();

        return response()->json(['status' => 200, 'message' => 'Rol eliminado correctamente']);
    }
}
