<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #3106 — folio de la etiqueta del drop (único por caja de servicio), su historial y la marca de reconexión sin
 * consumo. Solo columnas nullable sobre `mapared_drops`; no toca datos.
 */
return new class extends Migration
{
    private const UNICO = 'mapared_drops_caja_folio_unique';

    public function up(): void
    {
        if (Schema::hasColumn('mapared_drops', 'folio_etiqueta')) {
            return;
        }
        Schema::table('mapared_drops', function (Blueprint $t) {
            $t->string('folio_etiqueta', 40)->nullable();
            $t->json('folio_historial')->nullable();
            $t->timestamp('reconectado_at')->nullable();
            // MySQL admite varios NULL: solo choca un folio repetido en la misma caja.
            $t->unique(['caja_layer_id', 'folio_etiqueta'], self::UNICO);
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('mapared_drops', 'folio_etiqueta')) {
            return;
        }
        Schema::table('mapared_drops', function (Blueprint $t) {
            $t->dropUnique(self::UNICO);
            $t->dropColumn(['folio_etiqueta', 'folio_historial', 'reconectado_at']);
        });
    }
};
