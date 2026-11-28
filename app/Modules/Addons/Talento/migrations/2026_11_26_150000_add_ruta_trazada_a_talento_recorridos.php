<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 26-nov-2026 (pedido del jefe de planta externa): la ruta que el jefe dibuja en una carpeta para que su gente la
 * siga (p. ej. por dónde tender la fibra) y lo que mide. Es aparte de la ruta grabada del recorrido (`geometria`).
 * Aditiva.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('talento_recorridos', function (Blueprint $table) {
            if (! Schema::hasColumn('talento_recorridos', 'ruta_trazada')) {
                $table->json('ruta_trazada')->nullable()->after('paradas');
            }
            if (! Schema::hasColumn('talento_recorridos', 'ruta_trazada_m')) {
                $table->unsignedInteger('ruta_trazada_m')->nullable()->after('ruta_trazada');
            }
        });
    }

    public function down(): void
    {
        Schema::table('talento_recorridos', function (Blueprint $table) {
            $table->dropColumn(['ruta_trazada', 'ruta_trazada_m']);
        });
    }
};
