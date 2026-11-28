<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Supervisión S1a (#1875): permisos por acción. Aditivo: solo givePermissionTo, nunca sync.
 * Alcance de lo que ve un supervisor lo da AlcanceSupervisionService (S0), no el rol.
 */
return new class extends Migration
{
    private const PERMISOS = [
        'supervision.ver' => 'Ver la supervisión de su equipo',
        'supervision.asignar' => 'Asignar trabajo desde la supervisión',
        'supervision.areas.editar' => 'Editar áreas y equipos de supervisión',
        'supervision.reportes.ver' => 'Ver reportes de supervisión',
    ];

    private const ROLES_TODOS = ['super-administrator', 'DESARROLLADOR', 'Administrador'];
    private const ROLES_SUPERVISOR = ['supervision.ver', 'supervision.reportes.ver'];

    public function up(): void
    {
        foreach (self::PERMISOS as $nombre => $desc) {
            Permission::firstOrCreate(['name' => $nombre, 'guard_name' => 'web'], ['description' => $desc]);
        }
        foreach (self::ROLES_TODOS as $rol) {
            $r = Role::where('name', $rol)->where('guard_name', 'web')->first();
            if ($r) {
                $r->givePermissionTo(array_keys(self::PERMISOS));
            }
        }
        $sup = Role::firstOrCreate(['name' => 'Supervisor de área', 'guard_name' => 'web']);
        $sup->givePermissionTo(self::ROLES_SUPERVISOR);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::whereIn('name', array_keys(self::PERMISOS))->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
