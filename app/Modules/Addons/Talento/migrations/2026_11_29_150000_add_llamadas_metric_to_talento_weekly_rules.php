<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Métrica «llamadas» en las reglas de desempeño (29-nov-2026, pedido de Irving): las llamadas de
 * clientes que entraron por un grupo de timbrado y contestó el colaborador (LlamadasAtendidasService).
 * Solo agrega un valor al ENUM; los existentes no cambian.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('talento_weekly_rules')) {
            return;
        }
        DB::statement("ALTER TABLE talento_weekly_rules MODIFY COLUMN metric_type ENUM('ventas','tecnico','mostrador','calidad_senal','llamadas') NOT NULL DEFAULT 'ventas'");
    }

    public function down(): void
    {
        if (! Schema::hasTable('talento_weekly_rules') || DB::table('talento_weekly_rules')->where('metric_type', 'llamadas')->exists()) {
            return;
        }
        DB::statement("ALTER TABLE talento_weekly_rules MODIFY COLUMN metric_type ENUM('ventas','tecnico','mostrador','calidad_senal') NOT NULL DEFAULT 'ventas'");
    }
};
