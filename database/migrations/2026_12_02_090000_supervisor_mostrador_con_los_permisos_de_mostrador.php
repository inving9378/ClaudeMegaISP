<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * 2-dic-2026 (Irving: la supervisora de mostrador «no puede accesar a muchas de las cosas» de mostrador): el rol
 * SUPERVISOR_MOSTRADOR recibe todos los permisos que tenga Mostrador al correr la migración. En la copia de dev
 * (10-nov) le faltaban 102, entre ellos transacciones, servicios del cliente, Talento, Marketing, IA y la papelera de
 * tickets. Solo agrega (givePermissionTo); no le quita nada a nadie.
 */
return new class extends Migration
{
    public function up(): void
    {
        $mostrador = Role::where('name', 'Mostrador')->where('guard_name', 'web')->first();
        $supervisor = Role::where('name', 'SUPERVISOR_MOSTRADOR')->where('guard_name', 'web')->first();
        if (! $mostrador || ! $supervisor) {
            return;
        }
        $faltan = $mostrador->permissions->pluck('name')->diff($supervisor->permissions->pluck('name'))->values();
        if ($faltan->isEmpty()) {
            return;
        }
        $supervisor->givePermissionTo($faltan->all());
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Log::info('[permisos] SUPERVISOR_MOSTRADOR recibe ' . $faltan->count() . ' permisos de Mostrador: ' . $faltan->implode(', '));
    }

    /** Aditiva: no se quitan, porque no se sabe cuáles ya tenía el rol por otra vía. Se revierte a mano en Roles. */
    public function down(): void
    {
    }
};
