<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 30-nov-2026: la app de campo 1.50 se recompiló con la misma versión (la app ya solo pone el logo; el sello de datos
 * lo pone el servidor). Se reemplazó el APK en descargas; aquí solo se corrige su tamaño registrado.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('talento_app_releases')) {
            DB::table('talento_app_releases')->where('version_code', 150)->update(['file_size' => 56828522, 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('talento_app_releases')) {
            DB::table('talento_app_releases')->where('version_code', 150)->update(['file_size' => 56829446, 'updated_at' => now()]);
        }
    }
};
