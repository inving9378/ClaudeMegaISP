<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** #1713 (R4/F3): permiso para autorizar el cierre de una orden con alertas en rojo. Aditivo (givePermissionTo, nunca sync). */
return new class extends Migration
{
    private const PERMISO = 'talento.evidencia_cierre.autorizar';
    private const ROLES = ['super-administrator', 'DESARROLLADOR', 'SUPERVISOR_MOSTRADOR', 'Administrador'];

    public function up(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
        Permission::firstOrCreate(['name' => self::PERMISO, 'guard_name' => 'web']);
        foreach (self::ROLES as $r) {
            if ($role = Role::where('name', $r)->first()) {
                $role->givePermissionTo(self::PERMISO);
            }
        }
    }

    public function down(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
        Permission::where('name', self::PERMISO)->delete();
    }
};
