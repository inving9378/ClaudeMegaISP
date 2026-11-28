<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CRM Empresarial — contratos empresariales (item #564, épica #554).
 * crm_contratos: contrato | adenda | convenio; firmado = inmutable (lo exige el modelo).
 * crm_contrato_historial: bitácora append-only. Aditiva e idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_contratos')) {
            Schema::create('crm_contratos', function (Blueprint $t) {
                $t->id();
                $t->uuid('uuid')->unique();
                $t->string('folio', 40)->unique();
                $t->unsignedInteger('version')->default(1);
                $t->string('tipo', 20)->default('contrato')->index(); // contrato|adenda|convenio
                $t->unsignedBigInteger('contrato_padre_id')->nullable()->index();
                $t->unsignedBigInteger('cliente_id')->nullable()->index();
                $t->unsignedBigInteger('expediente_id')->index();
                $t->unsignedBigInteger('propuesta_aceptada_id')->nullable()->index();
                $t->unsignedBigInteger('propuesta_version_id')->nullable();
                $t->unsignedBigInteger('plantilla_version_id')->nullable();
                $t->unsignedBigInteger('emision_id')->nullable()->index();
                $t->decimal('precio_pactado', 12, 2)->nullable();
                $t->unsignedInteger('plazo_meses')->nullable();
                $t->json('cargos')->nullable();
                $t->json('sla')->nullable();
                $t->string('numero_orden_compra', 60)->nullable();
                $t->json('firmantes')->nullable();
                $t->string('estado_firma', 20)->default('borrador')->index(); // borrador|pendiente|firmado|cancelado
                $t->string('hash_final', 64)->nullable();
                $t->date('fecha_inicio_efectiva')->nullable();
                $t->date('fecha_vencimiento')->nullable();
                $t->json('anexos')->nullable(); // ids de documento_emisiones ligadas
                $t->json('snapshot')->nullable();
                $t->unsignedBigInteger('creado_por')->nullable();
                $t->timestamp('firmado_at')->nullable();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('crm_contrato_historial')) {
            Schema::create('crm_contrato_historial', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('contrato_id')->index();
                $t->string('de', 20)->nullable();
                $t->string('a', 20);
                $t->text('motivo')->nullable();
                $t->unsignedBigInteger('por')->nullable();
                $t->timestamp('at')->useCurrent();
            });
        }
    }

    public function down(): void
    {
        // Forward-only: los contratos son evidencia legal.
    }
};
