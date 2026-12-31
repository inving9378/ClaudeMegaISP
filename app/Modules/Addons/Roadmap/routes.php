<?php

use App\Modules\Addons\Roadmap\Controllers\Control\CalidadController as ControlCalidadController;
use App\Modules\Addons\Roadmap\Controllers\Control\SeguimientoController as ControlSeguimientoController;
use App\Modules\Addons\Roadmap\Controllers\Control\CrecimientoController as ControlCrecimientoController;
use App\Modules\Addons\Roadmap\Controllers\Control\ComponenteController as ControlComponenteController;
use App\Modules\Addons\Roadmap\Controllers\Control\MapaController as ControlMapaController;
use App\Modules\Addons\Roadmap\Controllers\Control\RevisionController as ControlRevisionController;
use App\Modules\Addons\Roadmap\Controllers\Control\TableroController as ControlTableroController;
use App\Modules\Addons\Roadmap\Controllers\RoadmapAdjuntoController;
use App\Modules\Addons\Roadmap\Controllers\RoadmapController;
use App\Modules\Addons\Roadmap\Controllers\TorreCompuertasController;
use App\Modules\Addons\Roadmap\Controllers\JarvisIdentidadController;
use App\Modules\Addons\Roadmap\Controllers\JarvisChatController;
use App\Modules\Addons\Roadmap\Controllers\JarvisPropuestasController;
use App\Modules\Addons\Roadmap\Controllers\TorreColaController;
use App\Modules\Addons\Roadmap\Controllers\TorreCuotaPlanController;
use App\Modules\Addons\Roadmap\Controllers\TorreInterruptoresSistemaController;
use App\Modules\Addons\Roadmap\Controllers\TorreFronterasController;
use App\Modules\Addons\Roadmap\Controllers\TorreIaModosController;
use App\Modules\Addons\Roadmap\Controllers\RoadmapExternalController;
use App\Modules\Addons\Roadmap\Controllers\RoadmapMcpController;
use App\Modules\Addons\Roadmap\Controllers\RoadmapMemoryController;
use Illuminate\Support\Facades\Route;

