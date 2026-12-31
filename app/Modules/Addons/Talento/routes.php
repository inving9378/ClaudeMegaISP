<?php

use App\Modules\Addons\Talento\Controllers\TalentoColaboradorController;
use App\Modules\Addons\Talento\Controllers\TalentoCustodiaController;
use App\Modules\Addons\Talento\Controllers\TalentoEmployeeDocumentController;
use App\Modules\Addons\Talento\Controllers\TalentoDeviceController;
use App\Modules\Addons\Talento\Controllers\TalentoWorkOrderController;
use App\Modules\Addons\Talento\Controllers\TalentoCompensacionController;
use App\Modules\Addons\Talento\Controllers\TalentoLiquidacionController;
use App\Modules\Addons\Talento\Controllers\TalentoAttendanceController;
use App\Modules\Addons\Talento\Controllers\TalentoWorkSiteController;
use App\Modules\Addons\Talento\Controllers\TalentoFieldFlowController;
use App\Modules\Addons\Talento\Controllers\TalentoCajaController;
use App\Modules\Addons\Talento\Controllers\TalentoWarrantyController;
use App\Modules\Addons\Talento\Controllers\TalentoRouteController;
use App\Modules\Addons\Talento\Controllers\TalentoRecorridoController;
use App\Modules\Addons\Talento\Controllers\TalentoEncuestaAtencionController;
use App\Modules\Addons\Talento\Controllers\EncuestaAtencionPublicaController;
use App\Modules\Addons\Talento\Controllers\TalentoMostradorController;
use App\Modules\Addons\Talento\Controllers\TalentoProjectController;
use App\Modules\Addons\Talento\Controllers\TalentoQualityController;
use App\Modules\Addons\Talento\Controllers\TalentoPenaltyController;
use App\Modules\Addons\Talento\Controllers\TalentoCredentialController;
use App\Modules\Addons\Talento\Controllers\TalentoLoanSettlementController;
use App\Modules\Addons\Talento\Controllers\TalentoAcademyController;
use App\Modules\Addons\Talento\Controllers\TalentoDashboardController;
use App\Modules\Addons\Talento\Controllers\TalentoEscalafonController;
use App\Modules\Addons\Talento\Controllers\TalentoEmbajadoresController;
use App\Modules\Addons\Talento\Controllers\TalentoVentasController;
use App\Modules\Addons\Talento\Controllers\TalentoMobileApiController;
use App\Modules\Addons\Talento\Controllers\TalentoMobileRevisionController;
use App\Modules\Addons\Talento\Controllers\TalentoMobileMapaController;
use App\Modules\Addons\Talento\Controllers\TalentoMobilePinesController;
use App\Modules\Addons\Talento\Controllers\TalentoMobileProspectosController;
use App\Modules\Addons\Talento\Controllers\TalentoMobileEquipoController;
use App\Modules\Addons\Talento\Controllers\TalentoMobileUbicacionController;
use App\Modules\Addons\Talento\Controllers\TalentoEvidenciaConfigController;
use App\Modules\Addons\Talento\Controllers\TalentoPaqueteDocumentoController;
use App\Modules\Addons\Talento\Controllers\TalentoSellerItemsController;
use App\Modules\Addons\Talento\Controllers\TalentoCajaVendedorController;
use App\Modules\Addons\Talento\Controllers\TalentoComisionSellerController;
use App\Modules\Addons\Talento\Controllers\PortalTecnicoController;
use App\Modules\Addons\Talento\Controllers\TalentoReglaDesempenoController;
use App\Modules\Addons\Talento\Controllers\TalentoAvisosController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'check_route_permission'])
    ->prefix('talento')
    ->group(function () {

        // ── Vistas web (ANTES de rutas con parámetros) ──────────────────────
        Route::get('/',               [TalentoColaboradorController::class,  'index']);
        // Ficha por pestañas de un colaborador (David, 2026-09-28 — reestructuración
        // a como está Vendedores). Singular "colaborador" a propósito: no colisiona
        // con nada bajo /talento/colaboradores/* (plural, prefijo /api).
        Route::get('/colaborador/{id}', [TalentoColaboradorController::class, 'ficha']);
        // Self/supervisor-scoped por Actor (SIN talento.employees.view) — la
        // ficha propia, o la de un subordinado directo (talento_colaboradores
        // .supervisor_id), para poblar TalentoColaboradorFicha.vue cuando
        // `esPropia` (item de arriba — el nombre cubre ambos casos). Antes de
        // /colaborador/{id} por convención de este archivo (fijas antes que
        // con parámetro), aunque aquí no colisionan (prefijos distintos).
        Route::get('/mi-ficha/{id?}', [TalentoColaboradorController::class, 'miFicha']);
        // Campanita «Nueva tarea asignada» de una orden de Talento (Task::sendNotifications()).
        Route::get('/aviso/{id}', [TalentoWorkOrderController::class, 'abrirAviso']);
        // NOTA (28-sep): ya NO hay /mi-ficha/{id}/documentos aparte — la
        // pestaña "Paquetes de documentos" de la ficha ahora reusa el MISMO
        // endpoint de siempre (/api/colaboradores/{id}/documentos y sus
        // hermanos de firma/completar), ensanchado en el controller para
        // aceptar uno mismo/supervisor además de staff — "igual que en
        // Vendedores", no una copia paralela. Ver TalentoEmployeeDocument
        // Controller::puedeVerDocumentosDe()/puedeGestionarDocumentosDe().
        Route::get('/mi-ficha/{id}/academia',   [TalentoColaboradorController::class, 'miFichaAcademia']);
        Route::get('/mi-ficha/{id}/pdf',        [TalentoColaboradorController::class, 'pdf'])->name('talento.colaborador.pdf');
        // "Mi progreso" nativo dentro de la pestaña Información (2026-10-09, pedido de
        // Irving: que no haya que ir al Portal para verlo). Mismo gate que ficha().
        Route::get('/api/colaboradores/{id}/progreso', [TalentoColaboradorController::class, 'progreso']);
        Route::get('/custodia',       [TalentoCustodiaController::class,     'index']);
        Route::get('/dispositivos',   [TalentoDeviceController::class,       'index']);
        Route::get('/ordenes',        [TalentoWorkOrderController::class,    'index']);
        Route::get('/compensacion',   [TalentoCompensacionController::class, 'index']);
        Route::get('/liquidaciones',  [TalentoLiquidacionController::class,  'index']);
        // Comprobante de pago de una persona en una semana (PDF de 80 mm para imprimir).
        Route::get('/liquidaciones/comprobante', [TalentoLiquidacionController::class, 'comprobante']);
        Route::get('/asistencia',    [TalentoAttendanceController::class,   'index']);
        Route::get('/mapa-en-vivo',   fn() => view('addon-talento::talento.mapa_vivo'));
        Route::get('/sitios',         fn() => view('addon-talento::talento.sitios'));
        Route::get('/campo',          [TalentoFieldFlowController::class,   'index']);
        Route::get('/cajas',          [TalentoCajaController::class,        'index']);
        Route::get('/rutas',          [TalentoRouteController::class,       'index']);
        // Item #1311: recorridos de planta externa (importar Geo Tracker, hallazgos con foto y pin).
        Route::get('/recorridos',     [TalentoRecorridoController::class,   'index']);
        // 23-nov-2026: encuestas de atención de Mostrador (por llamar, contestadas y promedio de la semana).
        Route::get('/encuestas',      [TalentoEncuestaAtencionController::class, 'index']);
        // 21-dic-2026: rendimiento de Mostrador (llamadas, pagos, tickets y calificación de cada quien).
        Route::get('/mostrador',      [TalentoMostradorController::class, 'index']);
        Route::get('/proyectos',      [TalentoProjectController::class,     'index']);
        Route::get('/calidad',        fn() => view('addon-talento::talento.calidad'));
        Route::get('/penalizaciones', [TalentoPenaltyController::class, 'index']);
        Route::get('/reglas-desempeno', [TalentoReglaDesempenoController::class, 'index']);
        Route::get('/credenciales',   [TalentoCredentialController::class, 'index']);
        Route::get('/finiquito',      [TalentoLoanSettlementController::class, 'index']);
        Route::get('/academia',       [TalentoAcademyController::class, 'index']);
        // /dashboard retirado (29-sep) — consolidado dentro de /talento
        // (TalentoColaboradores.vue). Ver TalentoDashboardController.
        Route::get('/escalafon',      [TalentoEscalafonController::class, 'index']);
        Route::get('/embajadores-colabs', [TalentoEmbajadoresController::class, 'index']);
        Route::get('/mis-ventas',     [TalentoVentasController::class, 'index']);
        Route::get('/ventas/ranking', [TalentoVentasController::class, 'indexRanking']);
        Route::get('/config/evidencias',  [TalentoEvidenciaConfigController::class, 'index']);
        Route::get('/expediente/paquetes', [TalentoPaqueteDocumentoController::class, 'index']);
        Route::get('/articulos-vendedor', [TalentoSellerItemsController::class, 'index']);
        Route::get('/caja-vendedor',  [TalentoCajaVendedorController::class, 'index']);
        Route::get('/comisiones',     [TalentoComisionSellerController::class, 'index']);

        // ── Tablero de pendientes cross-colaborador, Fase 3 UI (item #9990832) ────────────
        Route::get('/documentos-pendientes', fn() => view('addon-talento::talento.documentos_pendientes'));

        // ── Documentos del expediente (Hijo D2, fase C) — HTML ya generado, solo lectura ────
        Route::get('/colaboradores/{id}/documentos/{docId}', [TalentoEmployeeDocumentController::class, 'show']);

        // ── API JSON ─────────────────────────────────────────────────────────
        Route::prefix('api')->group(function () {

            // ── Colaboradores ────────────────────────────────────────────────
            Route::get('/colaboradores',                   [TalentoColaboradorController::class, 'data']);
            Route::get('/mi-equipo',                       [TalentoColaboradorController::class, 'miEquipo']);
            Route::post('/colaboradores',                  [TalentoColaboradorController::class, 'store']);
            Route::get('/colaboradores/users-disponibles', [TalentoColaboradorController::class, 'usersDisponibles']);
            Route::get('/colaboradores/role-departments',  [TalentoColaboradorController::class, 'roleDepartments']);
            Route::get('/colaboradores/departamentos',     [TalentoColaboradorController::class, 'departamentos']);
            Route::get('/colaboradores/{id}',              [TalentoColaboradorController::class, 'show']);
            Route::put('/colaboradores/{id}',              [TalentoColaboradorController::class, 'update']);
            Route::get('/colaboradores/{id}/supervision-historial', [TalentoColaboradorController::class, 'supervisionHistorial']);
            Route::delete('/colaboradores/{id}',           [TalentoColaboradorController::class, 'destroy']);
            // Carnet: la persona cambia sus datos y su foto; un administrador, los de cualquiera.
            Route::get('/colaboradores/{id}/carnet',       [TalentoColaboradorController::class, 'carnet']);
            Route::post('/colaboradores/{id}/carnet',      [TalentoColaboradorController::class, 'actualizarCarnet']);

            // ── Custodia (solo lectura) ───────────────────────────────────────
            Route::get('/colaboradores/{id}/custodia',     [TalentoCustodiaController::class, 'show']);

            // ── Documentos del expediente (Hijo D2, fase C — solo lectura) ────
            Route::get('/colaboradores/{id}/documentos',   [TalentoEmployeeDocumentController::class, 'forColaborador']);

            // ── Tablero de pendientes cross-colaborador (item #9990830, Fase 1) ───────────────
            Route::get('/documentos/pendientes', [TalentoEmployeeDocumentController::class, 'pendientesGlobal']);

            // ── Recordatorio WhatsApp del tablero de pendientes (item #9990831, Fase 2) ───────
            Route::post('/documentos/{docId}/recordar', [TalentoEmployeeDocumentController::class, 'recordar']);

            // ── Firma de documentos del expediente (item #9990618, fase 1: backend) ───────────
            Route::post('/colaboradores/{id}/documentos/{docId}/firma', [TalentoEmployeeDocumentController::class, 'sign'])
                ->name('talento.documentos.firma');
            Route::get('/colaboradores/{id}/documentos/{docId}/firma',  [TalentoEmployeeDocumentController::class, 'firma']);

            // ── Completar documento gap-driven (item #9990661, re-scope de #9990647/#9990651) ──
            Route::get('/colaboradores/{id}/documentos/{docId}/huecos',     [TalentoEmployeeDocumentController::class, 'huecos']);
            Route::post('/colaboradores/{id}/documentos/{docId}/completar', [TalentoEmployeeDocumentController::class, 'completar']);

            // ── Expediente ligero de Vendedor (Hijo E3, item #9990360) ────────
            Route::get('/vendedores/{sellerId}/expediente', [TalentoColaboradorController::class, 'expedienteVendedor']);

            // ── Dispositivos ─────────────────────────────────────────────────
            Route::get('/colaboradores/{id}/dispositivos',                    [TalentoDeviceController::class, 'forColaborador']);
            Route::post('/colaboradores/{id}/dispositivos',                   [TalentoDeviceController::class, 'bind']);
            Route::post('/colaboradores/{id}/dispositivos/{devId}/approve',   [TalentoDeviceController::class, 'approve']);
            Route::delete('/colaboradores/{id}/dispositivos/{devId}',         [TalentoDeviceController::class, 'revoke']);

            // ── Compensación — regla del colaborador ──────────────────────────
            Route::post('/colaboradores/{id}/regla',       [TalentoCompensacionController::class, 'assignRule']);
            Route::get('/colaboradores/{id}/regla',        [TalentoCompensacionController::class, 'currentRule']);
            Route::get('/colaboradores/{id}/regla/historial', [TalentoCompensacionController::class, 'historyForColaborador']);
            // 17-nov-2026: excepción a la regla de su puesto, y quitarla.
            Route::post('/colaboradores/{id}/regla-propia',  [TalentoCompensacionController::class, 'reglaPropia']);
            Route::post('/colaboradores/{id}/regla-puesto',  [TalentoCompensacionController::class, 'reglaDePuesto']);
            Route::get('/colaboradores/{id}/metas',        [TalentoCompensacionController::class, 'metasVigentes']);

            // ── Avance semanal (endpoint para app) ───────────────────────────
            Route::get('/colaboradores/{id}/avance',       [TalentoLiquidacionController::class, 'avance']);

            // ── Tipos de orden ────────────────────────────────────────────────
            Route::get('/order-types',       [TalentoWorkOrderController::class, 'types']);
            Route::post('/order-types',      [TalentoWorkOrderController::class, 'storeType']);
            Route::put('/order-types/{id}',  [TalentoWorkOrderController::class, 'updateType']);
            // Item #1200: plantillas activas de un tipo (campos que pide el modal "Nueva orden").
            Route::get('/order-templates',   [TalentoWorkOrderController::class, 'plantillas']);

            // ── Órdenes de trabajo ────────────────────────────────────────────
            // #9991204 (Fase A1 de #9991201): prospectos CRM para el dropdown del modal
            // "Nueva Orden de Trabajo" — antes de /ordenes/{id} por la misma regla de
            // orden de rutas del módulo (paths fijos antes de los parametrizados).
            Route::get('/prospectos-crm',                   [TalentoWorkOrderController::class, 'prospectosCrm']);
            // #1228: buscador de clientes al editar una orden Pendiente (nombre, teléfono o número).
            Route::get('/clientes-orden',                   [TalentoWorkOrderController::class, 'clientesOrden']);
            // Item #1200: «Cliente de referencia» de las órdenes de planta externa.
            Route::get('/clientes-referencia',              [TalentoWorkOrderController::class, 'clientesReferencia']);
            Route::get('/ordenes',                          [TalentoWorkOrderController::class, 'data']);
            Route::post('/ordenes',                         [TalentoWorkOrderController::class, 'store']);
            Route::post('/ordenes/asignables',              [TalentoWorkOrderController::class, 'asignables']);
            Route::get('/ordenes/carga',                    [TalentoWorkOrderController::class, 'carga']);
            // #3255: caja del mapa trabajada en una orden de planta externa (antes de /ordenes/{id}).
            Route::get('/ordenes/cajas',                    [TalentoWorkOrderController::class, 'cajas']);
            Route::put('/ordenes/{id}/caja',                [TalentoWorkOrderController::class, 'caja']);
            // 18-nov-2026: medias horas libres y ocupadas de una persona en un día (antes de /ordenes/{id}).
            Route::get('/ordenes/horario',                  [TalentoWorkOrderController::class, 'horario']);
            // 18-nov-2026: a quién le toca una garantía (la del trabajo de alguien en los últimos 6 meses).
            Route::get('/ordenes/garantia',                 [TalentoWorkOrderController::class, 'garantia']);
            // #3149: «ya hay un drop aquí» al crear una instalación.
            Route::get('/ordenes/aviso-drop',               [TalentoWorkOrderController::class, 'avisoDrop']);
            // #1324: quiénes marcaron asistencia hoy, para elegir a quién asignar (antes de /ordenes/{id}).
            Route::get('/ordenes/asignacion',               [TalentoWorkOrderController::class, 'asignacion']);
            Route::post('/ordenes/{id}/reprogramar',        [TalentoWorkOrderController::class, 'reprogramar'])->whereNumber('id');
            Route::get('/ordenes/ticket/{ticketId}',        [TalentoWorkOrderController::class, 'ordenesDeTicket']);
            Route::get('/ordenes/{id}',                     [TalentoWorkOrderController::class, 'show']);
            Route::put('/ordenes/{id}',                     [TalentoWorkOrderController::class, 'update']);
            // 3-dic-2026: editar solo la nota (quien la creó o su jefe, hasta que se valide).
            Route::put('/ordenes/{id}/nota',                [TalentoWorkOrderController::class, 'nota']);
            // #1225: eliminar (borrado lógico con motivo) una orden pendiente; el controller exige talento.ordenes.eliminar.
            Route::delete('/ordenes/{id}',                  [TalentoWorkOrderController::class, 'destroy']);
            Route::post('/ordenes/{id}/restaurar',          [TalentoWorkOrderController::class, 'restaurar'])->whereNumber('id'); // #1860
            Route::post('/ordenes/{id}/cancelada',          [TalentoWorkOrderController::class, 'cancelada'])->whereNumber('id'); // #1860
            // #1326: regresar al técnico una orden que reportó con «No puedo completar» (el controller exige talento.ordenes.editar).
            Route::post('/ordenes/{id}/incidencia/regresar', [TalentoWorkOrderController::class, 'regresarIncidencia'])->whereNumber('id');
            // #1286: pedir al técnico fotos de corrección sobre una orden terminada, y darla por buena o cancelarla
            // (el controller exige talento.work_orders.validate).
            Route::post('/ordenes/{id}/correccion',         [TalentoWorkOrderController::class, 'pedirCorreccion'])->whereNumber('id');
            Route::post('/ordenes/{id}/correccion/cerrar',  [TalentoWorkOrderController::class, 'cerrarCorreccion'])->whereNumber('id');
            Route::put('/ordenes/{id}/status',              [TalentoWorkOrderController::class, 'changeStatus']);
            Route::post('/ordenes/{id}/validate',           [TalentoWorkOrderController::class, 'validateOrder']);
            Route::get('/ordenes/{id}/calificacion',        [TalentoWorkOrderController::class, 'calificacion']);
            Route::post('/ordenes/{id}/return',             [TalentoWorkOrderController::class, 'returnOrder']);
            Route::post('/ordenes/{id}/corregir-validada',  [TalentoWorkOrderController::class, 'corregirValidada']);
            Route::post('/ordenes/{id}/actividades',        [TalentoWorkOrderController::class, 'addActivity']);

            // ── Reglas de compensación ────────────────────────────────────────
            Route::get('/reglas',        [TalentoCompensacionController::class, 'rules']);
            Route::post('/reglas',       [TalentoCompensacionController::class, 'storeRule']);
            Route::put('/reglas/{id}',   [TalentoCompensacionController::class, 'updateRule']);

            // ── Liquidaciones ─────────────────────────────────────────────────
            Route::get('/liquidaciones',          [TalentoLiquidacionController::class, 'data']);
            Route::post('/liquidaciones/calcular',[TalentoLiquidacionController::class, 'calcular']);
            Route::get('/liquidaciones/{id}',     [TalentoLiquidacionController::class, 'show']);
            Route::post('/liquidaciones/{id}/cerrar', [TalentoLiquidacionController::class, 'cerrar']);
            Route::post('/liquidaciones/{id}/pagar', [TalentoLiquidacionController::class, 'pagar']);

            // ── Work Sites ────────────────────────────────────────────────────
            Route::get('/sitios',             [TalentoWorkSiteController::class, 'data']);
            Route::post('/sitios',            [TalentoWorkSiteController::class, 'store']);
            Route::put('/sitios/{id}',        [TalentoWorkSiteController::class, 'update']);
            Route::delete('/sitios/{id}',     [TalentoWorkSiteController::class, 'destroy']);
            Route::get('/sitios/config/radio',  [TalentoWorkSiteController::class, 'defaultRadius']);
            Route::put('/sitios/config/radio',  [TalentoWorkSiteController::class, 'updateDefaultRadius']);
            Route::get('/sitios/config/mi-red', [TalentoWorkSiteController::class, 'miRed']);

            // ── Asistencia — App endpoints ────────────────────────────────────
            Route::post('/asistencia/check-in',  [TalentoAttendanceController::class, 'checkIn'])->name('talento.asistencia.checkin');
            Route::post('/asistencia/check-out', [TalentoAttendanceController::class, 'checkOut'])->name('talento.asistencia.checkout');
            Route::post('/asistencia/ping',      [TalentoAttendanceController::class, 'ping'])->name('talento.asistencia.ping');

            // ── Asistencia — Admin endpoints ──────────────────────────────────
            Route::get('/asistencia',              [TalentoAttendanceController::class, 'data']);
            Route::get('/asistencia/{id}',         [TalentoAttendanceController::class, 'show'])->where('id', '[0-9]+');
            // 18-nov-2026: ausencias justificadas y resumen semanal de asistencia y puntualidad.
            Route::get('/asistencia/ausencias',          [TalentoAttendanceController::class, 'ausencias']);
            Route::post('/asistencia/ausencias',         [TalentoAttendanceController::class, 'guardarAusencia']);
            Route::delete('/asistencia/ausencias/{id}',  [TalentoAttendanceController::class, 'borrarAusencia'])->where('id', '[0-9]+');
            Route::get('/asistencia/semanas',            [TalentoAttendanceController::class, 'semanas']);
            Route::put('/asistencia/{id}',         [TalentoAttendanceController::class, 'updateAdmin'])->where('id', '[0-9]+');
            Route::post('/asistencia/{id}/extension', [TalentoAttendanceController::class, 'addExtension'])->where('id', '[0-9]+');

            // ── Ubicación en vivo ─────────────────────────────────────────────
            Route::get('/ubicacion/en-vivo',              [TalentoAttendanceController::class, 'liveAll']);
            Route::get('/ubicacion/{colaboradorId}/ruta',  [TalentoAttendanceController::class, 'liveLocation']);

            // ── Flujo de campo (Fase 4a) ──────────────────────────────────────
            // Media
            Route::post('/campo/{workOrderId}/media',          [TalentoFieldFlowController::class, 'uploadMedia']);
            Route::get('/campo/{workOrderId}/media',           [TalentoFieldFlowController::class, 'listMedia']);

            // #1710 (R1/F1): revisión de evidencia (solo alerta) — alertas por orden y reglas por tipo de orden
            Route::get('/evidencia-alertas/{origen}/{ordenId}', [\App\Modules\Addons\Talento\Controllers\EvidenciaRevisionController::class, 'alertas'])->where('ordenId', '[0-9]+');
            Route::post('/evidencia-alertas/{alertaId}/resolver', [\App\Modules\Addons\Talento\Controllers\EvidenciaRevisionController::class, 'resolver'])->where('alertaId', '[0-9]+');
            Route::get('/evidencia-ia/estado', [\App\Modules\Addons\Talento\Controllers\EvidenciaRevisionController::class, 'iaEstado']);
            Route::get('/evidencia-foto/{mediaId}', [\App\Modules\Addons\Talento\Controllers\EvidenciaRevisionController::class, 'foto'])->where('mediaId', '[0-9]+');
            Route::get('/evidencia-reglas', [\App\Modules\Addons\Talento\Controllers\EvidenciaRevisionController::class, 'reglas']);
            Route::put('/evidencia-reglas/{id}', [\App\Modules\Addons\Talento\Controllers\EvidenciaRevisionController::class, 'guardarRegla'])->where('id', '[0-9]+');

            // IA Validation
            Route::post('/campo/{workOrderId}/ia-validacion',  [TalentoFieldFlowController::class, 'runIaValidation']);
            Route::get('/campo/{workOrderId}/ia-validacion',   [TalentoFieldFlowController::class, 'getIaValidation']);
            Route::post('/campo/ia-validacion/{validationId}/override', [TalentoFieldFlowController::class, 'overrideIaValidation']);

            // Firmas
            Route::post('/campo/{workOrderId}/firma',          [TalentoFieldFlowController::class, 'storeSignature']);
            Route::get('/campo/{workOrderId}/firmas',          [TalentoFieldFlowController::class, 'getSignatures']);

            // Accept
            Route::post('/campo/{workOrderId}/aceptar',        [TalentoFieldFlowController::class, 'accept']);

            // Activación
            Route::post('/campo/{workOrderId}/activar',        [TalentoFieldFlowController::class, 'confirmActivation']);
            Route::get('/campo/{workOrderId}/activacion',      [TalentoFieldFlowController::class, 'getActivation']);

            // Onboarding + Encuesta
            Route::post('/campo/{workOrderId}/onboarding',     [TalentoFieldFlowController::class, 'onboard']);
            Route::get('/campo/{workOrderId}/encuesta',        [TalentoFieldFlowController::class, 'getSurvey']);
            Route::post('/campo/{workOrderId}/encuesta',       [TalentoFieldFlowController::class, 'submitSurvey']);

            // Estado completo del flujo de campo
            Route::get('/campo/{workOrderId}/estado',          [TalentoFieldFlowController::class, 'fieldFlowState']);

            // ── Cajas / Baselines / Health Bonus (Fase 4b) ───────────────────
            Route::get('/cajas',                        [TalentoCajaController::class, 'data']);
            Route::get('/cajas/latest',                 [TalentoCajaController::class, 'latestPerCaja']);
            Route::post('/cajas',                       [TalentoCajaController::class, 'store']);
            Route::get('/cajas/settings',               [TalentoCajaController::class, 'getSettings']);
            Route::put('/cajas/settings',               [TalentoCajaController::class, 'updateSettings']);
            Route::get('/cajas/bonus-log',              [TalentoCajaController::class, 'bonusLog']);
            Route::post('/cajas/bonus-log/{workOrderId}/evaluate', [TalentoCajaController::class, 'evaluateBonus']);

            // ── Ventana de garantía (Fase 4b) ─────────────────────────────────
            Route::get('/warranty/classify',            [TalentoWarrantyController::class, 'classify']);
            Route::get('/warranty',                     [TalentoWarrantyController::class, 'data']);
            Route::post('/warranty/{workOrderId}/override', [TalentoWarrantyController::class, 'override']);
            Route::get('/warranty/{workOrderId}/overrides', [TalentoWarrantyController::class, 'overrides']);

            // ── Rutas de planta interna (Fase 4b) ─────────────────────────────
            Route::get('/rutas',                        [TalentoRouteController::class, 'data']);
            Route::post('/rutas',                       [TalentoRouteController::class, 'store']);
            Route::get('/rutas/{id}',                   [TalentoRouteController::class, 'show']);
            Route::post('/rutas/{id}/activar',          [TalentoRouteController::class, 'activate']);
            Route::post('/rutas/{id}/analizar-desvios', [TalentoRouteController::class, 'analyzeDeviations']);
            Route::put('/rutas/{id}/stops/reordenar',   [TalentoRouteController::class, 'reorderStops']);

            // ── Encuestas de atención de Mostrador (23-nov-2026) ─────────────
            Route::get('/encuestas',                    [TalentoEncuestaAtencionController::class, 'data']);
            Route::post('/encuestas/{id}/responder',    [TalentoEncuestaAtencionController::class, 'responder'])->whereNumber('id');
            Route::post('/encuestas/{id}/no-contesto',  [TalentoEncuestaAtencionController::class, 'noContesto'])->whereNumber('id');

            // ── Rendimiento de Mostrador (21-dic-2026) ───────────────────────
            Route::get('/mostrador',                    [TalentoMostradorController::class, 'data']);
            Route::get('/mostrador/{userId}',           [TalentoMostradorController::class, 'persona'])->where('userId', '[0-9]{1,18}');

            // ── Recorridos de planta externa (item #1311, fase a) ─────────────
            Route::get('/hallazgo-categorias',          [TalentoRecorridoController::class, 'categorias']);
            Route::post('/hallazgo-categorias',         [TalentoRecorridoController::class, 'guardarCategoria']);
            Route::put('/hallazgo-categorias/{id}',     [TalentoRecorridoController::class, 'guardarCategoria']);
            Route::get('/recorridos',                   [TalentoRecorridoController::class, 'data']);
            Route::post('/recorridos',                  [TalentoRecorridoController::class, 'store']);
            Route::get('/recorridos/colaboradores',     [TalentoRecorridoController::class, 'colaboradores']);
            // 19-nov-2026: del pin de una carpeta enviada sale una orden («Nueva orden» ya llenada) o se descarta.
            Route::get('/recorridos/pin/{hid}/para-orden', [TalentoRecorridoController::class, 'paraOrden'])->whereNumber('hid');
            // 2-dic-2026 (jefe de planta externa): el día de cada persona (órdenes, trayectos, estimado contra real).
            Route::get('/recorridos/productividad',     [\App\Modules\Addons\Talento\Controllers\TalentoTrayectosController::class, 'productividad']);
            // 17-dic-2026 (jefe de planta externa): puntos por horas de la semana contra la meta (46 h desde 2027).
            Route::get('/recorridos/puntos-semana',     [\App\Modules\Addons\Talento\Controllers\TalentoTrayectosController::class, 'puntos']);
            Route::put('/recorridos/puntos-semana/meta', [\App\Modules\Addons\Talento\Controllers\TalentoTrayectosController::class, 'guardarMeta']);
            Route::get('/recorridos/{id}',              [TalentoRecorridoController::class, 'show']);
            Route::put('/recorridos/{id}',              [TalentoRecorridoController::class, 'update']);
            Route::delete('/recorridos/{id}',           [TalentoRecorridoController::class, 'destroy']);
            Route::get('/recorridos/{id}/original',     [TalentoRecorridoController::class, 'original']);
            Route::post('/recorridos/{id}/fotos',       [TalentoRecorridoController::class, 'subirFoto']);
            Route::get('/recorridos/{id}/fotos/{fotoId}', [TalentoRecorridoController::class, 'foto']);
            Route::post('/recorridos/{id}/enviar',      [TalentoRecorridoController::class, 'enviar']);
            Route::put('/recorridos/{id}/hallazgos/{hid}',        [TalentoRecorridoController::class, 'actualizarHallazgo']);
            Route::delete('/recorridos/{id}/hallazgos/{hid}',     [TalentoRecorridoController::class, 'eliminarHallazgo']);
            Route::post('/recorridos/{id}/hallazgos/{hid}/unir',  [TalentoRecorridoController::class, 'unirHallazgo']);
            Route::post('/recorridos/{id}/hallazgos/{hid}/descartar', [TalentoRecorridoController::class, 'descartarHallazgo']);
            Route::post('/recorridos/{id}/hallazgos/{hid}/hecho',     [TalentoRecorridoController::class, 'hechoHallazgo']);

            // ── Proyectos planta externa (Fase 5a) ────────────────────────────
            // Tipos de actividad
            Route::get('/activity-types',       [TalentoProjectController::class, 'activityTypes']);
            Route::post('/activity-types',      [TalentoProjectController::class, 'storeActivityType']);
            Route::put('/activity-types/{id}',  [TalentoProjectController::class, 'updateActivityType']);

            // Proyectos CRUD
            Route::get('/proyectos',                    [TalentoProjectController::class, 'data']);
            Route::post('/proyectos',                   [TalentoProjectController::class, 'store']);
            Route::get('/proyectos/{id}',               [TalentoProjectController::class, 'show']);
            Route::put('/proyectos/{id}',               [TalentoProjectController::class, 'update']);

            // Pool de actividades del proyecto
            Route::post('/proyectos/{id}/actividades',         [TalentoProjectController::class, 'addActivity']);
            Route::put('/proyectos/{id}/actividades/{actId}',  [TalentoProjectController::class, 'updateActivity']);

            // Reportes diarios
            Route::get('/proyectos/{id}/participantes',                 [TalentoProjectController::class, 'participantes']);
            Route::get('/proyectos/{id}/actividades/{actId}/reportes',  [TalentoProjectController::class, 'listReports']);
            Route::post('/proyectos/{id}/actividades/{actId}/reportes', [TalentoProjectController::class, 'submitReport']);
            Route::post('/project-reports/{reportId}/approve',          [TalentoProjectController::class, 'approveReport']);

            // Bono de proyecto
            Route::post('/proyectos/{id}/bono',         [TalentoProjectController::class, 'awardBonus']);

            // Corredor del proyecto
            Route::get('/proyectos/{id}/corredor',              [TalentoProjectController::class, 'getCorridor']);
            Route::put('/proyectos/{id}/corredor',              [TalentoProjectController::class, 'saveCorridor']);
            Route::post('/proyectos/{id}/corredor/analizar',    [TalentoProjectController::class, 'analyzeCorridor']);
            Route::get('/proyectos/{id}/corredor/desvios',      [TalentoProjectController::class, 'listDeviations']);

            // Avance por colaborador
            Route::get('/colaboradores/{id}/proyecto-avance', [TalentoProjectController::class, 'colaboradorProgress']);

            // ── Calidad de caja — Estándares ──────────────────────────────
            Route::get('/standards',            [TalentoQualityController::class, 'standardsIndex']);
            Route::post('/standards',           [TalentoQualityController::class, 'storeStandard']);
            Route::put('/standards/{id}',       [TalentoQualityController::class, 'updateStandard']);
            Route::post('/standards/{id}/image',[TalentoQualityController::class, 'uploadStandardImage']);
            Route::delete('/standards/{id}',    [TalentoQualityController::class, 'destroyStandard']);

            // ── Calidad de caja — Inspecciones ────────────────────────────
            Route::get('/inspecciones',         [TalentoQualityController::class, 'inspectionsIndex']);
            Route::post('/inspecciones',        [TalentoQualityController::class, 'storeInspection']);
            Route::get('/inspecciones/{id}',    [TalentoQualityController::class, 'showInspection']);
            Route::post('/inspecciones/{id}/ia',    [TalentoQualityController::class, 'runIaAnalysis']);
            Route::post('/inspecciones/{id}/validate', [TalentoQualityController::class, 'supervisorValidate']);

            // ── Penalizaciones — Catálogo ─────────────────────────────────
            Route::get('/penalty-types',            [TalentoPenaltyController::class, 'typesIndex']);
            Route::post('/penalty-types',           [TalentoPenaltyController::class, 'storeType']);
            Route::put('/penalty-types/{id}',       [TalentoPenaltyController::class, 'updateType']);
            Route::post('/penalty-types/{id}/image',[TalentoPenaltyController::class, 'uploadTypeImage']);

            // ── Penalizaciones — Aplicación ───────────────────────────────
            Route::get('/penalties',                [TalentoPenaltyController::class, 'penaltiesIndex']);
            Route::post('/penalties',               [TalentoPenaltyController::class, 'applyPenalty']);
            Route::get('/penalties/{id}',           [TalentoPenaltyController::class, 'showPenalty']);

            // ── Penalizaciones — Apelaciones ──────────────────────────────
            Route::get('/penalty-appeals',              [TalentoPenaltyController::class, 'appealsIndex']);
            Route::post('/penalties/{id}/appeal',       [TalentoPenaltyController::class, 'submitAppeal']);
            Route::post('/penalty-appeals/{id}/resolve',[TalentoPenaltyController::class, 'resolveAppeal']);

            // ── Reglas de desempeño semanal (piso/techo por combinación de roles) ──
            Route::get('/reglas-desempeno',                  [TalentoReglaDesempenoController::class, 'rulesIndex']);
            // 29-nov-2026: puntos por llamada de los grupos de timbrado (antes de /{id}: si no, «llamadas» sería un id).
            Route::get('/reglas-desempeno/llamadas',         [TalentoReglaDesempenoController::class, 'llamadasConfig']);
            Route::put('/reglas-desempeno/llamadas',         [TalentoReglaDesempenoController::class, 'guardarLlamadasConfig']);
            Route::get('/reglas-desempeno/puestos',          [TalentoReglaDesempenoController::class, 'puestos']);
            Route::get('/reglas-desempeno/calificacion',     [TalentoReglaDesempenoController::class, 'calificacion']);
            Route::get('/reglas-desempeno/asistencia-pendientes', [TalentoReglaDesempenoController::class, 'asistenciaPendientes']);
            Route::post('/reglas-desempeno/asistencia/{id}/confirmar', [TalentoReglaDesempenoController::class, 'confirmarDescuentoAsistencia']);
            Route::post('/reglas-desempeno/asistencia/{id}/descartar', [TalentoReglaDesempenoController::class, 'descartarDescuentoAsistencia']);
            Route::post('/reglas-desempeno',                 [TalentoReglaDesempenoController::class, 'storeRule']);
            Route::put('/reglas-desempeno/{id}',             [TalentoReglaDesempenoController::class, 'updateRule']);
            Route::get('/reglas-desempeno/evaluaciones',     [TalentoReglaDesempenoController::class, 'evaluationsIndex']);
            Route::post('/reglas-desempeno/evaluaciones/{id}/confirmar-penalizacion', [TalentoReglaDesempenoController::class, 'confirmarPenalizacion']);

            // ── Credenciales ──────────────────────────────────────────────
            Route::get('/credentials/expiring',              [TalentoCredentialController::class, 'allExpiring']);
            Route::get('/credentials/funds-alert',           [TalentoCredentialController::class, 'allFundsAlert']);
            Route::get('/colaboradores/{id}/credentials',    [TalentoCredentialController::class, 'listForColaborador']);
            Route::post('/credentials',                      [TalentoCredentialController::class, 'store']);
            Route::put('/credentials/{id}',                  [TalentoCredentialController::class, 'update']);

            // ── Fondos ────────────────────────────────────────────────────
            Route::get('/colaboradores/{id}/funds',          [TalentoCredentialController::class, 'listFunds']);
            Route::post('/funds',                            [TalentoCredentialController::class, 'storeFund']);
            Route::post('/funds/{id}/authorize',             [TalentoCredentialController::class, 'authorizeFund']);
            Route::post('/funds/{id}/spent',                 [TalentoCredentialController::class, 'markFundSpent']);

            // ── Préstamos ─────────────────────────────────────────────────
            Route::get('/loans',                             [TalentoLoanSettlementController::class, 'loansIndex']);
            Route::post('/loans',                            [TalentoLoanSettlementController::class, 'storeLoan']);
            Route::post('/loans/{id}/authorize',             [TalentoLoanSettlementController::class, 'authorizeLoan']);
            Route::get('/colaboradores/{id}/loans',          [TalentoLoanSettlementController::class, 'loansForColaborador']);

            // ── Finiquito ─────────────────────────────────────────────────
            Route::get('/settlements',                               [TalentoLoanSettlementController::class, 'settlementsIndex']);
            Route::post('/colaboradores/{id}/settlement/draft',      [TalentoLoanSettlementController::class, 'draftSettlement']);
            Route::get('/settlements/{id}',                          [TalentoLoanSettlementController::class, 'showSettlement']);
            Route::put('/settlement-items/{id}',                     [TalentoLoanSettlementController::class, 'updateSettlementItem']);
            Route::post('/settlements/{id}/close',                   [TalentoLoanSettlementController::class, 'closeSettlement']);

            // ── Academia — Cursos ─────────────────────────────────────────
            Route::get('/courses',                    [TalentoAcademyController::class, 'courses']);
            Route::get('/courses-roles',              [TalentoAcademyController::class, 'rolesParaCursos']);
            Route::post('/courses',                   [TalentoAcademyController::class, 'storeCourse']);
            Route::get('/courses/{id}',               [TalentoAcademyController::class, 'showCourse']);
            Route::put('/courses/{id}',               [TalentoAcademyController::class, 'updateCourse']);
            Route::post('/courses/{id}/materials',    [TalentoAcademyController::class, 'storeMaterial']);
            Route::delete('/course-materials/{id}',   [TalentoAcademyController::class, 'destroyMaterial']);

            // ── Academia — Exámenes (admin/evaluador) ─────────────────────
            Route::post('/courses/{id}/exams',        [TalentoAcademyController::class, 'storeExam']);
            Route::post('/exams/{id}/questions',      [TalentoAcademyController::class, 'storeQuestion']);

            // ── Academia — Exámenes (colaborador) ────────────────────────
            Route::get('/exams/{id}/take',            [TalentoAcademyController::class, 'examForStudent']);
            Route::post('/exams/{id}/submit',         [TalentoAcademyController::class, 'submitExam']);
            Route::get('/exams/{id}/my-attempts',     [TalentoAcademyController::class, 'myAttempts']);

            // ── Academia — Evaluaciones prácticas ────────────────────────
            Route::post('/courses/{id}/practical',    [TalentoAcademyController::class, 'storePractical']);

            // ── Academia — Certificaciones ────────────────────────────────
            Route::get('/my-certifications',                          [TalentoAcademyController::class, 'myCertifications']);
            Route::get('/colaboradores/{id}/certifications',          [TalentoAcademyController::class, 'certificationsForColaborador']);
            Route::get('/colaboradores/{id}/academy-progress',        [TalentoAcademyController::class, 'progressForColaborador']);
            Route::post('/certifications/{id}/revoke',                [TalentoAcademyController::class, 'revokeCertification']);
            Route::get('/colaboradores/{id}/academy-progress',        [TalentoAcademyController::class, 'progressForColaborador']);

            // ── Dashboard / Escalafón ─────────────────────────────────────
            Route::get('/dashboard/info-cards',                [TalentoDashboardController::class, 'infoCards']);
            Route::get('/dashboard/daily-production',          [TalentoDashboardController::class, 'dailyProduction']);
            Route::get('/dashboard/tecnico/{id}',              [TalentoDashboardController::class, 'tecnicoPreview']);
            Route::post('/dashboard/simulate-pay',             [TalentoDashboardController::class, 'simulatePay']);
            Route::get('/dashboard/equipo/{id}',               [TalentoDashboardController::class, 'equipoPreview']);

            // ── Escalafón ─────────────────────────────────────────────────
            Route::get('/escalafon',                           [TalentoEscalafonController::class, 'ranking']);
            Route::get('/escalafon/config',                    [TalentoEscalafonController::class, 'getConfig']);
            Route::put('/escalafon/config',                    [TalentoEscalafonController::class, 'saveConfig']);

            // ── Embajadores cross-link ────────────────────────────────────
            Route::get('/colaboradores/{id}/embajador-data',   [TalentoEmbajadoresController::class, 'embajadorData']);
            Route::get('/colaboradores/{id}/seller-data',      [TalentoEmbajadoresController::class, 'sellerData']);

            // ── Mis ventas (self-scoped, reusa StaticsController) ─────────
            Route::get('/mis-ventas', [TalentoVentasController::class, 'misVentas']);

            // ── Ranking admin-wide de ventas/prospectos (item: brecha Vendedores→Talento) ──
            Route::get('/ventas/ranking', [TalentoVentasController::class, 'rankingAdmin']);
            Route::get('/prospectos',     [TalentoVentasController::class, 'prospectosAdmin']);

            // ── Config: evidencias por tipo de OT ─────────────────────────
            Route::get('/config/evidencias',       [TalentoEvidenciaConfigController::class, 'catalogo']);
            Route::post('/config/evidencias/toggle', [TalentoEvidenciaConfigController::class, 'toggle']);
            // 30-nov-2026 (Irving): potencia de la ONU al cerrar (encendida y límite en dBm).
            Route::get('/config/potencia-onu', [TalentoEvidenciaConfigController::class, 'potenciaOnu']);
            Route::put('/config/potencia-onu', [TalentoEvidenciaConfigController::class, 'guardarPotenciaOnu']);
            // 30-nov-2026 (Irving): rechazar al subir las fotos oscuras, tapadas o movidas.
            Route::get('/config/fotos-evidencia', [TalentoEvidenciaConfigController::class, 'fotosEvidencia']);
            Route::put('/config/fotos-evidencia', [TalentoEvidenciaConfigController::class, 'guardarFotosEvidencia']);

            // ── Expediente RH: paquete de documentos por puesto = rol de Administración (Hijo D1) ──
            Route::get('/expediente/paquetes/puestos',      [TalentoPaqueteDocumentoController::class, 'puestos']);
            Route::get('/expediente/paquetes/templates',    [TalentoPaqueteDocumentoController::class, 'templates']);
            Route::get('/expediente/paquetes/asignaciones', [TalentoPaqueteDocumentoController::class, 'asignaciones']);
            Route::post('/expediente/paquetes/sincronizar',  [TalentoPaqueteDocumentoController::class, 'sincronizar']);

            // ── Catálogo de artículos de vendedor (item #9990450, solo lectura, reusa Vendedores/Inventario) ──
            Route::get('/articulos-vendedor', [TalentoSellerItemsController::class, 'data']);

            // ── Fase C — Caja diaria de efectivo (UI replicada, MISMAS tablas que sellers/cuts) ──
            Route::get('/colaboradores/{id}/caja',              [TalentoCajaVendedorController::class, 'cuts']);
            Route::get('/caja/box/{id}',                        [TalentoCajaVendedorController::class, 'box']);
            Route::get('/caja/box/{id}/pagos-recibidos',        [TalentoCajaVendedorController::class, 'receivedPayments']);
            Route::post('/caja/box/{id}/cerrar',                [TalentoCajaVendedorController::class, 'close']);
            Route::get('/caja/box/{id}/pdf',                    [TalentoCajaVendedorController::class, 'pdf']);
            Route::get('/caja/tecnicos',                        [TalentoCajaVendedorController::class, 'technicals']);

            Route::get('/caja/extras/{boxId}',                  [TalentoCajaVendedorController::class, 'extrasIndex']);
            Route::post('/caja/extras',                         [TalentoCajaVendedorController::class, 'extrasStore']);
            Route::put('/caja/extras/{id}',                     [TalentoCajaVendedorController::class, 'extrasUpdate']);
            Route::delete('/caja/extras/{id}',                  [TalentoCajaVendedorController::class, 'extrasDestroy']);

            Route::get('/caja/observaciones/{boxId}',           [TalentoCajaVendedorController::class, 'observationsIndex']);
            Route::post('/caja/observaciones',                  [TalentoCajaVendedorController::class, 'observationsStore']);
            Route::put('/caja/observaciones/{id}',              [TalentoCajaVendedorController::class, 'observationsUpdate']);
            Route::delete('/caja/observaciones/{id}',           [TalentoCajaVendedorController::class, 'observationsDestroy']);

            Route::get('/caja/proveedores/{boxId}',             [TalentoCajaVendedorController::class, 'suppliersIndex']);
            Route::post('/caja/proveedores',                    [TalentoCajaVendedorController::class, 'suppliersStore']);
            Route::put('/caja/proveedores/{id}',                [TalentoCajaVendedorController::class, 'suppliersUpdate']);
            Route::delete('/caja/proveedores/{id}',             [TalentoCajaVendedorController::class, 'suppliersDestroy']);

            Route::get('/caja/instalaciones/{boxId}',           [TalentoCajaVendedorController::class, 'installationsIndex']);
            Route::post('/caja/instalaciones/{boxId}/sincronizar', [TalentoCajaVendedorController::class, 'installationsSync']);
            Route::post('/caja/instalaciones',                  [TalentoCajaVendedorController::class, 'installationsStore']);
            Route::put('/caja/instalaciones/{id}',              [TalentoCajaVendedorController::class, 'installationsUpdate']);
            Route::delete('/caja/instalaciones/{id}',           [TalentoCajaVendedorController::class, 'installationsDestroy']);

            // ── Fase D — Comisiones (UI replicada, MISMO motor que Vendedores) ──
            Route::get('/comisiones/metodos-pago',                       [TalentoComisionSellerController::class, 'paymentMethods']);
            Route::get('/colaboradores/{id}/comisiones/reglas',          [TalentoComisionSellerController::class, 'rules']);
            Route::get('/colaboradores/{id}/comisiones/estado-cuenta',   [TalentoComisionSellerController::class, 'statementAccount']);
            Route::get('/colaboradores/{id}/comisiones/pendientes',      [TalentoComisionSellerController::class, 'pendingPayments']);
            Route::get('/colaboradores/{id}/comisiones/pagos',           [TalentoComisionSellerController::class, 'payments']);
            Route::post('/colaboradores/{id}/comisiones/pagos',          [TalentoComisionSellerController::class, 'registerPayment']);
            Route::get('/comisiones/pagos/{paymentId}/pdf',              [TalentoComisionSellerController::class, 'paymentReceiptPdf']);
            Route::get('/colaboradores/{id}/comisiones/descuentos',      [TalentoComisionSellerController::class, 'discounts']);
            Route::get('/colaboradores/{id}/comisiones/deuda-pendiente', [TalentoComisionSellerController::class, 'pendingDebt']);
            Route::post('/colaboradores/{id}/comisiones/cobrar-deuda',   [TalentoComisionSellerController::class, 'collectDebt']);
            Route::get('/comisiones/descuentos/{discountId}/pdf',        [TalentoComisionSellerController::class, 'discountReceiptPdf']);
        });
    });

