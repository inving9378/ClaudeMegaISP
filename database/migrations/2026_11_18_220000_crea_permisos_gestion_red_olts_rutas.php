<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Item #1777 (seguimiento de #1757) — permisos granulares por acción para las rutas /olts que no
 * estaban en config/route_permission.php. Decisión de Irving (q1/q2, opción 1): granular por acción
 * y asignados solo a super-administrator y DESARROLLADOR. Aditiva e idempotente.
 */
return new class extends Migration
{
    private const PERMISOS = [
        'gestion-red.olts.ver' => 'Ver mapa, dashboard y detalle de tarjetas/puertos/VLANs de OLTs',
        'gestion-red.olts.editar' => 'Crear ODBs en la configuración de OLTs',
        'gestion-red.olts.configurar' => 'Guardar y probar la conexión SmartOLT',
        'gestion-red.olts.sincronizar' => 'Importar inventario desde SmartOLT',
    ];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISOS as $nombre => $descripcion) {
            $permiso = Permission::firstOrCreate(['name' => $nombre, 'guard_name' => 'web']);
            $extra = [];
            if (Schema::hasColumn('permissions', 'description') && ! $permiso->description) {
                $extra['description'] = $descripcion;
            }
            if (Schema::hasColumn('permissions', 'context') && ! $permiso->context) {
                $extra['context'] = 'panel';
            }
            if ($extra) {
                $permiso->forceFill($extra)->save();
            }

            foreach (['super-administrator', 'DESARROLLADOR'] as $rolNombre) {
                $rol = Role::where('name', $rolNombre)->where('guard_name', 'web')->first();
                if ($rol && ! $rol->hasPermissionTo($permiso)) {
                    $rol->givePermissionTo($permiso);
                }
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // A propósito vacío: los permisos pudieron asignarse después a otros roles.
    }
};
