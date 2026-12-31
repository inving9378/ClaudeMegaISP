<?php

/*
 * Metas por KPI del War Room (item #3896). Cada meta es null (sin meta: la tarjeta no cambia) o un arreglo:
 *   'objetivo'    => número a alcanzar en el periodo,
 *   'menor_mejor' => true si bajar es mejor (p. ej. tickets abiertos); por defecto subir es mejor.
 * Verde = cumple; ámbar = a menos del 20 % de la meta; rojo = más lejos.
 */
return [
    'metas' => [
        'por_cobrar'      => null, // cobranza (monto por cobrar; menor_mejor)
        'tickets_abiertos' => null, // menor_mejor
        'clientes_nuevos' => null,
    ],
];