// Media serve — named route (no auth middleware on the path, auth done in controller)
Route::middleware(['web', 'auth'])
    ->get('/talento/media/{id}', [TalentoFieldFlowController::class, 'serveMedia'])
    ->name('talento.media.serve');

Route::middleware(['web', 'auth'])
    ->get('/talento/inspection-photo/{id}', [TalentoQualityController::class, 'servePhoto'])
    ->name('talento.inspection.photo');

Route::middleware(['web', 'auth'])
    ->get('/talento/penalty-evidence/{id}', [TalentoPenaltyController::class, 'serveEvidencePhoto'])
    ->name('talento.penalty.evidence');

Route::middleware(['web', 'auth'])
    ->get('/talento/credential-doc/{id}', [TalentoCredentialController::class, 'serveDocument'])
    ->name('talento.credential.doc');

Route::middleware(['web', 'auth'])
    ->get('/talento/practical-evidence/{id}', [TalentoAcademyController::class, 'serveEvidencePractical'])
    ->name('talento.practical.evidence');

// ══════════════════════════════════════════════════════════════════════════════
// App móvil "Talento Equipo" — API stateless con Sanctum Bearer token
// Prefijo: /talento/api/  (mismo que la SPA pero sin web/session middleware)
// ══════════════════════════════════════════════════════════════════════════════

