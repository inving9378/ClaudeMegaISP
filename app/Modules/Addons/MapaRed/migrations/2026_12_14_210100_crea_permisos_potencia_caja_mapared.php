<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * #3024 — permisos de la potencia de la caja: actualizar (lectura en vivo) y capturar (antes/después).
 * Aditiva: firstOrCreate + givePermissionTo a super-administrator y DESARROLLADOR; nunca sync. Los demás roles los
 * reciben desde el editor de roles cuando se decida.
 */
return new class extends Migration
{
    private const PERMISOS = ['mapa_red.caja.potencia.actualizar', 'mapa_red.caja.potencia.capturar'];

    public function up(): void
    {
        foreach (self::PERMISOS as $nombre) {
            $permiso = Permission::firstOrCreate(['name' => $nombre, 'guard_name' => 'web']);
            foreach (['super-administrator', 'DESARROLLADOR'] as $rol) {
                Role::where('name', $rol)->where('guard_name', 'web')->first()?->givePermissionTo($permiso);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::whereIn('name', self::PERMISOS)->where('guard_name', 'web')->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
