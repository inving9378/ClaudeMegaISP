<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permisos del panel de Seguridad para super-administrator y DESARROLLADOR.
 *
 * Los crea «Instalar» en Módulos, pero al aplicar una versión producción registra sola el módulo
 * nuevo como instalado (`modules:reconcile-registry`, por el "active": true del manifiesto) y ese
 * botón ya no sale: quedaba «Instalado» y sin que nadie pudiera verlo (lo mismo que le pasó a
 * Mapa de Red). Aquí llegan con la propia actualización.
 *
 * Los mismos nombres y textos que el module.json. No toca lo que ya exista ni quita nada. El
 * registro del módulo no se crea aquí: «Instalar» lo crea después de las migraciones y chocaría.
 */
return new class extends Migration
{
    private const PERMISOS = [
        'seguridad.ver'        => 'Ver el panel de seguridad: ataques, IPs, tráfico y bloqueos',
        'seguridad.bloquear'   => 'Bloquear y desbloquear IPs (por un tiempo o para siempre)',
        'seguridad.configurar' => 'Cambiar las reglas automáticas y la lista de IPs confiables',
    ];

    private const ROLES = ['super-administrator', 'DESARROLLADOR'];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permisos = [];
        foreach (self::PERMISOS as $nombre => $descripcion) {
            $permisos[] = Permission::firstOrCreate(['name' => $nombre, 'guard_name' => 'web'], ['description' => $descripcion]);
        }
        foreach (self::ROLES as $nombreRol) {
            $rol = Role::where('name', $nombreRol)->where('guard_name', 'web')->first();
            if (! $rol) {
                continue;   // una instalación sin ese rol no es motivo para detener la actualización
            }
            foreach ($permisos as $permiso) {
                if (! $rol->hasPermissionTo($permiso)) {
                    $rol->givePermissionTo($permiso);
                }
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Los quita la desinstalación del módulo (ModuleLifecycleService::removePermissions).
    }
};
