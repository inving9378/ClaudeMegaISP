<?php

return [
    // Purga de memoria de JARVIS (#4292): conversaciones y recuerdos sin uso por más de N meses.
    'purga_memoria' => [
        'meses' => (int) env('ASISTENTE_PURGA_MESES', 12),
        // El schedule diario solo se registra con esto en true (después de validar el --dry-run).
        'programada' => (bool) env('ASISTENTE_PURGA_PROGRAMADA', false),
    ],
];