// Login público (sin token)
Route::post('/talento/api/auth/login', [TalentoMobileApiController::class, 'login'])
    ->middleware([]);

// Rutas públicas de la app (sin auth — se usan en login/splash)
Route::get('/talento/api/health',       [TalentoMobileApiController::class, 'health'])         ->middleware([]);
Route::get('/talento/api/app/latest',   [TalentoMobileApiController::class, 'latestRelease'])  ->middleware([]);
Route::get('/talento/api/app/branding', [TalentoMobileApiController::class, 'appBranding'])    ->middleware([]);
// 30-oct-2026: el logo de la pantalla de entrada. Es el logo de la empresa, sin datos de nadie; bajo
// /talento/api para que cargue también desde fuera de la oficina (en /storage nginx pide su contraseña).
Route::get('/talento/api/app/branding/logo', [TalentoMobileApiController::class, 'appBrandingLogo'])->middleware([]);
// 29-oct-2026: fondo, reverso y logo del gafete para «Mi credencial» (app 1.21). Imágenes fijas de la
// empresa, sin datos de nadie; bajo /talento/api para que carguen también desde fuera de la oficina.
Route::get('/talento/api/credencial/plantilla/{tipo}', [TalentoMobileEquipoController::class, 'credencialPlantillaImagen'])
    ->whereIn('tipo', ['frontal', 'reverso', 'logo'])
    ->name('talento.api.credencial.plantilla');

