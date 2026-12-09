<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * #2492 — permiso `inventario.ver_costos`. Aditivo (givePermissionTo): solo super-administrator y
 * DESARROLLADOR; ningún otro rol lo recibe por defecto. down() quita solo el permiso nuevo.
 */
return new class extends Migration
{
    public function up(): void
    {
        $p = Permission::firstOrCreate(
            ['name' => 'inventario.ver_costos', 'guard_name' => 'web'],
            ['description' => 'Ver y capturar costos unitarios de inventario']
        );
        foreach (['super-administrator', 'DESARROLLADOR'] as $rol) {
            $r = Role::where('name', $rol)->where('guard_name', 'web')->first();
            if ($r && ! $r->hasPermissionTo($p)) {
                $r->givePermissionTo($p);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', 'inventario.ver_costos')->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
