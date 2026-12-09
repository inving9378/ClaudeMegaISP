<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #2537 — Entrega a colaborador con confirmación de recibido (extiende #2487). Aditiva: solo agrega columnas;
 * down() quita solo lo agregado. Estados nuevos de inventario_entregas.estado (string): rechazada | vencida.
 */
return new class extends Migration
{
    private const ENT = ['origen', 'vence_at', 'codigo_confirmacion', 'intentos_codigo', 'confirmada_via',
        'excepcion', 'excepcion_motivo', 'excepcion_por_user_id', 'motivo_rechazo'];

    private const LIN = ['forma', 'estado_articulo', 'regreso_at', 'aviso_regreso_at'];

    public function up(): void
    {
        Schema::table('inventario_entregas', function (Blueprint $t) {
            if (! Schema::hasColumn('inventario_entregas', 'origen')) {
                $t->string('origen', 20)->nullable()->after('tipo'); // null = #2487 | colaborador = #2537
                $t->timestamp('vence_at')->nullable();
                $t->string('codigo_confirmacion', 10)->nullable();
                $t->unsignedTinyInteger('intentos_codigo')->default(0);
                $t->string('confirmada_via', 20)->nullable(); // portal | codigo | excepcion
                $t->boolean('excepcion')->default(false);
                $t->text('excepcion_motivo')->nullable();
                $t->unsignedBigInteger('excepcion_por_user_id')->nullable();
                $t->text('motivo_rechazo')->nullable();
                $t->index(['estado', 'vence_at'], 'inv_entregas_estado_vence_idx');
            }
        });
        Schema::table('inventario_entrega_lineas', function (Blueprint $t) {
            if (! Schema::hasColumn('inventario_entrega_lineas', 'forma')) {
                $t->string('forma', 20)->nullable(); // material | herramienta | prestamo
                $t->string('estado_articulo', 20)->nullable(); // nuevo | bueno | usado | danado
                $t->timestamp('regreso_at')->nullable();
                $t->timestamp('aviso_regreso_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('inventario_entrega_lineas', function (Blueprint $t) {
            $cols = array_values(array_filter(self::LIN, fn ($c) => Schema::hasColumn('inventario_entrega_lineas', $c)));
            if ($cols) {
                $t->dropColumn($cols);
            }
        });
        Schema::table('inventario_entregas', function (Blueprint $t) {
            if (Schema::hasColumn('inventario_entregas', 'vence_at')) {
                $t->dropIndex('inv_entregas_estado_vence_idx');
            }
            $cols = array_values(array_filter(self::ENT, fn ($c) => Schema::hasColumn('inventario_entregas', $c)));
            if ($cols) {
                $t->dropColumn($cols);
            }
        });
    }
};
