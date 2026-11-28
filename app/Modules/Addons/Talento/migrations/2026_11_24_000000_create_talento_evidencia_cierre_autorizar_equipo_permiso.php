<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** #1918 (S4.4): permiso para que el supervisor directo del técnico autorice cierres en rojo. Aditivo (givePermissionTo, nunca sync). */
return new class extends Migration
{
    private const PERMISO = 'talento.evidencia_cierre.autorizar_equipo';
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
