<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Item #1200, Fase E3 — copia de quiénes eran al asignar una orden a un equipo.
 *
 * Cada fila de talento_order_participants (#1325: responsable = principal, auxiliares =
 * participante) guarda además el equipo de origen y quién asignó. Es una COPIA: si después el
 * equipo cambia de integrantes, las órdenes ya asignadas no se reescriben.
 *
 * Aditiva e idempotente; down() quita solo lo que agrega.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('talento_order_participants', 'equipo_id')) {
            Schema::table('talento_order_participants', function (Blueprint $table) {
                $table->unsignedBigInteger('equipo_id')->nullable()->after('aporte');
                $table->unsignedBigInteger('asignado_por')->nullable()->after('equipo_id');
                $table->foreign('equipo_id', 'top_equipo_fk')
                    ->references('id')->on('talento_equipos')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('talento_order_participants', 'equipo_id')) {
            Schema::table('talento_order_participants', function (Blueprint $table) {
                $table->dropForeign('top_equipo_fk');
                $table->dropColumn(['equipo_id', 'asignado_por']);
            });
        }
    }
};
