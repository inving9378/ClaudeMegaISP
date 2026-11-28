<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Item #1200 Fase E2: permiso de la pantalla «Equipos» (equipos fijos de planta externa).
 * Decisión de Irving (12-nov): solo super-administrator y DESARROLLADOR en la migración; al
 * supervisor de un área se le da cuando lo nombre. Aditiva (givePermissionTo, nunca sync); no se
 * corre permissions:sync-roles.
 */
return new class extends Migration
{
    public function up(): void
    {
        $perm = Permission::firstOrCreate(['name' => 'talento.teams.manage', 'guard_name' => 'web']);
        Role::whereIn('name', ['super-administrator', 'DESARROLLADOR'])->get()->each(fn ($r) => $r->givePermissionTo($perm));
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $perm = Permission::where('name', 'talento.teams.manage')->where('guard_name', 'web')->first();
        if ($perm) {
            Role::whereIn('name', ['super-administrator', 'DESARROLLADOR'])->get()->each(fn ($r) => $r->revokePermissionTo($perm));
            $perm->delete();
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
