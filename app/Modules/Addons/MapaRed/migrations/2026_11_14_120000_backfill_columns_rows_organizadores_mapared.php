<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * #1567 — Relleno aditivo: organizadores (ODF) creados sin data.columns/data.rows
 * (la ruta de catálogo los perdía antes de #1566). Solo escribe esas dos claves en
 * `mapared_devices.data`; no toca puertos, hilos ni conexiones. En dev no hay filas afectadas.
 */
return new class extends Migration
{
    public function up(): void
    {
        $equipos = DB::table('mapared_devices')->where('type', 'organizer')->get(['id', 'data', 'modelo_id']);

        foreach ($equipos as $e) {
            $data = is_string($e->data) ? (json_decode($e->data, true) ?: []) : [];
            if (! empty($data['columns']) && ! empty($data['rows'])) {
                continue;
            }

            $n = 0;
            if ($e->modelo_id) {
                $n = (int) DB::table('mapared_equipo_puerto_plantillas')
                    ->where('modelo_id', $e->modelo_id)->where('vista', 'frente')->sum('cantidad');
            }
            if ($n < 1) {
                $n = (int) DB::table('mapared_puertos')
                    ->where('puertable_id', $e->id)->where('puertable_type', 'like', '%Device')->count();
            }
            if ($n < 1) {
                continue;
            }

            $cols = ! empty($data['columns']) ? (int) $data['columns'] : min(12, $n);
            $data['columns'] = $cols;
            $data['rows'] = ! empty($data['rows']) ? (int) $data['rows'] : (int) ceil($n / $cols);

            DB::table('mapared_devices')->where('id', $e->id)->update(['data' => json_encode($data)]);
        }
    }

    public function down(): void
    {
        // Aditiva: no se revierte (no hay forma de distinguir lo rellenado de lo original).
    }
};
