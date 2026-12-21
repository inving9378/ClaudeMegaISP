<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * App de clientes «Mi Meganet» 2.0 (19-dic-2026): pantallas propias en vez de abrir el portal.
 *
 * - `portal_app_llaves`: la sesión de la app. Se guarda solo la huella (sha256) de la llave; la llave la tiene el
 *   teléfono. Tabla propia y no la de Sanctum a propósito: las rutas de la app de campo aceptan cualquier llave de
 *   Sanctum, y la de un cliente no debe abrir nunca una ruta del personal. `sello` = huella de la contraseña con la
 *   que se entró: si el cliente la cambia, sus sesiones de la app se cierran.
 * - Audiencia de cada promoción: segmentos (crm_segmentos.codigo), estados de pago (al_corriente / con_adeudo /
 *   bloqueado) y servicios (internet / telefonia / paquete / personalizado). Vacío = para todos; con los tres vacíos la
 *   promoción es general.
 *
 * Solo agrega. down() quita lo agregado.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('portal_app_llaves')) {
            Schema::create('portal_app_llaves', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('cliente_portal_id')->index(); // client_main_information.id
                $t->char('huella', 64)->unique();
                $t->char('sello', 64);
                $t->string('dispositivo', 120)->nullable();
                $t->timestamp('usada_at')->nullable();
                $t->timestamp('vence_at')->nullable();
                $t->timestamps();
            });
        }

        if (Schema::hasTable('portal_app_promociones')) {
            Schema::table('portal_app_promociones', function (Blueprint $t) {
                if (! Schema::hasColumn('portal_app_promociones', 'segmentos')) {
                    $t->json('segmentos')->nullable()->after('orden');
                }
                if (! Schema::hasColumn('portal_app_promociones', 'estados_pago')) {
                    $t->json('estados_pago')->nullable()->after('segmentos');
                }
                if (! Schema::hasColumn('portal_app_promociones', 'servicios')) {
                    $t->json('servicios')->nullable()->after('estados_pago');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('portal_app_promociones')) {
            Schema::table('portal_app_promociones', function (Blueprint $t) {
                foreach (['servicios', 'estados_pago', 'segmentos'] as $c) {
                    if (Schema::hasColumn('portal_app_promociones', $c)) {
                        $t->dropColumn($c);
                    }
                }
            });
        }
        Schema::dropIfExists('portal_app_llaves');
    }
};
