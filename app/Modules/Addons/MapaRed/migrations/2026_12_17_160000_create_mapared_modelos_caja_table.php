<?php

use App\Modules\Addons\MapaRed\Models\MapaRedModeloCaja;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #3229 — catálogo de modelos de caja. `mapared_layers.modelo_caja_id` (#3228) apunta aquí.
 * Solo aditiva; los 8 modelos genéricos (ids 1 a 8) se insertan aquí para que existan sin seeders.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mapared_modelos_caja')) {
            Schema::create('mapared_modelos_caja', function (Blueprint $table) {
                $table->id();
                $table->string('nombre', 100);
                $table->string('marca', 100)->nullable();
                $table->string('icono', 60);
                $table->boolean('activo')->default(true);
                $table->unsignedInteger('orden')->default(0);
                $table->timestamps();
            });
        }

        MapaRedModeloCaja::sembrar();
    }

    public function down(): void
    {
        Schema::dropIfExists('mapared_modelos_caja');
    }
};
