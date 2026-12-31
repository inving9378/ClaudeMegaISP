<?php
return [
    //Dashboard
    // #530 (decisión de Irving 2026-10-16): cada bloque del Dashboard responde a su permiso, igual
    // que lo declara app/Modules/Core/Dashboard/module.json (antes solo lo veían administradores).
    'dashboard_view_dashboard' => ['/', '/home', '/index', '/dashboard', '/get-home-statistics-for-tarjets-by-status-c'],
    'dashboard_view_card_client_inline' => ['/', '/home', '/index', '/dashboard'],
    'dashboard_view_card_client_new' => ['/', '/home', '/index', '/dashboard'],
    'dashboard_view_card_tickets_open_new' => ['/', '/home', '/index', '/dashboard'],
    'dashboard_view_card_device_not_responding' => ['/', '/home', '/index', '/dashboard'],
    'dashboard_view_block_client' => ['/', '/home', '/index', '/dashboard', '/get-stats-client-card-in-dashboard-c'],
    'dashboard_view_block_ticket' => ['/', '/home', '/index', '/dashboard', '/get-stats-ticket-card-in-dashboard-c'],
    'dashboard_view_block_finance' => ['/', '/home', '/index', '/dashboard', '/get-stats-finance-card-in-dashboard-c', '/get-stats-facturacion-card-in-dashboard-c'], // FAC-11 (#519)
    'dashboard_view_info_invoice_transaction' => ['/', '/home', '/index', '/dashboard', '/get-home-statistics-for-text-card-in-dashboard-c'],
    'dashboard_view_block_server_status' => ['/', '/home', '/index', '/dashboard', '/get-stats-server-card-in-dashboard-c'],
    'dashboard_view_card_identidad_cobertura' => ['/', '/home', '/index', '/dashboard'],

    // #2199 — Control de desarrollo (autorizan en el controlador).
    'roadmap.control.view' => ['/api/roadmap/control', '/api/roadmap/control/**'],
    'roadmap.control.tecnico' => ['/api/roadmap/control/tecnico/**'],
    'roadmap.control.inventario' => ['/api/roadmap/control/inventario/**'],
    'roadmap.control.evaluar' => ['/api/roadmap/control/evaluaciones/**'],       // #2202
    'roadmap.control.certificar' => ['/api/roadmap/control/certificaciones/**'], // #2202
    'roadmap.control.exportar' => ['/api/roadmap/control/exportar'],              // #2203
    'roadmap.control.priorizar' => ['/api/roadmap/control/priorizacion/**'],     // #2206, #2207
    'roadmap.control.auditar' => ['/api/roadmap/control/auditoria/**'],           // #3464 (5.a-1b)

    'release_view_release' => [
        '/releases', '/releases/{version}',
        // #2017: lecturas
        '/releases/{id}/plan-regreso', '/releases/{releaseId}/descriptions', '/releases/generate-changelog/{requestId}',
    ],
    'release_add_release' => ['/releases/store'],
    'release_edit_release' => ['/releases/update/{id}'],
    'release_add_description' => ['/releases/description/store'],
    'release_edit_description' => ['/releases/description/update/{id}'],
    'release_delete_description' => ['/releases/description/delete/{id}'],

    //Plan
    'plan_view_internet' => ['/internet', '/internet/table', '/internet/catalogo'],
    'plan_add_internet' => ['/internet/crear', '/internet/add', '/internet/success/{id}'],
    'plan_edit_internet' => ['/internet/editar/{id}', '/internet/update/{id}', '/internet/success/{id}'],
    'plan_delete_internet' => ['/internet/destroy/{id}'],

    'plan_view_voz' => ['/voz', '/voz/table'],
    'plan_add_voz' => ['/voz/crear', '/voz/add', '/voz/success/{id}'],
    'plan_edit_voz' => ['/voz/editar/{id}', '/voz/update/{id}', '/voz/success/{id}'],
    'plan_delete_voz' => ['/voz/destroy/{id}'],

    'plan_view_custom' => ['/custom', '/custom/table'],
    'plan_add_custom' => ['/custom/crear', '/custom/add', '/custom/success/{id}'],
    'plan_edit_custom' => ['/custom/editar/{id}', '/custom/update/{id}', '/custom/success/{id}'],
    'plan_delete_custom' => ['/custom/destroy'],

    'plan_view_package' => ['/paquetes', '/paquetes/table'],
    'plan_add_package' => ['/paquetes/crear', '/paquetes/add', '/paquetes/success/{id}'],
    'plan_edit_package' => ['/paquetes/editar/{id}', '/paquetes/update/{id}', '/paquetes/success/{id}'],
    'plan_delete_package' => ['/paquetes/destroy/{id}'],

    // Catálogo de Servicios Contratables (Planes → Servicios contratables)
    'contratables.manage' => [
        '/planes/contratables', '/planes/contratables/data', '/planes/contratables/modulos',
        '/planes/contratables/crear', '/planes/contratables/editar/{id}', '/planes/contratables/show/{id}',
        '/planes/contratables/add', '/planes/contratables/update/{id}', '/planes/contratables/destroy/{id}',
        '/cliente/contratables/{clientId}/data', '/cliente/contratables/{clientId}/activar',
        '/cliente/contratables/{clientId}/suspender', '/cliente/contratables/{clientId}/reactivar',
    ],

    //Crm
    'crm_view_crm' => ['/crm', '/crm/listar', '/crm/table'],
    'crm_add_crm' => ['/crm/crear', '/crm/add', '/crm/success/{id}'],
    'crm_edit_crm' => ['/crm/update/{id}', '/crm/success/{id}', '/crm/editar/{id}', '/crm/information/{crmId}/get-crm-main-information-id-and-crm-lead-information-id', '/crm/update-last-contacted/{id}'],
    'crm_delete_crm' => ['/crm/destroy/{id}'],
    'crm_convert_crm' => ['/crm/view-of-convert-crm-to-client/{id}', '/crm/convert-to-client/{id}'],
    'crm_export_crm' => ['/crm/table'],


    'crm_document_view_crm' => ['/crm/document/listar', '/crm/document/contrato/{documentId}', '/crm/document/vista-previa/{idClient}/{template}', '/crm/document/table', '/crm/send-notification/{id}'],
    'crm_document_add_crm' => ['/crm/document/crear', '/crm/document/add/{idCrm}', '/crm/document/success/', '/crm/document/upload-file/{id}', '/crm/document/generate_contract/{id}', '/crm/document/load_content_template', '/crm/document/show_content_template'],
    'crm_document_edit_crm' => ['/crm/document/editar', '/crm/document/update/{idCrm}', '/crm/document/success/', '/crm/document/upload-file/{id}'],
    'crm_document_delete_crm' => ['/crm/document/destroy/{id}'],
    'crm_document_view_huerfanos' => ['/crm/documentos-huerfanos', '/crm/documentos-huerfanos/data', '/crm/documentos-huerfanos/csv'],

    //Client
    'client_view_dashboard' => ['/cliente', '/cliente/get-data-client-to-select-component/{id}',
        '/cliente/payment_today', '/cliente/suspend_today', // #2004: listados que abren las tarjetas del Dashboard
    ],
    'client_view_client' => [
        '/cliente/get-receipt-for-client', '/cliente/get-user-for-client', // #1778: antes sin filtro de permisos
        '/cliente/payment_today', '/cliente/suspend_today', // #2019: listados «cobrar/suspender hoy»
        '/cliente/listar', '/cliente/table', '/cliente/get-client-with-balance/{id}', '/cliente/nomenclatura-cajas/de-cliente/{id}', '/cliente/get-tickets-open/{id}', '/configuracion/template-task/get-data-template/{id}', '/cliente/billing/get-type-of-billing-by-client-id/{id}', '/cliente/get-client-id-by-client-main-information-id/{id}',
        // Estadísticas + ping monitoring (item #264 — huérfanas, mismo permiso de lectura que el resto de la ficha)
        '/cliente/statistics/get-active-connections/{id}',
        '/cliente/statistics/get-consumption-summary/{id}',
        '/cliente/statistics/get-daily-usage/{id}',
        '/cliente/statistics/get-fup-stats/{id}',
        '/cliente/statistics/get-history/{id}',
        '/cliente/statistics/get-ping-status/{id}',
        '/cliente/statistics/get-ping-history/{id}',
        '/cliente/statistics/get-ping-daily/{id}',
        '/cliente/statistics/get-ping-monthly-report/{id}',
        // #988: «Datos de red» del dedicado. Ver con el permiso de la ficha; guardar además pide
        // clientes.datos_red.editar (el middleware no distingue método: lo exige el controller).
        '/cliente/servicio-internet/{servicioId}/datos-red',
        // #988 Fase 4: Estadísticas de servicios dedicados (solo lectura).
        '/cliente/statistics/dedicado/{id}',
        '/cliente/statistics/dedicado/servicio/{servicioId}/estado',
        '/cliente/statistics/dedicado/servicio/{servicioId}/historico',
        // FR-04 (#538): historial de cambios de estado y de contrato, misma lectura que la ficha
        '/cliente/historial-cambios/{id}',
        // FR-07 (#541): contrato del cliente (solo lectura)
        '/cliente/contrato/{id}',
    ],
    'client_add_client' => ['/cliente/crear', '/cliente/add', '/cliente/success/{id}'],
    'client_edit_client' => [
        '/cliente/nomenclatura-onu',
        '/cliente/nomenclatura-onu/**',
        '/cliente/editar/{id}',
        '/cliente/update/{id}',
        '/cliente/contrato/{id}/autorrenovacion', // FR-07 (#541)
        '/cliente/success/',
        '/cliente/{id}/get-client-main-information-id-and-client-additional-information-id',
        '/cliente/can-add-service/{id}',
        '/cliente/document/generate_contract/{id}',
        '/cliente/document/table',
        '/cliente/has-service/{id}',
        '/cliente/billing/update-billing-configuration/{id}',
        '/cliente/billing/update-reminders-configuration/{id}', // #2004
        '/cliente/get-client-status/{id}',
        '/cliente/get-promotions/{id}',
        '/cliente/get-period-by-amount/{id}',
        '/cliente/bulk-plan-promotion',
        '/cliente/without-data-promotions',
        '/cliente/with-data-promotions/{id}',
        '/administracion/user/avaiables-promotions/{code}',
        // Promociones del cliente (item #264 — huérfanas, mismo permiso que el resto de plan-promotions arriba)
        '/cliente/{id}/plan-promotions',
        '/cliente/cancel-promotion/{id}',
        '/cliente/plan-promotions',
        '/cliente/plan-promotions/{id}',
    ],
    'client_delete_client' => ['/cliente/destroy/{id}'],
    // #1361 (promo 3x6): capturar los meses sin cobro; verlos va con la pestaña de facturación.
    'client_edit_promo_meses_sin_cobro' => [
        '/cliente/billing/promo-sin-cobro/{id}/guardar',
    ],
    'client_edit_fecha_corte' => [
        '/cliente/edit_court_date'
    ],
    'client_edit_fecha_pago' => [
        '/cliente/edit_date_payment'
    ],
    'client_update_status' => [],

    'client_edit_balance' => [
        '/cliente/edit_balance'
    ],
    'client_edit_id' => [
        '/cliente/edit_id'
    ],

    'client_service_internet_view_client' => [
        '/cliente/clientinternetservice/table',
        '/cliente/clientinternetservice/macs/{id}',
        '/cliente/get-client-filtered-by-internet-service/{id}'
    ],
    'client_service_internet_add_client' => ['/cliente/clientinternetservice/crear/{id}', '/cliente/nomenclatura-cajas/buscar'],
    'client_service_internet_edit_client' => [
        '/cliente/clientinternetservice/update/{id}',
        '/cliente/clientinternetservice/change-internet/{id}',
        // item #264 — huérfana, mismo permiso de escritura sobre el servicio de internet
        '/cliente/clientinternetservice/refresh-ip/{id}'
    ],
    'client_service_internet_delete_client' => ['/cliente/clientinternetservice/destroy/{id}'],

    'client_service_voz_view_client' => [
        '/cliente/clientvozservice/table',
        '/cliente/get-client-filtered-by-voz-service/{id}'
    ],
    'client_service_voz_add_client' => ['/cliente/clientvozservice/crear/{id}'],
    'client_service_voz_edit_client' => ['/cliente/clientvozservice/update/{id}', '/cliente/clientvozservice/change-voz/{id}'],
    'client_service_voz_delete_client' => ['/cliente/clientvozservice/destroy/{id}'],

    'client_service_bundle_view_client' => [
        '/cliente/clientbundleservice/table',
        '/cliente/get-client-filtered-by-bundle-service/{id}',
    ],
    'client_service_bundle_add_client' => [
        '/cliente/clientbundleservice/crear/{id}',
        '/cliente/clientbundleservice/bundle/{id}'
    ],
    'client_service_bundle_edit_client' => [
        '/cliente/clientbundleservice/update/{id}',
        '/cliente/clientbundleservice/bundle/edit/{id}'
    ],
    'client_service_bundle_delete_client' => [
        '/cliente/clientbundleservice/destroy/{id}'
    ],
    'client_service_bundle_change_client' => [
        '/cliente/clientbundleservice/bundle/get-plans-to-change/{id}',
        '/cliente/clientbundleservice/bundle/get-equals/{id}',
        '/cliente/clientbundleservice/bundle/change-bundle/{id}'
    ],


    ///Custom
    'client_service_custom_view_client' => [
        '/cliente/clientcustomservice/table',
        '/cliente/get-client-filtered-by-custom-service/{id}',
    ],
    'client_service_custom_add_client' => ['/cliente/clientcustomservice/crear/{id}'],
    'client_service_custom_edit_client' => ['/cliente/clientcustomservice/update/{id}', '/cliente/clientcustomservice/change-custom/{id}'],
    'client_service_custom_delete_client' => ['/cliente/clientcustomservice/destroy/{id}'],

    'client_document_view_client' => ['/cliente/document/listar', '/cliente/document/contrato/{documentId}', '/cliente/document/vista-previa/{idClient}/{template}', '/cliente/document/table'],
    'client_document_add_client' => ['/cliente/document/add/{idClient}', '/cliente/document/generate_contract/{id}', '/cliente/document/load_content_template', '/cliente/document/show_content_template', '/cliente/document/upload-file/{id}'],
    'client_document_edit_client' => ['/cliente/document/update/{idClient}', '/cliente/document/generate_contract/{id}', '/cliente/document/load_content_template', '/cliente/document/show_content_template', '/cliente/document/upload-file/{id}'],
    'client_document_delete_client' => ['/cliente/document/destroy/{id}'],

    //Pagos
    'client_billing_view_tab_client' => [
        '/cliente/billing/promo-sin-cobro/{id}',
        '/cliente/billing/vista-previa-dia-cobro/{id}',
        '/cliente/billing/get-billing-information-block/{id}',
        '/cliente/billing/get-reminder-payment-amount/{id}',
        '/cliente/debit/{id}',
        '/cliente/billing/payment/get-cost-all-service-active/{id}',
        '/cliente/billing/payment/get-totals/{id}',
        '/cliente/billing/get-payment-method/{id}',
        '/cliente/billing/payment/get-active-service-expiration/{id}',
        '/cliente/billing/payment/get-cost-all-service/{id}',
        '/cliente/get-is-promise-payment/{id}',
        '/finanzas/invoices/get-available-periods-by-client/{id}',
        '/cliente/billing/pause/estado/{id}',
    ],
    // Pausa de facturación programada (item roadmap, 2026-09-24)
    'clientes.pausa.crear' => [
        '/cliente/billing/pause/crear/{id}',
    ],
    'clientes.pausa.cancelar' => [
        '/cliente/billing/pause/cancelar/{id}/{pausaId}',
    ],
    'clientes.pausa.reanudar' => [
        '/cliente/billing/pause/reanudar/{id}/{pausaId}',
    ],
    'client_payroll_payment_add_client' => [
        '/cliente/billing/payment/crear/{id}',
        '/cliente/billing/payment/ticket/{id}/enviar',
        // #2004: formulario de pago y cobro de instalación/activación
        '/cliente/billing/payment/tecnicos',
        '/cliente/payment_instalation_cost/services',
        '/cliente/payment_activation_cost',
    ],
    'client_payroll_payment_view_client' => [
        '/cliente/billing/payment/table',
        '/cliente/billing/payment/ticket/{id}',
        '/cliente/billing/payment/ticket/{id}/pdf',
    ],
    'client_payroll_payment_edit_client' => [
        '/cliente/billing/payment/update/{id}',
        '/cliente/billing/payment/tecnicos', // #2004
    ],
    'client_payroll_payment_delete_client' => [
        '/cliente/billing/payment/destroy/{id}'
    ],
    //Transacciones
    'client_billing_transaction_client' => [
        '/cliente/billing/transaction/table',
        '/cliente/billing/transaction/get-totals/{id}'
    ],
    'client_billing_transaction_add' => [
        '/cliente/billing/transaction/crear/{id}'
    ],
    'client_billing_transaction_edit' => [
        '/cliente/billing/transaction/update/{id}'
    ],
    'client_billing_transaction_delete' => [
        '/cliente/billing/transaction/destroy/{id}'
    ],

    //Facturas
    'client_billing_invoice_client' => [
        '/cliente/billing/invoice/table',
        '/cliente/billing/invoice/get-totals/{id}',
        '/cliente/billing/invoice/pdf/{id}',
        '/finanzas/invoices/table',
        '/finanzas/invoices/get-pending-by-client/{id}'
    ],
    'client_billing_invoice_add' => [
        '/cliente/billing/invoice/crear/{id}',
        '/cliente/billing/invoice/create-new-client-invoice/{id}',
        '/finanzas/invoices/create-for-client/{id}'
    ],
    'client_billing_invoice_edit' => [
        '/cliente/billing/invoice/update/{id}'
    ],
    'client_billing_invoice_delete' => [
        '/cliente/billing/invoice/destroy/{id}'
    ],

    // Datos fiscales CFDI 4.0 (item #264 — huérfanas). Las claves reusan EXACTAMENTE los
    // mismos permisos que ClientFiscalDataController ya exige vía $this->authorize() en cada
    // acción (facturacion.ver/facturacion.fiscal.editar/facturacion.fiscal.timbrar) — el
    // middleware solo es filtro previo (no distingue método HTTP, por eso la ruta base GET/POST
    // vive en ambas claves); la autorización fina por acción la sigue haciendo el controller.
    'facturacion.datos.ver' => [
        '/cliente/billing/datos-fiscales/{clientId}',
    ],
    'facturacion.datos.editar' => [
        '/cliente/billing/datos-fiscales/{clientId}',
        '/cliente/billing/datos-fiscales/{clientId}/constancia',
    ],
    'facturacion.ver' => [
        // FR-02 (#536): estados de cuenta generados (solo lectura).
        '/cliente/billing/estados-cuenta/{clientId}',
        '/cliente/billing/estados-cuenta/{clientId}/{id}/pdf',
    ],
    'facturacion.auditoria.ver' => [
        '/cliente/billing/datos-fiscales/{clientId}/historial',
    ],
    'facturacion.fiscal.timbrar' => [
        '/cliente/billing/datos-fiscales/{clientId}/timbrar',
    ],

    // #988: editar los «Datos de red» de un servicio dedicado (router, interfaz, VLAN, bloque,
    // IPs a monitorear). La misma ruta vive en client_view_client para poder verlos.
    'clientes.datos_red.editar' => [
        '/cliente/servicio-internet/{servicioId}/datos-red',
        '/cliente/servicio-internet/{servicioId}/datos-red/probar',
        '/cliente/servicio-internet/{servicioId}/datos-red/identidad',
    ],

    // #988: interruptor «Monitoreo de dedicados» de Configuración.
    'metricas.monitoreo.configurar' => [
        '/configuracion/monitoreo-dedicados',
        '/configuracion/monitoreo-dedicados/estado',
    ],

    // Vendedores
    'seller_view_seller' => [
        '/vendedores',
        '/configuracion/comisiones/{id}/get-commissions-pending',
        '/vendedores/data',
        '/vendedores/data',
        '/configuracion/comisiones/{id}/get-commissions-pending',
        '/sellers/seller',
        '/sellers/seller/table',
        '/vendedores/{seller}/seguimiento-vendedor/{user}',
        '/vendedores/{id}/pdf', // credencial del vendedor (#1957)
        '/vendedores/payments', // #2008: solo redirige a /vendedores
        '/sellers/seller/get-prospects/{id}', // #2008: devuelve el mismo listado que /sellers/seller/table
    ],
    'seller_edit_seller' => [
        '/vendedores/{id}/update', // estado y tipo del vendedor (#1957)
        '/sellers/seller/editar/{id}', // #2008
        '/sellers/seller/update/{id}', // #2008
    ],
    // #2008: alta, baja y pagos de vendedores que no tenían permiso registrado.
    'seller_add_seller' => ['/sellers/seller/add'],
    'seller_delete_seller' => ['/sellers/seller/destroy/{id}'],
    'seller_edit_payment' => [
        '/vendedores/payments-sellers/{id}/edit',
        '/vendedores/payments-sellers/{id}/edit-payment',
        '/vendedores/payments-sellers/{id}/update',
        '/vendedores/payments-sellers/payment-signature/{id}',
    ],
    'seller_delete_payment' => ['/vendedores/payments-sellers/{id}/destroy'],
    'seller_download_payment' => [
        '/vendedores/payments-sellers/{id_seller}/{id_payment}/get-ticket-of-seller',
        '/vendedores/payments-sellers/{id_seller}/{id_payment}/download-receipt-pdf',
        '/vendedores/payments-sellers/payment-receipt/{id}',
        '/vendedores/payments-sellers/payment-receipt-by-type/{id}',
        '/vendedores/payments-sellers/discount-receipt/{id}',
    ],
    'seller_view_billing' => [
        '/vendedores/payments-sellers/pending-payments-by-seller/{seller}',
    ],
    'seller_view_panel' => [
        '/vendedores/seguimiento-me',
        '/vendedores/{id}/getDataById',
        '/configuracion/comisiones/{id}/get-total-amount-commission',
        '/vendedores/get-type-sellers',
        '/vendedores/get-status-sellers',
        '/configuracion/comisiones/{id}/get-commissions-pending',
        '/vendedores/ventas/sales-by-seller/{id}',
        '/vendedores/payments/{id}/getRuleDataSeller',
        '/vendedores/payments/get-periods-from-seller/{id}',
        '/vendedores/payments/{id}/getMontlyCommissionsBySeller',
        '/vendedores/payments-sellers/discount-account/{id}',
        '/vendedores/payments-sellers/expenses-account/{id}',
        '/vendedores/payments-sellers/incomes-account/{id}',
        '/vendedores/payments-sellers/debt-account/{id}',
        '/vendedores/payments-sellers/pending-discounts/{id}',
        '/vendedores/payments-sellers/payments-by-seller/{id}',
        '/vendedores/payments-sellers/discounts-by-seller/{id}',
        '/administracion/user/get-all-users',
        '/inventory/inventory_item/add_movement',
        '/sellers/cuts/get-user-current-box/{id}',
    ],
    'seller_view_dashboard' => [
        '/vendedores/dashboard', '/vendedores/seguimiento-me', '/vendedores/{id}/getDataById', '/configuracion/metodos-de-pago/get-all-methods',
        // #2008: totales y gráficas generales de ventas (solo conteos y nombres de vendedor).
        '/vendedores/ventas/salesByMedium/{startDate}/{endDate}',
        '/vendedores/ventas/salesByMonth',
        '/vendedores/ventas/salesAndProspectsByDateRange/{startDate}/{endDate}',
        '/vendedores/ventas/rankingSales/{startDate}/{endDate}',
        '/vendedores/ventas/total-prospects',
        '/vendedores/ventas/total-sales',
        '/vendedores/ventas/total-lost-sales',
    ],
    'seller_view_statics' => [
        '/vendedores/salesAndProspects/{startDate}/{endDate}/{id}', '/vendedores/{id}/compareSales', '/vendedores/salesByMedium/{startDate}/{endDate}/{id}', '/vendedores/{id}/prospectsByStatus/{startDate}/{endDate}',
        // #2019: estadísticas del Dashboard (/statics/*), solo con el interruptor I3. Apagado = solo administradores.
        ...((bool) env('UNIFICACION_VENDEDORES_I3', false) ? ['/statics/**'] : []),
    ],
    ...((bool) env('UNIFICACION_VENDEDORES_I3', false) ? [
        'seller_view_prospects' => ['/vendedores/prospectos', '/vendedores/prospectos/**'],
    ] : []),
    'seller_view_sales' => ['/vendedores/ventas/{id}/salesBySeller'],
    'seller_follow_payment_client' => ['/configuracion/reglas-comisiones/get-rule-by-seller/{id}', '/vendedores/payments/{id}/getListPayments'],
    'seller_view_all_payments_for_seller' => ['/vendedores/payments-sellers/{id}/get-all-payments-of-seller'],
    'seller_view_all_transactions_for_seller' => ['/vendedores/transacciones/{id}/{startDate}/{endDate}/{methodPayment}/get-transactions-by-seller'],
    'seller_add_payment' => [
        '/vendedores/ventas/{id}/salesBySeller',
        // #2008: registrar pagos y cobros al vendedor, con sus cálculos previos.
        '/vendedores/payments-sellers/create',
        '/vendedores/payments-sellers/store',
        '/vendedores/payments-sellers/details',
        '/vendedores/payments-sellers/details-from-payment-type',
        '/vendedores/payments-sellers/details-from-discount-type',
        '/vendedores/payments-sellers/collect-debt',
    ],

    'selleritems_view_selleritems' => [
        '/inventory/inventory_item_stock/get_items_by_user/{id}',
        '/inventory/inventory_item_stock/accept_item_by_movement/{id}',
        '/inventory/inventory_item_stock/reject_item_by_movement/{id}',
        '/inventory/entregas/{id}/aceptar',
        '/inventory/entregas/{id}/diferencia',
        '/inventory/entregas_colaborador/mias',
        '/inventory/entregas_colaborador/{id}/aceptar',
        '/inventory/entregas_colaborador/{id}/rechazar',
        '/inventory/cambios_desgaste/mias',
        '/inventory/cambios_desgaste/solicitar',
        '/inventory/inventory_item_stock/get_items_by_store/{id}'
    ],
    'selleritems_add_selleritems' => [],
    'selleritems_edit_selleritems' => [],
    'selleritems_delete_selleritems' => [],
    'seller_cuts' => [
        '/sellers/cuts/suppliers-expenses-list/{id}',
        '/sellers/cuts/extras-incomes-list/{id}',
        '/sellers/cuts/installations-list/{id}',
        '/sellers/cuts/installations-sync/{id}',
        '/sellers/cuts/observations-list/{id}',
        '/sellers/cuts/get-user-current-box/{id}',
        '/sellers/cuts/get-received-payments-by-box/{id}',
        '/administracion/sucursal/all',
        '/sellers/cuts/technicals',
        '/sellers/cuts/{id}',
        '/sellers/cuts/box/{id}',
        '/sellers/cuts/box-pdf/{id}',
        '/cliente/actives'
    ],
    'seller_cuts_add_installation' => [
        '/sellers/cuts/installations'
    ],
    'seller_cuts_edit_installation' => [
        '/sellers/cuts/installations/{id}'
    ],
    'seller_cuts_delete_installation' => [
        '/sellers/cuts/installations/{id}'
    ],
    'seller_cuts_add_expenses' => [
        '/sellers/cuts/suppliers-expenses'
    ],
    'seller_cuts_edit_expenses' => [
        '/sellers/cuts/suppliers-expenses/{id}'
    ],
    'seller_cuts_delete_expenses' => [
        '/sellers/cuts/suppliers-expenses/{id}'
    ],
    'seller_cuts_add_extra_icome' => [
        '/sellers/cuts/extras-incomes'
    ],
    'seller_cuts_edit_extra_icome' => [
        '/sellers/cuts/extras-incomes/{id}'
    ],
    'seller_cuts_delete_extra_icome' => [
        '/sellers/cuts/extras-incomes/{id}'
    ],
    'seller_cuts_add_comments' => [
        '/sellers/cuts/observations'
    ],
    'seller_cuts_edit_comments' => [
        '/sellers/cuts/observations/{id}'
    ],
    'seller_cuts_delete_comments' => [
        '/sellers/cuts/observations/{id}'
    ],
    'seller_cuts_close_box' => [
        '/sellers/cuts/close-user-current-box/{id}'
    ],

    //Ticket
    'ticket_view_dashboard' => [
        '/tickets',
        '/tickets/notifica/{id}',
        '/tickets/get-ticket-by-id/{id}',
        '/tickets/get-time-lapsed/{id}',
        '/tickets/get-user-data-by-ticket-id/{id}',
        '/tickets/set-status-ticket-by-id/{id}',
        '/tickets/get-ticket-thread-by-id/{id}',
        '/tickets/get-data-client/{id}',
        '/tickets/get-parent-ticket-by-id/{id}',
        '/tickets/get-child-ticket-by-id/{id}',
        '/tickets/request-statistics-for-tarjets-by-status',
        '/tickets/request-ticket-assigned-to-me',
        '/tickets/request-ticket-assigned-to',
        '/tickets/get-tickets-new-by-date/{startDate}/{endDate}/{status}',
        '/tickets/ver/{id}'
    ],

    'ticket_view_open' => ['/tickets/abiertos/{client_id}', '/tickets/table', '/tickets/abiertos'],
    'ticket_export_open' => ['/tickets/exportar/abiertos'],
    'ticket_add_open' => ['/tickets/crear/{clientId}', '/tickets/add', '/tickets/success/{id}', '/tickets/mensaje/add/{id}'],
    'ticket_edit_open' => array_merge(['/tickets/editar', '/tickets/update', '/tickets/mensaje/update/{id}'], env('UNIFICACION_TICKETS_G1', false) ? ['/tickets/update/{id}'] : []),
    'ticket_delete_open' => ['/tickets/destroy/{id}'],

    'ticket_view_close' => ['/tickets/cerrados', '/tickets/table', '/tickets/cerrados/{client_id}'],
    'ticket_export_close' => ['/tickets/exportar/cerrados'],
    'ticket_add_close' => ['/tickets/crear', '/tickets/add', '/tickets/success', '/tickets/mensaje/add'],
    'ticket_edit_close' => ['/tickets/editar', '/tickets/update', '/tickets/mensaje/update',],
    'ticket_delete_close' => ['/tickets/destroy'],

    'ticket_view_recycling' => ['/tickets/reciclados', '/tickets/table'],
    'ticket_export_recycling' => ['/tickets/exportar/reciclados'],
    'ticket_add_recycling' => ['/tickets/crear', '/tickets/add', '/tickets/success', '/tickets/mensaje/add'],
    'ticket_edit_recycling' => ['/tickets/editar', '/tickets/update', '/tickets/mensaje/update',],
    'ticket_delete_recycling' => ['/tickets/destroy/{id}'],

    // Finanzas
    'finance_view_transactions' => ['/finanzas/transacciones', '/finanzas/transacciones/table',],
    'finance_view_billing' => ['/finanzas/facturas', '/finanzas/facturas/table', 'cliente/billing/invoice/pdf/{id}'],
    'finance_view_payments' => ['/finanzas/pagos', '/finanzas/pagos/table', '/cliente/billing/payment/pdf/{id}'],
    'finance_view_invoices' => [
        '/finanzas/invoices',
        '/finanzas/invoices/table',
        '/finanzas/invoices/get-pending-by-client/{id}',
        '/finanzas/invoices/get-available-periods-by-client/{id}'
    ],
    'invoice_add_invoice' => ['/finanzas/invoices/create-for-client/{id}'],
    'invoice_send_invoice' => ['/finanzas/invoices/send/{id}'],
    'invoice_mark_as_paid_invoice' => ['/finanzas/invoices/mark-as-paid/{id}'],
    'invoice_print_invoice' => ['/finanzas/invoices/print/{id}'],
    'finanzas_prefactura_generar' => ['/finanzas/invoices/prefactura/{id}'],
    'invoice_delete_invoice' => ['/finanzas/invoices/destroy/{id}'],
    'invoice_edit_invoice' => ['/finanzas/invoices/edit-period/{id}'], // #2007

    'finance_view_general_accounting' => [
        '/finanzas/general-accounting',
        '/finanzas/general-accounting/get-data',
        '/finanzas/general-accounting/get-bar-data',
        '/finanzas/general-accounting/get-donut-data',
    ],
    'finance_view_general_accounting_income' => [
        '/finanzas/general-accounting/income',
        '/finanzas/general-accounting/income/table',
    ],
    'finance_add_general_accounting_income' => [
        '/finanzas/general-accounting/income/add',
        '/finanzas/general-accounting/operation/add',
        '/finanzas/general-accounting/category/add', // #2007
    ],
    'finance_edit_general_accounting_income' => [
        '/finanzas/general-accounting/income/update/{id}',
        '/finanzas/general-accounting/operation/update/{id}', // #2007: el controller exige el del tipo
    ],
    'finance_delete_general_accounting_income' => [
        '/finanzas/general-accounting/income/destroy/{id}', // #2007
    ],
    'finance_view_general_accounting_expense' => [
        '/finanzas/general-accounting/expense',
        '/finanzas/general-accounting/expense/table',
    ],
    'finance_add_general_accounting_expense' => [
        '/finanzas/general-accounting/expense/add',
        '/finanzas/general-accounting/operation/add',
        '/finanzas/general-accounting/category/add', // #2007
    ],
    'finance_edit_general_accounting_expense' => [
        '/finanzas/general-accounting/expense/update/{id}',
        '/finanzas/general-accounting/operation/update/{id}', // #2007: el controller exige el del tipo
    ],
    'finance_delete_general_accounting_expense' => [
        '/finanzas/general-accounting/expense/destroy/{id}', // #2007
    ],
    //OLTs
    'gestion-red.provision.preview' => [
        '/olts/provision/preview',
    ],

    // #1777: rutas /olts que no estaban registradas (solo admin/dev las alcanzaban por bypass)
    'gestion-red.olts.ver' => [
        '/olts/mapa-red',
        '/olts/geo-capas',
        '/olts/cards/{id}',
        '/olts/pon-ports/{id}',
        '/olts/uplink-ports/{id}',
        '/olts/vlans/{id}',
        '/olts/dashboard-interruptions',
        '/olts/dashboard',
        '/olts/settings/smartolt-config/status',
    ],
    'gestion-red.olts.editar' => [
        '/olts/settings/odbs/store',
    ],
    // El middleware compara solo por ruta (no por método): GET y POST de smartolt-config comparten permiso.
    'gestion-red.olts.configurar' => [
        '/olts/settings/smartolt-config',
        '/olts/settings/smartolt-config/test',
    ],
    'gestion-red.olts.sincronizar' => [
        '/olts/settings/smartolt-config/import',
    ],

    'olt_view' => [
        '/olts/servicio/tablero',
        '/olts/servicio/desconfiguradas',
        '/olts/servicio/onus',
        '/olts/servicio/onus/filtros/{lista}',
        '/olts/servicio/onus/{id}/ficha',
        '/olts/servicio/acciones/{id}',
        '/olts',
        // #1776 (F2 de #1730, decisión de Irving q2/q3 opción 1): rutas que antes caían en fail-closed
        '/olts/dashboard',
        '/olts/geo-capas',
        '/olts/cards/{id}',
        '/olts/pon-ports/{id}',
        '/olts/uplink-ports/{id}',
        '/olts/vlans/{id}',
        '/olts/dashboard-interruptions',
        '/olts/settings/smartolt-config/status',
        '/olts/list',
        '/olts/zones',
        '/olts/type-onus',
        '/olts/nomenclatures',
        '/olts/onus-nomenclatures',
        '/olts/uptime-env-temp',
        '/olts/dashboard-onus-status/{id}',
        '/olts/dashboard-onus-status',
        '/olts/outage-pons',
        '/olts/outage-pons/{id}',

        '/olts/onus/configured',
        '/olts/onus/configured/{id}',
        '/olts/onus/saved-unconfigured',
        '/olts/onus/unconfigured',
        '/olts/onus/unconfigured/{id}',
        '/olts/onus/traffic-graph/{id}',
        '/olts/onus/image/{id}',
        '/olts/onus/signal-graph/{id}',
        '/olts/onus/nomenclatures',
        '/olts/onus/details/{id}',
        '/olts/onus/signal/{id}',
        '/olts/onus/get-by-client/{id}',
        '/olts/onus/get-mgmt-ip/{id}',
        '/olts/onus/get-ip-address/{id}',
        '/olts/onus/get-signal-and-status/{id}',
        '/olts/onus/sync/{id}',
        '/olts/onus/full-status/{id}',
        '/olts/onus/running-config/{id}',
        // 16-dic-2026: velocidad del cliente de la ONU (plan y medición en su MikroTik, solo lectura).
        '/olts/onus/velocidad/{id}',
        '/olts/onus/velocidad/{id}/medir',

        '/olts/settings/odbs',
        '/olts/settings/zones',
        '/olts/settings/type-onus',
        '/olts/settings/profiles',
        '/olts/settings/olts',
        '/olts/settings/billings',
        '/olts/settings/olts/{id}/cards',
        '/olts/settings/olts/{id}/pon-ports',
        '/olts/settings/olts/{id}/uplink-ports',
        '/olts/settings/olts/{id}/vlans',
    ],

    'sync_from_api' => [
        '/olts/servicio/onus/sincronizar',
    ],

    'onu_add' => [
        '/olts/onus/create',
    ],

    'onu_edit' => [
        '/olts/servicio/onus/{id}/perfil',
        '/olts/onus/change-web-user-pass/{id}',
        '/olts/onus/set-catv/{id}',
        '/olts/onus/move/{id}',
        '/olts/onus/update-location/{id}',
        '/olts/onus/update-external-id/{id}',
        '/olts/onus/change-onu-type/{id}',
        '/olts/onus/update-attached-vlans/{id}',
        '/olts/onus/update-service-port/{id}',
        '/olts/onus/configure-ethernet-port/{id}',
        '/olts/onus/configure-wifi-port/{id}',
        '/olts/onus/set-onu-voip-port/{id}',
        '/olts/onus/update-channel/{id}',
        '/olts/onus/update-mode/{id}',
        '/olts/onus/update-mgmt-and-vo-ip/{id}',
    ],

    'onu_default' => [],

    'onu_remove' => [
        '/olts/onus/remove/{id}',
    ],

    'onu_enable_disable' => [
        '/olts/onus/enable-disable/{id}',
    ],

    'onu_resync' => [
        '/olts/onus/resync/{id}',
    ],

    'onu_reboot' => [
        '/olts/servicio/onus/{id}/reiniciar',
        '/olts/onus/reboot/{id}',
    ],


    'zone_add' => [
        '/olts/settings/zones/store',
    ],

    'odb_add' => [
        '/olts/settings/odbs/store', // #1776: antes apuntaba por error a zones/store (ya lo cubre zone_add)
    ],

    'vlan_add' => [
        '/olts/settings/olts/{id}/vlans/store',
    ],

    'onu_type_add' => [
        '/olts/settings/type-onus/store',
    ],


    //Mapas
    'maps_view_maps' => [
        '/mapas',
        '/maps/projects',
        '/configuracion/credenciales-google-maps/edit',
        '/maps/layers/configuration/{id}',
        '/maps/zones',
    ],

    'maps_change_classification' => [
        '/maps/change-classification',
    ],

    'maps_kmz_load' => [
        '/maps/kmz/{id}',
        '/maps/kmz',
    ],

    'maps_kmz_edit' => [
        '/maps/layers/{id}',
        '/maps/layers/coords/{id}'
    ],

    'maps_kmz_remove' => [
        '/maps/layers/{id}'
    ],

    'maps_folder_add' => [
        '/maps/projects',
    ],

    'maps_folder_edit' => [
        '/maps/projects/{id}',
        '/maps/projects/move-folder/{node}/{to}',
        '/maps/projects/move-marker/{node}/{to}',
        '/maps/projects/move-folder/{node}',
        '/maps/projects/move-marker/{node}',
        '/maps/layers/convert-from-project/{id}',
        '/maps/layers/convert-from-layer/{id}',
        '/maps/layers/convert-from-tickeds'
    ],

    'maps_folder_remove' => [
        '/maps/projects/{id}',
    ],

    'maps_region_add' => [
        '/maps/layers'
    ],

    'maps_region_edit' => [
        '/maps/layers/{id}',
        '/maps/layers/coords/{id}'
    ],

    'maps_region_remove' => [
        '/maps/layers/{id}'
    ],

    'maps_route_add' => [
        '/maps/layers'
    ],

    'maps_route_edit' => [
        '/maps/layers/{id}',
        '/maps/layers/coords/{id}'
    ],

    'maps_route_remove' => [
        '/maps/layers/{id}'
    ],

    'maps_service_box_add' => [
        '/maps/layers'
    ],

    'maps_service_box_edit' => [
        '/maps/layers/{id}',
        '/maps/layers/coords/{id}',

        '/maps/service-box/selected-clients/{id}',
        '/maps/service-box/avaiables-clients',
        '/maps/service-box/remove-clients',
        '/maps/service-box/remove-client/{id}',
        '/maps/service-box/add-clients/{id}',
        '/maps/service-box/remove-client-from-drop/{id}',
        '/maps/devices',
        '/maps/devices/{id}',
        '/maps/devices/save-port/{id}',
        '/maps/connections',
        '/maps/connections/{id}',
        '/maps/connections-multiple/{id}',
        '/maps/connections/cut/{id}',
        '/maps/layers/unassign-route/{id}',
        '/maps/layers/avaiables-routes/{id}',
        '/maps/layers/avaiables-routes',
        '/maps/layers/assign-routes/{id}',
        '/maps/layers/change-route-position/{id}',
        '/maps/layers/create-input/{id}',
        '/maps/layers/update-input/{id}',
        '/maps/layers/update-markers-distance-from-route/{id}',
    ],

    'maps_service_box_remove' => [
        'maps/layers/{id}'
    ],

    'maps_junction_box_add' => [
        '/maps/layers'
    ],

    'maps_junction_box_edit' => [
        '/maps/layers/{id}',
        '/maps/layers/coords/{id}',

        '/maps/devices',
        '/maps/devices/{id}',
        '/maps/devices/save-port/{id}',
        '/maps/connections',
        '/maps/connections/{id}',
        '/maps/connections-multiple/{id}',
        '/maps/connections/cut/{id}',
        '/maps/layers/unassign-route/{id}',
        '/maps/layers/avaiables-routes/{id}',
        '/maps/layers/avaiables-routes',
        '/maps/layers/assign-routes/{id}',
        '/maps/layers/change-route-position/{id}',
        '/maps/layers/create-input/{id}',
        '/maps/layers/update-input/{id}',
        '/maps/layers/update-markers-distance-from-route/{id}',
    ],

    'maps_junction_box_remove' => [
        '/maps/layers/{id}'
    ],

    'maps_pack_add' => [
        '/maps/layers'
    ],

    'maps_pack_edit' => [
        '/maps/layers/{id}',
        '/maps/layers/coords/{id}',
        '/devices',
        '/devices/{id}',
        '/devices/save-port/{id}'
    ],

    'maps_pack_remove' => [
        '/maps/layers/{id}'
    ],

    'maps_cupboard_add' => [
        '/maps/layers'
    ],

    'maps_cupboard_edit' => [
        '/maps/layers/{id}',
        '/maps/layers/coords/{id}',

        '/maps/devices',
        '/maps/devices/{id}',
        '/maps/devices/add-ports/{id}',
        '/maps/devices/save-port/{id}',
        '/maps/devices/change-card-olt-direction/{id}',
        '/maps/connections',
        '/maps/connections/{id}',
        '/maps/connections-multiple/{id}',
        '/maps/connections/cut/{id}',
        '/maps/layers/unassign-route/{id}',
        '/maps/layers/avaiables-routes/{id}',
        '/maps/layers/avaiables-routes',
        '/maps/layers/assign-routes/{id}',
        '/maps/layers/change-route-position/{id}',
        '/maps/layers/create-input/{id}',
        '/maps/layers/update-input/{id}',
        '/maps/layers/update-markers-distance-from-route/{id}',
    ],

    'maps_cupboard_remove' => [
        '/maps/layers/{id}'
    ],

    'maps_source_add' => [
        '/maps/layers'
    ],

    'maps_source_edit' => [
        '/maps/layers/{id}',
        '/maps/layers/coords/{id}'
    ],

    'maps_source_remove' => [
        '/maps/layers/{id}'
    ],

    'maps_pole_add' => [
        '/maps/layers'
    ],

    'maps_pole_edit' => [
        '/maps/layers/{id}',
        '/maps/layers/coords/{id}'
    ],

    'maps_pole_remove' => [
        '/maps/layers/{id}'
    ],

    'maps_site_add' => [
        '/maps/layers'
    ],

    'maps_site_edit' => [
        '/maps/layers/{id}',
        '/maps/layers/coords/{id}',
        '/sites/racks',
        '/sites/racks/{id}',

        '/maps/devices',
        '/maps/devices/{id}',
        '/maps/devices/save-port/{id}',
        '/maps/devices/add-ports/{id}',
        '/maps/devices/change-card-olt-direction/{id}',
        '/maps/connections',
        '/maps/connections/{id}',
        '/maps/connections-multiple/{id}',
        '/maps/connections/cut/{id}',
        '/maps/layers/unassign-route/{id}',
        '/maps/layers/avaiables-routes/{id}',
        '/maps/layers/avaiables-routes',
        '/maps/layers/assign-routes/{id}',
        '/maps/layers/change-route-position/{id}',
        '/maps/layers/create-input/{id}',
        '/maps/layers/update-input/{id}',
        '/maps/layers/update-markers-distance-from-route/{id}',
    ],

    'maps_site_remove' => [
        '/maps/layers/{id}'
    ],

    'maps_building_add' => [
        '/maps/layers'
    ],

    'maps_building_edit' => [
        '/maps/layers/{id}',
        '/maps/layers/coords/{id}'
    ],

    'maps_building_remove' => [
        '/maps/layers/{id}'
    ],

    'maps_client_add' => [
        '/maps/layers'
    ],

    'maps_client_edit' => [
        '/maps/layers/{id}',
        '/maps/layers/coords/{id}'
    ],

    'maps_client_remove' => [
        '/maps/layers/{id}'
    ],

    'maps_note_add' => [
        '/maps/layers'
    ],

    'maps_note_edit' => [
        '/maps/layers/{id}',
        '/maps/layers/coords/{id}'
    ],

    'maps_note_remove' => [
        '/maps/layers/{id}'
    ],

    //Gestión de red
    'mikrotik_sync_view_dashboard' => [
        '/red/mikrotik-sync',
        '/red/mikrotik-sync/api/servicios',
    ],
    'mikrotik_sync_retry' => [
        '/red/mikrotik-sync/api/servicios/{tipo}/{id}/reintentar',
    ],
    'router_view_router' => ['/red/router', '/red/router/table', '/red/router/listar', '/red/router/mikrotik/table', '/red/router/mikrotik/read-notification/{id}', '/configuracion/service_in_address_list'],
    'router_add_router' => [
        '/red/router/crear',
        '/red/router/add',
        '/red/router/success/{id}',
        '/red/router/mikrotik/crear/{id}',
        '/red/router/mikrotik/config/crear/{id}'
    ],
    'router_edit_router' => [
        '/red/router/editar/{id}',
        '/red/router/update/{id}',
        '/red/router/success/{id}',
        '/red/router/mikrotik/editar/{id}',
        '/red/router/mikrotik/update/{id}',
        '/red/router/mikrotik/config/editar/{id}',
        '/red/router/mikrotik/config/update/{id}',
        '/red/router/mikrotik/config/crear/{id}',
        '/red/router/mikrotik/cleantails',
        '/status-by-router/{id}',
        '/remove-rules-by-router/{id}',
        '/create-rules-by-router/{id}',
        '/request-clone-client-to-mikrotik/{id}'
    ],
    'router_delete_router' => [
        '/red/router/destroy/{id}',
        '/red/router/mikrotik/config/destroy/{id}',
        '/red/router/mikrotik/destroy/{id}'
    ],

    'ipv4_view_ipv4' => [
        '/red/ipv4',
        '/red/ipv4/table',
        '/red/ipv4/listar',
        '/red/ipv4/calculator'
    ],
    'ipv4_add_ipv4' => [
        '/red/ipv4/crear',
        '/red/ipv4/add'
    ],
    'ipv4_edit_ipv4' => [
        '/red/ipv4/editar/{id}',
        '/red/ipv4/update/{id}',
        '/red/ipv4/success',
        '/red/ipv4/ver/{id}',
        '/red/ipv4/network/{id}',
        '/red/ipv4/ip/table',
        '/red/ipv4/ip/update/{id}'
    ],
    'ipv4_delete_ipv4' => [
        '/red/ipv4/destroy/{id}'
    ],

    'red.discrepancias.ver' => [
        '/red/discrepancias-sn',
        '/red/discrepancias-sn/{categoria}',
        '/red/discrepancias-sn/{categoria}/export',
    ],

    //Actividades Programadas
    //Proyectos
    'scheduling_project_view_project' => [
        '/scheduling/project',
        '/scheduling/project/table',
        '/scheduling/task/get-list-template-verification-by-task/{id}',
        '/configuracion/template-task/get-data-template/{id}',
        '/scheduling/project/{project}/users',
        '/scheduling/project/{project}/teams',
    ],
    'scheduling_project_create' => [
        '/scheduling/project/add'
    ],
    'scheduling_project_update' => [
        '/scheduling/project/update/{id}',
        '/scheduling/project/{project}/teams',
    ],
    'scheduling_project_delete' => [
        '/scheduling/project/destroy/{id}'
    ],
    //Tareas
    'task_view_full_task' => [
        '/scheduling/task',
        '/scheduling/task/table',
        '/scheduling/task/add',
        '/scheduling/task/horario',
        '/scheduling/task/update/{id}',
        '/scheduling/task/editar/{id}',
        '/scheduling/task/update-task-to-calendar',
        '/scheduling/task/destroy/{id}',
        '/scheduling/task/calendar',
        '/scheduling/task/update-task-to-calendar',
        '/scheduling/task/add_note/{id}',
        '/scheduling/task/get-notes-by-task/{id}',
        '/scheduling/task/get-data-task/{id}',
        '/scheduling/task/read-notification/{id}',
        '/scheduling/task/unread-notification/{id}',
        '/scheduling/task/show-archived',
        '/scheduling/task/download-file/{id}',
        '/scheduling/task/upload-file/{id}',
        '/scheduling/task/remove-file/{id}',
        '/configuracion/list-template-verification/get-check-list-template/{id}',

    ],

    'task_view_archived_task' => [
        '/scheduling/task/show-archived'
    ],
    'task_archive_task' => [
        '/scheduling/task/archived/{id}',
        // B4 (UNI-T): la ruta real es archive/{id}; solo se mapea con el interruptor encendido.
        ...((bool) env('UNIFICACION_SCHEDULING_B4', false) ? ['/scheduling/task/archive/{id}'] : []),
    ],

    'task_view_task' => [
        '/scheduling/task',
        '/scheduling/task/table'
    ],
    'task_add_task' => [
        '/scheduling/task/add'
    ],
    'task_edit_task' => [
        '/scheduling/task/update/{id}',
        '/scheduling/task/editar/{id}',
        '/scheduling/task/update-task-to-calendar',
        '/scheduling/task/add_note/{id}',
        '/scheduling/task/get-notes-by-task/{id}',
        '/scheduling/task/get-data-task/{id}',
        '/scheduling/task/download-file/{id}',
        '/scheduling/task/upload-file/{id}',
        '/scheduling/task/remove-file/{id}'
    ],
    'task_delete_task' => [
        '/scheduling/task/destroy/{id}'
    ],

    'task_filter_project' => [],
    'task_filter_status' => [],
    'task_filter_partner' => [],
    'task_filter_assigned_to' => [],
    'task_filter_filter' => [],

    //Calendario
    'scheduling_view_calendar' => [
        '/scheduling/task/calendar',
        '/scheduling/task/update-task-to-calendar'
    ],
    'calendar_filter_project' => [],
    'calendar_filter_status' => [],
    'calendar_filter_partner' => [],
    'calendar_filter_assigned_to' => [],
    'calendar_filter_filter' => [],

    //Plantillas de tareas (alias que redirige a /configuracion/template-task)
    'templatetask_view_templatetask' => [
        '/scheduling/task-templates',
    ],

    //Administracion
    'admin_view_module' => ['/administracion'],

    'state_view_state' => ['/administracion/estado', '/administracion/estado/table'],
    'state_add_state' => ['/administracion/estado/add'],
    'state_edit_state' => ['/administracion/estado/editar/{id}', '/administracion/estado/update/{id}'],
    'state_delete_state' => ['/administracion/estado/destroy/{id}'],

    'municipality_view_municipality' => ['/administracion/municipio', '/administracion/municipio/table'],
    'municipality_add_municipality' => ['/administracion/municipio/add'],
    'municipality_edit_municipality' => ['/administracion/municipio/editar/{id}', '/administracion/municipio/update/{id}'],
    'municipality_delete_municipality' => ['/administracion/municipio/destroy/{id}'],

    'colony_view_colony' => ['/administracion/colonia', '/administracion/colonia/table'],
    'colony_add_colony' => ['/administracion/colonia/add'],
    'colony_edit_colony' => ['/administracion/colonia/editar/{id}', '/administracion/colonia/update/{id}'],
    'colony_delete_colony' => ['/administracion/colonia/destroy/{id}'],

    //inventario
    'inventario.ver_costos' => ['/inventory/costos/{id}', '/inventory/merma_tecnico/valor', '/inventory/costos/instalacion/{tareaId}'],
    'inventory_view_inventory' => [
        '/inventory',
        '/inventory/tablero', // #2517
        '/inventory/tablero/datos', // #2517
        '/inventory/inventory_store/get-all',
        '/inventory/store_zone/get-store-zones-by-store/{id}',
        '/inventory/inventory_item_stock/change_stock',
        '/inventory/inventory_item/add_movement'
    ],
    'inventory_item_view_inventory_item' => [
        '/inventory/consumo_plantilla/{tipo}',
        '/inventory/inventory_item',
        '/inventory/inventory_item/table',
        '/inventory/inventory_item_stock',
        '/inventory/inventory_item_stock/table',
        '/inventory/inventory_item_stock/get_media_by_item/{id}',
        '/inventory/inventory_item_stock/catalogo',
        '/inventory/inventory_item_stock/catalogo/{id}',
        '/inventory/inventory_item_custom/items/{id}',
        '/inventory/inventory_item_custom/table',
        '/inventory/articulo/{id}', // #2518
        '/inventory/articulo/opciones', // #2518
        '/inventory/articulo/zonas/{almacenId}', // #2518
        '/inventory/articulo/{id}/general', // #2518
        '/inventory/articulo/{id}/fotos', // #2518
        '/inventory/articulo/{id}/existencias', // #2518
        '/inventory/articulo/{id}/ingresos', // #2518
        '/inventory/articulo/ingreso/{movId}/adjunto', // #2605
        '/inventory/articulo/{id}/proveedores', // #2518
        '/inventory/articulo/{id}/caracteristicas', // #2540
    ],
    'inventory_item_add_inventory_item' => [
        '/inventory/inventory_item/add',
        '/inventory/inventory_item_stock/add',
        'inventory/inventory_item/add-custom',
        '/inventory/articulo/nuevo', // #2518
        '/inventory/articulo/guardar', // #2518
    ],
    'inventory_item_edit_inventory_item' => [
        '/inventory/consumo_plantilla/guardar/{tipo}',
        '/inventory/inventory_item/editar/{id}',
        '/inventory/inventory_item/update/{id}',
        '/inventory/inventory_item_stock/editar/{id}',
        '/inventory/inventory_item_stock/update/{id}',
        '/inventory/inventory_item_stock/upload_media',
        '/inventory/inventory_item_stock/delete_media/{id}',
        '/inventory/store_zone/search',
        '/inventory/store_zone/get-by-id/{id}',
        '/inventory/store_zone/update-zone',
        '/inventory/articulo/{id}/guardar', // #2518
        '/inventory/articulo/ingreso', // #2518
        '/inventory/articulo/ingreso/{movId}/adjunto/cambiar', // #2605
        '/inventory/articulo/ingreso/{movId}/adjunto/quitar', // #2605
        '/inventory/articulo/{id}/fotos/subir', // #2518
        '/inventory/articulo/{id}/fotos/ordenar', // #2518
        '/inventory/articulo/{id}/caracteristicas/agregar', // #2540
        '/inventory/articulo/{id}/caracteristicas/ordenar', // #2540
        '/inventory/articulo/{id}/caracteristicas/{carId}/guardar', // #2540
        '/inventory/articulo/{id}/caracteristicas/{carId}/quitar', // #2540

    ],
    'inventory_item_delete_inventory_item' => [
        '/inventory/inventory_item/destroy/{id}',
        '/inventory/inventory_item_stock/destroy/{id}'
    ],

    'inventory_item_type_view_inventory_item_type' => [
        '/inventory/inventory_item_type',
        '/inventory/inventory_item_type/table'
    ],

    'inventory_item_type_add_inventory_item_type' => [
        '/inventory/inventory_item_type/add'
    ],
    'inventory_item_type_edit_inventory_item_type' => [
        '/inventory/inventory_item_type/editar/{id}',
        '/inventory/inventory_item_type/update/{id}'
    ],
    'inventory_item_type_delete_inventory_item_type' => [
        '/inventory/inventory_item_type/destroy/{id}'
    ],

    'inventory_movement_view_inventory_movement' => [
        '/inventory/inventory_movement',
        '/inventory/inventory_movement/table',
        '/inventory/inventory_movement/ver/{id}',
        '/inventory/consumo_plantilla', // #2495
        '/inventory/consumo_plantilla/opciones', // #2495
        '/inventory/consumo_plantilla/{tipo}', // #2495: lectura para la pantalla (guardar sigue en inventory_item_edit_inventory_item)
        '/inventory/merma_tecnico',
        '/inventory/merma_tecnico/datos',
        '/inventory/merma_tecnico/opciones',
        '/inventory/merma_tecnico/exportar',
        '/inventory/reporte_semanal',
        '/inventory/reporte_semanal/datos',
        '/inventory/conteos',
        '/inventory/conteos/datos',
        '/inventory/conteos/opciones',
        '/inventory/conteos/sugerencias',
        '/inventory/conteos/{id}',
        '/inventory/por_reabastecer',
        '/inventory/por_reabastecer/datos',
        '/inventory/por_reabastecer/exportar',
        '/inventory/entregas',
        '/inventory/entregas/datos',
        '/inventory/entregas/{id}/comprobante',
        '/inventory/entregas_colaborador',
        '/inventory/entregas_colaborador/datos',
        '/inventory/cambios_desgaste',
        '/inventory/cambios_desgaste/datos'
    ],
    // #2537 — el colaborador confirma o rechaza lo que se le entrega (panel del portal de Talento)
    'portal.colaborador' => [
        '/inventory/entregas_colaborador/mias',
        '/inventory/entregas_colaborador/{id}/aceptar',
        '/inventory/entregas_colaborador/{id}/rechazar',
        // #2538 — «Mi inventario» del colaborador (self-scoped)
        '/inventory/mi_inventario/datos',
        '/inventory/mi_inventario/devolver/{lineaId}',
        '/inventory/mi_inventario/cambio/{itemId}',
        // #2542 — cambio por desgaste del colaborador
        '/inventory/cambios_desgaste/mias',
        '/inventory/cambios_desgaste/solicitar'
    ],
    'inventory_movement_add_inventory_movement' => [
        '/inventory/inventory_movement/add',
        '/inventory/conteos/crear',
        '/inventory/conteos/{id}/capturar',
        '/inventory/conteos/{id}/cerrar',
        '/inventory/conteos/{id}/cancelar',
        '/inventory/conteos/{id}/aprobar',
        '/inventory/conteos/{id}/revertir',
        '/inventory/entregas/opciones',
        '/inventory/entregas/disponibles', // #2616
        '/inventory/entregas/{id}/cancelar',
        '/inventory/entregas_colaborador/opciones',
        '/inventory/entregas_colaborador/{id}/codigo',
        '/inventory/entregas_colaborador/{id}/excepcion',
        '/inventory/entregas_colaborador/{id}/cancelar',
        '/inventory/cambios_desgaste/opciones',
        '/inventory/cambios_desgaste/custodia',
        '/inventory/cambios_desgaste/{id}/procesar',
        '/inventory/cambios_desgaste/{id}/rechazar'
    ],
    'inventory_movement_edit_inventory_movement' => [
        '/inventory/inventory_movement/editar/{id}',
        '/inventory/inventory_movement/update/{id}',
        '/inventory/inventory_movement/corregir/{id}'
    ],
    'inventory_movement_delete_inventory_movement' => [
        '/inventory/inventory_movement/destroy/{id}'
    ],


    // 2-dic-2026: scope-status no estaba en el mapa y le daba 403 a todo el que no es súper administrador (la lista
    // de almacenes salía vacía).
    'inventory_store_view_inventory_store' => ['/inventory/inventory_store', '/inventory/almacenes/{id}/zonas', '/inventory/almacenes/{id}/zonas/datos', '/inventory/inventory_store/table', '/inventory/inventory_store/scope-status', '/inventory/inventory_store/{id}/members', '/inventory/inventory_store/{id}/members/{userId}/remove', '/inventory/inventory_store/{id}/member-candidates', '/inventory/inventory_store/{id}/mi-nivel'],
    'inventory_store_add_inventory_store' => ['/inventory/inventory_store/add', '/inventory/almacenes/nuevo', '/inventory/almacenes/personas'],
    'inventory_store_edit_inventory_store' => [
        '/inventory/reporte_semanal/ajustes','/inventory/por_reabastecer/nivel','/inventory/inventory_store/editar/{id}', '/inventory_store/update/{id}', '/inventory/inventory_store/update/{id}', '/inventory/almacenes/{id}/editar', '/inventory/almacenes/{id}/datos', '/inventory/almacenes/personas'],
    'inventory_store_delete_inventory_store' => ['/inventory/inventory_store/destroy/{id}'],

    //inventario
    'inventory_item_custom_model_view_inventory_item_custom_model' => [
        '/inventory/inventory_item_custom_model',
        '/inventory/inventory_item_custom_model/table',
    ],
    'inventory_item_custom_model_add_inventory_item_custom_model' => [
        '/inventory/inventory_item_custom_model/add'
    ],
    'inventory_item_custom_model_edit_inventory_item_custom_model' => [
        '/inventory/inventory_item_custom_model/editar/{id}',
        '/inventory/inventory_item_custom_model/update/{id}'
    ],
    'inventory_item_custom_model_delete_inventory_item_custom_model' => [
        '/inventory/inventory_item_custom_model/destroy/{id}'
    ],

    'supervision_store' => [
        '/inventory',
        '/inventory/inventory_store/get-all',
        '/inventory/store_zone/get-store-zones-by-store/{id}',
        '/inventory/inventory_item_stock/change_stock',
        '/inventory/inventory_item/add_movement',
        '/inventory/inventory_item',
        '/inventory/inventory_item/table',
        '/inventory/inventory_item_stock',
        '/inventory/inventory_item_stock/table',
        '/inventory/inventory_item/add',
        '/inventory/inventory_item_stock/add',
        '/inventory/inventory_item/editar/{id}',
        '/inventory/inventory_item/update/{id}',
        '/inventory/inventory_item_stock/editar/{id}',
        '/inventory/inventory_item_stock/update/{id}',
        '/inventory/inventory_item/destroy/{id}',
        '/inventory/inventory_item_stock/destroy/{id}',
        '/inventory/inventory_item_type',
        '/inventory/inventory_item_type/table',
        '/inventory/inventory_item_type/add',
        '/inventory/inventory_item_type/editar/{id}',
        '/inventory/inventory_item_type/update/{id}',
        '/inventory/inventory_item_type/destroy/{id}',
        '/inventory/inventory_movement',
        '/inventory/inventory_movement/table',
        '/inventory/inventory_movement/add',
        '/inventory/inventory_movement/editar/{id}',
        '/inventory/inventory_movement/update/{id}',
        '/inventory/inventory_movement/destroy/{id}',
        '/inventory/inventory_store/my-store/{id}',
        '/inventory/inventory_item_stock/get_media_by_item/{id}',
        '/inventory/inventory_item_stock/upload_media',
        '/inventory/inventory_item_stock/delete_media/{id}',
        '/inventory/store_zone/search',
        '/inventory/store_zone/get-by-id/{id}',
        '/inventory/store_zone/update-zone',
        '/inventory/inventory_item_custom_model',
        '/inventory/inventory_item_custom_model/table',
        '/inventory/inventory_item_custom_model/add',
        '/inventory/inventory_item_custom_model/editar/{id}',
        '/inventory/inventory_item_custom_model/update/{id}',
        '/inventory/inventory_item_custom_model/destroy/{id}',
        '/inventory/inventory_item/add-custom',
        '/inventory/supplier',
        '/inventory/supplier/table',
        '/inventory/supplier/show/{id}',
        '/inventory/supplier/get-all',
        '/inventory/supplier/get-by-id/{id}',
        '/inventory/supplier-invoice',
        '/inventory/supplier-invoice/table',
        '/inventory/supplier-invoice/show/{id}',
        '/inventory/supplier-invoice/receive/{id}',
        '/inventory/supplier/{supplierId}/vendors',
        '/inventory/supplier/{supplierId}/vendors/get-all',
        '/inventory/supplier/{supplierId}/product-prices',
        '/inventory/supplier/product-prices/get-price-for-item',
        '/inventory/supplier/{supplierId}/table'

    ],

    // Suppliers
    'inventory_supplier_view_supplier' => [
        '/inventory/proveedores/ficha/{id}', // #2539
        '/inventory/proveedores/ficha/{id}/{seccion}', // #2539
        '/inventory/supplier',
        '/inventory/supplier/show/{id}',
        '/inventory/supplier/get-all',
        '/inventory/supplier/get-by-id/{id}',
        '/inventory/supplier/table',
        '/inventory/supplier/{supplierId}/vendors',
        '/inventory/supplier/{supplierId}/vendors/get-all',
        '/inventory/supplier/{supplierId}/product-prices',
        '/inventory/supplier/product-prices/get-price-for-item',
    ],
    'inventory_supplier_add_supplier' => [
        '/inventory/supplier/add',
        '/inventory/supplier/{supplierId}/vendors/add',
        '/inventory/supplier/{supplierId}/product-prices/add',
    ],
    'inventory_supplier_edit_supplier' => [
        '/inventory/proveedores/ficha/{id}/ubicacion', // #2541
        '/inventory/supplier/update/{id}',
        '/inventory/supplier/{supplierId}/vendors/update/{vendorId}',
        '/inventory/supplier/{supplierId}/product-prices/update/{priceId}',
    ],
    'inventory_supplier_delete_supplier' => [
        '/inventory/supplier/destroy/{id}',
        '/inventory/supplier/{supplierId}/vendors/destroy/{vendorId}',
        '/inventory/supplier/{supplierId}/product-prices/destroy/{priceId}',
    ],

    // Supplier Invoices
    'inventory_supplier_invoice_view_supplier_invoice' => [
        '/inventory/compras', // #2612
        '/inventory/compras/datos', // #2612
        '/inventory/compras/{id}', // #2612
        '/inventory/compras/{id}/datos', // #2612
        '/inventory/supplier-invoice',
        '/inventory/supplier-invoice/create',
        '/inventory/supplier-invoice/show/{id}',
        '/inventory/supplier-invoice/table',
        '/inventory/supplier-invoice/receive/{id}',
    ],
    'inventory_supplier_invoice_add_supplier_invoice' => [
        '/inventory/supplier-invoice/add',
    ],
    'inventory_supplier_invoice_edit_supplier_invoice' => [
        '/inventory/compras/{id}/recepcion', // #2612
        '/inventory/compras/{id}/abono', // #2612
        '/inventory/compras/{id}/renglon/{renglon}/cerrar-pendiente', // #2612
        '/inventory/proveedores/ingreso', // #2539 (GET pantalla y POST registrar)
        '/inventory/proveedores/ingreso/opciones', // #2539
        '/inventory/proveedores/ingreso/articulos', // #2539
        '/inventory/proveedores/renglon/{renglon}/pagado', // #2541 (solo informativo)
        '/inventory/proveedores/renglon/{renglon}/recogido', // #2541
        '/inventory/supplier-invoice/update/{id}',
        '/inventory/supplier-invoice/receive/{id}',
    ],
    // #2612 — cancelar abono o recepción (permiso propio; solo super-administrator y DESARROLLADOR al crearse).
    'inventory_supplier_invoice_cancelar_movimiento' => [
        '/inventory/compras/{id}/recepcion/{recepcion}/cancelar',
        '/inventory/compras/{id}/abono/{abono}/cancelar',
    ],
    'inventory_supplier_invoice_delete_supplier_invoice' => [
        '/inventory/supplier-invoice/destroy/{id}',
    ],

    // Supplier Vendors
    'inventory_supplier_vendors_view_supplier_vendors' => [
        '/inventory/supplier/{supplierId}/vendors',
        '/inventory/supplier/{supplierId}/vendors/create',
        '/inventory/supplier/{supplierId}/vendors/get-all',
        '/inventory/supplier/{supplierId}/table'
    ],
    'inventory_supplier_vendors_add_supplier_vendors' => [
        '/inventory/supplier/{supplierId}/vendors/add',
    ],
    'inventory_supplier_vendors_edit_supplier_vendors' => [
        '/inventory/supplier/{supplierId}/vendors/update/{vendorId}',
    ],
    'inventory_supplier_vendors_delete_supplier_vendors' => [
        '/inventory/supplier/{supplierId}/vendors/destroy/{vendorId}',
    ],

    // Inventory Valuation
    'inventory_valuation_view_inventory_valuation' => [
        '/inventory/inventory-valuation',
        '/inventory/inventory-valuation/data',
    ],

    // Data Plan Promotions
    'view_data_plan_promotion' => [
        '/configuracion/data-plan-promotions',
        '/configuracion/data-plan-promotions/data',
    ],
    'add_data_plan_promotion' => [
        '/configuracion/data-plan-promotions/store',
    ],
    'edit_data_plan_promotion' => [
        '/configuracion/data-plan-promotions/update/{id}',
    ],
    'delete_data_plan_promotion' => [
        '/configuracion/data-plan-promotions/destroy/{id}',
    ],

    //Metodo de Pago
    'method_payment_view_method_payment' => [
        '/administracion/metotdo-de-pago',
        '/administracion/metotdo-de-pago/table',
    ],
    'method_payment_add_method_payment' => [
        '/administracion/metotdo-de-pago/add',
    ],
    'method_payment_edit_method_payment' => [
        '/administracion/metotdo-de-pago/editar/{id}',
        '/administracion/metotdo-de-pago/update/{id}',
    ],
    'method_payment_delete_method_payment' => [
        '/administracion/metotdo-de-pago/destroy/{id}',
    ],

    //Ift
    'ift_view_ift' => [
        '/administracion/ift/table',
        '/administracion/ift',
    ],
    'ift_edit_ift' => [
        '/administracion/ift/editar/{id}',
        '/administracion/ift/update/{id}'
    ],
    'ift_add_ift' => [
        '/administracion/ift/add'
    ],
    'ift_delete_ift' => [
        '/administracion/ift/destroy/{id}'
    ],

    //views
    'admin_view_meganet' => [
        ///Socios
        '/administracion/socios',
        '/administracion/socios/add',
        '/administracion/socios/editar/{id}',
        '/administracion/socios/update/{id}',
        '/administracion/socios/destroy/{id}',
        '/administracion/socios/table',
        ///Ubicaciones
        '/administracion/ubicacion',
        '/administracion/ubicacion/add',
        '/administracion/ubicacion/editar/{id}',
        '/administracion/ubicacion/update/{id}',
        '/administracion/ubicacion/destroy/{id}',
        '/administracion/ubicacion/table',

    ],

    //Registros
    'admin_view_registers' => [],

    //Informacion
    'admin_view_information' => [
        //Logs
        '/administracion/activity_log',
        '/administracion/activity_log/table'
    ],

    // Señales minadas de la bitácora (item #1016).
    'auditoria.senales.view' => [
        '/administracion/auditoria-senales',
    ],

    // Matriz de permisos por rol — asignados vs. efectivos (item #9990765/#9990766).
    'auditoria.permisos.ver' => [
        '/administracion/auditoria-permisos-matriz',
        '/administracion/auditoria-permisos-matriz/data',
    ],

    'admin_view_scripts' => [
        '/administracion/show_scripts'
    ],

    //Roles
    'role_view_role' => [
        '/administracion/rol',
        '/administracion/rol/table',
        '/administracion/rol/get-all',
    ],
    'role_add_role' => [
        '/administracion/rol/add',
    ],
    'role_edit_role' => [
        '/administracion/rol/editar-role/{id}',
        '/administracion/rol/update-role/{id}',
    ],
    'role_delete_role' => [
        '/administracion/rol/destroy/{id}',
    ],
    'role_permission_role' => [
        //visual
    ],

    //Usuarios
    'user_view_user' => [
        '/administracion/user',
        '/administracion/user/table',
        '/administracion/user/get-all-users',
        // Catálogos de dirección del formulario de usuario (#2005).
        '/administracion/addresses/states',
        '/administracion/addresses/{id}/municipalities',
        '/administracion/addresses/{id}/colonies',
    ],
    'user_add_user' => [
        '/administracion/user/crear',
        '/administracion/user/create',
        // Catálogos de dirección del formulario de usuario (#2005).
        '/administracion/addresses/states',
        '/administracion/addresses/{id}/municipalities',
        '/administracion/addresses/{id}/colonies',
    ],
    'user_edit_user' => [
        '/administracion/user/{id}/editar',
        '/administracion/user/{id}/update',
        '/administracion/user/get-data-user/{id}',
        '/administracion/user/{id}/bloquear', // #2005
        // Catálogos de dirección del formulario de usuario (#2005).
        '/administracion/addresses/states',
        '/administracion/addresses/{id}/municipalities',
        '/administracion/addresses/{id}/colonies',
    ],
    'user_delete_user' => [
        '/administracion/user/{id}/destroy',
        // #2005: el botón activar/desactivar del listado se muestra con este permiso.
        '/administracion/user/{id}/inactive-or-active',
    ],
    'user_permission_user' => [
        //visual
    ],

    // #2005: rutas del módulo Usuarios sin permiso registrado, ligadas a los permisos que creó #1769. Hoy esos permisos
    // solo los tienen roles que ya pasan sin revisión: no cambia quién entra; delegarlos es decisión de Irving.
    'administracion.permisos.gestionar' => [
        '/administracion/permisos/catalog',
        '/administracion/permisos/get-permission-for-role/{id}',
        '/administracion/permisos/update-permission-for-role/{id}',
        '/administracion/permisos/sync-roles', // el controlador además exige super-administrator
    ],
    'configuracion.procesos_masivos.ejecutar' => [
        '/administracion/clean-all-client-service',
        '/administracion/add-clients-imported-to-mikrotik',
        '/administracion/set-state-municipality-and-colony',
        '/administracion/suspend_clients',
        '/administracion/billing_services',
        '/administracion/billing_services_to_client_active_promise_payment',
        '/administracion/active-schedule-process',
        '/administracion/check-schedule-process',
        '/administracion/rectify_address_list',
    ],

    // Documentation
    'documentation_view_documentation' => [
        '/administracion/documentation/documentation_menu/',
        '/administracion/documentation/documentation_menu/getById/{id}',
        '/administracion/documentation/documentation_menu/get-title/{id}',
        '/administracion/documentation/documentation_submenu/',
        '/administracion/documentation/documentation_submenu/{id}',
        '/administracion/documentation/documentation_content/{submenu_id}/contents',
        // #2017: las mismas lecturas sin la diagonal final, más la tabla y el árbol
        '/administracion/documentation/documentation_menu',
        '/administracion/documentation/documentation_menu/table',
        '/administracion/documentation/documentation_menu/tree',
        '/administracion/documentation/documentation_submenu',
    ],
    'documentation_add_documentation' => [
        '/administracion/documentation/documentation_menu/add',
        '/administracion/documentation/documentation_submenu/add',
        '/administracion/documentation/documentation_content/add',
    ],
    'documentation_edit_documentation' => [
        '/administracion/documentation/documentation_menu/update/{id}',
        '/administracion/documentation/documentation_submenu/update/{id}',
        '/administracion/documentation/documentation_content/update/{id}',
    ],
    'documentation_delete_documentation' => [
        '/administracion/documentation/documentation_menu/destroy/{id}',
        '/administracion/documentation/documentation_submenu/destroy/{id}',
        '/administracion/documentation/documentation_content/delete/{id}',
    ],    
    

    //Sucursales
    'view_sucursal' => [
        '/administracion/sucursal',
        '/administracion/sucursal/table',
    ],
    'add_sucursal' => [
        '/administracion/sucursal/add',
    ],
    'edit_sucursal' => [
        // #2018: aquí había rutas `-role` que no existen; editar/guardar quedaba solo para administradores.
        '/administracion/sucursal/editar/{id}',
        '/administracion/sucursal/update/{id}',
    ],
    'delete_sucursal' => [
        '/administracion/sucursal/destroy/{id}',
    ],

    //Module Manager (/admin/modules)
    'admin_modules' => [
        '/admin/modules',
        '/admin/modules/{slug}/history',
    ],
    'admin_modules_migrate' => [
        '/admin/modules/{slug}/migrate',
    ],
    'admin_modules_toggle' => [
        '/admin/modules/{slug}/toggle',
    ],

    //Configuración
    'config_view_module' => [
        '/configuracion',
        // #2017
        '/admin/configuracion-nueva',
    ],
    'config_view_system' => [
        //Campos adicionales
        '/configuracion/additional-fields',
        '/configuracion/additional-fields/add',
        '/configuracion/additional-fields/editar/{id}',
        '/configuracion/additional-fields/update/{id}',
        '/configuracion/additional-fields/destroy/{id}',
        '/configuracion/additional-fields/table',
        '/configuracion/additional-fields/get-required-value/{id}',
        '/configuracion/additional-fields/update-position-field',

        //Plantillas
        '/configuracion/list-template-verification',
        '/configuracion/list-template-verification/add',
        '/configuracion/list-template-verification/editar/{id}',
        '/configuracion/list-template-verification/update/{id}',
        '/configuracion/list-template-verification/destroy/{id}',
        '/configuracion/list-template-verification/table',
        '/configuracion/list-template-verification/get-check-list-template/{id}',

        '/configuracion/template-task',
        '/configuracion/template-task/add',
        '/configuracion/template-task/editar/{id}',
        '/configuracion/template-task/update/{id}',
        '/configuracion/template-task/destroy/{id}',
        '/configuracion/template-task/table',

        '/administracion/document_template',
        '/administracion/document_template/table',
        '/administracion/document_template/load_content_template',
        '/administracion/document_template/show_content_template',
        '/administracion/document_template/get_variables',
        '/administracion/document_template/add',
        '/administracion/document_template/update/{id}',
        '/administracion/document_template/destroy/{id}',
        '/administracion/document_template/get_data_template/{id}',
        '/administracion/document_type_template',
        '/administracion/document_type_template/add',
        '/administracion/document_type_template/editar/{id}',
        '/administracion/document_type_template/update/{id}',
        '/administracion/document_type_template/destroy/{id}',
        '/administracion/document_type_template/table',
        // #2017
        '/administracion/document_template/show_content_template/{id}',
        //
    ],

    // core-documentos (item #839) — granulares nuevos, en paralelo al legado
    // config_view_system de arriba (fallback OR: cualquiera de los dos abre la
    // ruta). Mismos paths de document_template/document_type_template, partidos
    // por acción CRUD. NO quitar config_view_system de esos paths todavía:
    // decisión de Irving (#978, opción 2) fue marcarlo deprecated con log de
    // advertencia (CheckRoutePermission::logDocumentosLegacyFallbackIfUsed)
    // en vez de retirarlo ya; se revisa el log en 1-2 ciclos antes de retirarlo.
    'documentos.view' => [
        '/administracion/document_template',
        '/administracion/document_template/table',
        '/administracion/document_template/load_content_template',
        '/administracion/document_template/show_content_template',
        '/administracion/document_template/get_variables',
        '/administracion/document_template/get_data_template/{id}',
        '/administracion/document_type_template',
        '/administracion/document_type_template/table',
        // #2017
        '/administracion/document_template/show_content_template/{id}',
    ],
    'documentos.create' => [
        '/administracion/document_template/add',
        '/administracion/document_type_template/add',
    ],
    'documentos.edit' => [
        '/administracion/document_template/update/{id}',
        '/administracion/document_type_template/editar/{id}',
        '/administracion/document_type_template/update/{id}',
    ],
    'documentos.delete' => [
        '/administracion/document_template/destroy/{id}',
        '/administracion/document_type_template/destroy/{id}',
    ],
    // Item #9990572 — permiso separado del CRUD para exportar el acuse de avance en PDF.
    'documentos.template.exportar_acuse' => [
        '/administracion/document_template/acuse/exportar',
    ],
    // Item roadmap #9991221 (decisión de Irving, q1 opción 1): preview de plantillas
    // desde Clientes/CRM vía ruta neutral, separada de Administración.
    'plantillas.preview' => [
        '/plantillas/preview',
    ],

    // #2017: despliegue (redespliegue, reintento y su estado/log).
    'releases.despliegue.gestionar' => [
        '/releases/{id}/redeploy',
        '/releases/deployment/{id}/retry',
        '/releases/deployment/{id}/status',
        '/releases/deployment/{id}/log',
    ],

    // #2017: Configuración. Los *.gestionar (#1769) solo los tienen super-administrator y DESARROLLADOR.
    'service_in_address_list_add_service_in_address_list' => [
        '/configuracion/service_in_address_list/add',
    ],
    'service_in_address_list_edit_service_in_address_list' => [
        '/configuracion/service_in_address_list/editar/{id}',
        '/configuracion/service_in_address_list/update/{id}',
    ],
    'service_in_address_list_delete_service_in_address_list' => [
        '/configuracion/service_in_address_list/destroy/{id}',
        '/configuracion/service_in_address_list/mikrotik-remove-address-list/{id}',
    ],
    'config_view_messages' => [
        '/configuracion/billing-reminder/editar/{id}',
        '/configuracion/email-setting/editar/{id}',
    ],
    'configuracion.cobranza.gestionar' => [
        '/configuracion/billing-reminder/editar/{id}',
        '/configuracion/email-setting/editar/{id}',
        '/configuracion/billing-reminder/update/{id}',
        '/configuracion/email-setting/update/{id}',
        '/configuracion/rules/save-general-config',
        '/configuracion/envios-automaticos',
        '/configuracion/envios-automaticos/estado',
        '/configuracion/envios-automaticos/encender',
        '/configuracion/envios-automaticos/apagar',
        '/configuracion/envios-automaticos/ritmo',
        '/configuracion/envios-automaticos/proforma/encender',
        '/configuracion/envios-automaticos/proforma/apagar',
        '/configuracion/envios-automaticos/proforma/dias',
        '/configuracion/envios-automaticos/depurar/conteo',
        '/configuracion/envios-automaticos/depurar',
        '/configuracion/envios-automaticos/cola',
        '/configuracion/envios-automaticos/cola/listar',
        '/configuracion/envios-automaticos/cola/conteo',
        '/configuracion/envios-automaticos/cola/aplicar',
    ],
    'configuracion.seguridad.gestionar' => [
        '/configuracion/api-movil',
        '/configuracion/api-movil/get',
        '/configuracion/api-movil/update',
        '/configuracion/api-movil/tokens',
        '/configuracion/api-movil/tokens/data',
        '/configuracion/api-movil/tokens/{id}/revoke',
        '/configuracion/api-movil/tokens/revoke-all',
        '/configuracion/api-movil/docs',
        '/configuracion/api-movil/docs/endpoints',
        '/configuracion/api-movil/logs',
        '/configuracion/api-movil/logs/data',
        '/configuracion/api-movil/logs/csv',
        '/configuracion/api/catalogo/catalog',
        '/configuracion/api/catalogo/keys',
        '/configuracion/api/catalogo/keys/{id}',
    ],

    //Principal
    'config_view_main' => [],
    //Finanzas
    'config_view_finance' => [
        //Metodos de Pago
        '/configuracion/metodos-de-pago',
        '/configuracion/metodos-de-pago/get-all-methods',
        '/configuracion/metodos-de-pago/{id}/edit',
        '/configuracion/metodos-de-pago/create',
        '/configuracion/metodos-de-pago/{id}/update',
        '/configuracion/metodos-de-pago/{id}/destroy',

        ///Pago de Deudas Clientes Custom
        '/configuracion/debt-payment-client-recurrent',
        '/configuracion/debt-payment-client-custom',
        '/configuracion/debitcustom',
        '/configuracion/debitcustom/add',
        '/configuracion/debitcustom/editar/{id}',
        '/configuracion/debitcustom/update/{id}',
        '/configuracion/debitcustom/destroy/{id}',
        '/configuracion/debitcustom/table',



    ],

    'config_view_finance_notification' => [
        '/configuracion/finance-notification',
        '/configuracion/finance-notification/get-data-tabs',
        '/configuracion/finance-notification/update/{id}',
        '/configuracion/finance-notification/envio-prefactura', // FR-05 (#539)

    ],

    //Red
    'config_view_network_management' => [
        '/configuracion/nomenclature',
        '/configuracion/nomenclature/table',
        '/configuracion/nomenclature/add',
        '/configuracion/nomenclature/editar/{id}',
        '/configuracion/nomenclature/update/{id}',
        '/configuracion/nomenclature/destroy/{id}',
        '/configuracion/nomenclature/assign_client/{id}',
        '/configuracion/nomenclature/get-nomenclature-by-client/{id}',
        '/configuracion/nomenclature/add-multiple-nomenclatures',
    ],
    'service_in_address_list_view_service_in_address_list' => [
        '/configuracion/service_in_address_list'
    ],

    'nomenclature_view_nomenclature' => [
        '/configuracion/nomenclature',
        '/configuracion/nomenclature/table',
        '/configuracion/nomenclature/get-nomenclature-by-client/{id}',
    ],
    'nomenclature_add_nomenclature' => [
        '/configuracion/nomenclature/add',
        '/configuracion/nomenclature/add-multiple-nomenclatures',
    ],
    'nomenclature_edit_nomenclature' => [
        '/configuracion/nomenclature/editar/{id}',
        '/configuracion/nomenclature/update/{id}',
        '/configuracion/nomenclature/get-nomenclature-by-client/{id}',
        '/configuracion/nomenclature/add-multiple-nomenclatures',
        // #2017
        '/configuracion/nomenclature/change-client',
    ],
    'nomenclature_delete_nomenclature' => [
        '/configuracion/nomenclature/destroy/{id}',
    ],
    //helpdesk
    'config_view_helpdesk' => [],
    //Actividades Programadas
    'config_view_scheduling' => [
        //flujo de trabajo
        '/configuracion/work-flow',
        '/configuracion/work-flow/add',
        '/configuracion/work-flow/editar/{id}',
        '/configuracion/work-flow/update/{id}',
        '/configuracion/work-flow/destroy/{id}',
        '/configuracion/work-flow/table',

        //Comandos
        '/configuracion/command',
        '/configuracion/command/update/{id}',

        //Lista de Plantillas de Verificacion
        '/configuracion/list-template-verification',
        '/configuracion/list-template-verification/add',
        '/configuracion/list-template-verification/editar/{id}',
        '/configuracion/list-template-verification/update/{id}',
        '/configuracion/list-template-verification/destroy/{id}',
        '/configuracion/list-template-verification/table',
        '/configuracion/list-template-verification/get-check-list-template/{id}',
        // #2017
        '/configuracion/team',
        '/configuracion/team/table',
        '/configuracion/team/editar/{id}',
    ],

    //Clientes Potenciales
    'config_view_potencial_customer' => [],
    //INventory
    'config_view_inventory' => [],
    //Intergrations
    'config_view_integrations' => [
        '/integraciones',
        '/integraciones/**',
    ],
    //Voice
    'config_view_voice' => [],
    //Tools
    'config_view_tools' => [
        '/configuracion/tools-import',
        '/configuracion/tools-import/crear',
        '/configuracion/tools-import/create',
        '/configuracion/tools-import/{id}/editar',
        '/configuracion/tools-import/{id}/update',
        '/configuracion/tools-import/destroy/{id}',
        '/configuracion/tools-import/table',
        '/configuracion/tools-import/get-example-for-this-module',
    ],

    'config_view_sales' => [
        '/configuracion/credencial/modificar-credencial',
        '/configuracion/credencial/image-front',
        '/configuracion/credencial/image-back',
        '/configuracion/credencial/image-logo',
        '/configuracion/credencial/upload',
        '/configuracion/medios-de-venta',
        '/configuracion/medios-de-venta/get-mediums-sales',
        '/configuracion/medios-de-venta/{id}/get-by-id',
        '/configuracion/medios-de-venta/create',
        '/configuracion/medios-de-venta/{id}/update',
        '/configuracion/medios-de-venta/{id}/destroy',
        '/configuracion/comisiones/get-types-sellers',
        '/configuracion/comisiones/{id}/get-commissions-pending',
        '/configuracion/comisiones/{id}/get-by-type-seller',
        '/configuracion/comisiones/{id}/get-total-amount-commission',
        '/configuracion/comisiones/{id}/get-commissions-by-seller',
        '/configuracion/comisiones/get-list-commissions-by-seller/{seller_id}',
        '/configuracion/comisiones/{id}/get-details-commission',
        '/configuracion/rules',
        '/configuracion/rules/get-sellers-by-type/{type}',
        '/configuracion/rules/create',
        '/configuracion/rules/store',
        '/configuracion/rules/edit/{id}',
        '/configuracion/rules/update/{id}',
        '/configuracion/rules/destroy/{id}',
        '/configuracion/rules/table',
        '/configuracion/reglas-comisiones',
        '/configuracion/reglas-comisiones/editar/{id_rule}',
        '/configuracion/reglas-comisiones/vendedores/{id_rule}',
        '/configuracion/reglas-comisiones/get-all-rules',
        '/configuracion/reglas-comisiones/get-sellers-by-type/{id_type}',
        '/configuracion/reglas-comisiones/get-sellers/{id_rule}',
        '/configuracion/reglas-comisiones/crear',
        '/configuracion/reglas-comisiones/get-rule-by-id/{id_rule}',
        '/configuracion/reglas-comisiones/get-rule-by-seller/{seller_id}',
        '/configuracion/reglas-comisiones/create',
        '/configuracion/reglas-comisiones/update/{id_rule}',
        '/configuracion/reglas-comisiones/delete/{id_rule}',
        '/configuracion/tipos-vendedores',
        '/configuracion/tipos-vendedores/get-all-types',
        '/configuracion/tipos-vendedores/{id}/edit',
        '/configuracion/tipos-vendedores/create',
        '/configuracion/tipos-vendedores/{id}/update',
        '/configuracion/tipos-vendedores/{id}/destroy',
        '/configuracion/estados-vendedores',
        '/configuracion/estados-vendedores/get-all-status',
        '/configuracion/estados-vendedores/{id}/edit',
        '/configuracion/estados-vendedores/create',
        '/configuracion/estados-vendedores/{id}/update',
        '/configuracion/estados-vendedores/{id}/destroy',
        '/configuracion/metodos-de-pago',
        '/configuracion/metodos-de-pago/get-all-methods',
        '/configuracion/metodos-de-pago/{id}/edit',
        '/configuracion/metodos-de-pago/create',
        '/configuracion/metodos-de-pago/{id}/update',
        '/configuracion/metodos-de-pago/{id}/destroy',
        '/configuracion/rangos-venta',
        '/configuracion/rangos-venta/get-all-ranges-sales',
        '/configuracion/rangos-venta/sector-one',
        '/configuracion/rangos-venta/sector-two',
        '/configuracion/rangos-venta/sector-three',
        '/configuracion/rangos-venta/{id}/edit',
        '/configuracion/rangos-venta/{id}/update',
        // #2017
        '/configuracion/rules/general-config',
        '/configuracion/rules/get-all',
    ],

    'company_information_view_company_information' => [
        '/configuracion/company-information',
        '/configuracion/company-information/get-data-company',
    ],
    'company_information_add_company_information' => [
        '/configuracion/company-information/add',
    ],
    'company_information_edit_company_information' => [
        '/configuracion/company-information/editar/{id}',
        '/configuracion/company-information/update/{id}',
    ],
    'company_information_delete_company_information' => [
        '/configuracion/company-information/destroy/{id}',
    ],


    //Google Maps
    'config_view_google_maps' => [
        '/configuracion/credenciales-google-maps',
        '/configuracion/credenciales-google-maps/edit',
        '/configuracion/credenciales-google-maps/create',
        '/configuracion/credenciales-google-maps/{id}/update',
        '/configuracion/credenciales-google-maps/{id}/destroy',
    ],

    'recurring_debts_payments_custom_view' => ['/configuracion/debitcustom', '/configuracion/debitcustom/table'],
    'recurring_debts_payments_custom_add' => ['/configuracion/debitcustom/add'],
    'recurring_debts_payments_custom_edit' => ['/configuracion/debitcustom/editar/{id}', '/configuracion/debitcustom/update/{id}'],
    'recurring_debts_payments_custom_destroy' => ['/configuracion/debitcustom/destroy/{id}'],


    'inbox_view_inbox' => [
        '/message/inbox',
        '/message/get-data-tabs',
        '/message/reminder/table',
        '/message/payment_email/table',
        '/message/invoice_email',
        '/message/invoice_email/table'
    ],
    'inbox_send_message' => [
        '/message/reminder/send_message',
        '/message/payment_email/send_message',
        '/message/invoice_email/send_message'
    ],

    // Smart Import/Export (addon-smart-import-export)
    'smart_import_view' => [
        '/configuracion/smart-import',
        '/configuracion/smart-import-export',
        '/configuracion/smart-import-export/history',
        '/configuracion/smart-import-export/log/{id}',
        '/configuracion/smart-import-export/log/{id}/download',
    ],
    'smart_import_execute' => [
        '/configuracion/smart-import/upload',
        '/configuracion/smart-import/analysis-status/{token}',
        '/configuracion/smart-import/preview',
        '/configuracion/smart-import/execute',
        '/configuracion/smart-import/status/{jobId}',
    ],
    'smart_export_view' => [
        '/configuracion/smart-export',
        '/configuracion/smart-export/modules',
        '/configuracion/smart-import-export',
        '/configuracion/smart-import-export/history',
        '/configuracion/smart-import-export/log/{id}',
        '/configuracion/smart-import-export/log/{id}/download',
    ],
    'smart_export_execute' => [
        '/configuracion/smart-export/generate',
        '/configuracion/smart-export/download/{token}',
    ],

    // Manual de Usuario (addon-manual)
    'manual_view' => [
        '/manual',
        '/api/manual/sections',
        '/api/manual/sections/{slug}',
    ],
    'manual_generate' => [
        '/api/manual/generate',
    ],

    // Manual General de la Empresa (addon-empresa) — #838 lo vuelve editable
    'empresa_manual_view' => [
        '/empresa/manual',
        '/empresa/manual/pdf',
        '/empresa/manual/api/data',
    ],
    'empresa_manual_create' => [
        '/empresa/manual/api/chapters',
        '/empresa/manual/api/sections',
    ],
    'empresa_manual_edit' => [
        '/empresa/manual/api/chapters/{id}',
        '/empresa/manual/api/chapters/reorder',
        '/empresa/manual/api/sections/{id}',
        '/empresa/manual/api/sections/reorder',
    ],
    'empresa_manual_delete' => [
        '/empresa/manual/api/chapters/{id}/eliminar',
        '/empresa/manual/api/sections/{id}/eliminar',
    ],
    'empresa_manual_publish' => [
        '/empresa/manual/api/sections/{id}/publicar',
    ],

    // Pagos SPEI / OpenPay
    'payments_manage_providers' => [
        '/finanzas/metodos-pago',
        '/finanzas/payment-providers',
        '/finanzas/payment-providers/{id}',
    ],
    'payments_assign_clabe' => [
        '/finanzas/clients/{id}/clabe',
        '/finanzas/clients/{id}/assign-clabe',
    ],
    'payments_view_receipts' => [
        '/finanzas/payments/{id}/receipt',
        '/finanzas/payments/{payment}/receipt/{receipt}/download',
    ],
    // Captura de pago reportado por mostrador (Paso 2, ManualPaymentController) — el permiso
    // ya estaba creado y asignado a Mostrador, pero nunca se registró aquí: el middleware
    // check_route_permission bloqueaba la pantalla en silencio (redirige a "/") para cualquiera
    // sin bypass de admin. Afectaba a las dos usuarias reales del puesto (Diana/Ariana), que
    // solo cargan el rol Mostrador. Hallazgo item roadmap (verificación permisos Mostrador,
    // 2026-10-08) — commiteado ayer en una rama (fix/payments-captura-pago-route-permission)
    // que nunca se mergeó a main, así que el bug seguía vivo hoy. Reaplicado 2026-10-09.
    'payments_capture_manage' => [
        '/finanzas/captura-pago',
        '/finanzas/captura-pago/buscar-cliente',
        '/finanzas/captura-pago/{id}/comprobante',
    ],

    // Cola de conciliación (motor de cobro nativo)
    'reconciliation_view' => [
        '/finanzas/conciliacion',
        '/finanzas/conciliacion/list',
    ],
    'reconciliation_resolve' => [
        '/finanzas/conciliacion/{id}/resolver',
        '/finanzas/conciliacion/{id}/descartar',
    ],

    // ══════════════════════════════════════════════════════════════════════════
    // DASHBOARD — fix acceso post-login para usuarios no-admin
    // ══════════════════════════════════════════════════════════════════════════
    // (reemplaza los [] vacíos — necesitamos patch AQUÍ porque la clave ya existe arriba;
    //  en el Paso C se corrige la clave original)

    // ══════════════════════════════════════════════════════════════════════════
    // VoIP (addon-voip)
    // ══════════════════════════════════════════════════════════════════════════
    'voip.view' => [
        '/voip',
        '/voip/troncales',
        '/voip/troncales/data',
        '/voip/probar-conexion',
    ],
    'voip.troncales.view' => [
        '/voip/troncales',
        '/voip/troncales/data',
        '/voip/troncales/estados',
        '/voip/troncales/{troncal}/verificar',
        '/voip/probar-conexion',
        '/voip/troncales/{troncal}',
        '/voip/troncales/{troncal}/provisionar',
        '/voip/troncales/{troncal}/desprovisionar',
    ],
    'voip.extensiones.view' => [
        '/voip/extensiones',
        '/voip/extensiones/data',
        '/voip/extensiones/usuarios',
        '/voip/extensiones/{extension}/verificar',
        '/voip/extensiones/{extension}',
        '/voip/extensiones/{extension}/provisionar',
        '/voip/extensiones/{extension}/desprovisionar',
    ],
    'voip.grupos.view' => [
        '/voip/grupos-timbrado',
        '/voip/grupos-timbrado/data',
        '/voip/grupos-timbrado/extensiones-disponibles',
        '/voip/grupos-timbrado/{grupoTimbrado}',
    ],
    'voip.ia-bot.view' => [
        '/voip/ia-bot',
        '/voip/ia-bot/config',
        '/voip/ia-bot/estado',
        '/voip/ia-bot/probar',
        '/voip/ia-bot/escuchar',
        '/voip/ia-bot/conversaciones',
        '/voip/ia-bot/leads',
        '/voip/ia-bot/kb',
        '/voip/ia-bot/leads/{lead}',
        '/voip/ia-bot/kb/{kb}',
    ],

    // ══════════════════════════════════════════════════════════════════════════
    // Flotas (addon-flotas)
    // ══════════════════════════════════════════════════════════════════════════
    'fleet.view' => [
        '/flotas',
        '/flotas/nuevo',
        '/flotas/{id}',
        '/flotas/api/conductores/{id}', // #920 — ficha del conductor (solo API)
        '/flotas/api/**',           // todos los GET de API de flotas
    ],
    'fleet.clients.view' => [
        '/flotas/clientes',
        '/flotas/clientes/{id}',
        '/flotas/api/clientes-flota',
        '/flotas/api/clientes-flota/{clientId}',
    ],
    'fleet.clients.manage' => [
        '/flotas/api/clientes-flota/{clientId}/vehiculos/{id}/gps',
    ],
    'fleet.gps.view' => [
        '/flotas/mapa',
        '/flotas/api/gps/flota',
        '/flotas/api/vehiculos/{id}/gps',
        '/flotas/api/vehiculos/{id}/gps/history',
        '/flotas/api/vehiculos/{id}/gps/device',
        '/flotas/api/vehiculos/{id}/geofence-events',
        '/flotas/api/notificaciones-log',
        '/flotas/api/vehiculos/{id}/notifications/preference',
    ],
    'fleet.gps.manage' => [
        '/flotas/api/vehiculos/{id}/gps/device',
        '/flotas/api/vehiculos/{id}/notifications/preference',
        '/flotas/api/notificaciones-log/{id}/resend',
    ],
    'fleet.geofences.view' => [
        '/flotas/geocercas',
        '/flotas/geocercas/nueva',
        '/flotas/geocercas/{id}',
        '/flotas/geocercas/{id}/editar',
        '/flotas/api/geocercas',
        '/flotas/api/geocercas/{id}',
    ],
    'fleet.geofences.manage' => [
        '/flotas/geocercas/nueva',
        '/flotas/geocercas/{id}/editar',
        '/flotas/api/geocercas',
        '/flotas/api/geocercas/{id}',
        '/flotas/api/geocercas/{id}/vehiculos',
    ],
    'fleet.notifications.view' => [
        '/flotas/notificaciones-log',
        '/flotas/api/notificaciones-log',
    ],
    'fleet.rules.view' => [
        '/flotas/reglas',
        '/flotas/api/reglas',
    ],
    'fleet.rules.manage' => [
        '/flotas/api/reglas',
        '/flotas/api/reglas/{id}',
        '/flotas/api/reglas/{id}/toggle',
    ],
    'fleet.documents.view' => [
        '/flotas/api/documentos',
        '/flotas/api/documentos/alertas/proximos',
        '/flotas/api/documentos/dashboard/all',
        '/flotas/api/documentos/{id}',
        '/flotas/api/documentos/{id}/descargar',
        '/flotas/api/documentos/{id}/renovar/prefill',
    ],
    'fleet.documents.manage' => [
        '/flotas/api/documentos',
        '/flotas/api/documentos/{id}',
    ],
    'fleet.maintenance.manage' => [
        '/flotas/api/mantenimientos',
        '/flotas/api/mantenimientos/{id}',
        '/flotas/api/mantenimientos/{id}/files',
        '/flotas/api/proveedores',
        '/flotas/api/proveedores/{id}',
    ],
    'fleet.fuel.manage' => [
        '/flotas/api/combustible',
        '/flotas/api/combustible/{id}',
    ],
    'fleet.providers.manage' => [
        '/flotas/api/proveedores',
        '/flotas/api/proveedores/{id}',
    ],
    'fleet.assign' => [
        '/flotas/api/vehiculos/{id}/asignacion',
    ],

    // ══════════════════════════════════════════════════════════════════════════
    // WarRoom (addon-warroom)
    // ══════════════════════════════════════════════════════════════════════════
    'warroom.view' => [
        '/warroom',
        '/warroom/api/kpis/**',
        '/warroom/api/desempeno',
        '/warroom/api/desempeno/serie',
        '/warroom/api/insights/**',
        '/warroom/api/meetings',
        '/warroom/api/meetings/active',
        '/warroom/api/meetings/{meeting}/detalle',
        '/warroom/api/meetings/{meeting}/notes',
        '/warroom/api/action-items',
        '/warroom/api/action-items/{actionItem}',
        '/warroom/api/meetings/start',
        '/warroom/api/meetings/{meeting}/end',
        '/warroom/api/meetings/{meeting}/pause',
        '/warroom/api/meetings/{meeting}/resume',
    ],

    // ══════════════════════════════════════════════════════════════════════════
    // Embajadores (addon-embajadores)
    // ══════════════════════════════════════════════════════════════════════════
    'embajadores.view' => [
        '/embajadores',
        '/embajadores/dashboard/summary',
        '/embajadores/metrics',
        '/embajadores/metrics/data',
        '/embajadores/clientes',
        '/embajadores/clientes/data',
        '/embajadores/clientes/{id}',
        '/embajadores/clientes/{id}/tree',
        '/embajadores/comisiones',
        '/embajadores/comisiones/data',
        '/embajadores/tiers',
        '/embajadores/tiers/data',
        '/embajadores/configuracion',
        '/embajadores/configuracion/get',
        '/embajadores/video',
    ],
    'embajadores.commissions.approve' => [
        '/embajadores/comisiones/{id}/approve',
    ],
    'embajadores.commissions.cancel' => [
        '/embajadores/comisiones/{id}/cancel',
    ],
    'embajadores.tiers.manage' => [
        '/embajadores/tiers',
        '/embajadores/tiers/{id}',
        '/embajadores/tiers/{id}/toggle',
    ],
    'embajadores.configure' => [
        '/embajadores/configuracion',
        '/embajadores/configuracion/get',
        '/embajadores/configuracion/update',
    ],
    'embajadores.payouts.generate' => [
        '/embajadores/comisiones/**',
    ],
    'embajadores.rewards.manage' => [
        '/embajadores/**',
    ],

    // ══════════════════════════════════════════════════════════════════════════
    // Cobranza Blaster (addon-cobranza)
    // ══════════════════════════════════════════════════════════════════════════
    'cobranza.view' => [
        '/cobranza',
        '/cobranza/campanas',
        '/cobranza/campanas/data',
        '/cobranza/campanas/kpis',
        '/cobranza/campanas/{id}/llamadas',
        '/cobranza/voip',
        '/cobranza/voip/configuracion',
        '/cobranza/voip/test',
    ],
    'cobranza.manage' => [
        '/cobranza/campanas',
        '/cobranza/campanas/{id}',
        '/cobranza/campanas/{id}/activar',
        '/cobranza/campanas/{id}/pausar',
        '/cobranza/campanas/calificacion',
    ],
    'cobranza.configure' => [
        '/cobranza/voip',
        '/cobranza/voip/configuracion',
        '/cobranza/voip/linea',
        '/cobranza/voip/test',
    ],

    // ══════════════════════════════════════════════════════════════════════════
    // Talento (addon-talento) — mapeo granular por permiso
    // ══════════════════════════════════════════════════════════════════════════
    // Gate de módulo (sidebar + página principal)
    'talento.view' => [
        '/talento',
        '/talento/colaborador/{id}',
        // 2026-10-22: datos del carnet; el controller deja solo a la persona o a un administrador.
        '/talento/api/colaboradores/{id}/carnet',
        '/talento/mi-ficha',
        '/talento/mi-ficha/{id}',
        '/talento/mi-ficha/{id}/academia',
        // 2026-10-27: campanita de una orden de Talento; el controller solo abre avisos propios.
        '/talento/aviso/{id}',
        // "Descargar credencial" del carnet (2026-10-20): sin esto un vendedor o técnico
        // caía en la página de inicio en vez del PDF. El controller ya resuelve "uno mismo,
        // su equipo o quien gestiona órdenes" (resolverColaboradorAutoservicio()).
        '/talento/mi-ficha/{id}/pdf',
        '/talento/api/mi-equipo',
        // Pestaña "Liquidaciones" de la ficha propia (2026-10-14): estos 2
        // endpoints de LECTURA nunca estuvieron en NINGÚN bloque de este
        // archivo -> 403 para cualquiera sin el bypass admin/DESARROLLADOR,
        // incluido un técnico viendo su PROPIA ficha (el componente ya
        // manda colaborador_id=el-suyo, pero el middleware ni lo dejaba
        // llegar al controller). Registrados bajo talento.view (lo tiene
        // casi cualquier rol de Talento) porque el scoping real
        // self/subordinados/staff vive DENTRO de
        // TalentoLiquidacionController::data()/show() — mismo criterio que
        // /talento/api/colaboradores/{id}/progreso, arriba. calcular/cerrar
        // (escritura) se quedan aparte, bajo talento.liquidation.manage,
        // sin excepción de "es mía": ver su propia nota en ese bloque.
        '/talento/api/liquidaciones',
        '/talento/api/liquidaciones/{id}',
        // Dashboard viejo consolidado dentro de /talento (29-sep, pedido
        // de David: "ponlo en el dashboard nuevo... elimina ese del
        // sidebar") — la ruta /talento/dashboard se retiró, pero estos 5
        // endpoints de datos siguen vivos (ahora dentro de
        // TalentoColaboradores.vue, arriba de la tabla). El scoping real
        // por colaborador vive en TalentoDashboardController
        // (puedeVerPreviewDe()/equipoPreview()) — antes ninguno de los 5
        // estaba en NINGÚN bloque de este archivo, así que en la práctica
        // solo admin/DESARROLLADOR (bypass total) podía verlos.
        '/talento/api/dashboard/info-cards',
        '/talento/api/dashboard/daily-production',
        '/talento/api/dashboard/tecnico/{id}',
        '/talento/api/dashboard/simulate-pay',
        '/talento/api/dashboard/equipo/{id}',
        // "Mi progreso" nativo dentro de la ficha (Información) — mismo gate que
        // ficha()/miFicha(): talento.view a nivel de ruta, esPropia/supervisor/
        // talento.employees.view a nivel de controller (ver progreso()).
        '/talento/api/colaboradores/{id}/progreso',
        // #2006: metas vigentes de la persona (lectura); mismo gate que progreso/regla — el
        // controller (puedeVerCompensacionDe()) deja a uno mismo, su supervisor o staff.
        '/talento/api/colaboradores/{id}/metas',
        // "Gestión de acceso" (29-sep, pedido explícito de David): el
        // supervisor directo de un colaborador puede editar SU cuenta de
        // sistema (contraseña/contacto/rol) desde /administracion/user —
        // pantalla del módulo Core Usuarios, fuera de Talento. El
        // middleware solo deja pasar (cualquier técnico con talento.view
        // alcanza la URL); el candado real por-quién-es-el-objetivo vive
        // en UserController::puedeGestionarUsuario()/
        // esSupervisorTalentoDe() — igual que talento.view en general no
        // implica acceso a un colaborador puntual sin el scoping del
        // controller.
        '/administracion/user/{id}/editar',
        '/administracion/user/{id}/update',
        '/administracion/user/get-data-user/{id}',
        '/administracion/user/getRoles',
        // Documentos del expediente (28-sep): mismo endpoint que ya usan
        // Vendedores/el modal admin — el controller ensancha el candado a
        // uno mismo/supervisor directo (puedeVerDocumentosDe()/
        // puedeGestionarDocumentosDe()), así que el middleware solo necesita
        // dejar pasar a cualquiera con acceso al módulo; talento.employees
        // .view (abajo) sigue cubriendo el roster completo para staff.
        '/talento/api/colaboradores/{id}/documentos',
        '/talento/colaboradores/{id}/documentos/{docId}',
        '/talento/api/colaboradores/{id}/documentos/{docId}/firma',
        '/talento/api/colaboradores/{id}/documentos/{docId}/huecos',
        '/talento/api/colaboradores/{id}/documentos/{docId}/completar',
        // Ver/asignar la compensación de un colaborador: uno mismo, su
        // supervisor directo, o el permiso de STAFF — el controller
        // (puedeVerCompensacionDe()/assignRule()) hace la distinción real;
        // esto solo deja pasar la request. Antes solo estaba bajo
        // talento.employees.view/.manage, así que un supervisor sin esos
        // dos ni siquiera llegaba al controller (28-sep-2026).
        '/talento/api/colaboradores/{id}/regla',
        '/talento/api/colaboradores/{id}/regla/historial',
        // 17-nov-2026: regla propia (excepción) y volver a la de su puesto; mismo control en el
        // controller que assignRule() (permiso de gestión o supervisor directo).
        '/talento/api/colaboradores/{id}/regla-propia',
        '/talento/api/colaboradores/{id}/regla-puesto',
        // Catálogo de reglas — un supervisor sin talento.compensation.view
        // lo necesita para el selector de "Asignar regla" (rules(), mismo
        // criterio de excepción que arriba).
        '/talento/api/reglas',
        // Registrar baseline de caja (store()) — cualquier técnico activo
        // puede hacerlo (es una lectura de campo, no requiere el permiso
        // general talento.caja.manage) — ver TalentoCajaController::store().
        '/talento/api/cajas',
        // Ver/guardar settings del bono — el controller decide la
        // distinción real (ver puede_gestionar en la respuesta de
        // getSettings() y el abort_unless de updateSettings()).
        '/talento/api/cajas/settings',
        // Ver/crear rutas de un colaborador: uno mismo, su supervisor
        // directo, o el permiso de STAFF — el controller
        // (store()/esSuSupervisor) hace la distinción real.
        '/talento/api/rutas',
        '/talento/api/rutas/{id}',
        // Proyectos de planta externa (ver/reportar avance): uno mismo, su
        // supervisor, o el permiso de STAFF — el controller
        // (submitReport()/approveReport()/store()) hace la distinción real;
        // esto solo deja pasar la request. Antes solo estaba bajo
        // talento.projects.view/.manage, así que un técnico o supervisor sin
        // esos dos ni siquiera llegaba al controller (28-sep-2026, mismo
        // hallazgo que compensación/cajas/rutas). bonus_amount/bonus_scale
        // se ocultan en la respuesta a quien no gestiona (ver
        // TalentoProjectController::hideBonusFields()). La pantalla suelta
        // /talento/proyectos sigue exigiendo talento.projects.view completo
        // (index() la autoriza aparte) — mismo criterio que /talento/rutas.
        // '**' exige un carácter después de la barra (convertRouteToRegex:
        // .+) — NO matchea el path pelón /talento/api/proyectos (listar/
        // crear), por eso va aparte igual que /talento/api/rutas arriba.
        '/talento/api/proyectos',
        '/talento/api/proyectos/**',
        // 2026-10-27: catálogo de tipos de actividad para «Agregar actividad» del supervisor; el
        // controller (activityTypes()) deja leer solo a quien gestiona proyectos, y crear/editar
        // tipos sigue con talento.activity_types.manage.
        '/talento/api/activity-types',
        // Aprobar un reporte (approveReport()) vive bajo otro prefijo — el
        // controller (aprobación por supervisor/admin) hace la distinción.
        '/talento/api/project-reports/**',
        // Ver/aplicar/apelar penalizaciones: uno mismo, su supervisor
        // directo, o el permiso de STAFF — el controller
        // (puedeVerPenalizacionesDe()/applyPenalty()/submitAppeal()) hace
        // la distinción real. David, 28-sep: "el superior es el que
        // penaliza, no ellos mismos". La cola de apelaciones/catálogo de
        // tipos (/penalty-appeals/**, gestión de /penalty-types) queda
        // FUERA a propósito — sigue exigiendo el permiso de STAFF completo.
        '/talento/api/penalties',
        '/talento/api/penalties/**',
        '/talento/penalty-evidence/{id}',
        // 2026-10-27: leer el catálogo de tipos (lo pide «Aplicar penalización» del supervisor
        // directo en la ficha). Crear/editar tipos sigue exigiendo talento.penalties.manage en el
        // controller (storeType/updateType/uploadTypeImage).
        '/talento/api/penalty-types',
        // "Por colaborador" (credencial/fondo de UN colaborador puntual):
        // el permiso de STAFF o el supervisor DIRECTO de ese colaborador —
        // el controller (esSuperiorDe()/esGestorDe()) hace la distinción
        // real. David, 28-sep: "la pestaña de por colaborador debe salirle
        // solo a los superiores" — a propósito SIN excepción de
        // autoservicio (a diferencia del resto del módulo). Las listas
        // globales (/credentials/expiring, /credentials/funds-alert) NO se
        // listan aquí a propósito — siguen 100% admin-only.
        '/talento/api/colaboradores/{id}/credentials',
        '/talento/api/colaboradores/{id}/funds',
        '/talento/api/credentials',
        // ⚠️ NO usar '/talento/api/credentials/{id}' aquí: convertRouteToRegex
        // convierte {id} en [^/]+ (cualquier segmento), lo que matchearía
        // también /talento/api/credentials/expiring y
        // /talento/api/credentials/funds-alert (las listas globales que
        // deben seguir admin-only) — el middleware es method-agnostic, no
        // distingue GET de PUT. Regex numérico explícito para que solo
        // matchee el {id} real de update() (siempre un entero autoincrement).
        '/talento/api/credentials/[0-9]+',
        '/talento/credential-doc/{id}',
        '/talento/api/funds',
        '/talento/api/funds/**',
        // Préstamos: uno mismo puede VER su saldo (mismo criterio que
        // Penalizaciones — se entera, no gestiona), su supervisor directo,
        // o el permiso de STAFF — el controller (puedeVerPrestamosDe()/
        // esGestorDePrestamosDe()) hace la distinción real.
        '/talento/api/loans',
        '/talento/api/loans/**',
        '/talento/api/colaboradores/{id}/loans',
        // Finiquito: SIN excepción de autoservicio (mismo criterio que
        // "Por colaborador" en Credenciales — calcular/cerrar tu propio
        // finiquito no tiene sentido estando activo) — supervisor directo
        // o el permiso de STAFF. /talento/api/settlements (bare, listado
        // GLOBAL) NO se lista aquí a propósito — sigue 100% admin-only.
        '/talento/api/colaboradores/{id}/settlement/draft',
        '/talento/api/settlements/[0-9]+',
        '/talento/api/settlements/[0-9]+/close',
        '/talento/api/settlement-items/{id}',
        // Calidad de caja: catálogo de estándares (lectura pública, sin
        // datos sensibles) + inspecciones (uno mismo/supervisor directo/
        // staff — el controller hace la distinción real). Faltaba POR
        // COMPLETO — ni siquiera storeInspection() (self-scoped por
        // diseño, crea siempre como auth()->id()) era alcanzable por un
        // técnico: nadie pudo enviar una inspección de calidad desde que
        // se escribió (bug real encontrado 28-sep). Las 4 acciones de
        // ESCRITURA del catálogo (storeStandard/updateStandard/
        // uploadStandardImage/destroyStandard) y supervisorValidate()
        // quedaron con su propio authorize()/scoping nuevo en el
        // controller — abrir la ruta aquí no las abre de verdad.
        '/talento/api/standards',
        '/talento/api/standards/**',
        '/talento/api/inspecciones',
        '/talento/api/inspecciones/**',
        '/talento/inspection-photo/{id}',
        // Reglas de desempeño semanal — ver/confirmar evaluaciones: uno
        // mismo, su supervisor directo (talento_colaboradores.supervisor_id),
        // o el permiso de STAFF (talento.reglas_desempeno.view/
        // talento.penalties.manage) — el controller
        // (evaluationsIndex()/confirmarPenalizacion()) hace la distinción
        // real, mismo criterio que compensación/cajas/rutas/proyectos/
        // penalties arriba. Sin esto, un supervisor real nunca llegaba ni
        // a VER la lista ni a confirmar la de su propio subordinado — se
        // quedaba en 403 de middleware antes de que el controller pudiera
        // aplicar su propia excepción de supervisor (bug real encontrado
        // 2026-10-13, verificado en vivo). El catálogo de reglas en sí
        // (rulesIndex/storeRule/updateRule, "/talento/api/reglas-desempeno"
        // sin "/evaluaciones") sigue 100% admin-only a propósito — definir
        // una regla es una decisión de staff, no de autoservicio.
        '/talento/api/reglas-desempeno/evaluaciones',
        '/talento/api/reglas-desempeno/evaluaciones/**',
        // 18-nov-2026: descuentos por retardos pendientes (mismo criterio: el controller restringe).
        '/talento/api/reglas-desempeno/asistencia-pendientes',
        '/talento/api/reglas-desempeno/asistencia/**',
        // Pestañas de la ficha propia que salían vacías para Vendedor y Mostrador (2026-10-19):
        // la ficha las muestra a uno mismo por decisión de David (28-sep, "lo demás lo debe ver
        // todo el mundo"), pero estas lecturas solo estaban bajo el permiso de staff de cada
        // sección (custody/devices/embajadores/academy/attendance.view, que TECNICO tiene y esos
        // dos roles no) → 403 de middleware y tabla "Sin registros". El scoping real ya vive en
        // el controller: puedeVerCustodiaDe()/puedeVerDispositivosDe()/
        // puedeVerRolesMultiplesDe() (uno mismo, su supervisor o talento.employees.view),
        // TalentoAttendanceController::colaboradoresVisibles() (uno mismo + equipo si no tiene
        // attendance.view) y la Academia, que es self-scoped por auth()->id(). Las escrituras
        // que comparten path (vincular dispositivo, crear/editar curso, check-in, editar
        // asistencia) siguen autorizadas en su propio método.
        '/talento/api/colaboradores/{id}/custodia',
        '/talento/api/colaboradores/{id}/dispositivos',
        '/talento/api/colaboradores/{id}/seller-data',
        '/talento/api/colaboradores/{id}/embajador-data',
        '/talento/api/asistencia',
        '/talento/api/asistencia/{id}',
        '/talento/api/asistencia/ausencias',
        '/talento/api/asistencia/semanas',
        '/talento/api/courses',
        '/talento/api/courses/{id}',
        '/talento/api/exams/{id}/take',
        '/talento/api/exams/{id}/submit',
        '/talento/api/exams/{id}/my-attempts',
        '/talento/api/my-certifications',
    ],
    'talento.dashboard.view' => [
        '/talento',
        '/talento/api/cajas',
        '/talento/api/cajas/latest',
        '/talento/api/cajas/bonus-log',
        '/talento/api/cajas/settings',
        '/talento/api/app/branding',
        '/talento/api/app/latest',
    ],
    'talento.employees.view' => [
        // 2026-10-21: ranking de ventas de todos, para staff (talento.ventas.view lo tiene
        // Vendedor y le abriría las ventas de los demás). Antes solo el rol admin llegaba.
        // 2026-10-22: sus dos consultas también (seguían en ventas.view; prospectos trae
        // nombre, correo, teléfono y dirección de los prospectos de todos los vendedores).
        '/talento/ventas/ranking',
        '/talento/api/ventas/ranking',
        '/talento/api/prospectos',
        // Mostrador tiene este permiso pero no talento.embajadores.view —
        // sin esta línea, la pantalla suelta redirigía a Mostrador al
        // dashboard en silencio (29-sep, verificando "Roles múltiples").
        '/talento/embajadores-colabs',
        '/talento/api/colaboradores',
        '/talento/api/colaboradores/role-departments',
        '/talento/api/colaboradores/users-disponibles',
        '/talento/api/colaboradores/{id}',
        '/talento/api/colaboradores/{id}/academy-progress',
        '/talento/api/colaboradores/{id}/avance',
        '/talento/api/colaboradores/{id}/certifications',
        '/talento/api/colaboradores/{id}/credentials',
        '/talento/api/colaboradores/{id}/custodia',
        '/talento/api/colaboradores/{id}/documentos',
        '/talento/colaboradores/{id}/documentos/{docId}',
        '/talento/api/colaboradores/{id}/dispositivos',
        '/talento/api/colaboradores/{id}/embajador-data',
        '/talento/api/colaboradores/{id}/funds',
        '/talento/api/colaboradores/{id}/loans',
        '/talento/api/colaboradores/{id}/proyecto-avance',
        '/talento/api/colaboradores/{id}/regla',
        '/talento/api/colaboradores/{id}/regla/historial',
        '/talento/api/colaboradores/{id}/seller-data',
    ],
    'talento.manage' => [
        '/talento/api/colaboradores',
        '/talento/api/colaboradores/{id}',
        '/talento/api/colaboradores/{id}/regla',
        '/talento/api/colaboradores/{id}/regla-propia',
        '/talento/api/colaboradores/{id}/regla-puesto',
        // #2006: historial de cambios de supervisión (lectura). El controller exige talento.manage;
        // no va bajo un .view porque ninguno bastaría para verlo.
        '/talento/api/colaboradores/{id}/supervision-historial',
    ],
    // Alta de perfiles (2026-10-21): separada de talento.manage para que Mostrador edite fichas
    // sin poder darlas de alta. El controller (store/usersDisponibles) hace la restricción real.
    // 2026-10-21: el catálogo de reglas de desempeño solo lo abría el rol admin (las
    // direcciones no tenían permiso). El controller hace la restricción real (ver/gestionar).
    'talento.reglas_desempeno.view' => [
        '/talento/reglas-desempeno',
        '/talento/api/reglas-desempeno',
        '/talento/api/reglas-desempeno/puestos',
        '/talento/api/reglas-desempeno/calificacion', // 25-dic-2026: si hay campaña «Calificación de atención» activa
        '/talento/api/reglas-desempeno/llamadas',   // 29-nov-2026: puntos por llamada (el controller distingue ver/guardar)
    ],
    'talento.reglas_desempeno.manage' => [
        '/talento/api/reglas-desempeno',
        '/talento/api/reglas-desempeno/{id}',
        '/talento/api/reglas-desempeno/llamadas',
    ],
    'talento.colaboradores.create' => [
        '/talento/api/colaboradores',
        '/talento/api/colaboradores/users-disponibles',
    ],
    // Item #9990830 (Fase 1 del tablero de pendientes): listado admin cross-colaborador de
    // documentos pendientes de firma, distinto de talento.employees.view (ficha de un colaborador).
    'talento.documentos.ver-todos' => [
        // 2026-10-21: sin esta línea solo el rol admin llegaba (la dirección no tenía permiso);
        // el controller hace la restricción real.
        '/talento/documentos-pendientes',
        '/talento/api/documentos/pendientes',
    ],
    // Item #9990831 (Fase 2 del tablero de pendientes): acción de enviar recordatorio WhatsApp,
    // permiso propio distinto del anterior (decisión ya tomada, q2 de Irving).
    'talento.documentos.recordar' => [
        '/talento/api/documentos/{docId}/recordar',
    ],
    'talento.attendance.view' => [
        '/talento/asistencia',
        '/talento/api/asistencia',
        '/talento/api/asistencia/hoy',
        '/talento/api/asistencia/{id}',
        '/talento/api/asistencia/ausencias',
        '/talento/api/asistencia/semanas',
        '/talento/mapa-en-vivo',
        '/talento/api/ubicacion/en-vivo',
        '/talento/api/ubicacion/{colaboradorId}/ruta',
    ],
    'talento.attendance.manage' => [
        '/talento/api/asistencia/check-in',
        '/talento/api/asistencia/check-out',
        '/talento/api/asistencia/checkin',
        '/talento/api/asistencia/checkout',
        '/talento/api/asistencia/ping',
        '/talento/api/asistencia/{id}',
        '/talento/api/asistencia/ausencias',
        '/talento/api/asistencia/ausencias/{id}',
        '/talento/api/asistencia/{id}/extension',
    ],
    'talento.attendance.checkin' => [
        '/talento/api/asistencia/checkin',
        '/talento/api/asistencia/checkout',
        '/talento/api/asistencia/ping',
    ],
    'talento.work_orders.view' => [
        '/talento/ordenes',
        '/talento/api/ordenes/aviso-drop', // #3149
        '/talento/api/ordenes/{id}/documentacion', // #1285: documentación y fotos en el detalle de la orden
        '/talento/campo',
        // Listar Y crear comparten path (el middleware no distingue método,
        // solo path) — el controller (store()) hace la distinción real:
        // talento.work_orders.manage O ser supervisor directo del colaborador
        // (talento_colaboradores.supervisor_id). Sin esto, un supervisor sin
        // el permiso general de gestión ni siquiera podía VER la lista.
        '/talento/api/ordenes',
        '/talento/api/ordenes/{id}',
        '/talento/api/ordenes/{id}/restaurar', // #1860 (el controller exige talento.ordenes.eliminar)
        '/talento/api/ordenes/{id}/nota', // 3-dic-2026: la regla de quién la edita está en OrdenPendienteService::puedeEditarNota
        // #3255: caja trabajada en planta externa (quién la cambia lo decide CajaTrabajadaService).
        '/talento/api/ordenes/cajas',
        '/talento/api/ordenes/{id}/caja',
        // "Asignar trabajo" desde la ficha del cliente o del prospecto (2026-10-22).
        '/talento/api/ordenes/asignables',
        // #1324: quiénes marcaron asistencia hoy en «Nueva orden» (el controller acota a su equipo si no gestiona).
        '/talento/api/ordenes/asignacion',
        // G2: órdenes ligadas a un ticket (lectura, misma puerta que la lista).
        '/talento/api/ordenes/ticket/{ticketId}',
        // Item #1158: calendario de carga (el controller acota a uno mismo + su equipo si no es staff)
        // y reprogramar con motivo (el controller exige gestionar órdenes o ser supervisor directo).
        '/talento/api/ordenes/carga',
        '/talento/api/ordenes/{id}/reprogramar',
        // El selector de tipo del formulario "Nueva orden" — sin esto ni
        // siquiera el supervisor con permiso real de crear (ver store())
        // podía ver qué tipos existen. Gap pre-existente, no de esta sesión.
        '/talento/api/order-types',
        // Item #1200: plantillas del tipo elegido en "Nueva orden" (campos que se piden al crear).
        '/talento/api/order-templates',
        '/talento/api/ots/**',
        '/talento/api/campo/{workOrderId}/estado',
        '/talento/api/campo/{workOrderId}/firmas',
        // firma (singular, POST) y aceptar: el middleware no distingue
        // método, solo path — un supervisor directo (sin
        // talento.work_orders.manage/talento.field_flow.accept) necesita
        // ALCANZAR estas URLs para poder firmar/aceptar la OT de su
        // subordinado; TalentoFieldFlowController::puedeGestionarFlujoDe()
        // hace la restricción real (staff O supervisor directo del
        // colaborador dueño de la OT, nunca uno mismo). David, 29-sep,
        // verificando "Flujo de campo".
        '/talento/api/campo/{workOrderId}/firma',
        '/talento/api/campo/{workOrderId}/aceptar',
        '/talento/api/campo/{workOrderId}/media',
        '/talento/api/campo/{workOrderId}/activacion',
        '/talento/api/campo/{workOrderId}/encuesta',
        '/talento/api/campo/{workOrderId}/ia-validacion',
        '/talento/api/standards',
        '/talento/api/sitios',
        '/talento/api/sitios/config/radio',
        '/talento/sitios',
    ],
    // #1228: buscador de clientes del formulario «Editar orden» (el controller vuelve a revisarlo).
    'talento.ordenes.editar' => [
        '/talento/api/clientes-orden',
        // #1326: regresar al técnico una orden con incidencia (bandeja de Órdenes).
        '/talento/api/ordenes/{id}/incidencia/regresar',
        '/talento/api/ordenes/{id}/cancelada', // #1860: «Me la cancelaron» sin fecha → supervisor
    ],
    'talento.work_orders.manage' => [
        // 2026-10-21: sin esta línea solo el rol admin llegaba (la dirección no tenía permiso);
        // el controller hace la restricción real.
        '/talento/api/prospectos-crm',
        // Item #1200: buscador del «Cliente de referencia» de planta externa (mismo permiso que prospectos).
        '/talento/api/clientes-referencia',
        '/talento/api/ordenes/{id}/actividades',
        '/talento/api/ordenes/{id}/status',
        '/talento/api/order-types/{id}',
        // Fase 5 (2026-10-13): quien tiene este permiso sin
        // talento.employees.view (Mostrador lo era hasta el 2026-10-21) necesita
        // el selector de técnico de "Nueva orden" (TalentoOrdenes.vue,
        // búsqueda en /talento/api/colaboradores). data() en sí ya está
        // gateado por talento.view + hideExpedienteFields(); esto solo deja
        // pasar el path a nivel de middleware.
        '/talento/api/colaboradores',
        '/talento/api/ots/**',
        '/talento/api/campo/{workOrderId}/aceptar',
        '/talento/api/campo/{workOrderId}/activar',
        '/talento/api/campo/{workOrderId}/firma',
        '/talento/api/campo/{workOrderId}/media',
        '/talento/api/campo/{workOrderId}/encuesta',
        '/talento/api/campo/{workOrderId}/onboarding',
        '/talento/api/campo/{workOrderId}/ia-validacion',
        '/talento/api/standards',
        '/talento/api/standards/{id}',
        '/talento/api/standards/{id}/image',
    ],
    'talento.work_orders.validate' => [
        // 2026-10-21: sin esta línea solo el rol admin llegaba (la dirección no tenía permiso);
        // el controller hace la restricción real.
        '/talento/api/ordenes/{id}/validate',
        '/talento/api/ordenes/{id}/calificacion',
        '/talento/api/ordenes/{id}/return',
        // #1286: pedir fotos de corrección al técnico sobre una orden terminada, y darla por buena o cancelarla.
        '/talento/api/ordenes/{id}/correccion',
        '/talento/api/ordenes/{id}/correccion/cerrar',
        '/talento/api/ots/**',
    ],
    'talento.ordenes.corregir_validada' => [
        // UNI-T D7.3: corregir tipo/puntos/participantes de una orden ya validada (el servicio exige motivo y su interruptor).
        '/talento/api/ordenes/{id}/corregir-validada',
    ],
    'talento.field_flow.accept' => [
        '/talento/api/campo/{workOrderId}/aceptar',
        '/talento/api/campo/{workOrderId}/activar',
        '/talento/api/campo/{workOrderId}/firma',
    ],
    'talento.ia_validation.view' => [
        '/talento/api/campo/{workOrderId}/ia-validacion',
    ],
    'talento.ia_validation.override' => [
        '/talento/api/campo/ia-validacion/{validationId}/override',
    ],
    'talento.compensation.view' => [
        '/talento/compensacion',
        '/talento/cajas',
        '/talento/api/compensacion/semana',
        '/talento/api/cajas/**',
    ],
    'talento.compensation.manage' => [
        // 2026-10-21: sin esta línea solo el rol admin llegaba (la dirección no tenía permiso);
        // el controller hace la restricción real.
        '/talento/api/reglas/{id}',
        '/talento/api/cajas',
        '/talento/api/cajas/settings',
        '/talento/api/cajas/bonus-log/{workOrderId}/evaluate',
    ],
    // 2026-10-22: el Mostrador ve cuánto cobra cada quien, sin desglose ni cálculo (el controller
    // recorta la lista; /talento/finiquito y los detalles siguen en talento.liquidation.view).
    'talento.liquidation.totales' => [
        '/talento/liquidaciones',
        '/talento/liquidaciones/comprobante',
    ],
    'talento.liquidation.view' => [
        '/talento/liquidaciones',
        '/talento/liquidaciones/comprobante',
        '/talento/finiquito',
        '/talento/api/settlements',
        '/talento/api/settlements/{id}',
    ],
    'talento.liquidation.manage' => [
        '/talento/api/settlements/{id}/close',
        '/talento/api/colaboradores/{id}/settlement/draft',
        '/talento/api/settlement-items/{id}',
        // Mismo hallazgo que arriba (talento.view): tampoco estaban
        // registrados. A propósito SIN excepción de "uno mismo" (como
        // ordenes_manage/compensacion_manage ya hacen a propósito en
        // TalentoColaboradorController) — calcular/cerrar la liquidación
        // propia de dinero real, nadie se auto-calcula su propio pago.
        '/talento/api/liquidaciones/calcular',
        '/talento/api/liquidaciones/{id}/cerrar',
    ],
    // UNI-T J4 F2a: confirmar el pago (quién, cuándo, referencia) de una liquidación cerrada.
    'talento.liquidation.pagar' => [
        '/talento/api/liquidaciones/{id}/pagar',
    ],
    'talento.settlement.view' => [
        '/talento/finiquito',
        '/talento/api/settlements',
        '/talento/api/settlements/{id}',
    ],
    'talento.settlement.manage' => [
        '/talento/api/settlements/{id}/close',
        '/talento/api/colaboradores/{id}/settlement/draft',
    ],
    'talento.catalog.view' => [
        '/talento/api/activity-types',
    ],
    'talento.activity_types.view' => [
        '/talento/api/activity-types',
    ],
    'talento.activity_types.manage' => [
        '/talento/api/activity-types',
        '/talento/api/activity-types/{id}',
    ],
    'talento.academy.view' => [
        '/talento/academia',
        '/talento/api/courses',
        '/talento/api/courses/{id}',
        '/talento/practical-evidence/{id}',
        '/talento/api/colaboradores/{id}/academy-progress',
        // Typo pre-existente corregido (28-sep): faltaba la barra después de
        // "talento" — este patrón nunca hacía match, así que
        // talento.academy.view solo no bastaba para /certifications.
        '/talento/api/colaboradores/{id}/certifications',
        // Faltaban por completo (29-sep, verificando "Academia") — sin
        // esto, ningún técnico podía tomar un examen, enviarlo, ver sus
        // propios intentos ni ver sus propias certificaciones: el
        // autoservicio (self-scoped por auth()->id(), sin riesgo — ver
        // TalentoAcademyController::submitExam()/myAttempts()/
        // myCertifications()) estaba construido pero inalcanzable.
        '/talento/api/exams/{id}/take',
        '/talento/api/exams/{id}/submit',
        '/talento/api/exams/{id}/my-attempts',
        '/talento/api/my-certifications',
    ],
    'talento.academy.manage' => [
        // 2026-10-21: sin esta línea solo el rol admin llegaba (la dirección no tenía permiso);
        // el controller hace la restricción real.
        '/talento/api/courses/{id}/exams',
        '/talento/api/courses/{id}/materials',
        // Roles que se eligen en «Para quién» del curso (2026-10-24).
        '/talento/api/courses-roles',
        '/talento/api/exams/{id}/questions',
        '/talento/api/courses',
        '/talento/api/courses/{id}',
        '/talento/api/course-materials/{id}',
    ],
    'talento.academy.evaluate' => [
        // 2026-10-21: sin esta línea solo el rol admin llegaba (la dirección no tenía permiso);
        // el controller hace la restricción real.
        '/talento/api/courses/{id}/practical',
        '/talento/api/courses/{id}',
        '/talento/api/certifications/{id}/revoke',
    ],
    'talento.escalafon.view' => [
        // 2026-10-21: sin esta línea solo el rol admin llegaba (la dirección no tenía permiso);
        // el controller hace la restricción real.
        '/talento/api/escalafon',
        '/talento/api/escalafon/config',
        '/talento/escalafon',
    ],
    'talento.escalafon.manage' => [
        '/talento/escalafon',
    ],
    'talento.penalties.view' => [
        '/talento/penalizaciones',
        '/talento/api/penalties/**',
        '/talento/penalty-evidence/{id}',
    ],
    'talento.penalties.manage' => [
        // 2026-10-21: sin esta línea solo el rol admin llegaba (la dirección no tenía permiso);
        // el controller hace la restricción real.
        '/talento/api/penalty-types',
        '/talento/api/penalty-types/{id}',
        '/talento/api/penalty-types/{id}/image',
        '/talento/api/penalties/**',
    ],
    'talento.penalties.appeal' => [
        '/talento/api/penalties/{id}/appeal',
    ],
    'talento.penalties.resolve' => [
        // 2026-10-21: sin esta línea solo el rol admin llegaba (la dirección no tenía permiso);
        // el controller hace la restricción real.
        '/talento/api/penalty-appeals',
        '/talento/api/penalty-appeals/{id}/resolve',
        '/talento/api/penalties/{id}/resolve',
        '/talento/api/penalties/{id}/dismiss',
    ],
    'talento.projects.view' => [
        '/talento/proyectos',
        '/talento/api/proyectos/**',
        '/talento/api/colaboradores/{id}/proyecto-avance',
    ],
    'talento.projects.manage' => [
        '/talento/api/proyectos/**',
    ],
    'talento.project_reports.view' => [
        '/talento/api/project-reports/**',
    ],
    'talento.project_reports.create' => [
        '/talento/api/project-reports/**',
    ],
    'talento.project_reports.approve' => [
        '/talento/api/project-reports/{id}/approve',
    ],
    'talento.quality.view' => [
        '/talento/calidad',
        '/talento/api/quality/**',
        '/talento/api/standards',
        '/talento/api/standards/{id}',
    ],
    'talento.quality.manage' => [
        '/talento/api/quality/**',
        '/talento/api/standards',
        '/talento/api/standards/{id}',
        '/talento/api/standards/{id}/image',
    ],
    'talento.routes.view' => [
        '/talento/rutas',
        '/talento/api/rutas',
        '/talento/api/rutas/{id}',
    ],
    'talento.routes.manage' => [
        '/talento/api/rutas',
        '/talento/api/rutas/{id}',
        '/talento/api/rutas/{id}/activar',
        '/talento/api/rutas/{id}/analizar-desvios',
        '/talento/api/rutas/{id}/stops/reordenar',
    ],
    // Item #1311: recorridos de planta externa. Ver = lectura (lista, detalle, fotos, archivo
    // original, catálogo); el controller exige talento.recorridos.manage para escribir y
    // talento.recorridos.categorias.manage para el catálogo.
    'talento.recorridos.view' => [
        '/talento/recorridos',
        '/talento/api/recorridos',
        '/talento/api/recorridos/**',
        '/talento/api/hallazgo-categorias',
    ],
    'talento.recorridos.manage' => [
        '/talento/recorridos',
        '/talento/api/recorridos',
        '/talento/api/recorridos/**',
        '/talento/api/hallazgo-categorias',
    ],
    // 23-nov-2026: encuestas de atención de Mostrador.
    'talento.encuestas.manage' => [
        '/talento/encuestas',
        '/talento/api/encuestas',
        '/talento/api/encuestas/**',
    ],
    // 21-dic-2026: rendimiento de Mostrador.
    'talento.mostrador.view' => [
        '/talento/mostrador',
        '/talento/api/mostrador',
        '/talento/api/mostrador/{userId}',
    ],
    'talento.recorridos.categorias.manage' => [
        '/talento/recorridos',
        '/talento/api/hallazgo-categorias',
        '/talento/api/hallazgo-categorias/{id}',
    ],
    'talento.work_sites.view' => [
        '/talento/sitios',
        '/talento/api/sitios',
        '/talento/api/sitios/config/radio',
        '/talento/api/sitios/{id}',
    ],
    'talento.work_sites.manage' => [
        '/talento/api/sitios',
        '/talento/api/sitios/config/radio',
        '/talento/api/sitios/config/mi-red',
        '/talento/api/sitios/{id}',
    ],
    'talento.credentials.view' => [
        // 2026-10-21: sin esta línea solo el rol admin llegaba (la dirección no tenía permiso);
        // el controller hace la restricción real.
        '/talento/api/credentials/expiring',
        '/talento/credenciales',
        '/talento/credential-doc/{id}',
        '/talento/api/colaboradores/{id}/credentials',
    ],
    'talento.credentials.manage' => [
        '/talento/api/colaboradores/{id}/credentials',
    ],
    'talento.devices.view' => [
        '/talento/dispositivos',
        '/talento/api/colaboradores/{id}/dispositivos',
    ],
    'talento.devices.manage' => [
        '/talento/api/colaboradores/{id}/dispositivos',
        '/talento/api/colaboradores/{id}/dispositivos/{devId}',
        '/talento/api/colaboradores/{id}/dispositivos/{devId}/approve',
    ],
    'talento.custody.view' => [
        '/talento/custodia',
        '/talento/api/colaboradores/{id}/custodia',
    ],
    'talento.location.view' => [
        '/talento/mapa-en-vivo',
        '/talento/api/ubicacion/en-vivo',
        '/talento/api/ubicacion/{colaboradorId}/ruta',
    ],
    'talento.media.view' => [
        '/talento/media/{id}',
        '/talento/inspection-photo/{id}',
        '/talento/api/campo/{workOrderId}/media',
    ],
    'talento.media.upload' => [
        '/talento/api/campo/{workOrderId}/media',
    ],
    'talento.media.view_sensitive' => [
        '/talento/media/{id}',
        '/talento/inspection-photo/{id}',
        '/talento/penalty-evidence/{id}',
        '/talento/practical-evidence/{id}',
    ],
    'talento.signatures.view' => [
        '/talento/api/campo/{workOrderId}/firmas',
        '/talento/api/campo/{workOrderId}/firma',
    ],
    'talento.loans.view' => [
        '/talento/api/colaboradores/{id}/loans',
    ],
    'talento.loans.manage' => [
        '/talento/api/loans/**',
    ],
    'talento.funds.view' => [
        // 2026-10-21: sin esta línea solo el rol admin llegaba (la dirección no tenía permiso);
        // el controller hace la restricción real.
        '/talento/api/credentials/funds-alert',
        '/talento/api/colaboradores/{id}/funds',
    ],
    'talento.funds.manage' => [
        '/talento/api/funds/**',
    ],
    'talento.ledger.view' => [
        '/talento/api/ledger/**',
    ],
    'talento.caja.view' => [
        '/talento/cajas',
        '/talento/api/cajas',
        '/talento/api/cajas/latest',
        '/talento/api/cajas/bonus-log',
        '/talento/api/cajas/settings',
    ],
    'talento.caja.manage' => [
        '/talento/api/cajas',
        '/talento/api/cajas/settings',
        '/talento/api/cajas/bonus-log/{workOrderId}/evaluate',
    ],
    'talento.health_bonus.view' => [
        '/talento/api/cajas/bonus-log',
    ],
    'talento.warranty.view' => [
        '/talento/api/warranty',
        '/talento/api/warranty/classify',
        '/talento/api/warranty/{workOrderId}/overrides',
    ],
    'talento.warranty.override' => [
        '/talento/api/warranty/{workOrderId}/override',
    ],
    'talento.survey.view' => [
        '/talento/api/campo/{workOrderId}/encuesta',
    ],
    'talento.survey.manage' => [
        '/talento/api/campo/{workOrderId}/encuesta',
    ],
    'talento.embajadores.view' => [
        '/talento/embajadores-colabs',
        '/talento/api/colaboradores/{id}/embajador-data',
        // seller-data faltaba aquí — técnico tenía embajador-data pero NO
        // esta, así que la columna "Es vendedor" siempre 403eaba en
        // autoservicio (bug real encontrado 28-sep verificando la pestaña
        // "Roles múltiples").
        '/talento/api/colaboradores/{id}/seller-data',
    ],
    'talento.ventas.view' => [
        '/talento/mis-ventas',
        '/talento/api/mis-ventas',
    ],
    // Fase C: caja diaria de EFECTIVO (Vendedores). Nombre "caja-vendedor" a
    // propósito — NO confundir con "talento.caja.*" (caja de HERRAMIENTAS/bono
    // de salud, concepto distinto). Mismas tablas que sellers/cuts/*, ninguna
    // tabla/lógica nueva.
    'talento.caja-vendedor.view' => [
        '/talento/caja-vendedor',
        '/talento/api/colaboradores/{id}/caja',
        '/talento/api/caja/box/{id}',
        '/talento/api/caja/box/{id}/pagos-recibidos',
        '/talento/api/caja/box/{id}/pdf',
        '/talento/api/caja/tecnicos',
        '/talento/api/caja/extras/{id}',
        '/talento/api/caja/observaciones/{id}',
        '/talento/api/caja/proveedores/{id}',
        '/talento/api/caja/instalaciones/{id}',
        '/talento/api/caja/instalaciones/{id}/sincronizar',
    ],
    'talento.caja-vendedor.manage' => [
        '/talento/api/caja/box/{id}/cerrar',
        '/talento/api/caja/extras',
        '/talento/api/caja/extras/{id}',
        '/talento/api/caja/observaciones',
        '/talento/api/caja/observaciones/{id}',
        '/talento/api/caja/proveedores',
        '/talento/api/caja/proveedores/{id}',
        '/talento/api/caja/instalaciones',
        '/talento/api/caja/instalaciones/{id}',
    ],
    // Fase D: comisiones. Mismo motor que Vendedores (CalculateBalanceSellerService,
    // PaymentByRule, Discount) — ninguna tabla/lógica nueva, solo UI replicada.
    'talento.comisiones.view' => [
        '/talento/comisiones',
        '/talento/api/comisiones/metodos-pago',
        '/talento/api/colaboradores/{id}/comisiones/reglas',
        '/talento/api/colaboradores/{id}/comisiones/estado-cuenta',
        '/talento/api/colaboradores/{id}/comisiones/pendientes',
        '/talento/api/colaboradores/{id}/comisiones/pagos',
        '/talento/api/comisiones/pagos/{id}/pdf',
        '/talento/api/colaboradores/{id}/comisiones/descuentos',
        '/talento/api/colaboradores/{id}/comisiones/deuda-pendiente',
        '/talento/api/comisiones/descuentos/{id}/pdf',
    ],
    'talento.comisiones.manage' => [
        '/talento/api/colaboradores/{id}/comisiones/pagos',
        '/talento/api/colaboradores/{id}/comisiones/cobrar-deuda',
    ],
    'talento.selleritems.view' => [
        '/talento/articulos-vendedor',
        '/talento/api/articulos-vendedor',
    ],
    // #1710 (R1/F1): revisión de evidencia — alertas por orden y reglas por tipo de orden.
    'talento.evidencia_alertas.view' => [
        '/talento/api/evidencia-alertas/{origen}/{ordenId}',
    ],
    'talento.evidencia_alertas.editar' => [
        '/talento/api/evidencia-alertas/{alertaId}/resolver',
    ],
    // #1712 (R3/F2): IA de visión en solo alerta — gasto del mes y foto de documentos con permiso propio.
    'talento.evidencia_ia.view' => [
        '/talento/api/evidencia-ia/estado',
    ],
    'talento.evidencia_documento.view' => [
        '/talento/api/evidencia-foto/{mediaId}',
    ],
    'talento.evidencia_reglas.view' => [
        '/talento/api/evidencia-reglas',
    ],
    'talento.evidencia_reglas.editar' => [
        '/talento/api/evidencia-reglas/{id}',
    ],
    'talento.config.evidencias' => [
        '/talento/config/evidencias',
        '/talento/api/config/evidencias',
        '/talento/api/config/evidencias/toggle',
        '/talento/api/config/potencia-onu',
        '/talento/api/config/fotos-evidencia',
    ],
    // Card "Documentos" en la ficha de Vendedor (Hijo E3, item #9990360)
    'talento.expediente.documentos.ver' => [
        '/talento/api/vendedores/{sellerId}/expediente',
    ],
    'talento.expediente.paquetes.manage' => [
        '/talento/expediente/paquetes',
        '/talento/api/expediente/paquetes/puestos',
        '/talento/api/expediente/paquetes/templates',
        '/talento/api/expediente/paquetes/asignaciones',
        '/talento/api/expediente/paquetes/sincronizar',
    ],
    'talento.activations.manage' => [
        '/talento/api/campo/{workOrderId}/activacion',
        '/talento/api/campo/{workOrderId}/activar',
    ],

    // ══════════════════════════════════════════════════════════════════════════
    // Integration Hub (marketing)
    // ══════════════════════════════════════════════════════════════════════════
    'ia_view_chat' => [
        '/ia-chat',
        '/ia/chat/**',
    ],
    'ia_view_prompts' => [
        '/ia/prompts',
        '/ia/prompts/**',
    ],
    'ia_view_conocimiento' => [
        '/ia/conocimiento',
        '/ia/conocimiento/**',
    ],
    'ia_view_chats_ias' => [
        '/ia/chats',
        '/ia/chats/**',
    ],

    // Integration Hub accesible para configurar API keys

    // ══════════════════════════════════════════════════════════════════════════
    // Domiciliación a Tarjeta (addon-domiciliacion) — acceso admin
    // Las rutas públicas /d/{token} no pasan por check_route_permission.
    // ══════════════════════════════════════════════════════════════════════════
    'domiciliacion.view' => [
        '/domiciliacion/clientes/{clientId}',
    ],
    'domiciliacion.manage' => [
        '/domiciliacion/clientes/{clientId}',
        '/domiciliacion/clientes/{clientId}/{cardId}',
    ],
    'domiciliacion.links' => [
        '/domiciliacion/clientes/{clientId}/liga',
    ],

    // ══════════════════════════════════════════════════════════════════════════
    // MegaFamilia (addon-megafamilia) — acceso web admin
    // ══════════════════════════════════════════════════════════════════════════
    'megafamilia_view' => [
        '/megafamilia/**',
        '/api/megafamilia/**',
    ],
    'megafamilia_admin' => [
        '/megafamilia/**',
        '/api/megafamilia/**',
    ],
    'megafamilia_support' => [
        '/megafamilia/**',
        '/api/megafamilia/**',
    ],

    // ══════════════════════════════════════════════════════════════════════════
    // Inversiones (addon-inversiones) — Fase 1, item roadmap #596
    // ══════════════════════════════════════════════════════════════════════════
    'inversiones.view' => [
        '/inversiones',
        '/inversiones/**',
    ],

    // ══════════════════════════════════════════════════════════════════════════
    // Documentación Corporativa (addon-documentacion-corporativa) — Fase 0
    // ══════════════════════════════════════════════════════════════════════════
    // Este middleware mapea RUTA → permiso, y las 14 claves de apartado comparten
    // una sola ruta (`/api/apartado/{clave}`). Por eso aquí sólo se gatea la
    // ENTRADA al módulo; el permiso por apartado (`.apartado.{i..xiv}.view`) lo
    // aplica `ExpedienteController` sobre cada apartado que devuelve.
    'documentacion-corporativa.view' => [
        '/documentacion-corporativa',
        '/documentacion-corporativa/**',
    ],

    // CRM Empresarial (addon-crm-empresarial) — item #555
    'crm-empresarial.expediente.view' => [
        '/crm-empresarial',
        '/crm-empresarial/**',
    ],

    // ══════════════════════════════════════════════════════════════════════════
    // Mapa de Red (addon-mapa-red) — MR-03, esqueleto (item roadmap #9990081)
    // ══════════════════════════════════════════════════════════════════════════
    // La key debe ser EXACTAMENTE el nombre del permiso Spatie (mapa_red_view):
    // CheckRoutePermission compara `isset($permissions[$key])` contra los
    // permisos del usuario, no contra un slug de ruta.
    'mapa_red_view' => [
        '/mapa-red',
        '/mapa-red/**',
    ],

    // #2530 (Z2) — vista de solo zonas de cobertura publicadas (Vendedor), fuera de /mapa-red/**.
    'mapared.zona_cobertura.view' => [
        '/zonas-cobertura',
        '/zonas-cobertura/**',
    ],

    // #1660 — mediciones de potencia del técnico: permiso PROPIO, separado de ver o editar el mapa. Quien solo
    // tiene este permiso entra únicamente a la ficha por QR y a sus mediciones (el controlador revisa el resto).
    'mapa_red_medicion_registrar' => [
        '/mapa-red/c/{codigo}',
        '/mapa-red/api/qr/{codigo}/ficha',
        '/mapa-red/api/qr/{codigo}/mediciones',
        '/mapa-red/api/cajas/{id}/mediciones',
        '/mapa-red/api/mediciones/{id}',
    ],
    'mapa_red_medicion_marcar_dudosa' => [
        '/mapa-red/api/cajas/{id}/mediciones',
        '/mapa-red/api/mediciones/{id}/dudosa',
        '/mapa-red/api/mediciones/revision',
    ],

    // #2186 — listado y CSV de clientes sin ubicación por ruta encendida (el archivo de rutas exige además este permiso).
    'mapa_red.clientes_sin_ubicacion.ver' => [
        '/mapa-red/api/rutas-sin-ubicacion/{tipo}/{ref}',
    ],

    // #1696 (Caja de servicio · S1) — permisos POR ACCIÓN (docs/mapared/caja-servicio.md). Un path por acción; la lectura del
    // modelo y de troncales cercanas exige mapa_red.caja.view (troncales cercanas también la usa «Agregar entrada»).
    'mapa_red.caja.view' => [
        '/mapa-red/api/cajas/{id}/modelo',
        '/mapa-red/api/clientes/{id}/cajas', // #1702: «Ver caja» desde la ficha del cliente
        '/mapa-red/api/cajas/{id}/troncales-cercanas',
    ],
    // #1930 — el controlador lo exige al pasar una caja de segundo nivel a Red; la ruta es solo de registro (no existe).
    'mapa_red.caja.confirmar_paso_red' => [
        '/mapa-red/api/change-classification/paso-red',
    ],
    // #3024 — permisos de la potencia de la caja (actualizar en vivo / capturar antes-después); las rutas llegan en la fase siguiente.
    'mapa_red.caja.potencia.actualizar' => [
        '/mapa-red/api/cajas/{id}/potencia/actualizar',
    ],
    'mapa_red.caja.potencia.capturar' => [
        '/mapa-red/api/cajas/{id}/potencia/capturas',
        '/mapa-red/api/cajas/{id}/potencia/capturas/estado/{token}', // #3025 seguimiento de la lectura en cola
    ],
    'mapa_red.caja.editar' => [
        '/mapa-red/api/cajas/{id}/acciones/ficha-editar',
    ],
    'mapa_red.caja.entrada.crear' => [
        '/mapa-red/api/cajas/{id}/acciones/entrada-agregar',
    ],
    'mapa_red.caja.entrada.editar' => [
        '/mapa-red/api/cajas/{id}/acciones/entrada-troncal',
    ],
    'mapa_red.caja.entrada.eliminar' => [
        '/mapa-red/api/cajas/{id}/acciones/entrada-quitar',
    ],
    'mapa_red.caja.charola.crear' => [
        '/mapa-red/api/cajas/{id}/acciones/charola-crear',
    ],
    'mapa_red.caja.charola.editar' => [
        '/mapa-red/api/cajas/{id}/acciones/charola-hilos',
    ],
    'mapa_red.caja.charola.eliminar' => [
        '/mapa-red/api/cajas/{id}/acciones/charola-quitar',
    ],
    'mapa_red.caja.fusion.crear' => [
        '/mapa-red/api/cajas/{id}/acciones/fusionar',
    ],
    'mapa_red.caja.fusion.eliminar' => [
        '/mapa-red/api/cajas/{id}/acciones/fusion-deshacer',
    ],
    'mapa_red.caja.corte.crear' => [
        '/mapa-red/api/cajas/{id}/acciones/corte-marcar',
    ],
    'mapa_red.caja.corte.eliminar' => [
        '/mapa-red/api/cajas/{id}/acciones/corte-quitar',
    ],
    'mapa_red.caja.splitter.crear' => [
        '/mapa-red/api/cajas/{id}/acciones/splitter-crear',
    ],
    'mapa_red.caja.splitter.eliminar' => [
        '/mapa-red/api/cajas/{id}/acciones/splitter-quitar',
    ],
    'mapa_red.caja.cascada.crear' => [
        '/mapa-red/api/cajas/{id}/acciones/cascada-crear',
    ],
    'mapa_red.caja.cascada.eliminar' => [
        '/mapa-red/api/cajas/{id}/acciones/cascada-deshacer',
    ],
    'mapa_red.caja.cliente.crear' => [
        '/mapa-red/api/cajas/{id}/acciones/cliente-declarar',
    ],
    'mapa_red.caja.cliente.editar' => [
        '/mapa-red/api/cajas/{id}/acciones/cliente-editar',
    ],
    'mapa_red.caja.salida.editar' => [
        '/mapa-red/api/cajas/{id}/acciones/salida-fusionar',
    ],
    'mapa_red.caja.salida.eliminar' => [
        '/mapa-red/api/cajas/{id}/acciones/salida-liberar',
    ],
    'mapa_red.caja.reserva.crear' => [
        '/mapa-red/api/cajas/{id}/acciones/reserva-crear',
    ],
    'mapa_red.caja.reserva.eliminar' => [
        '/mapa-red/api/cajas/{id}/acciones/reserva-quitar',
    ],
    'mapa_red.caja.cable.editar' => [
        '/mapa-red/api/cajas/{id}/acciones/cable-ocultar',
    ],
    'mapa_red.caja.zona.view' => [
        '/mapa-red/api/cajas/{id}/zona', // #1702
    ],
    'mapa_red.caja.encender.crear' => [
        '/mapa-red/api/cajas/{id}/acciones/encender',
        '/mapa-red/api/cajas/{id}/zona/encender', // #1702
    ],

    // #1706 (S10) — presupuesto óptico de la caja.
    'mapa_red.caja.presupuesto.view' => [
        '/mapa-red/api/cajas/{id}/presupuesto',
    ],
    'mapa_red.caja.presupuesto.editar' => [
        '/mapa-red/api/presupuesto/puertos-pon/{id}',
        '/mapa-red/api/presupuesto/organizadores/{id}',
        '/mapa-red/api/presupuesto/puertos/{id}/excepcion',
        '/mapa-red/api/presupuesto/troncales/{id}',
    ],
    'mapa_red.caja.declarada.crear' => [
        '/mapa-red/api/cajas/{id}/presupuesto/declarada',
    ],

    // ══════════════════════════════════════════════════════════════════════════
    // Catálogos del motor de ventas (item #9990808, Fase 1 de #9990781)
    // ══════════════════════════════════════════════════════════════════════════
    // Este middleware solo compara PATH, no verbo HTTP: el path de índice(GET)/
    // alta(POST) es el mismo, y el de edición(PUT)/baja(DELETE) también — por eso
    // aparecen repetidos entre ver/crear/editar/eliminar (mismo patrón que
    // fleet.geofences.view/manage). El verbo real lo valida el controller
    // (CatalogosVentasController) con `$request->user()->can(...)` por acción.
    'ventas_talento_catalogo_modalidades_ver' => [
        '/ventas/catalogos/modalidades',
        '/ventas/catalogos/modalidades/{id}',
    ],
    'ventas_talento_catalogo_modalidades_crear' => [
        '/ventas/catalogos/modalidades',
    ],
    'ventas_talento_catalogo_modalidades_editar' => [
        '/ventas/catalogos/modalidades/{id}',
    ],
    'ventas_talento_catalogo_modalidades_eliminar' => [
        '/ventas/catalogos/modalidades/{id}',
    ],
    'ventas_talento_catalogo_modos_pago_ver' => [
        '/ventas/catalogos/modos-pago',
        '/ventas/catalogos/modos-pago/{id}',
    ],
    'ventas_talento_catalogo_modos_pago_crear' => [
        '/ventas/catalogos/modos-pago',
    ],
    'ventas_talento_catalogo_modos_pago_editar' => [
        '/ventas/catalogos/modos-pago/{id}',
    ],
    'ventas_talento_catalogo_modos_pago_eliminar' => [
        '/ventas/catalogos/modos-pago/{id}',
    ],
    'ventas_talento_catalogo_parametros_reglamento_ver' => [
        '/ventas/catalogos/parametros-reglamento',
        '/ventas/catalogos/parametros-reglamento/{id}',
    ],
    'ventas_talento_catalogo_parametros_reglamento_crear' => [
        '/ventas/catalogos/parametros-reglamento',
    ],
    'ventas_talento_catalogo_parametros_reglamento_editar' => [
        '/ventas/catalogos/parametros-reglamento/{id}',
    ],
    'ventas_talento_catalogo_parametros_reglamento_eliminar' => [
        '/ventas/catalogos/parametros-reglamento/{id}',
    ],

    // Consumo de internet de los clientes: usuario, IP y tráfico desde RADIUS (#1186).
    'consumo_internet.ver' => [
        '/admin/consumo',
        '/admin/consumo/{username}',
    ],

    // ══════════════════════════════════════════════════════════════════════════
    // TestScriptController — utilería de debug (item roadmap #9991145, Fase 1 de
    // #9991116). Rutas CRÍTICAS confirmadas: DROP/CREATE TRIGGER sobre payments,
    // dump sin paginar de datos de clientes, password PPP de MikroTik en texto
    // plano, liberación de IP sin validar pertenencia. 'log-client' (MEDIO) queda
    // fuera de alcance, sigue solo con 'auth'.
    // ══════════════════════════════════════════════════════════════════════════
    'sistema.test_script.manage' => [
        '/script',
        '/information-dev',
        '/data-client-mikrotik/{id}',
        '/data-client-mikrotik-by-ip',
        '/libera-ip/{id}',
    ],

    // ══════════════════════════════════════════════════════════════════════════
    // TestScriptController (item #505): solo /log-client. Las otras 5 rutas las cubre
    // sistema.test_script.manage (#9991145), decisión posterior y más restrictiva.
    // ══════════════════════════════════════════════════════════════════════════
    'test.script.ejecutar' => [
        '/log-client',
    ],

    // Item #1200 Fase C: pantalla «Plantillas de orden» (tipos y plantillas de planta externa).
    // El controlador vuelve a exigir el permiso en su constructor.
    'talento.work_order_templates.manage' => [
        '/talento/plantillas-orden',
        '/talento/api/plantillas-orden/catalogos',
        '/talento/api/plantillas-orden/tipos',
        '/talento/api/plantillas-orden/tipos/{id}',
        '/talento/api/plantillas-orden/tipos/{id}/activo',
        '/talento/api/plantillas-orden/tipos/{id}/plantillas',
        '/talento/api/plantillas-orden/plantillas',
        '/talento/api/plantillas-orden/vista-previa',
        '/talento/api/plantillas-orden/plantillas/{id}',
        '/talento/api/plantillas-orden/plantillas/{id}/activo',
        '/talento/api/plantillas-orden/plantillas/{id}/duplicar',
        '/talento/api/plantillas-orden/plantillas/{id}/mover',
        '/talento/api/plantillas-orden/plantillas/{id}/exportar',
        '/talento/api/plantillas-orden/importar',
    ],

    // Item #1200 Fase E2: pantalla «Equipos» (equipos fijos de planta externa y supervisor del área).
    // El controlador vuelve a exigir el permiso en su constructor.
    'talento.teams.manage' => [
        '/talento/equipos',
        '/talento/api/equipos',
        '/talento/api/equipos/{id}',
        '/talento/api/equipos/{id}/desactivar',
        '/talento/api/equipos/{id}/integrantes',
        '/talento/api/equipos/{id}/integrantes/{colaboradorId}',
        '/talento/api/areas/{id}/supervisor',
    ],

    // Item #1200 Fase E3: equipos y personas del área para asignar una orden a un equipo.
    'talento.work_orders.assign_team' => [
        '/talento/api/equipos-asignables',
    ],

    // #1732 (F1): foto y firma de cierre de órdenes de la app vieja, servidas solo con sesión y permiso.
    'fotos_cierre_ver' => [
        '/tareas/{id}/cierre/foto/{archivo}',
    ],

    // Supervisión S1a (#1875): permisos por acción; S1b (#1876) cuelga sus endpoints de supervision.asignar; S1c (#1877), los de supervision.areas.editar.
    'supervision.ver' => [
        '/supervision/equipos',
        '/supervision/api/equipos',
    ],
    'supervision.asignar' => [
        '/supervision/api/supervisores/{id}/marcar',
        '/supervision/api/supervisores/{id}/quitar',
        '/supervision/api/asignar',
        '/supervision/api/subalternos/{id}/quitar',
        '/supervision/api/mover',
        '/supervision/api/historial/{id}',
        '/supervision/api/ficha/{id}',
        '/supervision/api/capacidades/{id}',
        '/supervision/api/supervisor-directo/{id}',
    ],
    'supervision.areas.editar' => [
        '/supervision/areas',
        '/supervision/areas/{id}',
        '/supervision/areas/supervisor/{supervisor}/asignar',
        '/supervision/areas/supervisor/{supervisor}/quitar/{area}',
    ],
    'supervision.reportes.ver' => [],

];