// Aviso de privacidad público — exigido por Google Play antes de aprobar
// cualquier app que pida permisos de cámara/ubicación, aunque sea de
// distribución privada (item: publicación de "Talento Equipo" en Play).
Route::get('/legal/privacidad-talento', function () {
    $ci = \Illuminate\Support\Facades\DB::table('company_information')->first();
    return view('addon-talento::legal.privacidad', [
        'rfc'      => $ci->rfc ?? null,
        'cp'       => $ci->company_postal_code ?? null,
        'email'    => $ci->email ?? null,
        'telefono' => $ci->atention_client_phone ?? null,
    ]);
})->middleware([]);

// 23-nov-2026: encuesta de atención que el cliente abre desde la liga del correo. Sin sesión de usuario; con
// `web` para el token CSRF del formulario y un límite de intentos.
Route::middleware(['web', 'throttle:30,1'])->group(function () {
    Route::get('/encuesta/{token}', [EncuestaAtencionPublicaController::class, 'show']);
    Route::post('/encuesta/{token}', [EncuestaAtencionPublicaController::class, 'responder']);
});

// Página pública a la que apunta el QR de descarga -- detecta Android/iPhone/
// escritorio (sin auth, cualquiera la puede abrir desde un link compartido).
Route::get('/app/descargar', [TalentoMobileEquipoController::class, 'descargarApp'])->middleware([]);

