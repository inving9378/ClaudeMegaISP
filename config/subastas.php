<?php

return [
    // Tasa de IVA en porcentaje (16 = 16 %). Única fuente: el código no escribe porcentajes.
    'iva_porcentaje' => (float) env('SUBASTAS_IVA_PORCENTAJE', 16),

    // Comisión por omisión cuando ni el lote ni la subasta traen la suya.
    'comision_porcentaje' => (float) env('SUBASTAS_COMISION_PORCENTAJE', 10),
];
