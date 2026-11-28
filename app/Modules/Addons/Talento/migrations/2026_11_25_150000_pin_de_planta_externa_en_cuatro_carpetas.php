<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 25-nov-2026, pedido del jefe de planta externa: al poner un pin, «¿Qué encontraste?» muestra solo cuatro carpetas y
 * dentro de cada una sus actividades. Cada categoría guarda su carpeta en `grupo`.
 *
 * Las nueve categorías iniciales (#1311) se desactivan, no se borran: los pines y hallazgos que ya las usan las
 * conservan. «¿Qué está mal?» (la descripción) sigue igual en la app.
 */
return new class extends Migration
{
    private const CARPETAS = [
        'Implementación de red' => [
            'Patrullaje',
            'Halar fibra',
            'Realizar 8',
            'Realizar raqueta / loop',
            'Tejer, enrafiar FO',
            'Flejar',
            'Controlar carrete',
            'Rematar FO',
        ],
        'Implementación de cierres de empalme / NAP' => [
            'Sangrar FO',
            'Preparar cierre / NAP',
            'Sangrar buffer',
            'Fusionar',
            'Ordenamiento de FO en charola',
            'Subir cajas hechas raqueta',
        ],
        'Mantenimiento preventivo y correctivo' => [
            'Vigilancia',
            'Corte de FO',
            'Cambio de poste',
            'Corrección de potencias',
            'Reforzamiento',
            'Garantías de servicios dedicados',
            'Cableado estructurado',
            'Migraciones',
            'Depuraciones',
        ],
        'Obra civil' => [
            'Excavación / canalización',
            'Relleno y compactación',
            'Instalación de ductos',
            'Colocación de registros',
            'Instalación de disparos',
            'Colocación de postería',
            'Reposición de banqueta / pavimento',
        ],
    ];

    /** Las de la migración 2026_11_10_210000. */
    private const ANTERIORES = [
        'Poste dañado o inclinado',
        'Fibra colgada o baja',
        'Fibra expuesta o dañada',
        'NAP o cierre abierto o sin etiquetar',
        'Vegetación sobre la fibra',
        'Obra civil requerida',
        'Riesgo por terceros',
        'Robo o vandalismo',
        'Otro',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('talento_hallazgo_categorias')) {
            return;
        }
        if (! Schema::hasColumn('talento_hallazgo_categorias', 'grupo')) {
            Schema::table('talento_hallazgo_categorias', function (Blueprint $table) {
                $table->string('grupo', 120)->nullable()->after('nombre');
            });
        }

        DB::transaction(function () {
            $orden = 1000;
            foreach (self::CARPETAS as $grupo => $actividades) {
                foreach ($actividades as $nombre) {
                    $orden += 10;
                    $datos = ['grupo' => $grupo, 'activo' => true, 'orden' => $orden, 'updated_at' => now()];
                    DB::table('talento_hallazgo_categorias')->where('nombre', $nombre)->exists()
                        ? DB::table('talento_hallazgo_categorias')->where('nombre', $nombre)->update($datos)
                        : DB::table('talento_hallazgo_categorias')->insert($datos + ['nombre' => $nombre, 'created_at' => now()]);
                }
            }

            DB::table('talento_hallazgo_categorias')->whereIn('nombre', self::ANTERIORES)
                ->update(['activo' => false, 'updated_at' => now()]);
        });
    }

    /** Vuelve a las nueve de antes; las actividades quedan desactivadas porque algún pin ya puede usarlas. */
    public function down(): void
    {
        if (! Schema::hasTable('talento_hallazgo_categorias')) {
            return;
        }

        DB::transaction(function () {
            DB::table('talento_hallazgo_categorias')->whereIn('nombre', array_merge(...array_values(self::CARPETAS)))
                ->update(['activo' => false, 'updated_at' => now()]);
            DB::table('talento_hallazgo_categorias')->whereIn('nombre', self::ANTERIORES)
                ->update(['activo' => true, 'updated_at' => now()]);
        });

        if (Schema::hasColumn('talento_hallazgo_categorias', 'grupo')) {
            Schema::table('talento_hallazgo_categorias', function (Blueprint $table) {
                $table->dropColumn('grupo');
            });
        }
    }
};
