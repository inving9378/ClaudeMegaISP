<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 24-dic-2026: el inicio del día guarda desde qué aparato y desde qué red se marcó, y cada sitio de checada puede
 * llevar las redes de internet que son suyas (la oficina). Solo agrega columnas vacías: las marcas anteriores quedan
 * igual. Ver OrigenDeMarcaService.
 */
return new class extends Migration
{
    private const COLUMNAS = [
        'check_in_device'          => 10,  // pc | celular | tablet
        'check_in_os'              => 30,  // Windows, Mac, Linux, Android, iPhone, iPad…
        'check_in_via'             => 30,  // App Talento, Chrome, Edge…
        'check_in_ip'              => 45,
        'check_in_user_agent'      => 255,
    ];

    public function up(): void
    {
        Schema::table('talento_attendances', function (Blueprint $table) {
            foreach (self::COLUMNAS as $columna => $largo) {
                if (! Schema::hasColumn('talento_attendances', $columna)) {
                    $table->string($columna, $largo)->nullable();
                }
            }
            if (! Schema::hasColumn('talento_attendances', 'check_in_network_site_id')) {
                // El sitio al que pertenece la red desde la que marcó (null = otra red o sin dato).
                $table->unsignedBigInteger('check_in_network_site_id')->nullable();
            }
        });
        if (! Schema::hasColumn('talento_work_sites', 'networks')) {
            Schema::table('talento_work_sites', fn (Blueprint $table) => $table->json('networks')->nullable());
        }
    }

    public function down(): void
    {
        $columnas = array_filter([...array_keys(self::COLUMNAS), 'check_in_network_site_id'],
            fn ($c) => Schema::hasColumn('talento_attendances', $c));
        if ($columnas) {
            Schema::table('talento_attendances', fn (Blueprint $table) => $table->dropColumn(array_values($columnas)));
        }
        if (Schema::hasColumn('talento_work_sites', 'networks')) {
            Schema::table('talento_work_sites', fn (Blueprint $table) => $table->dropColumn('networks'));
        }
    }
};
