<?php

use App\Modules\Core\Security\Services\PermissionSyncService;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/** Permisos de contratos CRM-E (item #564). El reparto a roles lo decide Irving. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['view', 'generar', 'descargar'] as $accion) {
            $name = "crm-empresarial.contratos.$accion";
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            app(PermissionSyncService::class)->syncPermissionToBaseRoles($name);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Forward-only.
    }
};
