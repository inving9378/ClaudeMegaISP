<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Regla de pago por puesto (17-nov-2026): la pestaña Compensación de la ficha ya no asigna reglas de un
 * catálogo; le pone a la persona una regla propia (excepción) o la regresa a la de su puesto. Ambos son
 * renglones del historial:
 *  - regla propia: rule_id null y data con el sueldo y la cuota (sin regla de catálogo detrás);
 *  - vuelve a la de su puesto: rule_id y data null.
 * Los renglones de antes (rule_id + data) siguen valiendo como regla propia. Ver ReglaDePagoService.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE talento_compensation_rule_history MODIFY rule_id BIGINT UNSIGNED NULL, MODIFY data JSON NULL');
    }

    public function down(): void
    {
        // Solo se puede volver atrás si no quedó ningún renglón nuevo.
        $nuevos = DB::table('talento_compensation_rule_history')->whereNull('rule_id')->orWhereNull('data')->exists();
        if (! $nuevos) {
            DB::statement('ALTER TABLE talento_compensation_rule_history MODIFY rule_id BIGINT UNSIGNED NOT NULL, MODIFY data JSON NOT NULL');
        }
    }
};
