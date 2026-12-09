<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Item #2360 — evidencia fotográfica de cajas de empalme, cajas de servicio y sites. Aditiva. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mapared_evidencias')) {
            return;
        }
        Schema::create('mapared_evidencias', function (Blueprint $table) {
            $table->id();
            $table->string('tipo_objeto', 30);
            $table->unsignedBigInteger('objeto_id');
            $table->string('path');
            $table->string('thumb_path')->nullable();
            $table->string('tipo_evidencia', 20)->default('antes');
            $table->string('nota')->nullable();
            $table->unsignedInteger('tamano')->default(0);
            $table->string('mime', 60)->nullable();
            $table->unsignedBigInteger('subido_por')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tipo_objeto', 'objeto_id', 'deleted_at'], 'mapared_evidencias_objeto_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mapared_evidencias');
    }
};
