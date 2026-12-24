<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * 24-dic-2026 (decisión de Romelio): corregir asistencias, justificar ausencias y mover los sitios de checada es solo de
 * puestos superiores (administración, Supervisor de Mostrador, desarrollo). El puesto Mostrador también marca su
 * entrada: con esos permisos podía corregirse a sí mismo o poner la «oficina» en otro lugar.
 *
 * Quita los permisos al rol y a las cuentas de Mostrador que los tengan directos sin un rol que los dé. Nadie más
 * cambia. down() no los devuelve: la restricción queda.
 */
return new class extends Migration
{
    private const PERMISOS = ['talento.attendance.manage', 'talento.work_sites.manage'];

    public function up(): void
    {
        $rol = Role::where('name', 'Mostrador')->where('guard_name', 'web')->first();
        if (! $rol) {
            return;
        }
        foreach (self::PERMISOS as $nombre) {
            $permiso = Permission::where('name', $nombre)->where('guard_name', 'web')->first();
            if (! $permiso) {
                continue;
            }
            if ($rol->permissions()->whereKey($permiso->getKey())->exists()) {
                $rol->revokePermissionTo($permiso);
            }
            $superiores = $permiso->roles()->pluck('roles.id');
            User::whereHas('roles', fn ($q) => $q->where('roles.id', $rol->id))
                ->whereDoesntHave('roles', fn ($q) => $q->whereIn('roles.id', $superiores))
                ->whereHas('permissions', fn ($q) => $q->where('permissions.id', $permiso->id))
                ->get()->each(fn ($u) => $u->revokePermissionTo($permiso));
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
    }
};
