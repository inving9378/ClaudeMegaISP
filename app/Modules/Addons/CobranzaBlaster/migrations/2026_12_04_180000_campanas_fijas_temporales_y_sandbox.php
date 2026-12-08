<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 2026-12-04 (pedido de Irving) — campañas fijas y temporales, periodo (un día, rango o diario),
 * eliminar las que no están activas y Sandbox de pruebas.
 *
 * cobranza_campanas
 * - `clase`: «temporal» = a quién se le llama sale de condiciones (estado, zona, caja, los que
 *   deben) y se vuelve a calcular cada día; «fija» = clientes elegidos uno por uno, sin importar su
 *   estado (cobranza_campana_clientes).
 * - `periodo`: «dia» (un día), «rango» (del día al día) o «diario» (todos los días, sin fin).
 * - `repetir` (solo fijas): «una_vez» = a cada cliente se le llama una vez en todo el periodo;
 *   «cada_dia» = cada día del periodo se le llama a toda la lista.
 * - `ultima_carga`: el último día que se cargó la lista del día (las que se cargan cada día).
 * - `deleted_at`: eliminar quita la campaña de la lista y del Dashboard; sus llamadas se quedan
 *   en la base y las grabaciones en VoIP.
 *
 * Las campañas que ya se activaron quedan «fija / una vez» con su lista de siempre: así siguen
 * haciendo exactamente lo mismo (llamar una vez a los que se cargaron). Sin fecha fin quedan
 * «diario» (todos los días en su horario hasta acabar la lista, como antes). Los borradores quedan
 * «temporal»; uno sin fecha fin pide elegirla antes de activarse (nada llama cada día sin que
 * alguien lo haya elegido).
 *
 * cobranza_llamadas
 * - `prueba` y `sandbox_contacto_id`: las llamadas del Sandbox van a clientes de prueba que NO son
 *   clientes (pedido de Irving): por eso `client_id` puede quedar vacío. No cuentan en la campaña
 *   ni en el Dashboard.
 * - estado «sin_marcar»: en las que se cargan cada día, la llamada de ayer que no se alcanzó a
 *   marcar se cierra así al cargar la del día.
 *
 * Para dejar `client_id` vacío hay que quitar su llave a `clients` y ponerla de nuevo. Se revisa
 * antes que exista (8-dic): si en una base no está o tiene otro nombre, la migración no se cae a
 * medias, y la llave no se agrega donde no estaba.
 */
