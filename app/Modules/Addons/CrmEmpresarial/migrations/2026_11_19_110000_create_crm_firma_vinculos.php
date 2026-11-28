<?php

use App\Modules\Core\Security\Services\PermissionSyncService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * CRM-E 12 (item #566, épica #554): vínculo entre un documento del expediente (propuesta, contrato, anexo, acta)
 * y su solicitud de firma electrónica, + permisos crm-empresarial.firmas.*. Aditiva e idempotente.
 * El reparto de permisos a roles lo decide Irving.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_firma_vinculos')) {
            Schema::create('crm_firma_vinculos', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('expediente_id')->index();
                $t->string('documento_tipo', 20); // propuesta|contrato|anexo|acta
                $t->unsignedBigInteger('documento_id');
                $t->unsignedBigInteger('solicitud_id')->index();
                $t->timestamp('aplicado_at')->nullable(); // el resultado ya se reflejó (idempotencia)
                $t->unsignedBigInteger('creado_por')->nullable();
                $t->timestamps();
                $t->index(['documento_tipo', 'documento_id']);
            });
        }

        foreach (['enviar', 'cancelar', 'view', 'evidencia.view'] as $accion) {
            $name = "crm-empresarial.firmas.$accion";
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
