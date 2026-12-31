<?php

/*
|--------------------------------------------------------------------------
| Control de desarrollo (#2199)
|--------------------------------------------------------------------------
| Funcionalidad que vive fuera de `app/Modules` y que el descubrimiento no puede deducir de un
| manifiesto. Lista tomada del inventario preliminar de docs/bitacora/2026-11-27-item-2198.md.
|
| La clave es el id estable del componente: no se cambia aunque cambie el nombre. Si se quita una
| entrada, o ninguna de sus rutas existe ya, `roadmap:control-descubrir` marca el componente como
| desaparecido (nunca lo borra). Sin rutas = su código vive fuera de este repositorio.
| Todo entra como candidato: clasificarlo es decisión de una persona.
*/

return [

    // #2200 — pantalla y API. Sin definir = automático: encendida fuera de producción y apagada en
    // producción (decisión 1A: la instancia de desarrollo es la fuente). true/false lo fuerza.
    'habilitado' => env('ROADMAP_CONTROL_HABILITADO'),

    // #3463 — registro de corridas de auditoría (`devctl_audit_runs`). Apagado por default: no corre en
    // producción ni en dev hasta que se encienda a propósito.
    'auditoria_habilitada' => env('ROADMAP_CONTROL_AUDITORIA', false),

    'ext' => [
        'ext:asistente-jarvis' => [
            'nombre' => 'Asistente JARVIS', 'tipo' => 'agente_ia',
            'rutas'  => ['app/Services/Asistente', 'app/Http/Controllers/IA'],
        ],
        'ext:facturacion' => [
            'nombre' => 'Facturación', 'tipo' => 'servicio',
            'rutas'  => ['app/Services/Billing'],
        ],
        'ext:mikrotik-red' => [
            'nombre' => 'MikroTik y red', 'tipo' => 'integracion',
            'rutas'  => ['app/Services/Mikrotik', 'app/Services/MikrotikService.php', 'app/Services/NetworkService.php'],
        ],
        'ext:olt' => [
            'nombre' => 'OLT', 'tipo' => 'integracion',
            'rutas'  => ['app/Services/OltDriver', 'app/Services/OLTsService.php'],
        ],
        'ext:monitoreo-dedicados' => [
            'nombre' => 'Monitoreo de enlaces dedicados', 'tipo' => 'proceso',
            'rutas'  => ['app/Services/Metricas'],
        ],
        'ext:ventas' => [
            'nombre' => 'Ventas y comisiones', 'tipo' => 'servicio',
            'rutas'  => ['app/Services/Vendors', 'app/Services/Referrals', 'app/Http/Controllers/Module/Ventas'],
        ],
        'ext:supervision' => [
            'nombre' => 'Supervisión y alcance por equipo', 'tipo' => 'compartido',
            'rutas'  => ['app/Services/Supervision'],
        ],
        'ext:releases-deploy' => [
            'nombre' => 'Versiones y despliegue', 'tipo' => 'servicio',
            'rutas'  => ['app/Services/Release', 'app/Services/Releases', 'app/Services/Deploy', 'app/Services/Updates'],
        ],
        'ext:identidad-seguridad' => [
            'nombre' => 'Identidad y seguridad', 'tipo' => 'compartido',
            'rutas'  => ['app/Services/Security', 'app/Services/Identidad', 'app/Services/Tenant'],
        ],
        'ext:contratables' => [
            'nombre' => 'Servicios contratables', 'tipo' => 'servicio',
            'rutas'  => ['app/Services/Contratable'],
        ],
        'ext:app-campo' => [
            'nombre' => 'Aplicación de campo', 'tipo' => 'modulo',
            'rutas'  => [],
        ],
        'ext:app-clientes' => [
            'nombre' => 'Aplicación de clientes', 'tipo' => 'modulo',
            'rutas'  => [],
        ],
    ],
];
