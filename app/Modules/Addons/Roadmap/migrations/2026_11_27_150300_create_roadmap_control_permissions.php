<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * #2199 — permisos de Control de desarrollo. Aditivo: firstOrCreate + givePermissionTo (nunca sync),
 * solo super-administrator y DESARROLLADOR; a quién más se le dan lo decide Irving.
 */
return new class extends Migration
{
    private const PERMISOS = ['roadmap.control.view', 'roadmap.control.tecnico', 'roadmap.control.inventario'];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISOS as $nombre) {
            $perm = Permission::firstOrCreate(['name' => $nombre, 'guard_name' => 'web']);

            foreach (['super-administrator', 'DESARROLLADOR'] as $roleName) {
                $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
                if ($role && ! $role->hasPermissionTo($perm)) {
                    $role->givePermissionTo($perm);
                }
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::whereIn('name', self::PERMISOS)->where('guard_name', 'web')->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
