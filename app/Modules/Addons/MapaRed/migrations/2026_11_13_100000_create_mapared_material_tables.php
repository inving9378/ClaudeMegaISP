<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * #1402 (M-S6) — material del proyecto: catálogo de precios unitarios (MXN) y ajustes (IVA, merma).
 * Aditiva. El seeder de conceptos es genérico y con precio NULL («sin precio»): el usuario captura los suyos.
 * Revertir: down() borra ambas tablas; nada más depende de ellas.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mapared_material_precios')) {
            Schema::create('mapared_material_precios', function (Blueprint $table) {
                $table->id();
                $table->string('clave', 40)->unique();
                $table->string('concepto', 120);
                $table->string('categoria', 40)->index();
                $table->string('unidad', 20)->default('pieza');
                $table->decimal('precio_unitario', 12, 2)->nullable();
                $table->boolean('vigente')->default(true);
                $table->string('notas', 255)->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('mapared_material_ajustes')) {
            Schema::create('mapared_material_ajustes', function (Blueprint $table) {
                $table->id();
                $table->decimal('iva_pct', 5, 2)->default(16);
                $table->decimal('merma_pct', 5, 2)->default(5);
                $table->timestamps();
            });
        }
        if (DB::table('mapared_material_ajustes')->count() === 0) {
            DB::table('mapared_material_ajustes')->insert(['iva_pct' => 16, 'merma_pct' => 5, 'created_at' => now(), 'updated_at' => now()]);
        }

        $now = now();
        $conceptos = [
            ['pigtail', 'Pigtail', 'pigtails_empalmes', 'pieza'],
            ['empalme', 'Empalme (fusión o mecánico)', 'pigtails_empalmes', 'pieza'],
            ['latiguillo', 'Latiguillo (patch cord)', 'latiguillos', 'pieza'],
            ['cable_m', 'Cable de fibra (con holgura y merma)', 'latiguillos', 'metro'],
            ['conector_sc_apc', 'Conector SC/APC', 'conectores_transceivers', 'pieza'],
            ['conector_sc_upc', 'Conector SC/UPC', 'conectores_transceivers', 'pieza'],
            ['conector_lc_apc', 'Conector LC/APC', 'conectores_transceivers', 'pieza'],
            ['conector_lc_upc', 'Conector LC/UPC', 'conectores_transceivers', 'pieza'],
            ['transceiver', 'Transceiver (SFP)', 'conectores_transceivers', 'pieza'],
            ['organizador', 'Organizador de cable', 'rack_canalizacion', 'pieza'],
            ['rejilla_m', 'Accesorios de rejilla', 'rack_canalizacion', 'metro'],
        ];
        foreach ($conceptos as [$clave, $concepto, $categoria, $unidad]) {
            if (! DB::table('mapared_material_precios')->where('clave', $clave)->exists()) {
                DB::table('mapared_material_precios')->insert([
                    'clave' => $clave, 'concepto' => $concepto, 'categoria' => $categoria, 'unidad' => $unidad,
                    'precio_unitario' => null, 'vigente' => true, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mapared_material_precios');
        Schema::dropIfExists('mapared_material_ajustes');
    }
};
