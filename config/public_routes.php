<?php

/*
 | Lista blanca de rutas públicas justificadas (#1748 F2a / #1768).
 |
 | CheckRoutePermission deja pasar estas rutas sin autenticación ni permiso, igual que
 | su constante PUBLIC_ROUTES (que se conserva intacta). Formato: path con {param}.
 |
 | Solo rutas NO sensibles (UI de lectura, assets, health). PROHIBIDO listar aquí rutas
 | que toquen dinero, permisos o autenticación (webhooks de pago, login, reset, etc.):
 | esas se revisan una a una con Irving. Cada entrada lleva su justificación.
 |
 | Arranca vacía: se llena según la tabla de inventario de F1 (#1748).
 */
return [
    'rutas' => [
        // '/ruta/publica' => 'justificación: por qué es pública y no sensible',
    ],
];
