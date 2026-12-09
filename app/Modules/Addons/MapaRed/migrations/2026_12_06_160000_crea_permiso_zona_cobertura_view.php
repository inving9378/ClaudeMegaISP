<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * #2530 (Z2) — permiso de SOLO VER las zonas de cobertura publicadas en su propia pantalla
 * (/zonas-cobertura), separada del mapa de red. Decisión de Irving (6-dic 15:06): se asigna al
 * rol Vendedor además de super-administrator y DESARROLLADOR. Aditiva: firstOrCreate +
 * givePermissionTo, nunca sync; no toca ningún otro permiso ni rol. down() borra solo este permiso.
 */
return new class extends Migration
{
    private const PERMISO = 'mapared.zona_cobertura.view';

    public function up(): void
    {
        $permiso = Permission::firstOrCreate(['name' => self::PERMISO, 'guard_name' => 'web']);
        foreach (['super-administrator', 'DESARROLLADOR', 'Vendedor'] as $nombre) {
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
