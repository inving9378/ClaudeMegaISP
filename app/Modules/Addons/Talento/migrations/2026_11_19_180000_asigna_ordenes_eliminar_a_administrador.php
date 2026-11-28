<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Item #1860: «Eliminar orden» (talento.ordenes.eliminar, creado en #1225) también para Administrador.
 * ADITIVA: givePermissionTo, nunca sync. Si el rol o el permiso no existen no hace nada.
 * Pregunta abierta (no se adivinó): ¿qué rol es el «supervisor de órdenes»? Ver bitácora del item.
 */
return new class extends Migration
{
    private const ROLES = ['Administrador'];

    public function up(): void
    {
        $permiso = Permission::where('name', 'talento.ordenes.eliminar')->where('guard_name', 'web')->first();
        if (! $permiso) {
            return;
        }
        foreach (self::ROLES as $nombre) {
            Role::where('name', $nombre)->where('guard_name', 'web')->first()?->givePermissionTo($permiso);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $permiso = Permission::where('name', 'talento.ordenes.eliminar')->where('guard_name', 'web')->first();
        foreach (self::ROLES as $nombre) {
            if ($permiso) {
                Role::where('name', $nombre)->where('guard_name', 'web')->first()?->revokePermissionTo($permiso);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
