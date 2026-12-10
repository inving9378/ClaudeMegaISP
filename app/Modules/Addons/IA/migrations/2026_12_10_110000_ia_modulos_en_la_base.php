<?php

use App\Modules\Addons\IA\Services\Conocimiento\ModulosConocimiento;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Módulos del sistema en la Base de conocimiento (corrección de Irving, 2026-12-10).
 *
 * Los registros de los módulos también son conocimiento (los planes, los datos de un cliente, sus
 * tickets…). Todos los módulos entran a la base, cada uno con su nivel, y a cada hija se le dice
 * cuáles puede consultar. La IA los lee en vivo al contestar.
 *
 * - ia_modulos: un renglón por módulo del sistema, con su nivel, si está incluido y las notas que
 *   la IA recibe junto con sus registros. Se llena con los módulos instalados de este servidor; los
 *   que se instalen después aparecen solos.
 * - ia_hijas.modulos: los módulos que cada hija puede consultar. Vacío (null) = los de fábrica de
 *   esa hija (config ia_hijas.fabrica.*.modulos); así nada cambia hasta que alguien lo toque.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ia_modulos')) {
            Schema::create('ia_modulos', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 80)->unique();
                $table->string('nombre', 120);
                $table->enum('nivel', ['publico', 'clientes', 'interno', 'confidencial'])->default('interno');
                $table->boolean('incluido')->default(true);
                $table->text('notas')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('ia_hijas') && !Schema::hasColumn('ia_hijas', 'modulos')) {
            Schema::table('ia_hijas', function (Blueprint $table) {
                $table->json('modulos')->nullable()->after('capacidades');
            });
        }

        $nuevos = app(ModulosConocimiento::class)->sincronizar();
        if (app()->runningInConsole() && !app()->runningUnitTests()) {
            echo "  · módulos en la base de conocimiento: {$nuevos}\n";
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ia_hijas') && Schema::hasColumn('ia_hijas', 'modulos')) {
            Schema::table('ia_hijas', function (Blueprint $table) {
                $table->dropColumn('modulos');
            });
        }
        Schema::dropIfExists('ia_modulos');
    }
};
