<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Auditoría de llamadas (11-dic): cada evento de Asterisk busca su llamada por ami_uniqueid y no
 * había índice; con las campañas que cargan su lista cada día, cada evento recorría toda la tabla
 * y el resultado llegaba tarde. Solo agrega el índice.
 */
return new class extends Migration
{
    private const INDICE = 'cobranza_llamadas_ami_uniqueid_index';

    public function up(): void
    {
        if (Schema::hasTable('cobranza_llamadas') && Schema::hasColumn('cobranza_llamadas', 'ami_uniqueid') && ! $this->tieneIndice()) {
            Schema::table('cobranza_llamadas', function (Blueprint $table) {
                $table->index('ami_uniqueid', self::INDICE);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('cobranza_llamadas') && $this->tieneIndice()) {
            Schema::table('cobranza_llamadas', function (Blueprint $table) {
                $table->dropIndex(self::INDICE);
            });
        }
    }

    private function tieneIndice(): bool
    {
        return collect(DB::select('SHOW INDEX FROM cobranza_llamadas'))
            ->contains(fn ($i) => $i->Key_name === self::INDICE);
    }
};