/*
| ACCESO EXTERNO SIN LOGIN (Circuito de Mejora Continua) — Claude Cowork.
| SIN middleware `web`/`auth` → sin sesión ni cookies. Protegido por token en
| el path + rate limit. Fuera de menús y sitemap.
|
| GUARDRAIL DE ENTORNO (CIRC-05 PASO 6, #9991016): las rutas de esta superficie NI SE
| REGISTRAN fuera de dev — no basta con que en prod los tokens estén vacíos (aunque
| RoadmapExternalController::tokenOk() YA rechaza explícitamente un token esperado vacío,
| ver `$expected !== '' && hash_equals(...)`, esto es una SEGUNDA capa de defensa en
| profundidad). Whitelist positiva (no negativa) a propósito: si algún día se agrega un
| entorno nuevo, hay que sumarlo aquí a mano en vez de que quede expuesto por default.
*/
if (app()->environment(['local', 'dev'])) {
    Route::prefix('api/roadmap-externo')
        ->middleware([
            'throttle:' . config('roadmap_externo.rate_read', 60) . ',1',
            \App\Modules\Addons\Roadmap\Http\Middleware\ValidateRoadmapExternoHost::class,
        ])
        ->group(function () {
            Route::get('/{token}', [RoadmapExternalController::class, 'index']);

            // Variantes PATH-BASED (el fetcher de Cowork descarta el query string).
            //   Detalle:  GET /{token}/item/{id}
            //   Lista:    GET /{token}/q/{estado}/{nivel}/{page}/{perpage}  ("-" = comodín)
            Route::get('/{token}/item/{id}', [RoadmapExternalController::class, 'showItem'])
                ->whereNumber('id');
            Route::get('/{token}/q/{estado}/{nivel}/{page}/{perpage}', [RoadmapExternalController::class, 'queryPath'])
                ->whereNumber('page')->whereNumber('perpage');

            // TORRE V2 — historial append-only de reportes del item (lectura).
            Route::get('/{token}/item/{id}/historial', [RoadmapExternalController::class, 'itemHistorial'])
                ->whereNumber('id');
        });

    Route::prefix('api/roadmap-externo')
        ->middleware([
            'throttle:' . config('roadmap_externo.rate_write', 30) . ',1',
            \App\Modules\Addons\Roadmap\Http\Middleware\ValidateRoadmapExternoHost::class,
        ])
        ->group(function () {
            Route::post('/{token}/item/{id}', [RoadmapExternalController::class, 'updateItem'])
                ->whereNumber('id');

            // #1416 — «orden directa de Irving» por API externa: token de ESCRITURA validado
            // en el controlador ANTES de llamar a OrdenDirectaIrving::marcar().
            Route::post('/{token}/item/{id}/orden-directa', [RoadmapExternalController::class, 'ordenDirecta'])
                ->whereNumber('id')->name('roadmap-externo.orden-directa');

            // Variante de escritura por GET (query params) — el fetcher de Claude Cowork
            // solo hace GET. Misma allowlist de 3 campos, mismas validaciones de enum,
            // mismos guards y mismo log que el POST (delegan en el mismo writeItem()).
            //   GET /{token}/item/{id}/set?estado_aprobacion=..&nivel_riesgo=..&comentarios_claude=..
            Route::get('/{token}/item/{id}/set', [RoadmapExternalController::class, 'setItem'])
                ->whereNumber('id');

            // Variante de ESCRITURA por PATH (el fetcher de Cowork descarta el query string).
            //   GET /{token}/item/{id}/set/{estado}/{nivel}/{comentario?}   ("-" = no cambiar)
            // `comentario` (opcional) URL-encoded; ->where('.+') admite el texto codificado.
            Route::get('/{token}/item/{id}/set/{estado}/{nivel}/{comentario?}', [RoadmapExternalController::class, 'setItemPath'])
                ->whereNumber('id')
                ->where('comentario', '.+');

            // Variante de ESCRITURA por PATH con comentario en BASE64URL (ver #317): evita el
            // 403 de nginx cuando el comentario trae '/' (nginx bloquea %2F antes de Laravel).
            //   GET /{token}/item/{id}/setb64/{estado}/{nivel}/{comentario_b64?}
            Route::get('/{token}/item/{id}/setb64/{estado}/{nivel}/{comentarioB64?}', [RoadmapExternalController::class, 'setItemPathB64'])
                ->whereNumber('id')
                ->where('comentarioB64', '[A-Za-z0-9_-]+');
        });

    /*
    | CIRC-05 PASO 2 (#9990871/#9990888, #9991015) — rate limit PROPIO y más estricto para las
    | rutas de CREACIÓN, separado del rate_write compartido de arriba (updateItem/setItem* siguen
    | con ese límite sin cambio). Dos middlewares throttle encadenados con prefijo distinto cada
    | uno (3er parámetro de ThrottleRequests::handle()) → cada ventana usa su PROPIO bucket de
    | caché, aunque ambos throttles vean el mismo request.
    */
    Route::prefix('api/roadmap-externo')
        ->middleware([
            'throttle:' . config('roadmap_externo.rate_create_min', 10) . ',1,roadmap-externo-crea-min',
            'throttle:' . config('roadmap_externo.rate_create_hora', 60) . ',60,roadmap-externo-crea-hora',
            \App\Modules\Addons\Roadmap\Http\Middleware\ValidateRoadmapExternoHost::class,
        ])
        ->group(function () {
            /*
            | TORRE V2 — ESCRITURA EXTENDIDA (token `create_token`, cae al write_token si no se define).
            | Crear items alimenta la cola de trabajo del circuito, por eso es un scope aparte del
            | write acotado de 3 campos. El item creado nace SIEMPRE en pendiente_revision.
            */
            Route::post('/{token}/item', [RoadmapExternalController::class, 'createItem']);

            // Alta por PATH + BASE64URL para el fetcher de Cowork (solo GET, descarta query string).
            //   GET /{token}/crear/{modulo}/{titulo_b64}/{spec_b64?}   ("-" = sin módulo)
            Route::get('/{token}/crear/{modulo}/{tituloB64}/{specB64?}', [RoadmapExternalController::class, 'createItemPathB64'])
                ->where('tituloB64', '[A-Za-z0-9_-]+')
                ->where('specB64', '[A-Za-z0-9_-]+');

            // Reporte nuevo al historial del item (se ACUMULA, no pisa el anterior).
            Route::post('/{token}/item/{id}/reporte', [RoadmapExternalController::class, 'addReport'])
                ->whereNumber('id');
        });
}

