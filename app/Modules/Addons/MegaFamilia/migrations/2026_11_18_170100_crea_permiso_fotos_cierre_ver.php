<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * #1732 (F1) — permiso para ver la foto/firma de cierre de las órdenes de la app vieja (antes públicas).
 * Aditiva (givePermissionTo, nunca sync): super-administrator y DESARROLLADOR, y los roles de personal que
 * ya pueden ver evidencias de Talento (`talento.media.view`). Nunca el rol client.
 */
return new class extends Migration
{
    private const PERMISO = 'fotos_cierre_ver';

    public function up(): void
    {
        $permiso = Permission::firstOrCreate(['name' => self::PERMISO, 'guard_name' => 'web']);

        $roles = Role::where('guard_name', 'web')
            ->where(function ($q) {
                $q->whereIn('name', ['super-administrator', 'DESARROLLADOR'])
                    ->orWhereHas('permissions', fn ($p) => $p->where('name', 'talento.media.view'));
            })
            ->where('name', '!=', 'client')
            ->get();

        foreach ($roles as $rol) {
            $rol->givePermissionTo($permiso);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', self::PERMISO)->where('guard_name', 'web')->first()?->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
