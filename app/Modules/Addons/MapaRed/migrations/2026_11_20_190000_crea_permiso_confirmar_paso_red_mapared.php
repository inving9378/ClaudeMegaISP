<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * #1930 — permiso para confirmar el paso de una caja de segundo nivel de Proyectos a Red (autorizado por Irving, 20-nov).
 * Aditiva: firstOrCreate + givePermissionTo a super-administrator y DESARROLLADOR; nunca sync. Los demás roles lo reciben
 * desde el editor de roles cuando se decida.
 */
return new class extends Migration
{
    private const PERMISO = 'mapa_red.caja.confirmar_paso_red';

    public function up(): void
    {
        $permiso = Permission::firstOrCreate(['name' => self::PERMISO, 'guard_name' => 'web']);
        foreach (['super-administrator', 'DESARROLLADOR'] as $nombre) {
            Role::where('name', $nombre)->where('guard_name', 'web')->first()?->givePermissionTo($permiso);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', self::PERMISO)->where('guard_name', 'web')->first()?->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
