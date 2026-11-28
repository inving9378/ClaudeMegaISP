<?php

use App\Modules\Core\Clientes\Controllers\ClientBillingPauseController;
use App\Modules\Core\Clientes\Controllers\ClientFiscalDataController;
use App\Modules\Core\Clientes\Controllers\ClientBillingConfigurationController;
use App\Modules\Core\Clientes\Controllers\ClientBillingRemindersConfigurationController;
use App\Modules\Core\Clientes\Controllers\ClientBundleServiceController;
use App\Modules\Core\Clientes\Controllers\ClientController;
use App\Modules\Core\Clientes\Controllers\ClientCustomServiceController;
use App\Modules\Core\Clientes\Controllers\ClientInformationController;
use App\Modules\Core\Clientes\Controllers\ClientInternetServiceController;
use App\Modules\Core\Clientes\Controllers\ClientInvoiceController;
use App\Modules\Core\Clientes\Controllers\ClientPaymentController;
use App\Modules\Core\Clientes\Controllers\ClientPingController;
use App\Modules\Core\Clientes\Controllers\ClientServiceController;
use App\Modules\Core\Clientes\Controllers\ClientStatisticsController;
use App\Modules\Core\Clientes\Controllers\ClientPlanPromotionController;
use App\Modules\Core\Clientes\Controllers\ClientTransactionController;
use App\Modules\Core\Clientes\Controllers\ClientVozServiceController;
use App\Modules\Core\Clientes\Controllers\DashboardController;
use App\Modules\Core\Clientes\Controllers\DedicadoMonitoreoController;
use App\Modules\Core\Clientes\Controllers\DocumentClientController;
use App\Modules\Core\Clientes\Controllers\ServicioDatosRedController;
use Illuminate\Support\Facades\Route;

/*
 * Rutas del módulo Core/Clientes (core-clientes).
 *
 * Origen previo en routes/web.php (líneas 527-671):
 *   Route::group(['middleware' => ['auth']], function () {
 *     Route::group(['middleware' => ['check_route_permission']], function () {
 *       Route::group(['namespace' => 'Module'], function () {
 *         Route::group(['prefix' => 'cliente', 'namespace' => 'Client'], function () { ... });
 *       });
 *     });
 *   });
 *
 * Se preserva la combinación de middleware (`web` se agrega porque
 * loadRoutesFrom no aplica el grupo `web` automáticamente — mismo patrón
 * que CRM/IA/MegaFamilia).
 */

