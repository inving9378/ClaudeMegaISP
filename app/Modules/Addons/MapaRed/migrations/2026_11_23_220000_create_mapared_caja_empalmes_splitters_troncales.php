<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #2011 (tramo a de #2010) — modelo de la caja de servicio con empalmes, splitter en charola y troncal en dos
 * entradas. SOLO aditiva (tablas nuevas + 2 columnas nulas). Ver docs/mapared/contrato-caja-servicio.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mapared_caja_troncales')) {
            Schema::create('mapared_caja_troncales', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('layer_id')->index();
                $t->unsignedBigInteger('ruta_id')->index();
                $t->string('nombre', 120)->nullable();
                $t->timestamps();
                $t->unique(['layer_id', 'ruta_id'], 'caja_troncal_unica');
            });
        }

        if (Schema::hasTable('mapared_caja_entradas')) {
            Schema::table('mapared_caja_entradas', function (Blueprint $t) {
                if (! Schema::hasColumn('mapared_caja_entradas', 'troncal_id')) {
                    $t->unsignedBigInteger('troncal_id')->nullable()->index();
                }
                if (! Schema::hasColumn('mapared_caja_entradas', 'extremo')) {
                    $t->string('extremo', 1)->nullable();
                }
            });
            if (! $this->hayIndice('mapared_caja_entradas', 'caja_entrada_extremo_unico')) {
                Schema::table('mapared_caja_entradas', fn (Blueprint $t) => $t->unique(['troncal_id', 'extremo'], 'caja_entrada_extremo_unico'));
            }
        }

        if (! Schema::hasTable('mapared_caja_splitters')) {
            Schema::create('mapared_caja_splitters', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('layer_id')->index();
                $t->unsignedBigInteger('splitter_id')->unique('caja_splitter_unico'); // mapared_devices (splitter)
                $t->unsignedBigInteger('charola_id')->nullable()->index();            // mapared_devices (charole)
                $t->string('ratio', 6);                                               // 1:2 | 1:4 | 1:8 | 1:16 | 1:32
                $t->decimal('perdida_insercion_db', 5, 2)->nullable();
                $t->boolean('estimado')->default(true);
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('mapared_caja_empalmes')) {
            Schema::create('mapared_caja_empalmes', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('layer_id')->index();
                $t->unsignedBigInteger('charola_id')->nullable()->index();
                $t->string('union', 14);                                              // buffer_buffer | hilo_hilo | hilo_splitter
                $t->string('tipo', 10);                                               // fusion | mecanico | conector
                $t->decimal('perdida_db', 5, 2)->default(0);
                $t->boolean('estimado')->default(true);
                $t->unsignedBigInteger('medido_por')->nullable();
                $t->timestamp('medido_en')->nullable();
                $t->string('grupo', 36)->nullable()->index();
                $t->string('nota', 255)->nullable();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('mapared_caja_empalme_extremos')) {
            Schema::create('mapared_caja_empalme_extremos', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('empalme_id')->index();
                $t->unsignedTinyInteger('orden');
                $t->unsignedBigInteger('caja_hilo_id')->nullable();
                $t->unsignedBigInteger('splitter_id')->nullable();
                $t->unsignedSmallInteger('splitter_puerto')->nullable();             // 0 = entrada, 1..N = salidas
                $t->timestamps();
                $t->unique('caja_hilo_id', 'caja_empalme_hilo_unico');                // un hilo no puede estar en dos empalmes
                $t->unique(['splitter_id', 'splitter_puerto'], 'caja_empalme_puerto_unico');
            });
        }
    }

    private function hayIndice(string $tabla, string $nombre): bool
    {
        return collect(Schema::getIndexes($tabla))->contains(fn ($i) => $i['name'] === $nombre);
    }

    public function down(): void
    {
        Schema::dropIfExists('mapared_caja_empalme_extremos');
        Schema::dropIfExists('mapared_caja_empalmes');
        Schema::dropIfExists('mapared_caja_splitters');
        if (Schema::hasTable('mapared_caja_entradas')) {
            Schema::table('mapared_caja_entradas', function (Blueprint $t) {
                if ($this->hayIndice('mapared_caja_entradas', 'caja_entrada_extremo_unico')) {
                    $t->dropUnique('caja_entrada_extremo_unico');
                }
                foreach (['troncal_id', 'extremo'] as $c) {
                    if (Schema::hasColumn('mapared_caja_entradas', $c)) {
                        $t->dropColumn($c);
                    }
                }
            });
        }
        Schema::dropIfExists('mapared_caja_troncales');
    }
};