/*
| CONECTOR MCP de la Hoja de Ruta (Circuito CC) — Streamable HTTP / JSON-RPC 2.0.
| Custom connector de claude.ai para Cowork (sin allowlist de red). SIN middleware
| `web`/`auth` → sin sesión ni CSRF. Protegido por secreto en el path + rate limit.
| Endpoint: POST https://dev.meganett.com.mx/mcp/{secret}  (GET → 405).
*/
Route::prefix('mcp')
    ->middleware('throttle:' . config('mcp_roadmap.rate', 120) . ',1')
    ->group(function () {
        Route::post('/{secret}', [RoadmapMcpController::class, 'handle']);
        Route::get('/{secret}', [RoadmapMcpController::class, 'methodNotAllowed']);
    });

/*
| Página de detalle read-only de un item (#426) — destino real de «Ver más» en
| Integración/Ramas. Fuera del prefijo api/roadmap: es una vista HTML, no JSON.
*/
Route::middleware(['web', 'auth'])
    ->get('/roadmap/item/{id}', [RoadmapController::class, 'itemDetalle'])
    ->whereNumber('id');

Route::middleware(['web', 'auth'])
    ->prefix('api/roadmap')
    ->group(function () {
        // Torre de control del Circuito (dashboard en vivo) + kill switch.
        Route::get('/torre',               [RoadmapController::class, 'torre']);
        // ENTREGABLE B — Tablero de compuertas: estado y control de la cadena de
        // activación. Separado de `/torre` a propósito: aquel muestra el trabajo,
        // este muestra POR QUÉ el circuito corre o no. Autorización por rol dentro
        // del controlador (super-administrator | DESARROLLADOR).
        Route::get('/torre/compuertas',          [TorreCompuertasController::class, 'estado']);
        Route::get('/torre/compuertas/bitacora', [TorreCompuertasController::class, 'bitacora']);
        Route::post('/torre/compuertas/accion',  [TorreCompuertasController::class, 'accion']);
        // Pestaña de permisos del circuito: catálogo, recomendación e interruptor.
        Route::get('/torre/compuertas/permisos',  [TorreCompuertasController::class, 'permisos']);
        Route::post('/torre/compuertas/permisos', [TorreCompuertasController::class, 'permisoToggle']);
        // ENTREGA 1 — configuración de la Torre. Va bajo `api/roadmap` y no bajo `/releases/config`
        // (como decía el prompt) porque la política es del módulo Roadmap, no del Core/Release:
        // ponerla allá cruzaría la frontera de módulos por una ruta cosmética.
        Route::get('/torre/config',        [RoadmapController::class, 'torreConfig']);
        Route::post('/torre/config',       [RoadmapController::class, 'torreConfigGuardar']);
        // #648 — FRONTERAS DURAS gobernables desde la pestaña «Configuración»: categorías,
        // términos, efecto, válvula, sus dos guardas y el techo del autopilot con su simulación.
        // Toda escritura exige `torre.config.edit` + `confirmado=true` (el segundo paso lo valida
        // el servidor, no la UI).
        // #651 — IDENTIDAD DE JARVIS: catálogo de iconos y el elegido (ajuste GLOBAL).
        Route::get('/torre/jarvis-identidad',  [JarvisIdentidadController::class, 'identidad']);
        Route::post('/torre/jarvis-identidad', [JarvisIdentidadController::class, 'guardar']);

        // #806 (Jarvis Parte 3b) — chat donde Irving conversa el brief de una sugerencia de
        // Jarvis (#805) antes de convertirla en item. "Generar item" reusa `POST /items` de
        // abajo (misma ruta que el botón "Agregar item"), este bloque solo abre/sostiene el
        // hilo y lo liga al item resultante.
        Route::get('/jarvis-chat/sugerencias',    [JarvisChatController::class, 'sugerencias']);
        // #1068 — conversación libre: resumen desde la última visita + preguntas sobre el circuito.
        Route::post('/jarvis-chat/conversar',     [JarvisChatController::class, 'conversar']);
        // #1113 — retomar la última conversación (sin crear nada) y listar las recientes con título.
        Route::get('/jarvis-chat/ultima',         [JarvisChatController::class, 'ultima']);
        Route::get('/jarvis-chat/recientes',      [JarvisChatController::class, 'recientes']);
        Route::post('/jarvis-chat/conversaciones', [JarvisChatController::class, 'abrir']);
        Route::get('/jarvis-chat/conversaciones/{id}', [JarvisChatController::class, 'mostrar'])->whereNumber('id');
        Route::post('/jarvis-chat/conversaciones/{id}/mensajes', [JarvisChatController::class, 'mensaje'])->whereNumber('id');
        Route::post('/jarvis-chat/conversaciones/{id}/vincular-item', [JarvisChatController::class, 'vincularItem'])->whereNumber('id');
        // #1110 — Fase 2: Jarvis propone, el backend crea solo al pulsar el botón (huella + permiso propio).
        Route::post('/jarvis-chat/propuestas/{id}/editar',    [JarvisPropuestasController::class, 'editar'])->whereNumber('id');
        Route::post('/jarvis-chat/propuestas/{id}/crear',     [JarvisPropuestasController::class, 'crear'])->whereNumber('id');
        Route::post('/jarvis-chat/propuestas/{id}/descartar', [JarvisPropuestasController::class, 'descartar'])->whereNumber('id');
        Route::post('/jarvis-chat/items/{itemId}/deshacer',   [JarvisPropuestasController::class, 'deshacer'])->whereNumber('itemId');

        Route::get('/torre/fronteras',                    [TorreFronterasController::class, 'index']);
        Route::get('/torre/ia-modos',                     [TorreIaModosController::class, 'index']);          // #1115
        Route::post('/torre/ia-modos/modo',               [TorreIaModosController::class, 'modo']);
        Route::post('/torre/ia-modos/potente',            [TorreIaModosController::class, 'potente']);
        Route::post('/torre/ia-modos/pieza',              [TorreIaModosController::class, 'pieza']);
        Route::post('/torre/ia-modos/verificar',          [TorreIaModosController::class, 'verificar']);
        Route::get('/torre/cuota-plan',                   TorreCuotaPlanController::class);   // #1068
        Route::get('/torre/cola',                         TorreColaController::class);        // limpieza de la Hoja de ruta
        Route::get('/torre/interruptores-sistema',        TorreInterruptoresSistemaController::class);   // #1070
        Route::post('/torre/fronteras/categoria',         [TorreFronterasController::class, 'categoria']);
        Route::post('/torre/fronteras/termino',           [TorreFronterasController::class, 'termino']);
        Route::post('/torre/fronteras/valvula',           [TorreFronterasController::class, 'valvula']);
        Route::post('/torre/fronteras/techo-autopilot',   [TorreFronterasController::class, 'techoAutopilot']);
        Route::post('/torre/fronteras/mencion-categorias', [TorreFronterasController::class, 'mencionCategorias']);
        // #766 (Pieza 1c hija de #672) — KPI card del panorama: cuántas veces abrió la válvula,
        // sobre qué items y por qué término, leído de `torre_frontera_dura_eventos` (#764).
        Route::get('/torre/frontera-dura',                [RoadmapController::class, 'torreFronteraDura']);
        // CIRC-02c Fase 1 (#9991139) — hilo de respuestas: pendientes >60min y requiere_irving
        // sin respuesta >7 días, para la bandeja de decisiones.
        Route::get('/torre/watchdog-respuestas',          [RoadmapController::class, 'torreWatchdogRespuestas']);
        // #9991163 — Adjuntos del roadmap (maquetas, capturas, PDFs). Permisos Spatie propios
        // (roadmap.adjuntos.view/upload/delete) verificados en el controlador ANTES de tocar el
        // disco; el archivo se resuelve por id, nunca por ruta del cliente; HTML/SVG jamás inline (D5).
        Route::get('/adjuntos',                       [RoadmapAdjuntoController::class, 'index']);
        Route::post('/adjuntos',                      [RoadmapAdjuntoController::class, 'store']);
        Route::get('/adjuntos/{id}/descargar',        [RoadmapAdjuntoController::class, 'descargar'])->whereNumber('id');
        Route::post('/adjuntos/{id}/amarrar',         [RoadmapAdjuntoController::class, 'amarrar'])->whereNumber('id');
        Route::post('/adjuntos/{id}/desamarrar',      [RoadmapAdjuntoController::class, 'desamarrar'])->whereNumber('id');
        Route::delete('/adjuntos/{id}',               [RoadmapAdjuntoController::class, 'destroy'])->whereNumber('id');
        Route::get('/items/buscar',                   [RoadmapAdjuntoController::class, 'buscarItems']);
        // #937 — tablero "Items atorados" agrupado por causa (Panorama). Depende de #935
        // (DiagnosticoItemService); mientras no exista responde disponible=false (guard interno).
        Route::get('/atorados',            [RoadmapController::class, 'atorados']);
        // #9990969 (CIRC-09 Fase 2, sub-item de #9990934) — jerarquía Módulo→Épica→Item→Sub-item
        // con lazy-load: un solo endpoint parametrizado por `nivel` (modulo|epica|item), nunca el
        // árbol completo. Solo lectura (`roadmap_view`, self-authorized dentro del controller).
        Route::get('/torre/panorama-jerarquia', [RoadmapController::class, 'panoramaJerarquia']);
        Route::get('/torre/modulos/funcionamiento',  [\App\Modules\Addons\Roadmap\Controllers\ModuloFuncionamientoController::class, 'mostrar']);   // #1145
        Route::post('/torre/modulos/funcionamiento', [\App\Modules\Addons\Roadmap\Controllers\ModuloFuncionamientoController::class, 'guardar']);
        // #9990971 (CIRC-09 Fase 4) — paneles desplegables de lectura del árbol: "Trabajando" (pipeline
        // de fases + rama + log) y "Decidido sin ti" (qué/confianza/reversible del log del item).
        Route::get('/torre/panorama-jerarquia/{id}/trabajando', [RoadmapController::class, 'panoramaTrabajando'])->whereNumber('id');
        Route::get('/torre/panorama-jerarquia/{id}/decidido-sin-ti', [RoadmapController::class, 'panoramaDecididoSinTi'])->whereNumber('id');
        // 2026-10-26 (Irving) — botón «Seguimiento» del árbol: por qué no avanza + «Meter al circuito».
        Route::get('/torre/panorama-jerarquia/{id}/seguimiento', [RoadmapController::class, 'panoramaSeguimiento'])->whereNumber('id');
        Route::post('/items/{id}/meter-al-circuito', [RoadmapController::class, 'meterAlCircuito'])->whereNumber('id');
        Route::post('/item/{id}/override', [RoadmapController::class, 'itemOverride'])->whereNumber('id');
        // #1821 — visto bueno visual desde la ficha (permiso roadmap.visto_bueno, autorizado en el controlador).
        Route::post('/item/{id}/visto-bueno/aprobar', [RoadmapController::class, 'vistoBuenoAprobar'])->whereNumber('id');
        Route::post('/item/{id}/visto-bueno/rechazar', [RoadmapController::class, 'vistoBuenoRechazar'])->whereNumber('id');
        // Estado en vivo ligero para el polling de la Torre (#335).
        Route::get('/circuito/estado',     [RoadmapController::class, 'estado']);
        // Contadores de decisiones por módulo — "bombitas" del sidebar interno de la Torre (#507).
        Route::get('/torre/decisiones/contadores', [RoadmapController::class, 'decisionesContadores']);
        // #878 — CONSTANCIA + DESHACER de lo que la máquina decidió sola. Es la contraparte de la
        // auto-decisión: no una espera previa, sino la reversibilidad posterior.
        Route::get('/torre/decisiones-automaticas', [RoadmapController::class, 'decisionesAutomaticas']);
        // #885 — Fase 8 de la Épica #874: historial de acciones ejecutadas desde los botones de la
        // Torre (quién, qué botón, cuándo, resultado). Solo lectura, agrega `roadmap_items.log`.
        Route::get('/torre/historial-acciones', [RoadmapController::class, 'historialAcciones']);
        // #9990375 — pestaña "Actividad del equipo": quién reclamó/cerró qué, cuánto tiempo,
        // vueltas del circuito y commits, por rango de fechas. Solo lectura (`torre.actividad.view`).
        Route::get('/torre/actividad-equipo', [RoadmapController::class, 'actividadEquipo']);
        // #891 — Fase 7 de la Épica #874. Item #9990968 (CIRC-09 Fase 1): se dio de baja la
        // pestaña "Salud del entorno" completa (disco, migraciones, jobs fallidos, respaldo,
        // errores 24h y sus 2 botones de gestión); este endpoint SOBREVIVE achicado porque
        // alimenta el banner de certificado TLS de la cabecera de la Torre (item #891 §3),
        // independiente de la pestaña — ver ReleasesIndex.vue::cargarCertAviso().
        Route::get('/torre/salud-entorno', [RoadmapController::class, 'saludEntorno']);
        // #946 (Fase 1b, hija de #875) — Semáforo de motores: una fila por motor con su icono
        // 🟢/🟡/🔴/⚫. Solo lectura (`roadmap_view`).
        Route::get('/torre/semaforo', [RoadmapController::class, 'torreSemaforo']);
        // #947 (Fase 1c) — "Ver último error" por motor: mensaje completo + racha de fallos
        // consecutivos, leído de `circuito_motor_pulsos` (#875). Solo lectura (`roadmap_view`).
        Route::get('/torre/semaforo/fallo', [RoadmapController::class, 'torreSemaforoFallo']);
        Route::post('/items/{id}/deshacer-decision', [RoadmapController::class, 'deshacerDecision'])->whereNumber('id');
        // #889 (Torre fase 5 — Terminales): suelta el `worker_sid` de un item sin tocar su
        // `estado_aprobacion` — libera la terminal que quedó reservada por un reclamo huérfano
        // (item ya `status=done` esperando la resolución de Irving).
        Route::post('/items/{id}/liberar-reclamo', [RoadmapController::class, 'liberarReclamo'])->whereNumber('id');
        // #972 (hermano de #889 fase 5): mueve el `worker_sid` de un reclamo huérfano a OTRA
        // terminal libre — misma frontera que "Liberar reclamo" (no toca `estado_aprobacion`).
        Route::post('/items/{id}/reasignar-reclamo', [RoadmapController::class, 'reasignarReclamo'])->whereNumber('id');
        // Árbol de sesiones `claude` vivas en el box + banner de colisión (#345). Solo backend
        // por ahora (endpoint de lectura); panel Vue de la Torre queda para una siguiente entrega.
        Route::get('/circuito/sesiones',   [RoadmapController::class, 'sesiones']);
        // Disparo manual de una vuelta + marcar item urgente (#337).
        Route::post('/circuito/disparar',  [RoadmapController::class, 'disparar']);
        Route::post('/items/{id}/urgente', [RoadmapController::class, 'urgente'])->whereNumber('id');
        // Ventana de deshacer 15s tras crear un item que entró directo a la cola (#863).
        Route::post('/items/{id}/cancelar-disparo', [RoadmapController::class, 'cancelarDisparo'])->whereNumber('id');
        Route::post('/circuito/toggle',    [RoadmapController::class, 'toggleCircuito']);
        // #3170 — botón de la Torre para el modo revisión (30 min).
        Route::post('/circuito/modo-revision', [RoadmapController::class, 'modoRevision']);
        Route::post('/circuito/decidir',   [RoadmapController::class, 'decidir']);
        // #1416 — «orden directa de Irving» por sesión (marcar() exige esta ruta + login autorizado).
        Route::post('/items/{id}/orden-directa', [RoadmapController::class, 'ordenDirecta'])
            ->whereNumber('id')->name('roadmap.orden-directa');
        Route::post('/circuito/elegir-opcion', [RoadmapController::class, 'elegirOpcion']);
        Route::post('/circuito/seguimiento', [RoadmapController::class, 'seguimiento']);
        // Vista de Integración / Ramas (#315)
        Route::get('/integracion',            [RoadmapController::class, 'integracion']);
        Route::post('/integracion/merge',     [RoadmapController::class, 'integracionMerge']);
        Route::post('/integracion/rechazar',  [RoadmapController::class, 'integracionRechazar']);
        Route::post('/integracion/revert',    [RoadmapController::class, 'integracionRevert']);
        Route::post('/integracion/modo',          [RoadmapController::class, 'integracionModo']);
        Route::post('/integracion/marcar-version', [RoadmapController::class, 'integracionMarcarVersion']);
        // #933 — armado de versión: candidatos desde el último tag + detector de dependencias.
        Route::get('/integracion/version-candidatos',   [RoadmapController::class, 'integracionVersionCandidatos']);
        Route::get('/integracion/version-dependencias', [RoadmapController::class, 'integracionVersionDependencias']);
        // #966 Fase 4 — construye la rama de release por cherry-pick de lo marcado (aislado, a demanda).
        Route::post('/integracion/version-construir-rama', [RoadmapController::class, 'integracionVersionConstruirRama']);
        // Voz (es-*) para 🔊 Escuchar en la Torre (#424).
        Route::post('/integracion/voz',            [RoadmapController::class, 'integracionVoz']);
        // Ciclo de vida / archivo (#334): historial + archivar (individual/masivo) + desarchivar ("quiero verlo")
        Route::post('/circuito/worker-nombre',      [RoadmapController::class, 'workerNombre']);
        Route::post('/circuito/worker-avatar',      [RoadmapController::class, 'workerAvatar']);
        // Diff completo de una rama, bajo demanda (el visor lo pide al abrir, no la lista al cargar).
        Route::get('/integracion/diff',            [RoadmapController::class, 'integracionDiff']);
        Route::get('/integracion/historial',       [RoadmapController::class, 'integracionHistorial']);
        Route::post('/integracion/archivar',       [RoadmapController::class, 'integracionArchivar']);
        Route::post('/integracion/desarchivar',    [RoadmapController::class, 'integracionDesarchivar']);

        // FASE 1 — Validación funcional por Irving ("Cambios para que Irving pruebe").
        Route::get('/validacion',            [RoadmapController::class, 'validacionPendiente']);
        Route::post('/validacion/aprobar',   [RoadmapController::class, 'validacionAprobar']);
        Route::post('/validacion/reportar',  [RoadmapController::class, 'validacionReportar']);

        Route::get('/items/buscar',        [RoadmapController::class, 'buscar']);   // #3116
        Route::get('/items',               [RoadmapController::class, 'index']);
        Route::get('/items/{id}',          [RoadmapController::class, 'show'])->whereNumber('id');
        Route::post('/items',              [RoadmapController::class, 'store']);
        Route::patch('/items/{id}',        [RoadmapController::class, 'update']);
        Route::post('/items/{id}/start',              [RoadmapController::class, 'start']);
        Route::post('/items/{id}/complete',           [RoadmapController::class, 'complete']);
        Route::post('/items/{id}/cancel',             [RoadmapController::class, 'cancel']);
        Route::delete('/items/{id}',                  [RoadmapController::class, 'destroy']);

        // Sub-tareas y bitácora
        Route::patch('/items/{id}/subtasks',                  [RoadmapController::class, 'updateSubtasks']);
        Route::post('/items/{id}/subtasks/{index}/toggle',    [RoadmapController::class, 'toggleSubtask']);
        Route::post('/items/{id}/log',                        [RoadmapController::class, 'addLog']);

        // Memoria CLAUDE.md por item
        Route::get('/items/{id}/memory',          [RoadmapMemoryController::class, 'show']);
        Route::get('/items/{id}/memory/prompt',   [RoadmapMemoryController::class, 'generatePrompt']);
        Route::post('/items/{id}/memory/report',  [RoadmapMemoryController::class, 'appendReport']);
        Route::post('/items/{id}/memory/raw',     [RoadmapMemoryController::class, 'replaceRaw']);
    });