Route::middleware(['web', 'auth', 'check_route_permission'])
    ->prefix('cliente')
    ->group(function () {

        // Dashboard
        Route::get('/', [DashboardController::class, 'index']);

        // Cliente principal
        Route::get('/success/{id}', [ClientController::class, 'success']);
        Route::post('/debit/{id}', [ClientController::class, 'getClientDebit']);
        Route::get('/listar', [ClientController::class, 'index'])->name('cliente');
        Route::get('/actives', [ClientController::class, 'getActiveClients']);
        Route::get('/get-client-filtered-by-bundle-service/{id}', [ClientController::class, 'getClientFilteredByBundleService']);
        Route::get('/get-client-filtered-by-internet-service/{id}', [ClientController::class, 'getClientFilteredByInternetService']);
        Route::get('/get-client-filtered-by-custom-service/{id}', [ClientController::class, 'getClientFilteredByCustomService']);
        Route::get('/get-client-filtered-by-voz-service/{id}', [ClientController::class, 'getClientFilteredByVozService']);
        Route::get('/crear', [ClientController::class, 'create']);
        Route::post('/add', [ClientController::class, 'store']);
        Route::get('/editar/{id}', [ClientController::class, 'edit']);
        Route::post('/update/{id}', [ClientInformationController::class, 'update']);
        // FR-07 (#541): contrato del cliente y su autorrenovación
        Route::get('/contrato/{id}', [\App\Modules\Core\Clientes\Controllers\ClientContratoController::class, 'show']);
        Route::post('/contrato/{id}/autorrenovacion', [\App\Modules\Core\Clientes\Controllers\ClientContratoController::class, 'autorrenovacion']);
        // FR-04 (#538): historial de cambios de estado y de contrato (solo lectura)
        Route::get('/historial-cambios/{id}', [\App\Modules\Core\Clientes\Controllers\ClientHistorialCambiosController::class, 'index']);
        Route::post('/edit_id', [ClientInformationController::class, 'editId']);
        Route::get('/payment_today', [ClientController::class, 'getClientToPaymentToDay']);
        Route::get('/suspend_today', [ClientController::class, 'getClientToSuspendToDay']);
        Route::post('/edit_court_date', [ClientController::class, 'editCourtDate']);
        Route::post('/force_delete', [ClientController::class, 'forceDelete']);
        Route::post('/edit_date_payment', [ClientController::class, 'editDatePayment']);
        Route::post('/edit_balance', [ClientController::class, 'editBalance']);
        Route::post('/payment_instalation_cost/services', [ClientController::class, 'paymentInstalationCostServices']);
        Route::post('/payment_activation_cost', [ClientController::class, 'paymentActivationCost']);

        Route::post('/{clientId}/get-client-main-information-id-and-client-additional-information-id', [ClientController::class, 'getClientMainInformationIdAndClientAdditionalInformationId']);
        Route::post('/get-is-promise-payment/{id}', [ClientController::class, 'getIsPromisePayment']);
        Route::post('/get-client-id-by-client-main-information-id/{id}', [ClientController::class, 'geClientIdByClientMainInformationId']);
        Route::post('/get-promotions/{id}', [ClientController::class, 'getPromotionsByClient']);
        Route::post('/get-period-by-amount/{id}', [ClientController::class, 'getPaymentPeriodByAmount']);

        // Documentos del cliente
        Route::prefix('document')->group(function () {
            Route::post('/add/{idClient}', [DocumentClientController::class, 'store']);
            Route::post('/update/{idClient}', [DocumentClientController::class, 'update']);
            Route::post('/table', [DocumentClientController::class, 'table']);
            Route::post('/destroy/{id}', [DocumentClientController::class, 'destroy']);
            Route::post('/generate_contract/{id}', [DocumentClientController::class, 'generateContract']);
            Route::get('/contrato/{documentId}', [DocumentClientController::class, 'servirContrato']);
            Route::get('/vista-previa/{idClient}/{template}', [DocumentClientController::class, 'servirVistaPrevia']);
            Route::get('/load_content_template', [DocumentClientController::class, 'loadContentTemplate']);
            Route::post('/show_content_template', [DocumentClientController::class, 'showContentTemplate']);
        });

        // Información del cliente
        Route::post('/get-client-with-balance/{id}', [ClientInformationController::class, 'getClientWithBalance']);
        Route::post('/get-tickets-open/{id}', [ClientInformationController::class, 'getClientTicketsOpen']);
        Route::post('/get-client-status/{id}', [ClientInformationController::class, 'getClientStatus']);
        Route::post('/get-data-client-to-select-component/{id}', [ClientInformationController::class, 'getDataClientToSelectComponent']);

        Route::post('/destroy/{id}', [ClientController::class, 'destroy']);
        Route::post('/table', [ClientController::class, 'table']);

        Route::post('/has-service/{id}', [ClientServiceController::class, 'hasService']);
        Route::post('/can-add-service/{id}', [ClientServiceController::class, 'canAddService']);

        // Servicios bundle
        Route::prefix('clientbundleservice')->group(function () {
            Route::post('/bundle/{id}', [ClientBundleServiceController::class, 'getPlansById']);
            Route::post('/bundle/edit/{id}', [ClientBundleServiceController::class, 'getEditedServiceBundleById']);
            Route::post('/table', [ClientBundleServiceController::class, 'table']);
            Route::post('/update/{id}', [ClientBundleServiceController::class, 'update']);
            Route::post('/crear/{id}', [ClientBundleServiceController::class, 'store']);
            Route::post('/destroy/{id}', [ClientBundleServiceController::class, 'destroy']);
            Route::post('/bundle/change-bundle/{id}', [ClientBundleServiceController::class, 'changeBundle']);
            Route::post('/bundle/get-equals/{id}', [ClientBundleServiceController::class, 'getEqualsPlansById']);
            Route::post('/bundle/get-plans-to-change/{id}', [ClientBundleServiceController::class, 'getPlansToChangeById']);
        });

        // #1931 buscador de cajas en Red con puertos libres (alta de servicio)
        Route::get('nomenclatura-cajas/buscar', [\App\Modules\Core\Clientes\Controllers\NomenclaturaCajaBuscadorController::class, 'buscar']);
        // #1933 caja ligada a la nomenclatura del cliente (enlace en la ficha)
        Route::get('nomenclatura-cajas/de-cliente/{id}', [\App\Modules\Core\Clientes\Controllers\NomenclaturaCajaBuscadorController::class, 'deCliente'])->whereNumber('id');
        // Servicios internet
        Route::prefix('clientinternetservice')->group(function () {
            Route::post('/table', [ClientInternetServiceController::class, 'table']);
            Route::get('/macs/{id}', [ClientInternetServiceController::class, 'macs']);
            Route::post('/update/{id}', [ClientInternetServiceController::class, 'update']);
            Route::post('/crear/{id}', [ClientInternetServiceController::class, 'store']);
            Route::post('/destroy/{id}', [ClientInternetServiceController::class, 'destroy']);
            Route::post('/change-internet/{id}', [ClientInternetServiceController::class, 'changeInternet']);
            Route::post('/refresh-ip/{id}', [ClientInternetServiceController::class, 'refreshIp']);
        });

        // Servicios voz
        Route::prefix('clientvozservice')->group(function () {
            Route::post('/table', [ClientVozServiceController::class, 'table']);
            Route::post('/update/{id}', [ClientVozServiceController::class, 'update']);
            Route::post('/crear/{id}', [ClientVozServiceController::class, 'store']);
            Route::post('/destroy/{id}', [ClientVozServiceController::class, 'destroy']);
            Route::post('/change-voz/{id}', [ClientVozServiceController::class, 'changeVoz']);
        });

        // Servicios custom
        Route::prefix('clientcustomservice')->group(function () {
            Route::post('/table', [ClientCustomServiceController::class, 'table']);
            Route::post('/update/{id}', [ClientCustomServiceController::class, 'update']);
            Route::post('/crear/{id}', [ClientCustomServiceController::class, 'store']);
            Route::post('/destroy/{id}', [ClientCustomServiceController::class, 'destroy']);
            Route::post('/change-custom/{id}', [ClientCustomServiceController::class, 'changeCustom']);
        });

        // Alias legacy — preserva la ruta que existía duplicada en routes/web.php:614
        Route::post('/clientbundleservice/table', [ClientBundleServiceController::class, 'table']);

        // Billing
        Route::prefix('billing')->group(function () {
            Route::post('/update-billing-configuration/{id}', [ClientBillingConfigurationController::class, 'update']);
            // #1361 (promo 3x6): meses sin cobro que le quedan al cliente (ver / capturar con permiso propio).
            Route::get('/vista-previa-dia-cobro/{id}', [ClientBillingConfigurationController::class, 'vistaPreviaDiaCobro']);
            Route::get('/promo-sin-cobro/{id}', [ClientBillingConfigurationController::class, 'promoSinCobro']);
            Route::post('/promo-sin-cobro/{id}/guardar', [ClientBillingConfigurationController::class, 'guardarPromoSinCobro']);
            Route::post('/client-debit-rectification-agreement/{id}', [ClientBillingConfigurationController::class, 'getClientDebitRectificationAgreement']);

            // FR-01 (#535): «Dirección de facturación» se unificó en «Datos de facturación» (datos-fiscales).
            Route::post('/update-reminders-configuration/{id}', [ClientBillingRemindersConfigurationController::class, 'update']);
            Route::post('/get-reminder-payment-amount/{id}', [ClientBillingRemindersConfigurationController::class, 'getReminderPaymentAmount']);
            Route::post('/get-billing-information-block/{id}', [ClientBillingConfigurationController::class, 'getBillingInformationBlock']);
            Route::post('/get-payment-method/{id}', [ClientBillingConfigurationController::class, 'getPaymentMethod']);
            Route::post('/get-type-of-billing-by-client-id/{id}', [ClientBillingConfigurationController::class, 'getTypeOfBillingByClientId']);

            // Datos de facturación (fuente única, CFDI 4.0)
            Route::get('/datos-fiscales/{clientId}', [ClientFiscalDataController::class, 'show']);
            Route::post('/datos-fiscales/{clientId}', [ClientFiscalDataController::class, 'upsert']);
            Route::get('/datos-fiscales/{clientId}/constancia', [ClientFiscalDataController::class, 'downloadConstancia']);
            Route::get('/datos-fiscales/{clientId}/historial', [ClientFiscalDataController::class, 'historial']);
            Route::post('/datos-fiscales/{clientId}/timbrar', [ClientFiscalDataController::class, 'timbrar']);

            // Estados de cuenta generados (FR-02 #536): solo lectura
            Route::get('/estados-cuenta/{clientId}', [\App\Modules\Core\Clientes\Controllers\ClientEstadoCuentaController::class, 'index']);
            Route::get('/estados-cuenta/{clientId}/{id}/pdf', [\App\Modules\Core\Clientes\Controllers\ClientEstadoCuentaController::class, 'pdf']);

            // Pausa de facturación programada
            Route::prefix('pause')->group(function () {
                Route::get('/estado/{id}', [ClientBillingPauseController::class, 'estado']);
                Route::post('/crear/{id}', [ClientBillingPauseController::class, 'crear']);
                Route::post('/cancelar/{id}/{pausaId}', [ClientBillingPauseController::class, 'cancelar']);
                Route::post('/reanudar/{id}/{pausaId}', [ClientBillingPauseController::class, 'reanudar']);
            });

            // Pagos
            Route::prefix('payment')->group(function () {
                Route::get('/tecnicos', [ClientPaymentController::class, 'tecnicos']);
                Route::post('/crear/{id}', [ClientPaymentController::class, 'store']);
                Route::post('/update/{id}', [ClientPaymentController::class, 'update']);
                Route::post('/destroy/{id}', [ClientPaymentController::class, 'destroy']);
                Route::post('/table', [ClientPaymentController::class, 'table']);
                Route::get('/pdf/{id}', [ClientPaymentController::class, 'getPrintPdf']);
                // #580: ticket de caja (TKT-) para imprimir y reenviar a mano; ya no se encola.
                Route::get('/ticket/{id}', [\App\Modules\Core\Clientes\Controllers\TicketCajaController::class, 'ver'])->whereNumber('id');
                Route::get('/ticket/{id}/pdf', [\App\Modules\Core\Clientes\Controllers\TicketCajaController::class, 'pdf'])->whereNumber('id');
                Route::post('/ticket/{id}/enviar', [\App\Modules\Core\Clientes\Controllers\TicketCajaController::class, 'enviar'])->whereNumber('id');
                Route::post('/get-totals/{id}', [ClientPaymentController::class, 'getTotals']);
                Route::post('/get-cost-all-service-active/{id}', [ClientPaymentController::class, 'getCostAllServiceActive']);
                Route::post('/get-active-service-expiration/{id}', [ClientPaymentController::class, 'getActiveServiceExpiration']);
                Route::post('/get-cost-all-service/{id}', [ClientPaymentController::class, 'getCostAllService']);
            });

            // Transacciones
            Route::prefix('transaction')->group(function () {
                Route::post('/crear/{id}', [ClientTransactionController::class, 'store']);
                Route::post('/update/{id}', [ClientTransactionController::class, 'update']);
                Route::post('/get-totals/{id}', [ClientTransactionController::class, 'getTotals']);
                Route::post('/destroy/{id}', [ClientTransactionController::class, 'destroy']);
                Route::post('/table', [ClientTransactionController::class, 'table']);
            });

            // Facturas
            Route::prefix('invoice')->group(function () {
                Route::post('/crear/{id}', [ClientInvoiceController::class, 'store']);
                Route::post('/destroy/{id}', [ClientInvoiceController::class, 'destroy']);
                Route::post('/table', [ClientInvoiceController::class, 'table']);
                Route::get('/pdf/{id}', [ClientInvoiceController::class, 'getPrintPdf']);
                Route::get('/create-new-client-invoice/{id}', [ClientInvoiceController::class, 'createManualClientInvoice']);
            });
        });

        // Estadísticas + ping monitoring
        Route::prefix('statistics')->group(function () {
            Route::get('/get-active-connections/{id}', [ClientStatisticsController::class, 'getActiveConnections']);
            Route::get('/get-consumption-summary/{id}', [ClientStatisticsController::class, 'getConsumptionSummary']);
            Route::get('/get-daily-usage/{id}', [ClientStatisticsController::class, 'getDailyUsage']);
            Route::get('/get-fup-stats/{id}', [ClientStatisticsController::class, 'getFupStatistics']);
            Route::get('/get-history/{id}', [ClientStatisticsController::class, 'getConnectionHistory']);
            // Ping monitoring (clientes dedicados)
            Route::get('/get-ping-status/{id}',  [ClientPingController::class, 'getPingStatus']);
            Route::get('/get-ping-history/{id}', [ClientPingController::class, 'getPingHistory']);
            Route::get('/get-ping-daily/{id}',   [ClientPingController::class, 'getPingDailySummary']);
            Route::get('/get-ping-monthly-report/{id}', [ClientPingController::class, 'getPingMonthlyReport']);
            // Item #988: dedicados con «Datos de red» (tablas nuevas, no ping_statistics).
            Route::get('/dedicado/{id}', [DedicadoMonitoreoController::class, 'resumen'])->whereNumber('id');
            Route::get('/dedicado/servicio/{servicioId}/estado', [DedicadoMonitoreoController::class, 'estado'])->whereNumber('servicioId');
            Route::get('/dedicado/servicio/{servicioId}/historico', [DedicadoMonitoreoController::class, 'historico'])->whereNumber('servicioId');
        });

        // Item #988: «Datos de red» de un servicio de internet dedicado (tablas propias: guardar
        // aquí nunca guarda el servicio, que dispara trabajos al router).
        Route::get('/servicio-internet/{servicioId}/datos-red', [ServicioDatosRedController::class, 'show'])->whereNumber('servicioId');
        Route::post('/servicio-internet/{servicioId}/datos-red', [ServicioDatosRedController::class, 'guardar'])->whereNumber('servicioId');
        Route::post('/servicio-internet/{servicioId}/datos-red/probar', [ServicioDatosRedController::class, 'probar'])->whereNumber('servicioId')->middleware('throttle:10,1');
        Route::post('/servicio-internet/{servicioId}/datos-red/identidad', [ServicioDatosRedController::class, 'confirmarIdentidad'])->whereNumber('servicioId');

        // Plan promotions
        Route::post('/{id}/plan-promotions', [ClientPlanPromotionController::class, 'index']);
        Route::post('/cancel-promotion/{id}', [ClientPlanPromotionController::class, 'cancel']);
        Route::post('/plan-promotions', [ClientPlanPromotionController::class, 'store']);
        Route::put('/plan-promotions/{id}', [ClientPlanPromotionController::class, 'update']);
        Route::post('/bulk-plan-promotion', [ClientPlanPromotionController::class, 'bulkStore']);
        Route::post('/without-data-promotions', [ClientController::class, 'getClientsWithoutDataPromotions']);
        Route::post('/with-data-promotions/{id}', [ClientController::class, 'getClientsWithDataPromotions']);
    });

