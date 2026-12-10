<?php

use App\Modules\Addons\IA\Services\Conocimiento\SemillaBaseConocimiento;
use Illuminate\Database\Migrations\Migration;

/**
 * IA padre, hijas de fábrica y conocimiento inicial (ver SemillaBaseConocimiento). Toma lo que
 * tiene ESTE servidor: cada sección que hoy funciona sigue con el mismo proveedor y modelo, ahora
 * a través de su hija. Ninguna hija empieza usando la base de conocimiento: se encienden en
 * Asistente IA → Base de conocimiento → Hijas.
 */
return new class extends Migration
{
    public function up(): void
    {
        $resultado = app(SemillaBaseConocimiento::class)->sembrar();

        if (app()->runningInConsole() && !app()->runningUnitTests()) {
            foreach ($resultado['hijas'] as $hija => $secciones) {
                echo "  · {$hija}: " . ($secciones ? implode(', ', $secciones) : 'sin secciones (hoy no tenían IA)') . "\n";
            }
            echo '  · fichas: ' . json_encode($resultado['fichas'], JSON_UNESCAPED_UNICODE) . "\n";
        }
    }

    public function down(): void
    {
        // Las tablas las quita la migración que las creó.
    }
};