// Rutas protegidas con Sanctum
// 23-nov-2026: talento.idempotente — lo que la app reintenta al volver la señal no se ejecuta dos veces.
Route::middleware(['auth:sanctum', 'talento.cuenta_activa', 'talento.idempotente'])
    ->prefix('talento/api')
    ->group(function () {
        Route::post('/auth/logout',          [TalentoMobileApiController::class, 'logout']);
        Route::get('/me',                    [TalentoMobileApiController::class, 'me']);

        Route::get('/asistencia/hoy',        [TalentoMobileApiController::class, 'asistenciaHoy']);
        Route::post('/asistencia/checkin',   [TalentoMobileApiController::class, 'checkin']);
        Route::post('/asistencia/checkout',  [TalentoMobileApiController::class, 'checkout']);
        // 10-dic-2026 (registro de jornada): salida y regreso de comida desde la app.
        Route::post('/asistencia/comida/inicio', [TalentoMobileApiController::class, 'comidaInicio']);
        Route::post('/asistencia/comida/fin',    [TalentoMobileApiController::class, 'comidaFin']);
        // 2-dic-2026 (jefe de planta externa): trayectos de un punto a otro.
        Route::post('/trayectos/iniciar',    [\App\Modules\Addons\Talento\Controllers\TalentoTrayectosController::class, 'iniciar']);
        Route::post('/trayectos/terminar',   [\App\Modules\Addons\Talento\Controllers\TalentoTrayectosController::class, 'terminar']);
        Route::get('/trayectos/actual',      [\App\Modules\Addons\Talento\Controllers\TalentoTrayectosController::class, 'actual']);
        // 7-dic-2026 (jefe de planta externa): horas en órdenes y en traslados; la suya (hoy y la semana) y la de su gente.
        Route::get('/tiempos/mio',           [\App\Modules\Addons\Talento\Controllers\TalentoTrayectosController::class, 'mio']);
        Route::get('/tiempos/equipo',        [\App\Modules\Addons\Talento\Controllers\TalentoTrayectosController::class, 'productividad']);
        Route::get('/tiempos/puntos',        [\App\Modules\Addons\Talento\Controllers\TalentoTrayectosController::class, 'puntos']);
        // 28-nov-2026: la ubicación del día (desde «Iniciar mi día» hasta «Terminar mi día») y dónde va la gente.
        Route::post('/asistencia/ubicacion', [TalentoMobileUbicacionController::class, 'guardar'])->middleware('throttle:30,1');
        Route::get('/equipo/ubicaciones',    [TalentoMobileUbicacionController::class, 'equipo']);
        Route::get('/geocodificar',          [TalentoMobileApiController::class, 'geocodificar']);

        Route::get('/cambios',                         [TalentoMobileApiController::class, 'cambios']);
        // 3-nov-2026: lo que la app compara para avisar en el teléfono (los avisos los arma la app).
        Route::get('/avisos',                          [TalentoAvisosController::class, 'estado']);
        // 5-nov-2026: la pantalla de calendario de la app (solo lo de la persona en sesión).
        Route::get('/calendario',                      [TalentoMobileApiController::class, 'calendario']);
        Route::get('/ots/historial',                  [TalentoMobileApiController::class, 'otHistorial']);
        Route::get('/ots/semana',                     [TalentoMobileApiController::class, 'otSemana']);
        // App 1.35 (18-nov-2026): Órdenes = lo terminado que aún no se paga + historial por semana.
        Route::get('/ots/por-pagar',                  [TalentoMobileApiController::class, 'otPorPagar']);
        Route::get('/ots/semanas',                    [TalentoMobileApiController::class, 'otSemanas']);
        Route::get('/ots/hoy',                        [TalentoMobileApiController::class, 'otsHoy']);
        Route::get('/ots/{id}',                       [TalentoMobileApiController::class, 'otShow']);
        // 7-dic-2026 (jefe de planta externa): eliminar una orden abierta desde la app, con motivo (como la web, #1225).
        Route::delete('/ots/{id}',                    [TalentoMobileApiController::class, 'eliminarOrden'])->whereNumber('id');
        Route::get('/ots/{id}/tipos-evidencia',       [TalentoMobileApiController::class, 'tiposEvidencia']);
        Route::post('/ots/{id}/evidencia',            [TalentoMobileApiController::class, 'otEvidencia']);
        // 30-nov-2026: velocidad del cliente medida en su MikroTik mientras la app genera tráfico (bajada o subida).
        Route::post('/ots/{id}/velocidad',            [TalentoMobileApiController::class, 'medirVelocidad']);
        // 11-nov-2026 (#1347): quitar una foto que salió mal mientras la orden sigue abierta.
        Route::delete('/ots/{id}/evidencia/{mediaId}', [TalentoMobileApiController::class, 'eliminarEvidencia'])
            ->whereNumber(['id', 'mediaId']);
        // #1286: el técnico envía al supervisor las fotos de la corrección que le pidió.
        Route::post('/ots/{id}/correccion/enviar',    [TalentoMobileApiController::class, 'enviarCorreccion'])->whereNumber('id');
        // #1202: datos de la plantilla que el técnico captura al cerrar (campos y materiales usados).
        Route::put('/ots/{id}/datos-cierre',          [TalentoMobileApiController::class, 'guardarDatosCierre'])->whereNumber('id');
        // #3305: «Caja trabajada» desde la app (planta externa), con la misma regla que la web (#3255).
        Route::get('/ots/{id}/cajas',                 [TalentoMobileApiController::class, 'cajas'])->whereNumber('id');
        Route::put('/ots/{id}/caja',                  [TalentoMobileApiController::class, 'caja'])->whereNumber('id');
        // 3-dic-2026: editar la nota de la orden desde la app (quien la creó o su jefe, hasta que se valide).
        Route::put('/ots/{id}/nota-orden',            [TalentoMobileApiController::class, 'notaOrden'])->whereNumber('id');
        Route::post('/ots/{id}/iniciar',              [TalentoMobileApiController::class, 'iniciarOT']);
        Route::post('/ots/{id}/completar',            [TalentoMobileApiController::class, 'completarOT']);
        // 2-dic-2026 (jefe de planta externa): cambiar a quién está asignada una orden desde la app.
        Route::post('/ots/{id}/reasignar',            [TalentoMobileApiController::class, 'reasignarOT']);
        // 2-dic-2026: pausar y continuar el tiempo de una orden en curso (contra lo estimado).
        Route::post('/ots/{id}/pausar',               [TalentoMobileApiController::class, 'pausarOT']);
        Route::post('/ots/{id}/continuar',            [TalentoMobileApiController::class, 'continuarOT']);
        Route::post('/ots/{id}/incidencia',           [TalentoMobileApiController::class, 'reportarIncidencia']);
        Route::post('/ots/{id}/reprogramar',          [TalentoMobileApiController::class, 'reprogramarOT']);
        Route::put('/ots/{id}/nota',                  [TalentoMobileApiController::class, 'guardarNota']);
        // 13-nov-2026: revisión del supervisor en la app (las terminadas de su equipo: validar o devolver con nota).
        Route::get('/revision/ordenes',               [TalentoMobileRevisionController::class, 'index']);
        Route::get('/revision/ordenes/{id}',          [TalentoMobileRevisionController::class, 'show'])->whereNumber('id');
        Route::post('/revision/ordenes/{id}/validar', [TalentoMobileRevisionController::class, 'validar'])->whereNumber('id');
        Route::post('/revision/ordenes/{id}/devolver', [TalentoMobileRevisionController::class, 'devolver'])->whereNumber('id');
        // 19-nov-2026: pestaña «Mapa» — la red para ver, mis órdenes como pines y las carpetas de pines
        // que el técnico envía al encargado de planta externa.
        Route::get('/mapa/red',                       [TalentoMobileMapaController::class, 'red']);
        Route::get('/mapa/ordenes',                   [TalentoMobileMapaController::class, 'ordenes']);
        Route::get('/carpetas',                       [TalentoMobileMapaController::class, 'carpetas']);
        Route::get('/carpetas/categorias',            [TalentoMobileMapaController::class, 'categorias']);
        Route::get('/carpetas/archivadas',            [TalentoMobileMapaController::class, 'archivadas']);
        Route::post('/carpetas',                      [TalentoMobileMapaController::class, 'crear']);
        Route::post('/carpetas/{id}/pines',           [TalentoMobileMapaController::class, 'agregarPin'])->whereNumber('id');
        Route::delete('/carpetas/{id}/pines/{pinId}', [TalentoMobileMapaController::class, 'quitarPin'])->whereNumber(['id', 'pinId']);
        Route::post('/carpetas/{id}/enviar',          [TalentoMobileMapaController::class, 'enviar'])->whereNumber('id');
        // 27-nov-2026 (jefe de planta externa): cambiar el nombre y archivar (sin borrar) una carpeta.
        Route::patch('/carpetas/{id}',                [TalentoMobileMapaController::class, 'renombrar'])->whereNumber('id');
        Route::post('/carpetas/{id}/archivar',        [TalentoMobileMapaController::class, 'archivar'])->whereNumber('id');
        Route::post('/carpetas/{id}/desarchivar',     [TalentoMobileMapaController::class, 'desarchivar'])->whereNumber('id');
        // 3-dic-2026: marcar una carpeta como completada (sin borrar nada) y reabrirla.
        Route::post('/carpetas/{id}/completar',       [TalentoMobileMapaController::class, 'completar'])->whereNumber('id');
        Route::post('/carpetas/{id}/reabrir',         [TalentoMobileMapaController::class, 'reabrir'])->whereNumber('id');
        // 23-nov-2026 (#1313): la ruta que graba el teléfono durante el recorrido, por tandas.
        Route::post('/carpetas/{id}/puntos',          [TalentoMobileMapaController::class, 'puntos'])->whereNumber('id');
        // 26-nov-2026: la ruta que el jefe dibuja en la carpeta para su gente (se mide al guardar).
        Route::post('/carpetas/{id}/ruta',            [TalentoMobileMapaController::class, 'ruta'])->whereNumber('id');
        // 4-dic-2026: varias rutas por carpeta, cada una con su orden (app 1.55; la de arriba es la primera).
        Route::post('/carpetas/{id}/rutas',           [TalentoMobileMapaController::class, 'agregarRuta'])->whereNumber('id');
        Route::put('/carpetas/{id}/rutas/{rutaId}',   [TalentoMobileMapaController::class, 'cambiarRuta'])->whereNumber(['id', 'rutaId']);
        Route::delete('/carpetas/{id}/rutas/{rutaId}', [TalentoMobileMapaController::class, 'quitarRuta'])->whereNumber(['id', 'rutaId']);
        // 23-nov-2026 (#1314): el técnico aceptó el aviso de ubicación del recorrido.
        Route::post('/aviso-ubicacion',               [TalentoMobileMapaController::class, 'aceptarAviso']);
        // 20-nov-2026: el encargado revisa los pines desde la app; la orden sale del mismo store() de «Nueva orden».
        Route::get('/pines/por-revisar',              [TalentoMobilePinesController::class, 'porRevisar']);
        Route::get('/pines/catalogo-orden',           [TalentoMobilePinesController::class, 'catalogo']);
        Route::get('/pines/fotos/{fotoId}',           [TalentoMobilePinesController::class, 'foto'])->whereNumber('fotoId');
        Route::get('/pines/{hid}/para-orden',         [TalentoMobilePinesController::class, 'paraOrden'])->whereNumber('hid');
        Route::post('/pines/{hid}/descartar',         [TalentoMobilePinesController::class, 'descartar'])->whereNumber('hid');
        Route::post('/pines/{hid}/hecho',             [TalentoMobilePinesController::class, 'hecho'])->whereNumber('hid');
        Route::post('/pines/ordenes',                 [TalentoWorkOrderController::class, 'store'])->middleware('can:talento.recorridos.manage');
        // 21-nov-2026: prospectar desde la app (mismo alta que «Crear prospecto» del CRM).
        // (/prospectos ya es el ranking de la web: estas van en /mis-prospectos.)
        Route::get('/mis-prospectos',                 [TalentoMobileProspectosController::class, 'index']);
        Route::get('/mis-prospectos/colonias',        [TalentoMobileProspectosController::class, 'colonias']);
        Route::post('/mis-prospectos',                [TalentoMobileProspectosController::class, 'store']);

        Route::get('/compensacion/semana',    [TalentoMobileApiController::class, 'compensacionSemana']);

        // Resumen de solo lectura (referidos/comisiones) — item roadmap #28
        Route::get('/embajador/resumen',      [TalentoMobileApiController::class, 'embajadorResumen']);

        Route::post('/devices/token',         [TalentoMobileApiController::class, 'registerDeviceToken']);

        // ── Portal móvil (David, 30-sep-2026): "el contenido de Talento" completo
        // en la app — uno mismo o, si se pasa ?colaborador_id=, el equipo del
        // supervisor o staff (mismo criterio puedeVer() en TODOS los endpoints).
        Route::get('/portal/equipo',            [TalentoMobileEquipoController::class, 'miEquipo']);
        // 2026-10-21: Mi progreso (regla semanal) y penalizaciones del equipo para el supervisor.
        Route::get('/portal/progreso',          [TalentoMobileEquipoController::class, 'progreso']);
        Route::get('/portal/equipo/progreso',   [TalentoMobileEquipoController::class, 'equipoProgreso']);
        Route::get('/portal/equipo/penalizaciones', [TalentoMobileEquipoController::class, 'equipoPenalizaciones']);
        Route::post('/portal/equipo/penalizaciones/{id}/confirmar', [TalentoMobileEquipoController::class, 'equipoConfirmarPenalizacion'])->whereNumber('id');
        Route::get('/portal/informacion',       [TalentoMobileEquipoController::class, 'informacion']);
        Route::get('/portal/compensacion',      [TalentoMobileEquipoController::class, 'compensacion']);
        Route::get('/portal/liquidaciones',     [TalentoMobileEquipoController::class, 'liquidaciones']);
        // 30-oct-2026: la pantalla «Liquidaciones» de la web en la app (cuánto cobra cada quien,
        // Calcular, Ver, Cerrar y el comprobante), con los mismos permisos que la web.
        Route::get('/portal/liquidaciones/lista',           [TalentoMobileEquipoController::class, 'liquidacionesLista']);
        Route::get('/portal/liquidaciones/comprobante-url', [TalentoMobileEquipoController::class, 'liquidacionComprobanteUrl']);
        Route::post('/portal/liquidaciones/calcular',       [TalentoMobileEquipoController::class, 'liquidacionCalcular']);
        Route::get('/portal/liquidaciones/{id}',            [TalentoMobileEquipoController::class, 'liquidacionDetalle'])->whereNumber('id');
        Route::post('/portal/liquidaciones/{id}/cerrar',    [TalentoMobileEquipoController::class, 'liquidacionCerrar'])->whereNumber('id');
        Route::get('/portal/asistencia',        [TalentoMobileEquipoController::class, 'asistencia']);
        Route::get('/portal/cajas',             [TalentoMobileEquipoController::class, 'cajas']);
        Route::get('/portal/rutas',             [TalentoMobileEquipoController::class, 'rutas']);
        Route::get('/portal/proyectos',         [TalentoMobileEquipoController::class, 'proyectos']);
        Route::get('/portal/calidad',           [TalentoMobileEquipoController::class, 'calidad']);
        Route::get('/portal/penalizaciones',    [TalentoMobileEquipoController::class, 'penalizaciones']);
        Route::post('/portal/penalizaciones/{id}/apelar', [TalentoMobileEquipoController::class, 'apelarPenalizacion']);
        Route::get('/portal/credenciales',      [TalentoMobileEquipoController::class, 'credenciales']);
        Route::get('/portal/documentos',        [TalentoMobileEquipoController::class, 'documentos']);
        Route::get('/portal/academia',          [TalentoMobileEquipoController::class, 'academia']);
        Route::get('/portal/roles-multiples',   [TalentoMobileEquipoController::class, 'rolesMultiples']);
        Route::get('/portal/custodia',          [TalentoMobileEquipoController::class, 'custodia']);
        Route::get('/portal/dispositivos',      [TalentoMobileEquipoController::class, 'dispositivos']);

        // David (1-oct): firmar documentos + tomar cursos/examenes desde la app.
        Route::get('/portal/documentos/detalle',                 [TalentoMobileEquipoController::class, 'documentoDetalle']);
        Route::post('/portal/documentos/{docId}/firma',          [TalentoMobileEquipoController::class, 'documentoFirmar']);
        Route::get('/portal/documentos/{docId}/firma',           [TalentoMobileEquipoController::class, 'documentoFirmaImagen']);
        Route::post('/portal/documentos/{docId}/completar',      [TalentoMobileEquipoController::class, 'documentoCompletar']);
        Route::get('/portal/cursos/{cursoId}',                   [TalentoMobileEquipoController::class, 'cursoDetalle']);
        Route::get('/portal/examenes/{examId}',                  [TalentoMobileEquipoController::class, 'examenTomar']);
        Route::post('/portal/examenes/{examId}/enviar',          [TalentoMobileEquipoController::class, 'examenEnviar']);
        Route::get('/portal/examenes/{examId}/intentos',         [TalentoMobileEquipoController::class, 'examenIntentos']);

        // David (2-oct): mediciones de cajas + inspecciones de calidad + reportar avance de proyectos.
        Route::post('/portal/cajas',                              [TalentoMobileEquipoController::class, 'cajaRegistrar']);
        Route::post('/portal/inspecciones',                       [TalentoMobileEquipoController::class, 'inspeccionRegistrar']);
        Route::post('/portal/inspecciones/{id}/ia',               [TalentoMobileEquipoController::class, 'inspeccionAnalizarIa']);
        Route::get('/portal/proyectos-catalogo',                  [TalentoMobileEquipoController::class, 'proyectosCatalogo']);
        Route::get('/portal/proyectos-catalogo/{id}',             [TalentoMobileEquipoController::class, 'proyectoDetalle']);
        Route::post('/portal/proyectos-catalogo/{projectId}/actividades/{actId}/reportes', [TalentoMobileEquipoController::class, 'proyectoReportar']);

        // David (2-oct): detalle de ruta, vincular dispositivo propio, credencial y QR de descarga.
        Route::get('/portal/rutas/{id}',               [TalentoMobileEquipoController::class, 'rutaDetalle']);
        Route::post('/portal/dispositivos/vincular',   [TalentoMobileEquipoController::class, 'dispositivoVincular']);
        Route::get('/portal/credencial-pdf-url',       [TalentoMobileEquipoController::class, 'credencialPdfUrl']);
        Route::get('/portal/credencial-plantilla',    [TalentoMobileEquipoController::class, 'credencialPlantilla']);
        Route::get('/app/download-qr',                 [TalentoMobileEquipoController::class, 'downloadQr']);
    });

