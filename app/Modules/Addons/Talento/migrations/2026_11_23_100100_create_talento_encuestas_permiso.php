<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Permiso de la pantalla «Encuestas de atención» (23-nov-2026): ver las encuestas de Mostrador y capturar las
 * que se hacen por llamada. Solo super-administrator y DESARROLLADOR; a quien hace las llamadas se le da por su
 * rol en Roles y permisos. Aditiva, nunca sync.
 */
return new class extends Migration
{
    private const PERMISO = 'talento.encuestas.manage';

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
