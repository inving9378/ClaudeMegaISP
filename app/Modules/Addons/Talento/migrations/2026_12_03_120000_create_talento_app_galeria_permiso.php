<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * 3-dic-2026 (pedido del jefe de planta externa): «subir fotos desde mi galería para las evidencias que ya tengo».
 * Permiso de la app de campo talento.app.galeria: quien lo tiene puede elegir la foto de la galería; la foto queda
 * marcada «De galería» con la fecha en que se tomó y el supervisor recibe el aviso «Foto de la galería». El jefe de
 * un área (su supervisor en Talento) lo tiene sin el permiso (Support/PermisosApp::galeria). Solo
 * super-administrator y DESARROLLADOR en la migración; aditiva, nunca sync.
 */
return new class extends Migration
{
    private const PERMISO = 'talento.app.galeria';

    private const ROLES = ['super-administrator', 'DESARROLLADOR'];

    public function up(): void
    {
        $perm = Permission::firstOrCreate(['name' => self::PERMISO, 'guard_name' => 'web']);
        Role::whereIn('name', self::ROLES)->get()->each(fn ($r) => $r->givePermissionTo($perm));
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', self::PERMISO)->where('guard_name', 'web')->first()?->delete();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
