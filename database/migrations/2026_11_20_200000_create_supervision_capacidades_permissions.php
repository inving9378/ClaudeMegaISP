<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Supervisión S3-a (#1943): casillas de capacidades como permisos por acción.
 * Decisión: permisos Spatie directos al usuario (givePermissionTo/revokePermissionTo, nunca sync),
 * no flags propios, para que @can/can() y el resto del sistema los vean igual.
 * Solo super-administrator y DESARROLLADOR los reciben por rol; a nadie más se le reparte.
 */
return new class extends Migration
{
    private const PERMISOS = [
        'supervision.ordenes.ver_equipo' => 'Ver las órdenes de su equipo',
        'supervision.ordenes.reprogramar' => 'Reprogramar o cancelar órdenes de su equipo',
        'supervision.ordenes.eliminar_sin_seguimiento' => 'Eliminar órdenes sin seguimiento de su equipo',
        'supervision.cierres.autorizar_alerta_roja' => 'Autorizar cierres con alerta roja',
    ];

    public function up(): void
    {
        foreach (self::PERMISOS as $nombre => $desc) {
            Permission::firstOrCreate(['name' => $nombre, 'guard_name' => 'web'], ['description' => $desc]);
        }
        foreach (['super-administrator', 'DESARROLLADOR'] as $rol) {
            $r = Role::where('name', $rol)->where('guard_name', 'web')->first();
            if ($r) {
                $r->givePermissionTo(array_keys(self::PERMISOS));
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::whereIn('name', array_keys(self::PERMISOS))->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
