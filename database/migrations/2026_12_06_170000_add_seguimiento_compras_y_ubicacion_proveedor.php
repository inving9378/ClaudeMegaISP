<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #2541 (E6 de #2516) — Solo aditiva.
 * - supplier_invoice_items: «pagado» (sí/no + fecha, solo informativo: no registra pagos ni toca caja/saldos)
 *   y «recogido» marcado a mano (cantidad + fecha).
 * - suppliers: ubicación elegida a mano en el mapa (lat/lng). Sin GPS.
 * El down quita solo lo agregado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplier_invoice_items', function (Blueprint $t) {
            if (! Schema::hasColumn('supplier_invoice_items', 'pagado')) {
                $t->boolean('pagado')->default(false);
            }
            if (! Schema::hasColumn('supplier_invoice_items', 'pagado_fecha')) {
                $t->date('pagado_fecha')->nullable();
            }
            if (! Schema::hasColumn('supplier_invoice_items', 'recogido_cantidad')) {
                $t->decimal('recogido_cantidad', 14, 4)->nullable();
            }
            if (! Schema::hasColumn('supplier_invoice_items', 'recogido_fecha')) {
                $t->date('recogido_fecha')->nullable();
            }
        });
        Schema::table('suppliers', function (Blueprint $t) {
            if (! Schema::hasColumn('suppliers', 'latitud')) {
                $t->decimal('latitud', 10, 7)->nullable();
            }
            if (! Schema::hasColumn('suppliers', 'longitud')) {
                $t->decimal('longitud', 10, 7)->nullable();
            }
        });
    }

    public function down(): void
    {
        foreach (['pagado', 'pagado_fecha', 'recogido_cantidad', 'recogido_fecha'] as $c) {
            if (Schema::hasColumn('supplier_invoice_items', $c)) {
                Schema::table('supplier_invoice_items', fn (Blueprint $t) => $t->dropColumn($c));
            }
        }
        foreach (['latitud', 'longitud'] as $c) {
            if (Schema::hasColumn('suppliers', $c)) {
                Schema::table('suppliers', fn (Blueprint $t) => $t->dropColumn($c));
            }
        }
    }
};
