<?php

use App\Modules\Core\Security\Services\PermissionSyncService;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permisos de Configuración → Portal Cliente → Promociones de la app. Aditiva/idempotente, igual que los de
 * Apariencia: solo a los roles base (super-administrator + DESARROLLADOR); a cualquier otro rol se le dan a mano.
 *
 * - ver:    abrir la pantalla y ver las promociones.
 * - editar: dar de alta, cambiar, apagar o borrar promociones (lo que ven los clientes en la app).
 */
return new class extends Migration
{
    private const PERMISOS = [
        'portal-cliente.promociones.ver',
        'portal-cliente.promociones.editar',
    ];

    public function up(): void
    {
        foreach (self::PERMISOS as $nombre) {
            Permission::firstOrCreate(['name' => $nombre, 'guard_name' => 'web']);
            app(PermissionSyncService::class)->syncPermissionToBaseRoles($nombre);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Forward-only: no se revierten permisos (pueden estar asignados a roles). down() vacío a propósito.
    }
};
