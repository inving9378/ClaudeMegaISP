<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Quién ve TODOS los almacenes (#2374)
    |--------------------------------------------------------------------------
    | Por defecto (true) basta el permiso de la pantalla de almacenes (inventory_store_view_inventory_store),
    | como antes de #2374: nadie pierde lo que hoy ve (Mostrador incluido).
    | En false: solo super-administrator, DESARROLLADOR y quien tenga el permiso nuevo inventory_store_view_all ven todos; el
    | resto ve solo los almacenes donde es responsable o miembro (lista «Personas con acceso»).
    | Pendiente de Irving: si Mostrador recibe inventory_store_view_all antes de apagarla.
    */
    'ver_todos_con_permiso_de_pantalla' => filter_var(env('INVENTARIO_VER_TODOS_CON_PERMISO_DE_PANTALLA', true), FILTER_VALIDATE_BOOLEAN),

    /*
    |--------------------------------------------------------------------------
    | Candado por nivel en cada almacén (#2375)
    |--------------------------------------------------------------------------
    | En true, el servidor exige el nivel de la persona en el almacén: el operador entrega y recibe
    | devoluciones; solo el responsable edita, borra y ajusta (403 si no). Quien ve todos los almacenes
    | sin ser miembro queda como visor. Apagado (por defecto) todo funciona como antes de #2375: solo los
    | permisos de cada pantalla, y la pantalla muestra todos los botones.
    */
    /*
    | Salvaguarda del candado (V1.126, orden de Irving 9-dic): con el candado encendido, quien no tiene nivel propio en un
    | almacén (no es miembro ni su responsable de siempre) conserva el acceso de hoy —solo los permisos de cada pantalla—
    | hasta que se le asigne un nivel ahí. Producción sube sin miembros asignados: así nadie pierde lo que ya hacía.
    | Asignar «visor» u «operador» es lo que limita. false = candado estricto (sin nivel = solo ve, con «Ver todos»).
    */
    'candado_sin_nivel_conserva_acceso' => filter_var(env('INVENTARIO_CANDADO_SIN_NIVEL_CONSERVA_ACCESO', true), FILTER_VALIDATE_BOOLEAN),

    // V1.126 (orden de Irving, 9-dic): encendida por defecto, como en el .env de dev.
    'candado_por_nivel' => filter_var(env('INVENTARIO_CANDADO_POR_NIVEL', true), FILTER_VALIDATE_BOOLEAN),

    /*
    |--------------------------------------------------------------------------
    | Corregir movimientos (#2615)
    |--------------------------------------------------------------------------
    | Encendido por defecto (#3372): es la forma normal de corregir. En Inventario › Movimientos aparece «Corregir» para quien administra
    | movimientos (y, con el candado por nivel, solo el responsable del almacén). No edita ni borra: crea un
    | movimiento contrario que dice cuál corrige y por qué, y ese movimiento es el único que ajusta la existencia.
    */
    'corregir_movimientos' => filter_var(env('INVENTARIO_CORREGIR_MOVIMIENTOS', true), FILTER_VALIDATE_BOOLEAN),

    /*
    |--------------------------------------------------------------------------
    | Holgura del drop (#2448, fase 3 de #2427) — SOLO CÁLCULO
    |--------------------------------------------------------------------------
    | Metros sugeridos = longitud_m + el mayor de (porcentaje × longitud_m, mínimo_m).
    | No descuenta ni mueve existencias.
    */
    'holgura_drop' => [
        'porcentaje' => (float) env('INVENTARIO_HOLGURA_DROP_PORCENTAJE', 10),
        'minimo_m' => (float) env('INVENTARIO_HOLGURA_DROP_MINIMO_M', 5),
    ],

    /*
    |--------------------------------------------------------------------------
    | Reporte semanal al responsable (#2376, fase 3 de #2373)
    |--------------------------------------------------------------------------
    | Día, hora y activo se guardan en `settings` (pantalla «Reporte semanal»). El ENVÍO real por correo
    | queda apagado salvo que esta clave sea true: en dev solo hay vista previa (comando --vista-previa).
    */
    'reporte_semanal_envio_real' => filter_var(env('INVENTARIO_REPORTE_SEMANAL_ENVIO_REAL', false), FILTER_VALIDATE_BOOLEAN),

    /*
    |--------------------------------------------------------------------------
    | Consumo automático por instalación (#2484, Paso 2 de #2427)
    |--------------------------------------------------------------------------
    | Apagado por defecto. Encendido: la orden con tipo que tenga plantilla de consumo prellena el material
    | usado, y quien declare más de lo sugerido debe dar motivo. Metros: tolerancia % antes de pedir motivo.
    | Metros sin drop medido usan el valor de la plantilla y quedan «sin medir».
    */
    'consumo_automatico' => [
        // V1.126 (orden de Irving, 9-dic): encendida por defecto, como en el .env de dev.
        'activo' => filter_var(env('INVENTARIO_CONSUMO_AUTOMATICO', true), FILTER_VALIDATE_BOOLEAN),
        'tolerancia_metros_pct' => (float) env('INVENTARIO_CONSUMO_TOLERANCIA_METROS_PCT', 10),
        'motivos' => [
            'tramo_mas_largo' => 'Tramo más largo que el previsto',
            'pieza_danada' => 'Pieza dañada',
            'herraje_extra' => 'Herraje extra por poste o estructura',
            'cambio_ruta' => 'Cambio de ruta',
            'retrabajo' => 'Re-trabajo',
            'otro' => 'Otro (explicar)',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Conteo físico cíclico (#2485)
    |--------------------------------------------------------------------------
    | Apagado por defecto (INVENTARIO_CONTEOS_ACTIVO=true en el .env de dev para usarlo). El ajuste nunca es automático.
    | Sugerencias: el `top_pct` de artículos con más movimientos en `ventana_dias` se cuenta cada `dias_alta`;
    | el resto cada `dias_resto`. Solo sugiere, no crea conteos.
    */
    'conteos' => [
        'activo' => filter_var(env('INVENTARIO_CONTEOS_ACTIVO', false), FILTER_VALIDATE_BOOLEAN),
        'top_pct' => (float) env('INVENTARIO_CONTEOS_TOP_PCT', 20),
        'ventana_dias' => (int) env('INVENTARIO_CONTEOS_VENTANA_DIAS', 90),
        'dias_alta' => (int) env('INVENTARIO_CONTEOS_DIAS_ALTA', 7),
        'dias_resto' => (int) env('INVENTARIO_CONTEOS_DIAS_RESTO', 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | Alertas de mínimo y «Por reabastecer» (#2486)
    |--------------------------------------------------------------------------
    | Apagada por defecto (encendida en dev vía .env). Solo sugiere: no hace pedidos ni compras.
    | Sugerido = max(0, máximo − existencia + consumo semanal promedio × semanas_reposicion).
    */
    'alertas_minimo' => [
        'activo' => filter_var(env('INVENTARIO_ALERTAS_MINIMO', false), FILTER_VALIDATE_BOOLEAN),
        'semanas_consumo' => (int) env('INVENTARIO_ALERTAS_SEMANAS_CONSUMO', 4),
        'semanas_reposicion' => (float) env('INVENTARIO_ALERTAS_SEMANAS_REPOSICION', 1),
    ],

    /*
    |--------------------------------------------------------------------------
    | Entregas de material con folio y custodia (#2487)
    |--------------------------------------------------------------------------
    | Apagado por defecto: sin él las rutas /inventory/entregas dan 404.
    */
    // V1.126 (orden de Irving, 9-dic): encendida por defecto, como en el .env de dev.
    'entregas_habilitado' => filter_var(env('INVENTARIO_ENTREGAS_HABILITADO', true), FILTER_VALIDATE_BOOLEAN),

    /*
    |--------------------------------------------------------------------------
    | Catálogo de artículos en tarjetas (#2489, Paso 7)
    |--------------------------------------------------------------------------
    | Apagado por defecto; encendido en dev con INVENTARIO_CATALOGO_TARJETAS=true. Apagado, Artículos
    | muestra solo la tabla de siempre. Encendido, abre en tarjetas y la tabla queda como vista alterna.
    */
    // V1.126 (orden de Irving, 9-dic): encendida por defecto, como en el .env de dev.
    'catalogo_tarjetas' => filter_var(env('INVENTARIO_CATALOGO_TARJETAS', true), FILTER_VALIDATE_BOOLEAN),

    /*
    |--------------------------------------------------------------------------
    | Costo unitario con historial (#2492)
    |--------------------------------------------------------------------------
    | Apagado por defecto: sin él las rutas /inventory/costos dan 404. Permiso: inventario.ver_costos.
    */
    'costos_habilitado' => filter_var(env('INVENTARIO_COSTOS_ENABLED', false), FILTER_VALIDATE_BOOLEAN),

    /*
    |--------------------------------------------------------------------------
    | Tablero general de inventario y menú ordenado (#2517, E1 de #2516)
    |--------------------------------------------------------------------------
    | Apagado por defecto: sin él /inventory/tablero da 404 y el menú de Inventario queda como siempre.
    | Encendido: aparece el tablero (solo lectura) y el menú lateral se ordena en Tablero, Almacenes,
    | Artículos, Movimientos, Entregas y custodia, Proveedores, Por reabastecer y Valuación.
    */
    // V1.126 (orden de Irving, 9-dic): encendida por defecto, como en el .env de dev.
    'tablero_habilitado' => filter_var(env('INVENTARIO_TABLERO_HABILITADO', true), FILTER_VALIDATE_BOOLEAN), // #2517

    /*
    |--------------------------------------------------------------------------
    | Entrega a colaborador con confirmación de recibido (#2537, pantalla 5 de #2516)
    |--------------------------------------------------------------------------
    | Apagado por defecto: sin él /inventory/entregas_colaborador da 404 y la tarea programada no hace nada.
    | La entrega nace «pendiente de confirmar» con la existencia apartada; se libera si el colaborador
    | rechaza o pasan `horas_vencimiento` sin respuesta. `intentos_codigo` = intentos del código en almacén.
    */
    'entregas_colaborador' => [
        'activo' => filter_var(env('INVENTARIO_ENTREGAS_COLABORADOR', false), FILTER_VALIDATE_BOOLEAN),
        'horas_vencimiento' => (int) env('INVENTARIO_ENTREGAS_COLABORADOR_HORAS', 24),
        'intentos_codigo' => (int) env('INVENTARIO_ENTREGAS_COLABORADOR_INTENTOS', 5),
    ],

    /*
    |--------------------------------------------------------------------------
    | Ficha de proveedor con «Por recoger» y «Registrar ingreso» (#2539, E5 de #2516)
    |--------------------------------------------------------------------------
    | Apagado por defecto: sin él /inventory/proveedores/* da 404 y Proveedores queda como siempre.
    | Encendido: ficha con pestañas (Datos, Por recoger, Historial de compras, Catálogo y precios,
    | Contactos) y el ingreso con almacén, fecha y zona. Solo lee el estado de la compra: no toca
    | montos, caja, facturación ni saldos.
    */
    // V1.126 (orden de Irving, 9-dic): encendida por defecto, como en el .env de dev.
    'proveedor_ficha_habilitado' => filter_var(env('INVENTARIO_PROVEEDOR_FICHA_HABILITADO', true), FILTER_VALIDATE_BOOLEAN), // #2539

    /*
    |--------------------------------------------------------------------------
    | #2541 (E6 de #2516) — Seguimiento de compras y ubicación del proveedor
    |--------------------------------------------------------------------------
    | Apagado por defecto (requiere también proveedor_ficha_habilitado). Encendido: en «Por recoger» cada
    | renglón se marca «pagado» (sí/no + fecha, SOLO informativo: no registra pagos ni toca caja,
    | facturación ni saldos) y «recogido» (cantidad + fecha); el resumen suma «pagado sin recoger»; y la
    | ficha muestra la ubicación del proveedor elegida a mano en el mapa (sin GPS).
    */
    'compras_seguimiento_habilitado' => filter_var(env('INVENTARIO_COMPRAS_SEGUIMIENTO_HABILITADO', false), FILTER_VALIDATE_BOOLEAN), // #2541

    /*
    |--------------------------------------------------------------------------
    | Nuevo almacén en tres pasos y vista por zonas (#2536, E2 de #2516)
    |--------------------------------------------------------------------------
    | Apagado por defecto: sin él /inventory/almacenes/* da 404 y «Nuevo almacén» del tablero abre el alta
    | de siempre. Encendido: alta y edición en tres pasos (identificación, responsable y acceso, zonas) y la
    | vista por zonas de cada almacén. La pantalla vieja de almacenes sigue igual.
    */
    // V1.126 (orden de Irving, 9-dic): encendida por defecto, como en el .env de dev.
    'almacen_pasos_habilitado' => filter_var(env('INVENTARIO_ALMACEN_PASOS_HABILITADO', true), FILTER_VALIDATE_BOOLEAN), // #2536

    /*
    |--------------------------------------------------------------------------
    | Ficha de artículo en pantalla completa (#2518, E3 de #2516)
    |--------------------------------------------------------------------------
    | Apagada por defecto: Artículos crea y edita con el modal de siempre y /inventory/articulo/* da 404.
    | Encendida: «Agregar» y «Editar» abren la ficha con pestañas; el modal queda como respaldo.
    */
    // V1.126 (orden de Irving, 9-dic): encendida por defecto, como en el .env de dev.
    'ficha_articulo_completa' => filter_var(env('INVENTARIO_FICHA_ARTICULO_COMPLETA', true), FILTER_VALIDATE_BOOLEAN), // #2518

    /*
    |--------------------------------------------------------------------------
    | Características del artículo (#2540, E4 de #2516)
    |--------------------------------------------------------------------------
    | Apagada por defecto: la pestaña «Características» de la ficha queda como en E3 (solo la descripción)
    | y /inventory/articulo/{id}/caracteristicas* da 404. Encendida: pares clave/valor con agregar,
    | editar, quitar y reordenar. Requiere también la ficha (ficha_articulo_completa).
    */
    // V1.126 (orden de Irving, 9-dic): encendida por defecto, como en el .env de dev.
    'caracteristicas_articulo' => filter_var(env('INVENTARIO_CARACTERISTICAS_ARTICULO', true), FILTER_VALIDATE_BOOLEAN), // #2540

    /*
    |--------------------------------------------------------------------------
    | #2542 (E7 de #2516) — Cambio de herramienta por desgaste. Apagado por defecto: sin él
    | /inventory/cambios_desgaste da 404. Necesita además `entregas_colaborador.activo`, porque la nueva
    | se entrega por ese flujo (pendiente de confirmar). La usada queda de baja como dañada; nada se borra.
    */
    'cambios_desgaste' => [
        // V1.126 (orden de Irving, 9-dic): encendida por defecto, como en el .env de dev.
        'activo' => filter_var(env('INVENTARIO_CAMBIOS_DESGASTE', true), FILTER_VALIDATE_BOOLEAN),
    ],

    /*
    |--------------------------------------------------------------------------
    | #2612 — Compras: material pedido y recibido, abonos y saldo con el proveedor
    |--------------------------------------------------------------------------
    | Apagado por defecto. Encendido: Inventario › Compras abre la lista nueva (/inventory/compras) con renglones,
    | piezas, estado calculado y filtros; el detalle de cada compra con «Registrar recepción» (entra al almacén por
    | el mismo camino que «Registrar ingreso»), «Registrar abono» y el saldo con el proveedor; y la pestaña
    | «Saldos por proveedor». Los abonos son registros de control: no tocan caja, facturación ni gastos.
    */
    'compras_saldos_habilitado' => filter_var(env('INVENTARIO_COMPRAS_SALDOS_HABILITADO', false), FILTER_VALIDATE_BOOLEAN), // #2612
];
