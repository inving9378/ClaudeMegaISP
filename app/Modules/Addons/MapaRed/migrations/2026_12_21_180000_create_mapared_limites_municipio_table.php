<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #3196 — límites de municipios (INEGI, Marco Geoestadístico) para la capa «Municipios» del mapa.
 * Identificador fijo: cvegeo (estado + municipio). Se llena con mapared:importar-limites-municipio.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mapared_limites_municipio')) {
            return;
        }
        Schema::create('mapared_limites_municipio', function (Blueprint $table) {
            $table->id();
            $table->char('cvegeo', 5)->unique();
            $table->char('cve_ent', 2)->index();
            $table->string('nombre', 150);
            $table->unsignedBigInteger('municipality_id')->nullable()->index();
            // Coordenadas GeoJSON de un MultiPolygon, ya simplificadas en dos niveles.
            $table->mediumText('geom_cerca');
            $table->mediumText('geom_lejos');
            $table->decimal('min_lat', 9, 6);
            $table->decimal('max_lat', 9, 6);
            $table->decimal('min_lng', 9, 6);
            $table->decimal('max_lng', 9, 6);
            $table->string('corte', 40);
            $table->timestamps();
            $table->index(['min_lat', 'max_lat']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mapared_limites_municipio');
    }
};
