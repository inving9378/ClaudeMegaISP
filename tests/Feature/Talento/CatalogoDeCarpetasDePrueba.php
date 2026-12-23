<?php

namespace Tests\Feature\Talento;

use Illuminate\Support\Facades\Schema;

/**
 * 23-dic-2026: el catálogo de «¿Qué encontraste?» lo siembran tres migraciones: las nueve categorías iniciales, su
 * severidad sugerida y las cuatro carpetas del 25-nov. La base de pruebas no siempre lo trae (sus migraciones constan
 * como corridas y la tabla está vacía), y una prueba que lo daba por hecho fallaba ahí aunque el código estuviera bien.
 *
 * Esto corre esas mismas migraciones dentro de la transacción de la prueba, que las deshace al terminar. Solo escriben
 * datos porque la tabla y su columna «grupo» ya existen; si faltaran, la migración cambiaría la tabla a media prueba
 * (MySQL confirma la transacción en un ALTER), así que en ese caso la prueba se detiene antes.
 */
trait CatalogoDeCarpetasDePrueba
{
    protected function sembrarCatalogoDeCarpetas(): void
    {
        if (! Schema::hasColumn('talento_hallazgo_categorias', 'grupo')) {
            $this->fail('La base de pruebas no tiene talento_hallazgo_categorias.grupo: hay que migrarla antes de correr esta prueba.');
        }

        foreach ([
            '2026_11_10_210000_create_talento_hallazgo_categorias_table.php',
            '2026_11_10_220100_severidad_sugerida_categorias_de_hallazgo.php',
            '2026_11_25_150000_pin_de_planta_externa_en_cuatro_carpetas.php',
        ] as $archivo) {
            (require base_path('app/Modules/Addons/Talento/migrations/' . $archivo))->up();
        }
    }
}