// ══════════════════════════════════════════════════════════════════════════════
// Portal de Colaborador — endpoints self-scoped (sus pantallas viven en la ficha de Talento).
// Sesión Medussa (guard web) + permiso portal.colaborador (base de colaborador). Reutiliza la
// misma capa de servicios que /talento/api. Fuera del grupo check_route_permission
// a propósito: usa `can:` directo.
// ══════════════════════════════════════════════════════════════════════════════

// El shell PWA se retiró (2026-10-23): todo está en la ficha de Talento. Queda el service worker
// de baja para quien instaló el Portal en el celular (público: lo pide el navegador sin sesión).
Route::get('/talento/portal/sw.js', [PortalTecnicoController::class, 'serviceWorker'])->middleware('web');

// Endpoints de las pestañas «Mi día», «Mi dinero», «Mis prospectos» y «Mi equipo» de la ficha.
Route::middleware(['web', 'auth', 'can:portal.colaborador'])
    ->prefix('talento/portal')
    ->group(function () {
        // Antes el shell; ahora lleva a «Mi día» de la propia ficha.
        Route::get('/', [PortalTecnicoController::class, 'index']);

        // Mi día — asistencia (delegan en AttendanceService).
        Route::get('/asistencia/hoy',      [PortalTecnicoController::class, 'asistenciaHoy']);
        Route::post('/asistencia/checkin', [PortalTecnicoController::class, 'checkin'])->name('talento.portal.asistencia.checkin');
        Route::post('/asistencia/checkout',[PortalTecnicoController::class, 'checkout'])->name('talento.portal.asistencia.checkout');
        // Sin ubicación del navegador: se escribe dónde está (misma búsqueda que la app).
        Route::get('/geocodificar',        [TalentoMobileApiController::class, 'geocodificar']);

        // Mi día — OTs del día (delega en OrdenTrabajoUnifiedService::summaryForHoy).
        Route::get('/ots/hoy', [PortalTecnicoController::class, 'otsHoy']);

        // Mis tareas (UNI-T N3.1, SOLO LECTURA, self-scoped). 404 con el interruptor apagado.
        Route::get('/mis-tareas', [PortalTecnicoController::class, 'misTareas']);

        // Mis tickets (UNI-T N3.2, SOLO LECTURA, self-scoped). 404 con el interruptor apagado.
        Route::get('/mis-tickets', [PortalTecnicoController::class, 'misTickets']);

        // Acuses reabiertos pendientes de re-firma (SOLO LECTURA, self-scoped). Item #9990818
        // (q3 de #9990806): badge/notificación in-app, reusa AcuseReopeningService.
        Route::get('/reaperturas', [PortalTecnicoController::class, 'reaperturasPendientes']);

        // "Mi dinero" (Bloque 2) — wrappers GET self-scoped, SOLO LECTURA. ?period_start=YYYY-MM-DD
        Route::get('/dinero/cuenta',    [PortalTecnicoController::class, 'dineroCuenta']);
        Route::get('/dinero/desglose',  [PortalTecnicoController::class, 'dineroDesglose']);
        Route::get('/dinero/fondo',     [PortalTecnicoController::class, 'dineroFondo']);
        Route::get('/dinero/prestamos', [PortalTecnicoController::class, 'dineroPrestamos']);

        // Mi material — custodia de equipos (SOLO LECTURA, self-scoped por Actor). Reusa InventoryService.
        Route::get('/material',         [PortalTecnicoController::class, 'material']);

        // Mis prospectos — prospectos CRM del vendedor (SOLO LECTURA, self-scoped por Actor). Reusa CRM/Vendedores.
        Route::get('/prospectos',       [PortalTecnicoController::class, 'prospectos']);

        // Mi calidad — garantías/producción del propio técnico (SOLO LECTURA, self-scoped
        // por Actor). Groundwork "vista por rol" (llamada Irving, 2026-10-08); reusa
        // DashboardService::tecnicoPreview(), sin cálculo nuevo.
        Route::get('/mi-calidad',       [PortalTecnicoController::class, 'miCalidad']);
        Route::get('/mi-progreso-mostrador', [PortalTecnicoController::class, 'miProgresoMostrador']);
        Route::get('/mi-equipo-progreso', [PortalTecnicoController::class, 'miEquipoProgreso']);
        Route::get('/equipo/penalizaciones', [PortalTecnicoController::class, 'equipoPenalizaciones']);
        Route::post('/equipo/penalizaciones/{id}/confirmar', [PortalTecnicoController::class, 'equipoConfirmarPenalizacion'])->where('id', '[0-9]+');

        // Mis documentos (expediente) — self-scoped por Actor. Item #9990813.
        Route::middleware('can:talento.documentos.ver-propios')->group(function () {
            Route::get('/documentos',             [PortalTecnicoController::class, 'documentos']);
            Route::get('/documentos/{docId}',     [PortalTecnicoController::class, 'documentoDetalle'])->whereNumber('docId');
            Route::get('/documentos/{docId}/pdf', [PortalTecnicoController::class, 'documentoPdf'])->whereNumber('docId');
        });
        Route::post('/documentos/{docId}/firma', [PortalTecnicoController::class, 'firmarDocumento'])
            ->whereNumber('docId')
            ->middleware('can:talento.documentos.firmar-propios');

        // Detalle de OT (por origen/id). {origen} = work_order|task.
        Route::get('/ot/{origen}/{id}', [PortalTecnicoController::class, 'otDetalle'])
            ->whereIn('origen', ['work_order', 'task'])->whereNumber('id');

        // Iniciar / Completar (gate de evidencia + dBm en el servicio).
        Route::post('/ot/{origen}/{id}/iniciar',   [PortalTecnicoController::class, 'iniciarOt'])
            ->whereIn('origen', ['work_order', 'task'])->whereNumber('id');
        Route::post('/ot/{origen}/{id}/completar', [PortalTecnicoController::class, 'completarOt'])
            ->whereIn('origen', ['work_order', 'task'])->whereNumber('id');
        // #1202: datos de la plantilla que se capturan al cerrar (campos y materiales usados).
        Route::put('/ot/{origen}/{id}/datos-cierre', [PortalTecnicoController::class, 'guardarDatosCierre'])
            ->whereIn('origen', ['task'])->whereNumber('id');
        // Reprogramar una orden propia con motivo (item #1158): lo atrasado no se queda atrás.
        Route::post('/ot/task/{id}/reprogramar', [PortalTecnicoController::class, 'reprogramarOt'])->whereNumber('id');

        // Evidencia anti-fraude (cámara viva; watermark quemado por el servidor).
        Route::post('/ot/{origen}/{id}/evidencia', [PortalTecnicoController::class, 'subirEvidenciaOt'])
            ->whereIn('origen', ['work_order', 'task'])->whereNumber('id');

        // Firma (técnico/cliente) por tarea_id/work_order_id.
        Route::post('/ot/{origen}/{id}/firma', [PortalTecnicoController::class, 'guardarFirma'])
            ->whereIn('origen', ['work_order', 'task'])->whereNumber('id');

        // Aceptar + handoff a activaciones (E2: registra artefacto, NO activa).
        Route::post('/ot/{origen}/{id}/aceptar', [PortalTecnicoController::class, 'aceptarOt'])
            ->whereIn('origen', ['work_order', 'task'])->whereNumber('id');
    });