// Helper utility consumido por formularios de varios módulos (búsqueda de
// servicios contratados de un cliente). Ruta global sin prefix por compat.
Route::middleware(['web', 'auth', 'check_route_permission'])->group(function () {
    Route::post('/helper/get-services-by-client-main-information', [\App\Modules\Core\Clientes\Controllers\Helpers\ComponentSearchServiceController::class, 'getServiceByClientMainInformationId']);
});

// ── ADMIN: adjuntar CFDI ya timbrado a una factura (item roadmap #148) ────
// Pantalla standalone: sube el XML+PDF de un CFDI timbrado FUERA del sistema
// (no hay PAC integrado — ver App\Services\Finance\Timbrado) y lo liga a una
// factura de client_invoices para que el Portal Cliente lo muestre/descargue.
// Gateada por ROL (mismo patrón que finanzas/extraccion-comprobante) para no
// acoplar al catálogo de permisos por una pantalla de alcance acotado.
Route::middleware(['web', 'auth', 'role:super-administrator|DESARROLLADOR'])
    ->prefix('facturacion')
    ->name('facturacion.')
    ->group(function () {
        Route::get('/cfdi', [\App\Modules\Core\Clientes\Controllers\ClientInvoiceCfdiController::class, 'index'])->name('cfdi');
        Route::get('/cfdi/buscar', [\App\Modules\Core\Clientes\Controllers\ClientInvoiceCfdiController::class, 'buscar'])->name('cfdi.buscar');
        Route::post('/cfdi/{clientInvoiceId}/adjuntar', [\App\Modules\Core\Clientes\Controllers\ClientInvoiceCfdiController::class, 'adjuntar'])
            ->whereNumber('clientInvoiceId')
            ->name('cfdi.adjuntar');
    });

