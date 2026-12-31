<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * #3095 — permiso para generar órdenes de Talento desde elementos del mapa.
 * Aditiva: firstOrCreate + givePermissionTo a super-administrator y DESARROLLADOR; nunca sync. Los demás roles lo
 * reciben desde el editor de roles cuando se decida.
 */
return new class extends Migration
{
    public function up(): void
    {
        $permiso = Permission::firstOrCreate(['name' => 'mapared_generar_orden', 'guard_name' => 'web']);
        foreach (['super-administrator', 'DESARROLLADOR'] as $rol) {
            Role::where('name', $rol)->where('guard_name', 'web')->first()?->givePermissionTo($permiso);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', 'mapared_generar_orden')->where('guard_name', 'web')->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
