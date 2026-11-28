<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Permisos de la app de campo por rol (21-nov-2026, pedido de Irving: «en roles y permisos no está seccionado qué
 * permisos tiene para la app»). Suman a lo que ya da el puesto (Support/PermisosApp): el técnico sigue trabajando
 * sus órdenes y el vendedor prospectando sin que nadie toque su rol; con el permiso, otro rol (p. ej. Mostrador)
 * también lo tiene en la app. Solo super-administrator y DESARROLLADOR en la migración; aditiva, nunca sync.
 */
return new class extends Migration
{
    private const PERMISOS = ['talento.app.ordenes', 'talento.app.mapa', 'talento.app.prospectos'];

    private const ROLES = ['super-administrator', 'DESARROLLADOR'];

    public function up(): void
    {
        foreach (self::PERMISOS as $nombre) {
            $perm = Permission::firstOrCreate(['name' => $nombre, 'guard_name' => 'web']);
            Role::whereIn('name', self::ROLES)->get()->each(fn ($r) => $r->givePermissionTo($perm));
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        foreach (self::PERMISOS as $nombre) {
            Permission::where('name', $nombre)->where('guard_name', 'web')->first()?->delete();
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
