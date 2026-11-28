<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Item #1681 (F0-OLT T1) — infraestructura de lectura de OLTs SIN red.
 * Solo tablas nuevas y aditivas. El interruptor nace APAGADO. No toca OLT, SmartOLT ni producción.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('olt_lectura_config')) {
            Schema::create('olt_lectura_config', function (Blueprint $t) {
                $t->id();
                $t->boolean('activa')->default(false); // interruptor global, APAGADO por default
                $t->unsignedSmallInteger('timeout_segundos')->default(30);
                $t->timestamps();
            });
            DB::table('olt_lectura_config')->insert(['activa' => false, 'timeout_segundos' => 30, 'created_at' => now(), 'updated_at' => now()]);
        }

        if (! Schema::hasTable('olt_credenciales')) {
            Schema::create('olt_credenciales', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('olt_id')->unique();
                $t->string('usuario_cifrado', 1024);   // Crypt::encryptString (APP_KEY)
                $t->text('password_cifrado');
                $t->unsignedSmallInteger('puerto')->default(22);
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('olt_lecturas')) {
            Schema::create('olt_lecturas', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('olt_id')->index();
                $t->string('comando', 255);
                $t->longText('salida')->nullable();
                $t->string('estado', 20)->default('ok'); // ok | error | bloqueada
                $t->string('error', 500)->nullable();
                $t->timestamp('leida_at')->nullable();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('olt_lecturas');
        Schema::dropIfExists('olt_credenciales');
        Schema::dropIfExists('olt_lectura_config');
    }
};
