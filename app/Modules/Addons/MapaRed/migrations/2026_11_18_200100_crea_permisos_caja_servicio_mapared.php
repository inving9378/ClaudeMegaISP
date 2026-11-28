<?php

use App\Modules\Addons\MapaRed\Support\PermisoCaja;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * #1696 (S1) — permisos POR ACCIÓN de la Caja de servicio (decisión de Irving, S0 #1695). Aditiva: solo firstOrCreate
 * y givePermissionTo (nunca syncRoles/syncPermissions). Roles por ahora:
 *  - .crear/.editar/.eliminar → DESARROLLADOR, super-administrator, Super Administrador, Administrador,
 *    ADMINISTRADOR_COMPLETO, Mostrador y SUPERVISOR_MOSTRADOR (decisión de Irving, 18-nov 15:30).
 *  - .view → esos y los demás roles de personal; NUNCA el rol client.
 * Un rol que no exista en la instancia se omite.
 */
return new class extends Migration
{
    private const ESCRITURA = ['DESARROLLADOR', 'super-administrator', 'Super Administrador', 'Administrador', 'ADMINISTRADOR_COMPLETO', 'Mostrador', 'SUPERVISOR_MOSTRADOR'];

    public function up(): void
    {
        $permisos = [];
        foreach (PermisoCaja::todos() as $nombre) {
            $permisos[$nombre] = Permission::firstOrCreate(['name' => $nombre, 'guard_name' => 'web']);
        }
        $escritura = array_values(array_filter($permisos, fn ($p) => PermisoCaja::esEscritura($p->name)));
        $vista = array_values(array_filter($permisos, fn ($p) => ! PermisoCaja::esEscritura($p->name)));

        foreach (Role::where('guard_name', 'web')->get() as $rol) {
            if (strtolower($rol->name) === 'client') {
                continue;
            }
            if (in_array($rol->name, self::ESCRITURA, true)) {
                $rol->givePermissionTo([...$vista, ...$escritura]);
            } else {
                $rol->givePermissionTo($vista);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        foreach (PermisoCaja::todos() as $nombre) {
            Permission::where('name', $nombre)->where('guard_name', 'web')->first()?->delete();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
