<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #2785 (F1a de #2784, fase 1 de #2776) — raquetas (reservas de cable) de un cable.
 * `mapared_raquetas`: posición sobre el cable y largo (>0, validado en el modelo).
 * `mapared_raqueta_historial`: un renglón por cambio. `mapared_cables.sitio_referencia_id`:
 * sitio (layer) desde donde se mide el cable; nulo = sitio principal. FK lógicas (sin constraint).
 * Aditiva; down() borra las tablas y la columna.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('mapared_raquetas')) {
            Schema::create('mapared_raquetas', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('cable_id')->index();
                $table->decimal('posicion_m', 10, 2);
                $table->decimal('largo_m', 10, 2);
                $table->string('nota', 500)->nullable();
                $table->unsignedBigInteger('editado_por')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('mapared_raqueta_historial')) {
            Schema::create('mapared_raqueta_historial', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('raqueta_id')->index();
                $table->unsignedBigInteger('cable_id')->index();
                $table->string('accion', 20); // crear | editar | eliminar
                $table->decimal('posicion_m_anterior', 10, 2)->nullable();
                $table->decimal('largo_m_anterior', 10, 2)->nullable();
                $table->decimal('posicion_m_nueva', 10, 2)->nullable();
                $table->decimal('largo_m_nueva', 10, 2)->nullable();
                $table->string('nota', 500)->nullable();
                $table->unsignedBigInteger('usuario_id')->nullable();
                $table->timestamp('created_at')->nullable();
            });
        }

        if (Schema::hasTable('mapared_cables') && !Schema::hasColumn('mapared_cables', 'sitio_referencia_id')) {
            Schema::table('mapared_cables', function (Blueprint $table) {
                $table->unsignedBigInteger('sitio_referencia_id')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('mapared_cables', 'sitio_referencia_id')) {
            Schema::table('mapared_cables', function (Blueprint $table) {
                $table->dropColumn('sitio_referencia_id');
            });
        }
        Schema::dropIfExists('mapared_raqueta_historial');
        Schema::dropIfExists('mapared_raquetas');
    }
};