// David (2-oct-2026): credencial/gafete del colaborador para la app movil.
// Ruta PUBLICA fuera del grupo web+auth+sesion -- el telefono la abre con su
// navegador normal (Linking.openURL), sin cookie de sesion ni Bearer token,
// asi que se protege SOLO con el middleware `signed` de Laravel: el link se
// genera ya autorizado desde el endpoint Sanctum (ver
// TalentoMobileEquipoController::credencialPdfUrl) y expira en 10 minutos.
// 29-oct-2026: bajo /talento/api/ para que abra también desde fuera de la oficina (nginx ya
// deja pasar esa ruta sin su contraseña; aquí la protección sigue siendo la firma).
Route::get('/talento/api/colaborador/{id}/credencial-firmada', [TalentoColaboradorController::class, 'pdfFirmado'])
    ->middleware('signed')
    ->whereNumber('id')
    ->name('talento.colaborador.pdf.firmado');
// 30-oct-2026: el comprobante de pago abierto desde la app, con la misma protección (firma, 10 minutos).
Route::get('/talento/api/comprobante-pago-firmado', [TalentoLiquidacionController::class, 'comprobanteFirmado'])
    ->middleware('signed')
    ->name('talento.liquidacion.comprobante.firmado');
// 29-oct-2026: la foto de "Mi credencial" en la app, con la misma protección (firma, 1 hora).
Route::get('/talento/api/colaborador/{id}/foto-firmada', [TalentoColaboradorController::class, 'fotoFirmada'])
    ->middleware('signed')
    ->whereNumber('id')
    ->name('talento.colaborador.foto.firmada');
