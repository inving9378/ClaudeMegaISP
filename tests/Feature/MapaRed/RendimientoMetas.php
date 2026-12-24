<?php

namespace Tests\Feature\MapaRed;

/**
 * Metas de RendimientoApiTest (#1318). Editables: baseline medido hoy y tope permitido.
 * La prueba falla si consultas SQL o KB de respuesta superan el tope (= baseline × 1.5, es decir
 * ">50% sobre la meta"). Los tiempos (ms) solo se registran, nunca fallan.
 */
final class RendimientoMetas
{
    public const NODOS = 10000;
    public const CLIENTES = 3000;
    public const TOLERANCIA = 0.5; // falla si pasa de la meta en más de 50%

    // endpoint => [consultas SQL, KB de respuesta]
    public const METAS = [
        'projects'  => ['consultas' => 3,   'kb' => 5200],
        // #2057: buscador único (10 por grupo, camino y ramas); antes 8 consultas / 3 KB.
        'buscar'    => ['consultas' => 14,  'kb' => 12],
        'buscar_numero' => ['consultas' => 14, 'kb' => 3],
        'buscar_sin_resultados' => ['consultas' => 12, 'kb' => 1],
        'ficha'     => ['consultas' => 3,   'kb' => 1],
        'trazo'     => ['consultas' => 2,   'kb' => 1],
        // #1371 punto 4: ruta de varios saltos (3 cables, 3 empalmes, 1 splitter). Línea base medida el 14-nov con los
        // puntos 1 y 2 aplicados (antes: 32). El punto 3 de #1371 (no aprobado) la bajaría a ~15.
        'trazo_varios_saltos' => ['consultas' => 27, 'kb' => 1],
        // #1331: línea base al entrar la Fase A (48 de las 59 eran la consulta por hilo).
        // #1338: los cortes salen en una consulta y la troncal precarga lo suyo → 13 (respuesta idéntica).
        'configuracion_site' => ['consultas' => 13, 'kb' => 108],
        // #2050 — carga ligera del site y su estructura empaquetada (línea base al crearlas).
        'configuracion_site_ligero' => ['consultas' => 14, 'kb' => 122],
        'estructura_site' => ['consultas' => 11, 'kb' => 9],
        // #2916 — esqueleto del árbol (#2883) y /layers (#2895), medidos con 10,000 nodos: las consultas no crecen con capas/nodos.
        'esqueleto' => ['consultas' => 3, 'kb' => 3540],
        'layers' => ['consultas' => 1, 'kb' => 1014],
        // #3178 — abrir una caja conectada a su OLT con 32 puertos (antes: una consulta por empalme, ONU, entrada y puerto).
        'caja_completa' => ['consultas' => 33, 'kb' => 30],
        'caja_ficha' => ['consultas' => 20, 'kb' => 6],
        'caja_modelo' => ['consultas' => 31, 'kb' => 40],
    ];
}
