<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * #1660 — decisión de Irving (18-nov, sobre #1656): los técnicos que NO editan el mapa sí registran mediciones de
 * potencia, con un permiso PROPIO y separado (no el de editar el mapa). Aditiva: solo givePermissionTo.
 *  - mapa_red_medicion_registrar: registrar y corregir SUS mediciones (por la ficha del QR o la del mapa).
 *    → super-administrator y DESARROLLADOR (regla de permisos nuevos) + TECNICO, TECNICO_INSTALADOR, TECNICO_PLANTA.
 *  - mapa_red_medicion_marcar_dudosa: el supervisor ve todas y marca una medición como dudosa sin borrarla.
 *    → solo super-administrator y DESARROLLADOR; Irving lo asigna al rol de supervisor que decida.
 * Ninguno de los dos abre el mapa ni deja editarlo. Un rol que no exista en la instancia se omite.
 */
return new class extends Migration
{
    private const REGISTRAR = 'mapa_red_medicion_registrar';
    private const MARCAR = 'mapa_red_medicion_marcar_dudosa';
    private const TODOS = ['super-administrator', 'DESARROLLADOR'];
    private const TECNICOS = ['TECNICO', 'TECNICO_INSTALADOR', 'TECNICO_PLANTA'];

    public function up(): void
    {
        $registrar = Permission::firstOrCreate(['name' => self::REGISTRAR, 'guard_name' => 'web']);
        $marcar = Permission::firstOrCreate(['name' => self::MARCAR, 'guard_name' => 'web']);

        foreach (self::TODOS as $nombre) {
            Role::where('name', $nombre)->where('guard_name', 'web')->first()?->givePermissionTo([$registrar, $marcar]);
        }
        foreach (self::TECNICOS as $nombre) {
            Role::where('name', $nombre)->where('guard_name', 'web')->first()?->givePermissionTo($registrar);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        foreach ([self::REGISTRAR, self::MARCAR] as $nombre) {
            Permission::where('name', $nombre)->where('guard_name', 'web')->first()?->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
