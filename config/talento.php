<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Conexión automática Administradores → Talento
    |--------------------------------------------------------------------------
    | Encendido: guardar un usuario con rol de puesto crea o actualiza su colaborador, y el observer
    | dispara permisos, documentos de RH y extensión SIP. Apagado (default): sigue siendo manual con
    | talento:sync-colaboradores.
    */
    'autosync_usuarios' => (bool) env('TALENTO_AUTOSYNC_USUARIOS', false),

    /*
    |--------------------------------------------------------------------------
    | Sesión de la app móvil (item #693)
    |--------------------------------------------------------------------------
    | token_ttl_minutes: vigencia del token Sanctum 'talento-mobile' (por token, NO global:
    | MegaFamilia/catálogo siguen sin vencimiento). Vencido => 401 y la app vuelve al login.
    | login_max_attempts / login_decay_seconds: límite de intentos fallidos por usuario+IP.
    */
    'mobile' => [
        'token_ttl_minutes'  => (int) env('TALENTO_MOBILE_TOKEN_TTL_MINUTES', 60 * 24 * 30),
        'login_max_attempts' => (int) env('TALENTO_MOBILE_LOGIN_MAX_ATTEMPTS', 5),
        'login_decay_seconds' => (int) env('TALENTO_MOBILE_LOGIN_DECAY_SECONDS', 300),
    ],

    /*
    |--------------------------------------------------------------------------
    | Semana de pago (PayWeek)
    |--------------------------------------------------------------------------
    | Punto único de configuración de la ventana de la semana de pago del
    | motor de compensación de Talento. Consumido por App\Modules\Addons\
    | Talento\Support\PayWeek.
    |
    | Ventana NUEVA (instantes >= cutover): Sábado 18:00 -> Sábado 18:00.
    |   Un trabajo con validated_at <= Sáb 18:00 cierra la semana; después -> siguiente.
    | Ventana LEGACY (instantes < cutover): Sábado 00:00 -> Viernes 23:59 (día completo).
    |   Replica el motor histórico para que las semanas ya pagadas sean reproducibles
    |   e INTACTAS (cambio forward-only).
    |
    | ⚠️ 'cutover' DEBE ser un sábado a las 18:00 (día de pago / corte).
    |    Go-live confirmado por Irving: sábado 2026-07-11 18:00. La semana en curso
    |    (que incluye el sábado 2026-07-04) se paga completa con el método LEGACY;
    |    la ventana NUEVA arranca limpia el 11 sin partir ninguna semana.
    |    Override por entorno: TALENTO_PAYWEEK_CUTOVER="YYYY-MM-DD HH:MM:SS" (un sábado 18:00).
    */

    'pay_week' => [
        'cutover'       => env('TALENTO_PAYWEEK_CUTOVER', '2026-07-11 18:00:00'),
        'cutoff_hour'   => (int) env('TALENTO_PAYWEEK_CUTOFF_HOUR', 18),
        'cutoff_minute' => (int) env('TALENTO_PAYWEEK_CUTOFF_MINUTE', 0),
    ],

    /*
    |--------------------------------------------------------------------------
    | Puente Vendedores→Talento — comisiones espejo (item #9990605/#9990609)
    |--------------------------------------------------------------------------
    | Kill switch del puente. Fase 1a (#9990609) crea la tabla talento_comisiones_espejo
    | pero NO lee esta clave todavía en ningún lado -- es puramente inerte. La Fase 1b
    | será quien la consulte antes de escribir/leer comisiones espejo. Default OFF a
    | propósito (decisión Irving #9990605/q3): activar es una decisión explícita aparte.
    */
    'vendedores_espejo_enabled' => env('TALENTO_VENDEDORES_ESPEJO_ENABLED', false),

    /*
    |--------------------------------------------------------------------------
    | Middleware global de bloqueo proporcional por documento tipo firma (item #9990804)
    |--------------------------------------------------------------------------
    | Kill switch. Default OFF a propósito (decisión Irving, q4): se activa gradual y se
    | puede apagar sin deploy si algo se comporta mal. Cuando está en true,
    | App\Modules\Addons\Talento\Middleware\BloqueoDocumentoPendienteMiddleware
    | intercepta TODAS las escrituras (POST/PUT/PATCH/DELETE) del guard web: si el
    | colaborador autenticado tiene un talento_employee_documents.status='pendiente' de un
    | template tipo='firma' cuyo modulos_bloqueados intersecta el módulo de la ruta actual,
    | responde 423 en vez de dejar pasar la petición. Bypass de emergencia: permiso Spatie
    | 'talento.bypass_bloqueo_firma' (solo super-administrator + DESARROLLADOR).
    */
    'bloqueo_firma_pendiente_enabled' => env('TALENTO_BLOQUEO_FIRMA_PENDIENTE_ENABLED', false),

    /*
    | Catálogo módulo->prefijos de ruta que consume el middleware de arriba para resolver
    | modulos_bloqueados (cuando NO es el sentinel '*' = TODO lo operativo). Un mismo prefijo
    | puede repetirse en varios módulos si conceptualmente pertenece a ambos.
    */
    'modulos_operativos' => [
        'prospectos'  => ['/crm'],
        'ventas'      => ['/sellers', '/vendedores'],
        'comisiones'  => ['/sellers', '/vendedores'],
    ],


    /*
    | Órdenes atrasadas (item #1158, pedido de Irving 2026-11-03): una orden pendiente o en curso
    | cuyo día ya pasó no se queda atrás. «Mi día» (web y app) la sigue mostrando arriba, en rojo,
    | hasta que se termine o se reprograme con un motivo. Apagarlo devuelve «Mi día» a solo lo de hoy.
    */
    'ordenes_atrasadas_en_mi_dia' => env('TALENTO_ORDENES_ATRASADAS_EN_MI_DIA', true),

    /*
    | Órdenes «por pagar» de la app (1.35, 18-nov-2026): lo terminado sale de «Órdenes» cuando su semana
    | queda pagada. Se mira hasta este número de semanas atrás, para que quien no tiene liquidación en el
    | sistema no arrastre órdenes para siempre; lo más viejo sigue en el historial.
    */
    'ordenes_por_pagar_semanas' => (int) env('TALENTO_ORDENES_POR_PAGAR_SEMANAS', 8),

    /*
    | Garantía del trabajo del técnico (18-nov-2026): una garantía de un cliente al que un técnico le hizo
    | la instalación o una garantía en estos meses se le asigna a él, sin puntos ni bono de potencia.
    */
    'garantia_tecnico_meses' => (int) env('TALENTO_GARANTIA_TECNICO_MESES', 6),

    /*
    | Encuesta de atención de Mostrador (23-nov-2026). `correo` manda la liga al cliente que tiene correo; apagado
    | (por omisión) todas van a «Por llamar». Es un envío a clientes reales: en producción lo prende Irving.
    */
    'encuesta_atencion' => [
        'correo'           => (bool) env('TALENTO_ENCUESTA_CORREO', false),
        'dias_para_llamar' => 2,
        'dias_vigencia'    => 7,
    ],

    /*
    | MR-34 regla 2 (item #1296): bono a la cuadrilla de planta por caja de segundo nivel con señal
    | mejor que el umbral. Fase 1-2: SOLO simulación en `talento_caja_nivel2_simulaciones` (nunca
    | escribe en el ledger). Apagada por default. Borde pendiente de Irving: 'estricto' = señal > umbral,
    | false = señal >= umbral.
    */
    'caja_nivel2' => [
        'enabled'    => (bool) env('TALENTO_CAJA_NIVEL2_ENABLED', false),
        'umbral_dbm' => (float) env('TALENTO_CAJA_NIVEL2_UMBRAL_DBM', -23.0),
        'estricto'   => (bool) env('TALENTO_CAJA_NIVEL2_ESTRICTO', true),
        'monto'      => (float) env('TALENTO_CAJA_NIVEL2_MONTO', 30),
    ],

    /*
    | Recorridos de planta externa (item #1311, fase a: importar Geo Tracker). Tolerancia de la
    | línea simplificada por modo (metros), cuánto puede salirse la hora de una foto de la ruta para
    | ubicarla por hora (segundos) y cómo se reducen las fotos al guardarlas (decisión 4 de #1315).
    */
    'recorridos' => [
        'simplificar_m'     => ['a_pie' => 3, 'vehiculo' => 8],
        'tolerancia_hora_s' => 300,
        'foto_lado_max'     => 1600,
        'foto_calidad'      => 80,
        // 23-nov-2026 (#1313): ruta grabada en la app. Parada = más de 4 min a menos de 30 m; los puntos con
        // precisión peor que 50 m no se guardan. aviso_version sube cuando cambia el aviso de ubicación (#1314).
        'parada_min_s'      => 240,
        'parada_radio_m'    => 30,
        'precision_max_m'   => 50,
        'aviso_version'     => 1,
    ],

    /*
    | Mapa de la app (pestaña «Mapa»). 23-nov-2026: carpetas raíz del Mapa de red que se dibujan como la
    | red, por nombre y separadas por coma. Las demás raíces (la copia vieja «Transformacion» y el «Mapeo
    | de Vendedores») se enciman sobre las mismas calles. Si ninguna existe se dibuja todo, como antes.
    */
    'mapa_campo' => [
        'carpetas_red' => array_values(array_filter(array_map('trim', explode(',', (string) env('TALENTO_MAPA_CARPETAS_RED', 'ODN MEGA ISP'))))),
        // 10-dic-2026 (plática de la dirección: «los mapas van por capas y jerarquías»): la red completa solo la ve el
        // jefe de planta externa, quien revisa las carpetas y los administradores. Los demás ven la cobertura (un halo
        // de cobertura_m alrededor de cada caja, sin líneas) y, de sus órdenes abiertas, la zona.
        // 14-dic-2026: y la red (cajas, postes, empalmes y la fibra recortada) a tarea_radio_m a la redonda de cada
        // orden abierta, solo mientras siga abierta. Antes eran las 3 cajas más cercanas a menos de 1.5 km.
        'frenos'        => (bool) env('TALENTO_MAPA_FRENOS', true),
        'cobertura_m'   => (int) env('TALENTO_MAPA_COBERTURA_M', 300),
        'tarea_radio_m' => (int) env('TALENTO_MAPA_TAREA_RADIO_M', 300),
    ],

    /*
    | 10-dic-2026 (plática de la dirección): jornada en la app. A las `aviso_fin_horas` de haber iniciado su día
    | (8 de trabajo + 1 de comida) el teléfono le avisa que termine su jornada, y otra vez a los
    | `aviso_fin_repetir_min`. No impide terminar antes.
    */
    'jornada' => [
        'aviso_fin_horas'      => (float) env('TALENTO_JORNADA_AVISO_FIN_HORAS', 9),
        'aviso_fin_repetir_min' => (int) env('TALENTO_JORNADA_AVISO_FIN_REPETIR_MIN', 10),
    ],

    /*
    | Revisión de evidencia con IA de visión (item #1712, R3/F2). SOLO ALERTA. Apagada por default.
    | La IA se asigna en Integraciones → Módulos IA (clave `talento.evidencia_ia`); aquí no hay llaves.
    | El tope mensual (USD) detiene las llamadas a la IA; las reglas exactas de R1 siguen corriendo.
    | 10-dic-2026 (David, con conocimiento de Irving): sin tope por default (0 = sin tope). Para volver a
    | poner uno, TALENTO_EVIDENCIA_IA_TOPE_USD en el .env.
    */
    'evidencia_ia' => [
        'enabled'          => (bool) env('TALENTO_EVIDENCIA_IA_ENABLED', false),
        'tope_mensual_usd' => (float) env('TALENTO_EVIDENCIA_IA_TOPE_USD', 0),
        'max_fotos_por_revision' => 8,
    ],

    /*
    | Retención de fotos de evidencia (item #4172, decisión 4 de #3816). SOLO REPORTA: nunca borra.
    | El plazo cuenta desde la captura (captured_at, o created_at si falta). El borrado real no existe
    | en el código: requiere OK de Irving y su propio item.
    */
    'retencion_fotos' => [
        'meses' => (int) env('TALENTO_RETENCION_FOTOS_MESES', 24),
    ],

];
