<?php

return [

    // Conector que habla con las OLTs. Hoy solo SmartOLT por API; un conector nativo se enchufa
    // implementando App\Modules\Addons\GestionRed\Olt\Contratos\ConectorOlt y apuntándolo aquí.
    'conector' => \App\Modules\Addons\GestionRed\Olt\Conectores\SmartOlt\ConectorSmartOlt::class,

    // Pantalla «ONUs configuradas» sobre la capa propia (#2074). En false vuelve la anterior.
    'pantalla_onus_nueva' => (bool) env('OLTS_PANTALLA_ONUS_NUEVA', true),

    // Pestaña «Dashboard» sobre la capa propia (#2074, etapa 2). En false vuelve la anterior.
    'dashboard_nuevo' => (bool) env('OLTS_DASHBOARD_NUEVO', true),

    // Pestañas «Diagnósticos» y «ONUs desconfiguradas» sobre la copia local (#3484). En false vuelven las anteriores.
    'diagnosticos_nuevos' => (bool) env('OLTS_DIAGNOSTICOS_NUEVOS', true),
    'desconfiguradas_nuevas' => (bool) env('OLTS_DESCONFIGURADAS_NUEVAS', true),

    // Pestaña «Configuración» con el diseño nuevo, sin la subpestaña de credenciales (#2074, etapa 4). En false vuelve la anterior.
    'configuracion_nueva' => (bool) env('OLTS_CONFIGURACION_NUEVA', true),

    // Intentos de una acción sobre una ONU (reiniciar, cambiar perfil, autorizar) y espera entre ellos.
    'acciones' => [
        'intentos' => 3,
        'espera_segundos' => [30, 120],
    ],

];
