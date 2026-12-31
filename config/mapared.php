<?php

return [

    /*
    | #3088 — cinta de herramientas con pestañas y barras acomodables. Encendida igual en dev y producción;
    | MAPARED_CINTA_HABILITADA=false regresa la barra anterior.
    */
    'cinta_habilitada' => filter_var(env('MAPARED_CINTA_HABILITADA', true), FILTER_VALIDATE_BOOLEAN),

    /*
    | #2397 — bandera de visibilidad (no es permiso): oculta el botón de la persona («Administrar clientes»)
    | de las cajas del mapa. Por defecto visible. MAPARED_OCULTAR_ADMINISTRAR_CLIENTES=true lo oculta.
    */
    // V1.126 (orden de Irving, 9-dic): por defecto, el mismo valor que el .env de dev, para que producción arranque igual que dev.
    'ocultar_administrar_clientes' => filter_var(env('MAPARED_OCULTAR_ADMINISTRAR_CLIENTES', true), FILTER_VALIDATE_BOOLEAN),

    /*
    | #2755/#2767 — bandeja de llegada nueva de la vista trasera (columna Buffer/Hilo).
    | ENCENDIDA por defecto desde el 16-dic (orden de Irving: lo que se ve en dev se ve igual en producción; la V1.139
    | la lleva encendida). Para apagarla: MAPARED_BANDEJA_LLEGADA_HABILITADA=false en el .env.
    */
    'bandeja_llegada_habilitada' => filter_var(env('MAPARED_BANDEJA_LLEGADA_HABILITADA', true), FILTER_VALIDATE_BOOLEAN),

    /*
    | #1608 — fuente de los datos de OLT que ve el mapa (tarjetas, puertos PON, ONUs) a través del contrato
    | FuenteDatosOlt. Hoy «smartolt» (lee lo que sincroniza el módulo OLTs); al llegar el módulo OLT nativo
    | se cambia aquí y el mapa no se toca.
    */
    'fuente_olt' => env('MAPARED_FUENTE_OLT', 'smartolt'),

    /*
    | #3281 — «un cliente por puerto» al asignar: además del catálogo y del mapa, no se ofrece ni se acepta un puerto
    | que la ficha de otro cliente ya tenga puesto. APAGADO por defecto; no toca ni bloquea lo ya duplicado.
    */
    'un_cliente_por_puerto' => filter_var(env('MAPARED_UN_CLIENTE_POR_PUERTO', false), FILTER_VALIDATE_BOOLEAN),

    /*
    | #2345 — al asignar al cliente un puerto de caja NAP (alta o ficha), ligarlo solo en el mapa a ese puerto del
    | splitter. APAGADO por defecto; encendido solo afecta altas y cambios nuevos. Pide la migración de
    | `mapared_ligados_automaticos`. Deshacer: `php artisan mapared:deshacer-ligados-automaticos`.
    */
    'ligado_automatico_nomenclatura' => filter_var(env('MAPARED_LIGADO_AUTOMATICO_NOMENCLATURA', false), FILTER_VALIDATE_BOOLEAN),

    /*
    | #2463 — al ligar al cliente con nomenclatura a una caja NAP, crea solo su drop (caja → domicilio) en
    | `mapared_drops`. APAGADO por defecto (MAPARED_DROP_AUTOMATICO). El umbral marca «revisar» si la distancia
    | caja→domicilio lo supera (no bloquea nada). Pide la migración 2026_12_05_240000.
    */
    'drop_automatico' => filter_var(env('MAPARED_DROP_AUTOMATICO', false), FILTER_VALIDATE_BOOLEAN),
    'drop_umbral_revision_m' => (float) env('MAPARED_DROP_UMBRAL_REVISION_M', 300),

    /*
    | #2225 — árbol del mapa más ligero (opción B de #2196). 'esqueleto' es el interruptor que consulta la
    | pantalla, encendido para todos desde #2228 (MAPARED_ARBOL_ESQUELETO=false vuelve al árbol completo de
    | /projects; en un solo navegador, ?arbol=completo). 'detalle_max': elementos por petición de
    | /projects/detalle (por claves o por página de una rama).
    */
    'arbol' => [
        'esqueleto' => filter_var(env('MAPARED_ARBOL_ESQUELETO', true), FILTER_VALIDATE_BOOLEAN),
        'detalle_max' => 500,
    ],

    /*
    | Zona por bbox+zoom (item #1543, M2 F1a). Config no sensible. Por debajo de
    | 'zoom_umbral_puntos' se devuelven conteos por cuadrícula; desde ahí, puntos.
    */
    'zona' => [
        'zoom_umbral_puntos' => (int) env('MAPARED_ZONA_ZOOM_UMBRAL', 13),
        'max_puntos' => 5000,
        'max_span_grados' => 20,
    ],

    /*
    |--------------------------------------------------------------------------
    | Cobertura vendible (MR-26, item roadmap #9990522)
    |--------------------------------------------------------------------------
    | Radio (en metros) del círculo de cobertura dibujado alrededor de cada NAP
    | con >=1 puerto libre. Consumido por
    | App\Modules\Addons\MapaRed\Services\MapaRedCoberturaService.
    | Default 300 m (#2735, antes 200). Override por entorno: MAPARED_COBERTURA_RADIO_METROS.
    */

    /*
    | #2043 — rejillas del site. Apagado por decisión de Irving (25-nov): el cable entre racks sigue su propio
    | camino. La pantalla de rejillas se retiró en #2088; datos y API siguen. Encendido solo cambia el servidor
    | (material «rejilla por metro» y largo de latiguillo por ruta de rejillas); la pantalla vuelve revirtiendo #2088.
    */
    'rejillas_visibles' => filter_var(env('MAPARED_REJILLAS_VISIBLES', false), FILTER_VALIDATE_BOOLEAN),

    /*
    | #2422 — botón «Empalmes» de mufa, NAP y rack (modelo antiguo mapared_empalmes, vacío; la carta sale vacía).
    | Oculto por defecto. Volver a mostrarlo: MAPARED_BOTON_EMPALMES_ANTIGUO=true. El trazado óptico no se afecta.
    */
    'boton_empalmes_antiguo' => filter_var(env('MAPARED_BOTON_EMPALMES_ANTIGUO', false), FILTER_VALIDATE_BOOLEAN),

    /*
    | #2366 — rutas encendidas en dos colores por tramo (hilo continuo + rayas del buffer, gris punteado sin dato).
    | Apagada por defecto; MAPARED_RUTAS_DOS_COLORES=true la enciende. Apagada, cada ruta va de un solo color como antes.
    */
    // V1.126 (orden de Irving, 9-dic): por defecto, el mismo valor que el .env de dev, para que producción arranque igual que dev.
    'rutas_dos_colores' => filter_var(env('MAPARED_RUTAS_DOS_COLORES', true), FILTER_VALIDATE_BOOLEAN),

    /*
    | #2318 — caja de empalme: «Banderas» es la vista inicial. La vista «Fusiones» y el botón de sincronizar (ocultos por
    | clave desde #2322) se retiraron del código en #2458; sus claves MAPARED_CAJA_MOSTRAR_FUSIONES / _SINCRONIZAR ya no existen.
    | La pantalla recibe estos ajustes en la lectura `completa` de la caja.
    */
    /*
    | #2455 — botón «Ir al otro extremo» en cada entrada de la caja (empalme y servicio, vista Banderas): abre la caja
    | vecina sobre el mismo cable en lugar de la actual, resalta el cable y deja arriba la ruta para volver. Apagado por
    | defecto; encender con MAPARED_CAJA_IR_OTRO_EXTREMO=true. La pantalla lo recibe en la lectura `completa`.
    */
    // V1.126 (orden de Irving, 9-dic): por defecto, el mismo valor que el .env de dev, para que producción arranque igual que dev.
    'ir_otro_extremo' => filter_var(env('MAPARED_CAJA_IR_OTRO_EXTREMO', true), FILTER_VALIDATE_BOOLEAN),

    /*
    | #2456 — acercar/alejar en la charola de las cajas de empalme y de servicio (vista Banderas), con la misma lógica del
    | site: rueda o pinza, botones −/+, «Ajustar a pantalla» y mover arrastrando desde el fondo. El zoom no se guarda.
    | Apagado por defecto; encender con MAPARED_CAJA_ZOOM=true. La pantalla lo recibe en la lectura `completa`.
    */
    // V1.126 (orden de Irving, 9-dic): por defecto, el mismo valor que el .env de dev, para que producción arranque igual que dev.
    'caja_zoom' => filter_var(env('MAPARED_CAJA_ZOOM', true), FILTER_VALIDATE_BOOLEAN),

    'caja_empalme' => [
        // #2460 (pedido de Irving 5-dic) — la pestaña «Equipos y puertos» se puede ocultar: sus funciones viven en Banderas.
        // Visible por defecto (producción no cambia: la clave nace apagada); el 80 la oculta con MAPARED_CAJA_MOSTRAR_EQUIPOS=false.
        // No se borró código.
        // V1.126 (orden de Irving, 9-dic): oculta por defecto, como en el .env de dev.
        'mostrar_equipos' => filter_var(env('MAPARED_CAJA_MOSTRAR_EQUIPOS', false), FILTER_VALIDATE_BOOLEAN),
        // #2418: los paneles laterales «Entrada» (izq./der.) y sus botones de tres rayas quedan ocultos: sus funciones
        // (distancias, quitar cable, agregar cable) ya están en el lienzo. Revertir: MAPARED_CAJA_MOSTRAR_PANELES_ENTRADA=true.
        'mostrar_paneles_entrada' => filter_var(env('MAPARED_CAJA_MOSTRAR_PANELES_ENTRADA', false), FILTER_VALIDATE_BOOLEAN),
    ],

    /*
    | #2011 — pérdidas sugeridas de la caja de servicio (editables). Se usan cuando un empalme/splitter no trae
    | medida real y se marca «estimado». Ver docs/mapared/contrato-caja-servicio.md.
    */
    'caja_servicio' => [
        // #2432 — la ventana de la caja de servicio usa la vista de la caja de empalme (Banderas, sin paneles laterales)
        // más el chip de potencia. Apagado por default: validar en el 8081 antes de activarlo (MAPARED_CAJA_SERVICIO_VISTA_BANDERAS=true).
        // V1.126 (orden de Irving, 9-dic): encendida por defecto, como en el .env de dev.
        'vista_banderas' => filter_var(env('MAPARED_CAJA_SERVICIO_VISTA_BANDERAS', true), FILTER_VALIDATE_BOOLEAN),
        // #2454 (pedido de Irving 5-dic) — la pestaña «Derivación» se oculta: enseña lo mismo que la charola. Apagada por
        // default (pestaña oculta); MAPARED_CAJA_SERVICIO_MOSTRAR_DERIVACION=true la regresa. No se borró código.
        'mostrar_derivacion' => filter_var(env('MAPARED_CAJA_SERVICIO_MOSTRAR_DERIVACION', false), FILTER_VALIDATE_BOOLEAN),
        'perdida_empalme_db' => [
            'fusion' => (float) env('MAPARED_CAJA_PERDIDA_FUSION', 0.1),
            'mecanico' => (float) env('MAPARED_CAJA_PERDIDA_MECANICO', 0.3),
            'conector' => (float) env('MAPARED_CAJA_PERDIDA_CONECTOR', 0.5),
        ],
        'perdida_splitter_db' => ['1:2' => 3.7, '1:4' => 7.2, '1:8' => 10.5, '1:16' => 13.8, '1:32' => 17.2],
    ],

    /*
    | #2169 — calidad de un empalme según su pérdida medida (rombo de la vista «Banderas» de la caja):
    | hasta 'buena_max' va en verde, hasta 'regular_max' en ámbar y por encima en rojo (dB).
    */
    'calidad_empalme_db' => [
        'buena_max' => (float) env('MAPARED_EMPALME_BUENA_MAX_DB', 0.1),
        'regular_max' => (float) env('MAPARED_EMPALME_REGULAR_MAX_DB', 0.3),
    ],

    /*
    | #2087 — pérdidas ópticas por tipo de elemento (bajada) para la potencia de entrada de una caja y el presupuesto.
    | Mismas claves que Optica\CatalogoOptico (sobrescriben sus valores); dB, y dB/km en la fibra.
    */
    'optica' => [
        'troncal_db_km' => (float) env('MAPARED_OPTICA_FIBRA_DB_KM', 0.25),
        'latiguillo_olt_db' => (float) env('MAPARED_OPTICA_LATIGUILLO_OLT_DB', 0.30),
        'organizador_frontal_trasera_db' => (float) env('MAPARED_OPTICA_ORGANIZADOR_DB', 0.30),
        'organizador_fusion_pigtail_db' => (float) env('MAPARED_OPTICA_PIGTAIL_DB', 0.10),
        'fusion_db' => (float) env('MAPARED_OPTICA_FUSION_DB', 0.10),
        'empalme_intermedio_db' => (float) env('MAPARED_OPTICA_EMPALME_INTERMEDIO_DB', 0.10),
        'drop_db' => (float) env('MAPARED_OPTICA_DROP_DB', 0.6),
        // #2856 — semáforo de la desviación (declarada − esperada), dB: verde hasta ±verde, ámbar hasta ±ámbar, rojo más allá.
        'desviacion_verde_db' => (float) env('MAPARED_OPTICA_DESVIACION_VERDE_DB', 1.0),
        'desviacion_ambar_db' => (float) env('MAPARED_OPTICA_DESVIACION_AMBAR_DB', 2.0),
        'splitter_db' => [2 => 3.7, 4 => 7.2, 8 => 10.5, 16 => 13.8, 32 => 17.1, 64 => 20.5],
    ],

    /*
    | #3104 — carga estimada de la OLT: ONU activas por puerto PON contra esta capacidad nominal (128 = GPON).
    */
    'carga_olt' => [
        'onus_por_puerto' => (int) env('MAPARED_CARGA_OLT_ONUS_POR_PUERTO', 128),
    ],

    /*
    | #2810 (F1a de #2806) — respaldos típicos del servicio PotenciaCajaCalculoService. Solo se usan si el
    | CatalogoOptico no trae el dato; nunca pisan al catálogo ni a un dato capturado.
    */
    'potencia_caja' => [
        // #3338 — margen (±dB) de «Real contra declarado» en la ficha de la caja. Informativo.
        'margen_declarado_db' => (float) env('MAPARED_POTENCIA_CAJA_MARGEN_DECLARADO_DB', 1.5),
        'respaldos' => [
            'drop_db' => (float) env('MAPARED_POTENCIA_CAJA_RESPALDO_DROP_DB', 0.6),
            'conectores_acometida' => (int) env('MAPARED_POTENCIA_CAJA_RESPALDO_CONECTORES', 2),
            'fibra_db_km' => (float) env('MAPARED_POTENCIA_CAJA_RESPALDO_FIBRA_DB_KM', 0.28),
            'conector_db' => (float) env('MAPARED_POTENCIA_CAJA_RESPALDO_CONECTOR_DB', 0.30),
        ],
    ],

    /*
    | #3072 — lectura automática de potencia de cada caja de servicio (guardada como captura 'automatica').
    | Apagada por defecto hasta que se vea la prueba en dev. Todo configurable; nada fijo en código.
    */
    'potencia_auto' => [
        'habilitado' => filter_var(env('MAPARED_POTENCIA_AUTO_HABILITADO', false), FILTER_VALIDATE_BOOLEAN),
        'intervalo_dias' => (int) env('MAPARED_POTENCIA_AUTO_INTERVALO_DIAS', 30), // 7–180
        'hora_inicio' => env('MAPARED_POTENCIA_AUTO_HORA_INICIO', '01:00'),
        'hora_fin' => env('MAPARED_POTENCIA_AUTO_HORA_FIN', '05:00'),
        'lote' => (int) env('MAPARED_POTENCIA_AUTO_LOTE', 5),
        'pausa_lote_seg' => (int) env('MAPARED_POTENCIA_AUTO_PAUSA_LOTE_SEG', 60),
        'tope_cajas_por_minuto' => (int) env('MAPARED_POTENCIA_AUTO_TOPE_CAJAS_MIN', 5),
        'reintentos' => (int) env('MAPARED_POTENCIA_AUTO_REINTENTOS', 3),
        'espera_inicial_seg' => (int) env('MAPARED_POTENCIA_AUTO_ESPERA_SEG', 5), // se duplica en cada reintento
    ],

    /*
    | #1903 — troncales cercanas a un site (radio por defecto y tope, en metros).
    */
    'troncales_cercanas' => [
        'radio_m' => (int) env('MAPARED_TRONCALES_CERCANAS_M', 200),
        'radio_max_m' => 1000,
    ],

    'cobertura' => [
        'radio_metros' => (int) env('MAPARED_COBERTURA_RADIO_METROS', 300),
    ],

    /*
    |--------------------------------------------------------------------------
    | Flujo animado — piloto (MR flujo animado Fase 1a, item roadmap #9990752)
    |--------------------------------------------------------------------------
    | Feature flag OFF por default. 'flujo_animado_pilot_route_id' fija el id de
    | la route/polyline piloto; null = sin piloto, el frontend elige la primera
    | que encuentre con líneas reales (Fase 1b/siguientes, no implementado aquí).
    */

    // V1.126 (orden de Irving, 9-dic): por defecto, el mismo valor que el .env de dev, para que producción arranque igual que dev.
    'flujo_animado_enabled' => filter_var(env('MAPARED_FLUJO_ANIMADO_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
    'flujo_animado_pilot_route_id' => env('MAPARED_FLUJO_ANIMADO_PILOT_ROUTE_ID', null),

    /*
    |--------------------------------------------------------------------------
    | Flujo animado — multi-piloto (MR flujo animado Fase 2a, item roadmap #9990754)
    |--------------------------------------------------------------------------
    | Generaliza 'flujo_animado_pilot_route_id' (un solo id) a una LISTA de rutas,
    | cada una con su propio estado/tipo. Formato de MAPARED_FLUJO_ANIMADO_PILOTS:
    | JSON de un arreglo de objetos {"route_id":..,"estado":"est-ok|est-degradado|
    | est-critico|est-caido","tipo":"troncal|derivacion"}. Ej.:
    | MAPARED_FLUJO_ANIMADO_PILOTS='[{"route_id":123,"estado":"est-ok","tipo":"troncal"}]'
    | Si falta o el JSON es inválido, queda en [] y el frontend cae al fallback de
    | Fase 1 (un solo pilotRouteId con clases fijas) — no rompe ambientes viejos.
    */

    'flujo_animado_pilots' => (function () {
        // V1.126 (orden de Irving, 9-dic): por defecto, las 4 rutas piloto del .env de dev (ids de la red cargada de producción).
        $raw = env('MAPARED_FLUJO_ANIMADO_PILOTS', '[{"route_id":5732,"estado":"est-ok","tipo":"troncal"},{"route_id":8453,"estado":"est-degradado","tipo":"derivacion"},{"route_id":8454,"estado":"est-critico","tipo":"derivacion"},{"route_id":8471,"estado":"est-caido","tipo":"derivacion"}]');
        if (!$raw) {
            return [];
        }
        $decoded = json_decode($raw, true);
        return (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) ? $decoded : [];
    })(),

    /*
    |--------------------------------------------------------------------------
    | Auto-drop al activar servicio (M6 Fase 2, item roadmap #1300)
    |--------------------------------------------------------------------------
    | OFF por default. Al activarse un servicio de internet se encola
    | CrearEnlaceServicioActivacionJob, que intenta crear el drop cliente↔puerto NAP.
    | Los fallos van a Log y nunca bloquean la activación. Override: MAPARED_AUTO_DROP.
    */

    'auto_drop_enabled' => filter_var(env('MAPARED_AUTO_DROP', false), FILTER_VALIDATE_BOOLEAN),

    /*
    |--------------------------------------------------------------------------
    | Disposición de equipos en el rack (#1331, Fase A de #1330)
    |--------------------------------------------------------------------------
    | Capacidad por defecto de un rack, alturas por defecto de cada tipo de equipo (U) y el
    | ancho de la franja reservada bajo cada fila de puertos para el canal de las líneas de la
    | Fase C (8–10 px). La franja se suma a la altura DIBUJADA del equipo, nunca a alto_u.
    */
    'disposicion' => [
        'capacidad_rack_u' => (int) env('MAPARED_RACK_CAPACIDAD_U', 42),
        'canal_px' => (int) env('MAPARED_CANAL_PX', 8),
        'alto_u_por_tipo' => [
            'router' => 1,
            'switch' => 1,
            'splitter' => 1,
            'olt' => 2,
        ],
        // Organizador: 1U por cada N puertos por lado (12→1, 48→2, 96→4, 144→6).
        'puertos_por_u_organizador' => 24,
        // #1332 (Fase B) — lienzo del site: arrastre directo de racks y entradas.
        // Pasillo mínimo entre racks: que quepan los carriles paralelos de las líneas de la Fase C.
        'pasillo_px' => (int) env('MAPARED_PASILLO_PX', 80),
        // Separación mínima cuando una de las dos cajas es una entrada (troncal).
        'margen_px' => (int) env('MAPARED_MARGEN_PX', 10),
        // Ajuste a cuadrícula al soltar y orilla mínima (arriba/izquierda) del lienzo.
        'cuadricula_px' => 10,
        'min_px' => 20,
    ],

    /*
    | #2423 — franja de drops en la parte baja de «Configurar caja de empalme» (vista Banderas): una banderita por
    | cable drop con el ID del cliente, su estado y el domicilio del cable que queda suelto. Apagada por defecto;
    | MAPARED_FRANJA_DROPS_ENABLED=true la enciende (la tira vieja del pie de «Banderas» se oculta mientras tanto).
    */
    // V1.126 (orden de Irving, 9-dic): por defecto, el mismo valor que el .env de dev, para que producción arranque igual que dev.
    'franja_drops_enabled' => filter_var(env('MAPARED_FRANJA_DROPS_ENABLED', true), FILTER_VALIDATE_BOOLEAN),

    /*
    | #3106 — al liberar una salida de caja el cable sigue en el domicilio: el drop queda «dejado» (instalado sin
    | cliente) en vez de retirarse. MAPARED_LIBERAR_DEJA_DROP=false vuelve al comportamiento anterior.
    */
    'liberar_deja_drop' => filter_var(env('MAPARED_LIBERAR_DEJA_DROP', true), FILTER_VALIDATE_BOOLEAN),

    /*
    | #3149 — al cerrar un cambio de domicilio se pregunta si se retiró el drop anterior. La app de campo lleva su
    | propio interruptor, apagado hasta que la versión publicada traiga los botones Sí/No.
    */
    'pregunta_drop_domicilio' => filter_var(env('MAPARED_PREGUNTA_DROP_DOMICILIO', true), FILTER_VALIDATE_BOOLEAN),
    'pregunta_drop_domicilio_app' => filter_var(env('MAPARED_PREGUNTA_DROP_DOMICILIO_APP', false), FILTER_VALIDATE_BOOLEAN),
    'tipos_orden_cambio_domicilio' => [4], // talento_work_order_types: Reubicación
    // Aviso «ya hay un drop aquí» al crear una instalación (MAPARED_AVISO_DROP=false lo apaga).
    'aviso_drop' => filter_var(env('MAPARED_AVISO_DROP', true), FILTER_VALIDATE_BOOLEAN),
    'aviso_drop_metros' => (int) env('MAPARED_AVISO_DROP_METROS', 30),
    'tipos_orden_instalacion' => [1], // talento_work_order_types: Instalación nueva

    // #2391 — carpeta (fuera del repo) del respaldo previo al ligado por lotes de nomenclatura.
    'nomenclatura_respaldo_dir' => env('MAPARED_NOMENCLATURA_RESPALDO_DIR', '/var/backups/megaisp-nomenclatura'),

    /*
    | #2461 — candado doble para escribir con los comandos de datos del mapa fuera de dev (Support\CandadoAplicarProduccion).
    | En dev no aplica. En producción `--aplicar` exige: la variable TEMPORAL de abajo, la frase escrita en el comando y un
    | respaldo verificado (mapared:respaldar-tablas) con menos de `respaldo_minutos`. No se cambia APP_ENV de producción.
    | Al cerrar la ventana se quita MAPARED_PERMITIR_APLICAR_PRODUCCION del .env y los comandos vuelven a negarse.
    */
    // #3115: herramienta «Orden de capas» del panel «Capas» (MAPARED_ORDEN_CAPAS=false la oculta).
    'orden_capas' => filter_var(env('MAPARED_ORDEN_CAPAS', true), FILTER_VALIDATE_BOOLEAN),

    'aplicar_produccion' => [
        'permitir' => filter_var(env('MAPARED_PERMITIR_APLICAR_PRODUCCION', false), FILTER_VALIDATE_BOOLEAN),
        'respaldo_minutos' => (int) env('MAPARED_APLICAR_RESPALDO_MINUTOS', 60),
        'respaldo_dir' => env('MAPARED_APLICAR_RESPALDO_DIR', env('MAPARED_NOMENCLATURA_RESPALDO_DIR', '/var/backups/megaisp-nomenclatura')),
        'bitacora' => storage_path('logs/mapared-aplicar-produccion.log'),
    ],

    /*
    | #3274 — trazo estimado caja→cliente por postes: salto máximo entre dos puntos seguidos (metros) y cuánto puede
    | apartarse un poste de la recta caja→cliente (fracción del largo de la recta; 0.30 = 30 %).
    */
    'drop_postes' => [
        'tramo_max_m' => 100,
        'desvio_max_fraccion' => 0.30,
    ],


    // #3276 — carpeta de csv y respaldos de `mapared:entradas-renumerar` (fuera del repo).
    'renumerar_dir' => storage_path('app/mapared/renumerar'),

    /*
    | #3375 (fase 2a de #3367) — identidad de la caja al ligar nomenclatura: distrito+zona+caja. Con el flag
    | encendido, solo cuentan las cajas del distrito de la fila (sin caja en ese distrito = sin_caja; 2 o más
    | = clave_repetida, a revisión manual). Apagado por default: el criterio anterior no cambia.
    */
    'ligar_nomenclatura_clave_con_distrito' => filter_var(env('MAPARED_LIGAR_NOMENCLATURA_CLAVE_CON_DISTRITO', false), FILTER_VALIDATE_BOOLEAN),

    /*
    | #3525 (seguimiento de #3023) — decisión de Irving: en fase 1 la ficha de potencia solo lee lo almacenado;
    | las consultas en vivo (SmartOLT/OLT) se evalúan en fase 2. Apagado por default; encenderlo restaura la
    | lectura en vivo con su enfriamiento por caja.
    */
    'potencia_lectura_vivo' => filter_var(env('MAPARED_POTENCIA_LECTURA_VIVO', false), FILTER_VALIDATE_BOOLEAN),
];
