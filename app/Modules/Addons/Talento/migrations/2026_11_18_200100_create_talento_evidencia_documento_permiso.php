<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * #1712: la foto de la identificación es dato personal sensible; solo se ve con este permiso propio.
 * Aditivo (givePermissionTo). Solo super-administrator y DESARROLLADOR; nunca client.
 */
return new class extends Migration
{
    private const PERMISOS = ['talento.evidencia_documento.view', 'talento.evidencia_ia.view'];

    public function up(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
        foreach (self::PERMISOS as $n) {
            Permission::firstOrCreate(['name' => $n, 'guard_name' => 'web']);
        }
        foreach (['super-administrator', 'DESARROLLADOR'] as $r) {
            if ($role = Role::where('name', $r)->first()) {
                $role->givePermissionTo(self::PERMISOS);
            }
        }
        // «evidencia_ia.view» (gasto del mes) también para los roles de personal que ya ven las alertas.
        foreach (['Administrador', 'ADMINISTRADOR_COMPLETO', 'Super Administrador'] as $r) {
            if ($role = Role::where('name', $r)->first()) {
                $role->givePermissionTo('talento.evidencia_ia.view');
            }
        }
    }

    public function down(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
        Permission::whereIn('name', self::PERMISOS)->delete();
    }
};
