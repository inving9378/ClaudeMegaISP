<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * La 1.35 se volvió a compilar con la misma versión (19-nov-2026, David al revisarla: «cuando entre a los
 * detalles debería poder cambiar desde ahí las evidencias»). Trae además la parte de la app de #1734 y
 * #1735 (hora de captura y foto reducida a 1600 px), cuyo servidor ya está en main.
 *
 * El APK de meganetV135.apk se reemplazó: aquí se pone su tamaño nuevo y se suman las novedades a la
 * lista de cambios. Si la 1.35 no está registrada, no hace nada.
 */
return new class extends Migration
{
    private const CODIGO = 135;
    private const TAMANO_ANTES = 56602290;
    private const TAMANO = 56609074;

    private const NOVEDADES = [
        '- En el detalle de la orden ves cada evidencia que pide: la que falta la tomas ahí mismo y la que salió mal la quitas o la cambias',
        '- Fotos más ligeras: se reducen antes de ponerles la marca y guardan la hora en que las tomaste',
    ];

    public function up(): void
    {
        $fila = $this->fila();
        if (! $fila) {
            return;
        }

        $faltan = array_values(array_filter(self::NOVEDADES, fn ($l) => ! str_contains((string) $fila->changelog, $l)));
        DB::table('talento_app_releases')->where('id', $fila->id)->update([
            'file_size' => self::TAMANO,
            'changelog' => implode("\n", [...$faltan, ...array_filter([(string) $fila->changelog])]),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        $fila = $this->fila();
        if (! $fila) {
            return;
        }

        $lineas = array_filter(explode("\n", (string) $fila->changelog), fn ($l) => ! in_array($l, self::NOVEDADES, true));
        DB::table('talento_app_releases')->where('id', $fila->id)->update([
            'file_size' => self::TAMANO_ANTES,
            'changelog' => implode("\n", $lineas),
            'updated_at' => now(),
        ]);
    }

    private function fila(): ?object
    {
        if (! Schema::hasTable('talento_app_releases')) {
            return null;
        }

        return DB::table('talento_app_releases')->where('version_code', self::CODIGO)->first();
    }
};
