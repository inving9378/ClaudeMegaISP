<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Permiso de la pantalla «Rendimiento de Mostrador» (21-dic-2026): llamadas, pagos cobrados y calificación de cada
 * persona. Solo super-administrator y DESARROLLADOR; a quien supervisa Mostrador se le da en Roles y permisos.
 * Aditiva, nunca sync.
 */
return new class extends Migration
{
    private const PERMISO = 'talento.mostrador.view';

    private const ROLES = ['super-administrator', 'DESARROLLADOR'];

    public function up(): void
    {
        $perm = Permission::firstOrCreate(['name' => self::PERMISO, 'guard_name' => 'web']);
        Role::whereIn('name', self::ROLES)->get()->each(fn ($r) => $r->givePermissionTo($perm));
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', self::PERMISO)->where('guard_name', 'web')->first()?->delete();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
