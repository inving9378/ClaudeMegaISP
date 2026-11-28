<?php

/** CRM Empresarial — firma (item #566). Sin valores reales: los firmantes de Meganet se capturan por contrato o aquí. */
return [
    // [['nombre' => '...', 'correo' => '...']] — vacío por default: sin ellos no se envía a firma (no se inventan).
    'firmantes_meganet' => [],
    // Copia del documento firmado a las partes por correo (Hub Correo). Apagado por defecto.
    'firma_copia_correo' => (bool) env('CRM_FIRMA_COPIA_CORREO', false),
];
