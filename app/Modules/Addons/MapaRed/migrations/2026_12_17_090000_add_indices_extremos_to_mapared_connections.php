<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #3206 — las uniones se buscan por sus dos extremos y no había índice: la consulta recursiva de la
 * ruta de luz recorría toda la tabla en cada paso y la caja se quedaba en «Cargando charola…».
 */
return new class extends Migration
{
    private const TABLA = 'mapared_devices_ports_connections';

    private const INDICES = [
        'mapared_conn_from_idx' => ['from_id', 'from_type'],
        'mapared_conn_to_idx' => ['to_id', 'to_type'],
    ];

    public function up(): void
    {
        foreach (self::INDICES as $nombre => $columnas) {
            if (! $this->existe($nombre)) {
                Schema::table(self::TABLA, fn (Blueprint $t) => $t->index($columnas, $nombre));
            }
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::INDICES) as $nombre) {
            if ($this->existe($nombre)) {
                Schema::table(self::TABLA, fn (Blueprint $t) => $t->dropIndex($nombre));
            }
        }
    }

    private function existe(string $nombre): bool
    {
        return (bool) Schema::getConnection()->select('SHOW INDEX FROM '.self::TABLA.' WHERE Key_name = ?', [$nombre]);
    }
};
