<?php

use App\Modules\Core\Security\Services\PermissionSyncService;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * #1769 (F2b de #1748): permisos nuevos por módulo para las rutas sensibles que la auditoría F1
 * encontró sin permiso registrado (hoy solo-admin por omisión). Solo se REGISTRAN: aún no se
 * ligan a rutas (F2c) ni se reparten a roles de negocio (q3: Irving aprueba la tabla permiso→rol).
 * Sin sufijo `.view` para que el reparto automático solo los dé a super-administrator y
 * DESARROLLADOR (aditivo, sin syncRoles/syncPermissions). Cambio de acceso hoy: ninguno.
 */
return new class extends Migration
{
    private const PERMISOS = [
        'configuracion.seguridad.gestionar' => 'Configuración: gestionar seguridad y credenciales',
        'configuracion.cobranza.gestionar' => 'Configuración: gestionar cobranza y dinero',
        'configuracion.modulos.gestionar' => 'Configuración: instalar y administrar módulos',
        'configuracion.procesos_masivos.ejecutar' => 'Configuración: ejecutar procesos masivos sobre producción/dinero',
        'clientes.datos_sensibles.gestionar' => 'Clientes: gestionar datos sensibles y de dinero de clientes',
        'releases.despliegue.gestionar' => 'Releases: operar el despliegue',
        'administracion.permisos.gestionar' => 'Administración: gestionar roles y permisos',
    ];

    public function up(): void
    {
        $sync = app(PermissionSyncService::class);
        foreach (self::PERMISOS as $nombre => $descripcion) {
            Permission::firstOrCreate(
                ['name' => $nombre, 'guard_name' => 'web'],
                ['description' => $descripcion]
            );
            $sync->syncPermissionToBaseRoles($nombre);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::whereIn('name', array_keys(self::PERMISOS))->where('guard_name', 'web')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