// ── Reconciliación de nomenclatura ONU (sesión 2026-10-09, decisión de Irving) ──
// Lista los clientes con box_nomenclator_old poblado pero box_nomenclator (la real)
// vacío, para captura manual una por una — mismo permiso que editar la ficha.
Route::middleware(['web', 'auth', 'check_route_permission'])
    ->prefix('cliente/nomenclatura-onu')
    ->name('cliente.nomenclatura-onu.')
    ->group(function () {
        Route::get('/', [\App\Modules\Core\Clientes\Controllers\NomenclaturaOnuController::class, 'vista'])->name('index');
        Route::get('/pendientes', [\App\Modules\Core\Clientes\Controllers\NomenclaturaOnuController::class, 'pendientes'])->name('pendientes');
        Route::post('/regla/previsualizar', [\App\Modules\Core\Clientes\Controllers\NomenclaturaOnuController::class, 'reglaPrevisualizar'])->name('regla.previsualizar');
        Route::post('/regla/aplicar', [\App\Modules\Core\Clientes\Controllers\NomenclaturaOnuController::class, 'reglaAplicar'])->name('regla.aplicar');
        Route::put('/{clientId}', [\App\Modules\Core\Clientes\Controllers\NomenclaturaOnuController::class, 'actualizar'])
            ->whereNumber('clientId')
            ->name('actualizar');
    });
