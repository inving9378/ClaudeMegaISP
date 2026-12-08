<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 2026-12-06 (pedido de Irving) — conmutador de cada campaña: al terminar el mensaje, el cliente
 * marca una tecla y la llamada pasa a un grupo de timbrado o a una extensión, escucha las
 * promociones o se cuelga.
 *
 * `conmutador` (JSON): {"opciones": [{"tecla": "1", "accion": "grupo", "destino": 3, "frase": "…"}],
 * "promociones": "texto propio o null"}. Vacío = sin conmutador, como hasta ahora.
 *
 * A qué número se le llama (Teléfono, Teléfono 2 o los dos) va en `audiencia` (JSON que ya existe):
 * no necesita columna.
 *
 * Solo agrega una columna.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('cobranza_campanas', 'conmutador')) {
            Schema::table('cobranza_campanas', function (Blueprint $t) {
                $t->json('conmutador')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('cobranza_campanas', 'conmutador')) {
            Schema::table('cobranza_campanas', function (Blueprint $t) {
                $t->dropColumn('conmutador');
            });
        }
    }
};
