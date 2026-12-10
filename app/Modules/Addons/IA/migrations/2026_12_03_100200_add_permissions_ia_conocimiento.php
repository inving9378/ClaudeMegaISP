<?php

use App\Http\Controllers\Utils\ComunConstantsController;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Exceptions\PermissionAlreadyExists;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration {
    // Base de conocimiento, IAs hijas e historial de chats (2026-12-03). Solo super-administrator
    // y DESARROLLADOR: el historial trae datos de clientes y lo que cada empleado habló con JARVIS,
    // y las hijas deciden qué proveedor usa cada sección. A otros roles se dan a mano.
    private array $permissions = [
        'ia_view_conocimiento',
        'ia_manage_conocimiento',
        'ia_manage_hijas',
        'ia_view_chats_ias',
    ];

    public function up(): void
    {
        $role = Role::where('name', ComunConstantsController::SUPER_ADMIN_ROLE)->first();
        $role2 = Role::where('name', ComunConstantsController::DEVELOPER_ROLE)->first();
        $users = $role ? User::role($role->name)->get() : collect();
        $users2 = $role2 ? User::role($role2->name)->get() : collect();

        foreach ($this->permissions as $permissionName) {
            $permission = Permission::where('name', $permissionName)
                ->where('guard_name', 'web')
                ->first();

            if (!$permission) {
                try {
                    $permission = Permission::create([
                        'name' => $permissionName,
                        'guard_name' => 'web',
                    ]);
                } catch (PermissionAlreadyExists $e) {
                    $permission = Permission::where('name', $permissionName)
                        ->where('guard_name', 'web')
                        ->first();
                }
            }

            if ($role) {
                $role->givePermissionTo($permission);
            }
            if ($role2) {
                $role2->givePermissionTo($permission);
            }
            foreach ($users as $user) {
                $user->givePermissionTo($permission);
            }
            foreach ($users2 as $user) {
                $user->givePermissionTo($permission);
            }
        }
    }

    public function down(): void
    {
        foreach ($this->permissions as $permissionName) {
            $permission = Permission::where('name', $permissionName)
                ->where('guard_name', 'web')
                ->first();
            if ($permission) {
                $permission->delete();
            }
        }
    }
};
