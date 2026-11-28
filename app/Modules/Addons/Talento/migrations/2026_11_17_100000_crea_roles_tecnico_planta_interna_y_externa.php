<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Regla de pago por puesto (17-nov-2026, pedido de Irving): el puesto es el rol en Administración (#923),
 * y hoy los técnicos de planta interna y de planta externa comparten el rol TECNICO. Se crean los dos
 * roles que el código ya conocía por nombre, con los mismos permisos que TECNICO:
 *  - TECNICO_INSTALADOR = técnico de planta interna (instala y atiende garantías con el cliente);
 *  - TECNICO_PLANTA     = técnico de planta externa (red: cajas, fibra, obra civil).
 * Los permisos se copian solo al crearlos: si alguno ya existía en una instancia, no se toca.
 * A cada técnico se le pone su rol desde Administración; nadie cambia de rol con esta migración.
 */
return new class extends Migration
{
    private const ROLES = ['TECNICO_INSTALADOR', 'TECNICO_PLANTA'];

    public function up(): void
    {
        $tecnico = Role::where('name', 'TECNICO')->where('guard_name', 'web')->first();

        foreach (self::ROLES as $nombre) {
            $rol = Role::firstOrCreate(['name' => $nombre, 'guard_name' => 'web']);
            if ($rol->wasRecentlyCreated && $tecnico) {
                $rol->givePermissionTo($tecnico->permissions);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        foreach (self::ROLES as $nombre) {
            $rol = Role::where('name', $nombre)->where('guard_name', 'web')->first();
            if ($rol && $rol->users()->doesntExist()) {
                $rol->delete();
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
