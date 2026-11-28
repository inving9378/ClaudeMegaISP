<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** #2057 — índices del buscador único del árbol (solo aditivo): equipos por tipo y capas por tipo y nombre. */
return new class extends Migration
{
    private const INDICES = [
        'mapared_devices' => ['mapared_devices_type_name_idx', ['type', 'name']],
        'mapared_layers' => ['mapared_layers_dialog_nombre_idx', ['dialog', 'nombre_gen']],
    ];

    public function up(): void
    {
        foreach (self::INDICES as $tabla => [$nombre, $columnas]) {
            if (!$this->existe($tabla, $nombre)) {
                Schema::table($tabla, fn (Blueprint $t) => $t->index($columnas, $nombre));
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDICES as $tabla => [$nombre]) {
            if ($this->existe($tabla, $nombre)) {
                Schema::table($tabla, fn (Blueprint $t) => $t->dropIndex($nombre));
            }
        }
    }

    private function existe(string $tabla, string $indice): bool
    {
        return collect(Schema::getIndexes($tabla))->contains(fn ($i) => $i['name'] === $indice);
    }
};