/*
 * ESTADO DE JARVIS PARA LA BURBUJA (#651).
 *
 * Va aparte del bloque `api/roadmap` a propósito: lo consulta la burbuja desde CUALQUIER pantalla
 * del sistema, así que no puede colgar de los permisos de la Torre — quien ve la burbuja ve su
 * color. Sólo necesita sesión. No expone ni un dato de negocio: cuántas decisiones esperan a Irving
 * y hace cuánto que el medidor no late.
 */
Route::middleware(['web', 'auth'])
    ->get('/api/jarvis/estado', [JarvisIdentidadController::class, 'estado']);

/*
| #2200 — Control de desarrollo. Cada controlador exige su permiso roadmap.control.* y que la
| pantalla esté habilitada en la instancia. Las escrituras cuelgan de /inventario, /evaluaciones
| y /certificaciones (#2202: certificar solo con sesión web; el nombre de la ruta lo exige el servicio).
*/
Route::middleware(['web', 'auth'])
    ->prefix('api/roadmap/control')
    ->group(function () {
        Route::get('/componentes',            [ControlComponenteController::class, 'index']);
        Route::get('/componentes/{id}',       [ControlComponenteController::class, 'show'])->whereNumber('id');
        Route::get('/componentes/{id}/items', [ControlComponenteController::class, 'items'])->whereNumber('id');
        Route::get('/mapa',                   [ControlMapaController::class, 'index']);   // #2204

        Route::get('/inventario/items-buscar',                   [ControlRevisionController::class, 'buscarItems']);
        Route::post('/inventario/componentes/{id}/clasificacion', [ControlRevisionController::class, 'clasificar'])->whereNumber('id');
        Route::post('/inventario/componentes/{id}/items',         [ControlRevisionController::class, 'vincular'])->whereNumber('id');

        // #2203 — tablero (resumen y matriz) y exportación.
        Route::get('/tablero/resumen',                      [ControlTableroController::class, 'resumen']);
        Route::get('/tablero/matriz',                       [ControlTableroController::class, 'matriz']);
        Route::get('/tablero/matriz/{id}/{dimension}',      [ControlTableroController::class, 'celda'])->whereNumber('id');
        Route::get('/exportar',                             [ControlTableroController::class, 'exportar']);

        Route::get('/componentes/{id}/calidad', [ControlCalidadController::class, 'show'])->whereNumber('id');
        Route::post('/evaluaciones/componentes/{id}/evidencias',   [ControlCalidadController::class, 'evidencia'])->whereNumber('id');
        Route::post('/evaluaciones/componentes/{id}/criterios',    [ControlCalidadController::class, 'evaluar'])->whereNumber('id');
        Route::post('/evaluaciones/componentes/{id}/revalidacion', [ControlCalidadController::class, 'revalidacion'])->whereNumber('id');
        Route::post('/certificaciones/componentes/{id}',           [ControlCalidadController::class, 'certificar'])
            ->whereNumber('id')->name('roadmap.control.certificar');

        // #2207 — hallazgos, deuda y crecimiento. Aprobar y fijar controles cuelga de /priorizacion.
        Route::get('/componentes/{id}/seguimiento', [ControlSeguimientoController::class, 'show'])->whereNumber('id');
        Route::get('/crecimiento',                  [ControlCrecimientoController::class, 'show']);
        Route::post('/evaluaciones/componentes/{id}/solicitud', [ControlSeguimientoController::class, 'solicitar'])->whereNumber('id');
        Route::post('/evaluaciones/componentes/{id}/{tipo}',    [ControlSeguimientoController::class, 'registrar'])
            ->whereNumber('id')->whereIn('tipo', ['hallazgos', 'deudas']);
        foreach (['propuesta' => 'proponer', 'bloqueo' => 'bloqueo', 'resolucion' => 'resolver'] as $ruta => $metodo) {
            Route::post("/evaluaciones/{tipo}/{id}/{$ruta}", [ControlSeguimientoController::class, $metodo])
                ->whereIn('tipo', ['hallazgos', 'deudas'])->whereNumber('id');
        }
        foreach (['aprobacion' => 'aprobar', 'rechazo' => 'rechazar', 'descarte' => 'descartar'] as $ruta => $metodo) {
            Route::post("/priorizacion/{tipo}/{id}/{$ruta}", [ControlSeguimientoController::class, $metodo])
                ->whereIn('tipo', ['hallazgos', 'deudas'])->whereNumber('id');
        }
        Route::post('/priorizacion/controles', [ControlCrecimientoController::class, 'crear']);
        Route::post('/priorizacion/controles/{id}/excepciones',   [ControlCrecimientoController::class, 'exceptuar'])->whereNumber('id');
        Route::post('/priorizacion/controles/{id}/levantamiento', [ControlCrecimientoController::class, 'levantar'])->whereNumber('id');
    });
