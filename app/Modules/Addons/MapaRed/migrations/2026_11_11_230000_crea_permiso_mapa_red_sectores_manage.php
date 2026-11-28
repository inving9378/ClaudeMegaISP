<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Item #1336 — permiso para crear, editar, borrar e importar sectores inalámbricos del Mapa de Red.
 * Hasta ahora esas rutas solo pedían mapa_red_view. Aditivo e idempotente (firstOrCreate +
 * givePermissionTo, nunca sync*). Se asigna SOLO a los dos roles admin: ninguna pantalla guarda
 * sectores hoy, así que nadie más lo necesita; si un rol lo requiere, se asigna desde la UI de roles.
 */
return new class extends Migration
{
    public function up(): void
    {
        $perm = Permission::firstOrCreate(['name' => 'mapa_red_sectores_manage', 'guard_name' => 'web']);

        foreach (['super-administrator', 'DESARROLLADOR'] as $roleName) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
            if ($role && ! $role->hasPermissionTo($perm)) {
                $role->givePermissionTo($perm);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Forward-only: puede estar asignado a roles.
    }
};
