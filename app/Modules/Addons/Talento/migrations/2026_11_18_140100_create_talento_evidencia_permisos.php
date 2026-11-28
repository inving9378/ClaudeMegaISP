<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** #1710: permisos propios de la revisión de evidencia. Aditivo (givePermissionTo, nunca sync). */
return new class extends Migration
{
    private const TODOS = [
        'talento.evidencia_alertas.view', 'talento.evidencia_alertas.editar',
        'talento.evidencia_reglas.view', 'talento.evidencia_reglas.crear',
        'talento.evidencia_reglas.editar', 'talento.evidencia_reglas.eliminar',
    ];
    private const SOLO_VIEW = ['talento.evidencia_alertas.view', 'talento.evidencia_reglas.view'];
    private const ROLES_PERSONAL = [
        'Administrador', 'ADMINISTRADOR_COMPLETO', 'Almacen', 'Mostrador', 'SUPERVISOR_MOSTRADOR',
        'TECNICO', 'TECNICO_INSTALADOR', 'TECNICO_PLANTA', 'Vendedor', 'Super Administrador',
    ];

    public function up(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        foreach (self::TODOS as $n) {
            Permission::firstOrCreate(['name' => $n, 'guard_name' => 'web']);
        }
        foreach (['super-administrator', 'DESARROLLADOR'] as $r) {
            if ($role = Role::where('name', $r)->first()) {
                $role->givePermissionTo(self::TODOS);
            }
        }
        foreach (self::ROLES_PERSONAL as $r) {
            if ($role = Role::where('name', $r)->first()) {
                $role->givePermissionTo(self::SOLO_VIEW);
            }
        }
    }

    public function down(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
        Permission::whereIn('name', self::TODOS)->delete();
    }
};
