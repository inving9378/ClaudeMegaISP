<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Item #1444 (M3 · F1a, origen #1251) — columna generada VIRTUAL con el nombre que viene en
 * `data` ($.name) + índice, para buscar por nombre sin recorrer el JSON de cada fila.
 * Aditiva: no reescribe datos, no toca controlador ni vistas. VARCHAR(191) utf8mb4, NULL si no hay nombre.
 * (La tabla `mapared_naps` no existe: los NAP viven en mapared_layers.)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('mapared_layers', 'nombre_gen')) {
            DB::statement(
                "ALTER TABLE mapared_layers ADD COLUMN nombre_gen VARCHAR(191) "
                . "CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci "
                . "GENERATED ALWAYS AS (JSON_UNQUOTE(JSON_EXTRACT(`data`, '$.name'))) VIRTUAL"
            );
        }

        if (!$this->tieneIndice()) {
            DB::statement('CREATE INDEX mapared_layers_nombre_gen_idx ON mapared_layers (nombre_gen)');
        }
    }

    public function down(): void
    {
        if ($this->tieneIndice()) {
            DB::statement('DROP INDEX mapared_layers_nombre_gen_idx ON mapared_layers');
        }
        if (Schema::hasColumn('mapared_layers', 'nombre_gen')) {
            DB::statement('ALTER TABLE mapared_layers DROP COLUMN nombre_gen');
        }
    }

    private function tieneIndice(): bool
    {
        return collect(Schema::getIndexes('mapared_layers'))
            ->contains(fn ($i) => $i['name'] === 'mapared_layers_nombre_gen_idx');
    }
};