return new class extends Migration
{
    private const ESTADOS = "'pendiente','marcando','contestada','no_contesto','ocupado','fallida','pagada','excluida'";

    private const LLAVE_CLIENTE = 'cobranza_llamadas_client_id_foreign';

    public static function tieneLlave(string $tabla, string $llave): bool
    {
        return DB::selectOne(
            "SELECT COUNT(*) AS n FROM information_schema.TABLE_CONSTRAINTS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = ? AND CONSTRAINT_TYPE = 'FOREIGN KEY'",
            [$tabla, $llave]
        )->n > 0;
    }

    public function up(): void
    {
        if (! Schema::hasTable('cobranza_campanas') || ! Schema::hasTable('cobranza_llamadas')) {
            return;
        }

        if (! Schema::hasTable('cobranza_sandbox_contactos')) {
            Schema::create('cobranza_sandbox_contactos', function (Blueprint $table) {
                $table->id();
                $table->string('nombre', 120);
                $table->string('telefono', 20);
                $table->string('numero_cliente', 30)->nullable();
                $table->decimal('saldo', 10, 2)->default(0);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasColumn('cobranza_campanas', 'clase')) {
            Schema::table('cobranza_campanas', function (Blueprint $table) {
                $table->enum('clase', ['temporal', 'fija'])->default('temporal')->after('tipo');
                $table->enum('periodo', ['dia', 'rango', 'diario'])->default('rango')->after('estado');
                $table->enum('repetir', ['una_vez', 'cada_dia'])->default('una_vez')->after('periodo');
                $table->date('ultima_carga')->nullable()->after('fecha_fin');
                $table->softDeletes();
            });

            // Ya activadas: fija / una vez (lo que hacían). Borradores: temporal.
            DB::table('cobranza_campanas')->where('estado', '!=', 'borrador')->update(['clase' => 'fija', 'repetir' => 'una_vez']);
            DB::table('cobranza_campanas')->whereNotNull('fecha_inicio')->whereColumn('fecha_inicio', 'fecha_fin')->update(['periodo' => 'dia']);
            DB::table('cobranza_campanas')->where('estado', '!=', 'borrador')->whereNull('fecha_fin')->update(['periodo' => 'diario']);
        }

        if (! Schema::hasTable('cobranza_campana_clientes')) {
            Schema::create('cobranza_campana_clientes', function (Blueprint $table) {
                $table->unsignedBigInteger('campana_id');
                $table->unsignedBigInteger('client_id');
                $table->timestamp('created_at')->nullable();
                $table->primary(['campana_id', 'client_id']);
                $table->foreign('campana_id')->references('id')->on('cobranza_campanas')->cascadeOnDelete();
                $table->foreign('client_id')->references('id')->on('clients')->cascadeOnDelete();
            });

            // La lista de las que ya se activaron: los clientes que se cargaron.
            DB::statement("INSERT IGNORE INTO cobranza_campana_clientes (campana_id, client_id, created_at)
                SELECT DISTINCT l.campana_id, l.client_id, NOW() FROM cobranza_llamadas l
                JOIN cobranza_campanas c ON c.id = l.campana_id AND c.clase = 'fija'");
        }

        if (! Schema::hasColumn('cobranza_llamadas', 'prueba')) {
            $conLlave = self::tieneLlave('cobranza_llamadas', self::LLAVE_CLIENTE);
            if ($conLlave) {
                Schema::table('cobranza_llamadas', fn (Blueprint $table) => $table->dropForeign(self::LLAVE_CLIENTE));
            }
            DB::statement('ALTER TABLE cobranza_llamadas MODIFY client_id BIGINT UNSIGNED NULL');
            DB::statement('ALTER TABLE cobranza_llamadas MODIFY estado ENUM(' . self::ESTADOS . ",'sin_marcar') NOT NULL DEFAULT 'pendiente'");
            Schema::table('cobranza_llamadas', function (Blueprint $table) use ($conLlave) {
                if ($conLlave) {
                    $table->foreign('client_id', self::LLAVE_CLIENTE)->references('id')->on('clients')->cascadeOnDelete();
                }
                $table->boolean('prueba')->default(false)->after('campana_id');
                $table->unsignedBigInteger('sandbox_contacto_id')->nullable()->after('client_id');
                $table->foreign('sandbox_contacto_id')->references('id')->on('cobranza_sandbox_contactos')->nullOnDelete();
                $table->index(['prueba', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('cobranza_llamadas', 'prueba')) {
            // Las llamadas del Sandbox no tienen cliente: no caben en la tabla de antes.
            DB::table('cobranza_llamadas')->where('prueba', true)->delete();
            DB::table('cobranza_llamadas')->where('estado', 'sin_marcar')->update(['estado' => 'no_contesto']);
            $conLlave = self::tieneLlave('cobranza_llamadas', self::LLAVE_CLIENTE);
            Schema::table('cobranza_llamadas', function (Blueprint $table) use ($conLlave) {
                $table->dropForeign(['sandbox_contacto_id']);
                $table->dropIndex(['prueba', 'created_at']);
                $table->dropColumn(['prueba', 'sandbox_contacto_id']);
                if ($conLlave) {
                    $table->dropForeign(self::LLAVE_CLIENTE);
                }
            });
            DB::statement('ALTER TABLE cobranza_llamadas MODIFY estado ENUM(' . self::ESTADOS . ") NOT NULL DEFAULT 'pendiente'");
            DB::statement('ALTER TABLE cobranza_llamadas MODIFY client_id BIGINT UNSIGNED NOT NULL');
            if ($conLlave) {
                Schema::table('cobranza_llamadas', fn (Blueprint $table) => $table->foreign('client_id', self::LLAVE_CLIENTE)->references('id')->on('clients')->cascadeOnDelete());
            }
        }

        Schema::dropIfExists('cobranza_campana_clientes');

        if (Schema::hasColumn('cobranza_campanas', 'clase')) {
            Schema::table('cobranza_campanas', function (Blueprint $table) {
                $table->dropSoftDeletes();
                $table->dropColumn(['clase', 'periodo', 'repetir', 'ultima_carga']);
            });
        }

        Schema::dropIfExists('cobranza_sandbox_contactos');
    }
};
