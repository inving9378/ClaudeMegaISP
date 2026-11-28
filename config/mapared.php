<?php

return [

    /*
    | #1608 — fuente de los datos de OLT que ve el mapa (tarjetas, puertos PON, ONUs) a través del contrato
    | FuenteDatosOlt. Hoy «smartolt» (lee lo que sincroniza el módulo OLTs); al llegar el módulo OLT nativo
    | se cambia aquí y el mapa no se toca.
    */
    'fuente_olt' => env('MAPARED_FUENTE_OLT', 'smartolt'),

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
    | Override por entorno: MAPARED_COBERTURA_RADIO_METROS.
    */

    /*
    | #2043 — rejillas del site. Apagado por decisión de Irving (25-nov): el cable entre racks sigue su propio
    | camino. La pantalla de rejillas se retiró en #2088; datos y API siguen. Encendido solo cambia el servidor
    | (material «rejilla por metro» y largo de latiguillo por ruta de rejillas); la pantalla vuelve revirtiendo #2088.
    */
    'rejillas_visibles' => filter_var(env('MAPARED_REJILLAS_VISIBLES', false), FILTER_VALIDATE_BOOLEAN),

    /*
    | #1929 — nomenclatura automática de cajas de segundo nivel. Formato fijo D<distrito>Z<zona>C<caja>:<puerto>
    | (Support\NomenclaturaCaja). Si la caja no trae `inputs` se generan estos puertos.
    */
    'nomenclatura_caja' => [
        'puertos_por_defecto' => (int) env('MAPARED_NOMENCLATURA_PUERTOS', 8),
    ],

    /*
    | #2011 — pérdidas sugeridas de la caja de servicio (editables). Se usan cuando un empalme/splitter no trae
    | medida real y se marca «estimado». Ver docs/mapared/contrato-caja-servicio.md.
    */
    'caja_servicio' => [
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
        'splitter_db' => [2 => 3.7, 4 => 7.2, 8 => 10.5, 16 => 13.8, 32 => 17.1, 64 => 20.5],
    ],

    /*
    | #1903 — troncales cercanas a un site (radio por defecto y tope, en metros).
    */
    'troncales_cercanas' => [
        'radio_m' => (int) env('MAPARED_TRONCALES_CERCANAS_M', 200),
        'radio_max_m' => 1000,
    ],

    'cobertura' => [
        'radio_metros' => (int) env('MAPARED_COBERTURA_RADIO_METROS', 200),
    ],

    /*
    |--------------------------------------------------------------------------
    | Flujo animado — piloto (MR flujo animado Fase 1a, item roadmap #9990752)
    |--------------------------------------------------------------------------
    | Feature flag OFF por default. 'flujo_animado_pilot_route_id' fija el id de
    | la route/polyline piloto; null = sin piloto, el frontend elige la primera
    | que encuentre con líneas reales (Fase 1b/siguientes, no implementado aquí).
    */

    'flujo_animado_enabled' => filter_var(env('MAPARED_FLUJO_ANIMADO_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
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
        $raw = env('MAPARED_FLUJO_ANIMADO_PILOTS');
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

];