// 30-oct-2026: las imágenes de referencia de los cursos en la app, con la misma protección (firma, 1 hora).
Route::get('/talento/api/curso-imagen-firmada/{tipo}/{id}', [TalentoMobileEquipoController::class, 'cursoImagenFirmada'])
    ->middleware('signed')
    ->whereIn('tipo', ['estandar', 'penalizacion'])
    ->whereNumber('id')
    ->name('talento.curso.imagen.firmada');
// 11-nov-2026 (#1327): la foto de evidencia en el detalle de la orden de la app, con la misma
// protección (firma, 1 hora). El enlace solo lo arma el detalle de una orden asignada al técnico.
Route::get('/talento/api/evidencia-foto-firmada/{id}', [TalentoMobileApiController::class, 'evidenciaFotoFirmada'])
    ->middleware('signed')
    ->whereNumber('id')
    ->name('talento.evidencia.foto.firmada');

// Item #1285: documentación de la orden en su detalle (Talento › Órdenes de trabajo › Ver):
// evidencias obligatorias, fotos, dBm, nota, incidencias y cronología. Misma regla de acceso que el
// detalle; las fotos además exigen talento.media.view.
Route::middleware(['web', 'auth', 'check_route_permission'])
    ->get('/talento/api/ordenes/{id}/documentacion', [\App\Modules\Addons\Talento\Controllers\TalentoOrdenDocumentacionController::class, 'index']);

// Item #1200 Fase C: «Plantillas de orden» (tipos y plantillas de planta externa). Grupo propio para
// no mezclarse con las rutas de órdenes; todas exigen talento.work_order_templates.manage (aquí, en
// config/route_permission.php y en el constructor del controlador).
$plantillasOrden = \App\Modules\Addons\Talento\Controllers\TalentoWorkOrderTemplateAdminController::class;
Route::middleware(['web', 'auth', 'check_route_permission'])
    ->get('/talento/plantillas-orden', [$plantillasOrden, 'index']);
Route::middleware(['web', 'auth', 'check_route_permission'])
    ->prefix('talento/api/plantillas-orden')
    ->group(function () use ($plantillasOrden) {
        Route::get('/catalogos',                  [$plantillasOrden, 'catalogos']);
        Route::get('/tipos',                      [$plantillasOrden, 'tipos']);
        Route::post('/tipos',                     [$plantillasOrden, 'guardarTipo']);
        Route::put('/tipos/{id}',                 [$plantillasOrden, 'guardarTipo'])->whereNumber('id');
        Route::patch('/tipos/{id}/activo',        [$plantillasOrden, 'activarTipo'])->whereNumber('id');
        Route::get('/tipos/{id}/plantillas',      [$plantillasOrden, 'plantillas'])->whereNumber('id');
        Route::post('/plantillas',                [$plantillasOrden, 'guardarPlantilla']);
        Route::post('/vista-previa',              [$plantillasOrden, 'vistaPrevia']);
        Route::get('/plantillas/{id}',            [$plantillasOrden, 'plantilla'])->whereNumber('id');
        Route::put('/plantillas/{id}',            [$plantillasOrden, 'guardarPlantilla'])->whereNumber('id');
        Route::patch('/plantillas/{id}/activo',   [$plantillasOrden, 'activarPlantilla'])->whereNumber('id');
        Route::post('/plantillas/{id}/duplicar',  [$plantillasOrden, 'duplicarPlantilla'])->whereNumber('id');
        Route::post('/plantillas/{id}/mover',     [$plantillasOrden, 'moverPlantilla'])->whereNumber('id');
        Route::get('/plantillas/{id}/exportar',   [$plantillasOrden, 'exportar'])->whereNumber('id');
        Route::post('/importar',                  [$plantillasOrden, 'importar']);
    });

// Item #1200 Fase E2: «Equipos» (equipos fijos de planta externa y supervisor del área). Todas exigen
// talento.teams.manage (aquí, en config/route_permission.php y en el constructor del controlador).
$equiposArea = \App\Modules\Addons\Talento\Controllers\TalentoEquiposController::class;
Route::middleware(['web', 'auth', 'check_route_permission'])
    ->get('/talento/equipos', [$equiposArea, 'index']);
Route::middleware(['web', 'auth', 'check_route_permission'])
    ->prefix('talento/api')
    ->group(function () use ($equiposArea) {
        Route::get('/equipos',                                     [$equiposArea, 'estado']);
        Route::post('/equipos',                                    [$equiposArea, 'crear']);
        Route::put('/equipos/{id}',                                [$equiposArea, 'renombrar'])->whereNumber('id');
        Route::patch('/equipos/{id}/desactivar',                   [$equiposArea, 'desactivar'])->whereNumber('id');
        Route::post('/equipos/{id}/integrantes',                   [$equiposArea, 'agregar'])->whereNumber('id');
        Route::delete('/equipos/{id}/integrantes/{colaboradorId}', [$equiposArea, 'quitar'])->whereNumber('id')->whereNumber('colaboradorId');
        Route::put('/areas/{id}/supervisor',                       [$equiposArea, 'supervisor'])->whereNumber('id');
    });

// Item #1200 Fase E3: equipos y personas del área para asignar una orden (bloque «Asignación»).
// Exige talento.work_orders.assign_team (aquí, en config/route_permission.php y en el controlador).
Route::middleware(['web', 'auth', 'check_route_permission'])
    ->get('/talento/api/equipos-asignables', [\App\Modules\Addons\Talento\Controllers\TalentoOrdenEquiposController::class, 'index']);
