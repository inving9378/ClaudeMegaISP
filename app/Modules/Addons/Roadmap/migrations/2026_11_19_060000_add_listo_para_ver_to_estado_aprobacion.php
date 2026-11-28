<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * #1817 (fase 2 de #1797) — suma 'listo-para-ver' al ENUM estado_aprobacion: items cuyo diff toca UI
 * visible (Blade/Vue/CSS) esperan visto bueno visual cuando el gate de frontend está ON. Aditiva.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE roadmap_items MODIFY COLUMN estado_aprobacion ENUM('pendiente_revision','aprobado_claude','requiere_irving','rechazado','en_progreso','completado','aprobado_irving','cancelado','aprobado_revisor','listo-para-ver') NOT NULL DEFAULT 'pendiente_revision'");
    }

    public function down(): void
    {
        DB::table('roadmap_items')->where('estado_aprobacion', 'listo-para-ver')->update(['estado_aprobacion' => 'requiere_irving']);
        DB::statement("ALTER TABLE roadmap_items MODIFY COLUMN estado_aprobacion ENUM('pendiente_revision','aprobado_claude','requiere_irving','rechazado','en_progreso','completado','aprobado_irving','cancelado','aprobado_revisor') NOT NULL DEFAULT 'pendiente_revision'");
    }
};
