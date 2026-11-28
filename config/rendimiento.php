<?php

/*
 | #1458 (F0 de #1457) — instrumentación de rendimiento. Solo observa; no cambia comportamiento.
 | Interruptor propio, APAGADO por defecto (no depende de APP_ENV).
 */
return [
    'registro' => (bool) env('RENDIMIENTO_REGISTRO', false),

    // Solo registra en log las violaciones de lazy-loading (nunca lanza excepción).
    'lazy_loading' => (bool) env('RENDIMIENTO_LAZY_LOADING', false),

    // Días de retención del log diario (canal 'rendimiento').
    'dias_log' => 7,

    // Una consulta normalizada que se repite >= N veces en una petición cuenta como repetida.
    'umbral_repetidas' => 5,

    // Presupuestos de referencia por petición (el reporte marca lo que los excede).
    'presupuestos' => [
        'consultas' => 50,
        'tiempo_ms' => 800,
        'memoria_mb' => 64,
        'respuesta_kb' => 512,
        'steal_pct' => 10,
    ],
];
