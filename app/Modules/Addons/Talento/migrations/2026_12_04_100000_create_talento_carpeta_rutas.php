<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 4-dic-2026 (jefe de planta externa: «generar varias rutas dentro de la misma carpeta y pueda generar más OT»): las
 * rutas que el jefe dibuja en una carpeta, cada una con su propia orden. Antes la carpeta guardaba una sola, en
 * `talento_recorridos.ruta_trazada` / `ruta_trazada_m` / `ruta_tarea_id`.
 *
 * Aditiva: crea la tabla y copia la ruta que ya tenía cada carpeta como su «Ruta 1» (sin borrar ni cambiar las
 * columnas viejas). La carpeta a la que le quitaron la ruta después de sacarle la orden se copia como ruta quitada,
 * para que esa orden siga sabiendo de qué carpeta salió. Se puede correr otra vez: no copia la carpeta que ya tiene
 * rutas.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('talento_carpeta_rutas')) {
            Schema::create('talento_carpeta_rutas', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('recorrido_id')->index();
                // Número de la ruta dentro de su carpeta («Ruta 2»); no se reusa aunque se quite una.
                $t->unsignedInteger('numero')->default(1);
                $t->string('nombre', 120)->nullable();
                $t->json('puntos');
                $t->unsignedInteger('metros')->default(0);
                // La orden que salió de esta ruta (la última, si se sacó otra al terminar la anterior).
                $t->unsignedBigInteger('tarea_id')->nullable()->index();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->timestamps();
                $t->softDeletes();
            });
        }

        $this->copiarRutasViejas();
    }

    private function copiarRutasViejas(): void
    {
        if (! Schema::hasTable('talento_recorridos')
            || ! Schema::hasColumn('talento_recorridos', 'ruta_trazada')
            || ! Schema::hasColumn('talento_recorridos', 'ruta_tarea_id')) {
            return;
        }

        DB::table('talento_recorridos')
            ->where(fn ($q) => $q->whereNotNull('ruta_trazada')->orWhereNotNull('ruta_tarea_id'))
            ->whereNotIn('id', DB::table('talento_carpeta_rutas')->select('recorrido_id'))
            ->orderBy('id')
            ->get(['id', 'ruta_trazada', 'ruta_trazada_m', 'ruta_tarea_id', 'created_by', 'updated_by', 'created_at', 'updated_at', 'deleted_at'])
            ->each(function ($c) {
                $puntos = json_decode((string) $c->ruta_trazada, true);
                $conRuta = is_array($puntos) && count($puntos) >= 2;
                DB::table('talento_carpeta_rutas')->insert([
                    'recorrido_id' => $c->id,
                    'numero'       => 1,
                    'puntos'       => json_encode($conRuta ? $puntos : []),
                    'metros'       => $conRuta ? (int) $c->ruta_trazada_m : 0,
                    'tarea_id'     => $c->ruta_tarea_id,
                    'created_by'   => $c->created_by,
                    'updated_by'   => $c->updated_by,
                    'created_at'   => $c->created_at ?? now(),
                    'updated_at'   => $c->updated_at ?? now(),
                    // Sin ruta (la quitaron) o carpeta borrada: queda como quitada.
                    'deleted_at'   => $conRuta && $c->deleted_at === null ? null : ($c->deleted_at ?? $c->updated_at ?? now()),
                ]);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('talento_carpeta_rutas');
    }
};
