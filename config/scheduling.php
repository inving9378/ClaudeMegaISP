<?php

return [
    // Aviso de tareas por vencer (#3775). Apagado por default: solo Irving lo prende.
    'aviso_por_vencer' => env('SCHEDULING_AVISO_POR_VENCER', false),
    // Ventana en horas hacia adelante dentro de la cual una tarea se considera «por vencer».
    'aviso_por_vencer_horas' => 24,
];
