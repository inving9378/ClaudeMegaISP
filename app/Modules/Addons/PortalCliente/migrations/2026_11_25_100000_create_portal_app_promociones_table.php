<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Promociones de la app de clientes (25-nov-2026, plática Irving–David): un aviso al abrir la app que el cliente
 * cierra, y un carrusel abajo con las vigentes. Se dan de alta en Configuración → Portal Cliente → Promociones de la
 * app. La imagen se guarda con el servicio de imágenes del portal (tipo «promocion»). Solo agrega una tabla.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('portal_app_promociones')) {
            return;
        }

        Schema::create('portal_app_promociones', function (Blueprint $table) {
            $table->id();
            $table->string('titulo', 80);
            $table->string('texto', 240)->nullable();
            $table->unsignedBigInteger('imagen_id');
            // Una ruta del portal («/servicios») se abre dentro de la app; una liga https, en el navegador.
            $table->string('enlace', 500)->nullable();
            $table->date('desde')->nullable();
            $table->date('hasta')->nullable();
            $table->boolean('al_abrir')->default(false);
            $table->boolean('activa')->default(true);
            $table->unsignedSmallInteger('orden')->default(0);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->foreign('imagen_id')->references('id')->on('portal_cliente_apariencia_imagenes');
            $table->index(['activa', 'desde', 'hasta']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portal_app_promociones');
    }
};
