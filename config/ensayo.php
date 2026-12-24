<?php

/**
 * #1998 — QUÉ se sustituye en la base de ensayo y CÓMO. Es la lista que se aprueba antes de
 * anonimizar de verdad: cualquier cambio aquí cambia su huella y anula la aprobación.
 * Ver `php artisan ensayo:anonimizar --lista` y docs/ensayo-bd-anonimizada.md.
 */
return [

    // Huella de la lista aprobada (la imprime `--lista`). Vacía = nadie la ha aprobado y el comando
    // solo admite --dry-run. Se fija aquí, en un commit, cuando Irving dé el visto bueno.
    'huella_aprobada' => '42263454f0b00e37',

    // Bitácoras, envíos, conversaciones, instantáneas y firmas: texto libre imposible de sustituir
    // campo por campo. Se borran TODAS las filas (en la copia de ensayo).
    'vaciar' => [
        'activity_log', 'log_activities', 'client_logs', 'transaction_logs', 'failed_jobs', 'jobs',
        'personal_access_tokens', 'portal_password_otps', 'parental_otp_codes',
        'notifications', 'task_notifications',
        'asistente_acciones', 'asistente_mensajes', 'asistente_conversaciones', 'asistente_recuerdos',
        'ia_bot_conversations', 'ia_chat_conversations', 'ia_message_files', 'ia_tool_calls',
        'whatsapp_messages', 'whatsapp_conversations', 'whatsapp_identification_sessions', 'whatsapp_payment_extractions',
        'marketing_messages', 'marketing_conversations', 'marketing_lead_activities', 'marketing_publication_logs', 'marketing_pilot_campaign_sends',
        'billing_documento_evidencias', 'billing_notifications', 'invoice_emails', 'payment_emails', 'proforma_invoice_emails', 'reminders',
        'referral_notification_logs', 'referral_share_logs',
        'fleet_notification_log', 'fleet_document_alert_log', 'fleet_client_alert_deliveries', 'fleet_client_audit_log', 'fleet_document_ocr_runs',
        'payment_webhooks_log', 'firma_eventos', 'firma_evidencias', 'documento_emisiones', 'document_templates_html_backup_485',
        'talento_employee_documents', 'talento_employee_document_signatures', 'talento_employee_document_reaperturas',
        'client_fiscal_data_audits', 'client_historial_cambios', 'portal_profile_change_log', 'user_role_change_audits',
        'crm_contrato_historial', 'crm_conversiones', 'colaboradores_merges', 'orphan_client_backfill_log',
        'api_mobile_logs', 'api_integration_logs', 'import_export_logs', 'cobranza_llamada_eventos', 'voip_queue_log',
        'radius_sessions', 'parental_events', 'parental_alerts',
    ],

    // Tablas de respaldo sueltas (nombre con fecha): también se vacían.
    'vaciar_patron' => '/(_respaldo_|_backup_|_bak_?\d*$)/',

    // tabla => columna => método (métodos en App\Services\Ensayo\Anonimizador).
    'columnas' => [
        // ── Clientes ─────────────────────────────────────────────────────────
        'client_main_information' => [
            'name' => 'persona', 'father_last_name' => 'apellido', 'mother_last_name' => 'apellido',
            'email' => 'correo', 'phone' => 'telefono', 'phone2' => 'telefono', 'phone3' => 'telefono',
            'user' => 'usuario', 'password' => 'secreto', 'portal_password' => 'clave_inutil', 'web_password_hash' => 'clave_inutil',
            'nif_pasaport' => 'documento', 'street' => 'direccion', 'external_number' => 'numero',
            'internal_number' => 'numero', 'zip' => 'codigo_postal', 'address' => 'direccion',
        ],
        'client_additional_information' => [
            'original_password' => 'secreto', 'user_film' => 'usuario', 'password_film' => 'secreto',
            'password_wifi' => 'secreto', 'social_id' => 'documento', 'comment' => 'texto',
            'amount_technician_and_why' => 'texto', 'technician_attencion' => 'texto',
            // #2146 (Irving, 26-nov): el dry-run halló un correo capturado donde va la serie del módem.
            'modem_sn' => 'texto',
        ],
        'client_users' => ['user' => 'usuario'],
        'client_internet_services' => ['client_name' => 'persona', 'user' => 'usuario', 'password' => 'secreto', 'description' => 'texto'],
        'client_custom_services' => ['user' => 'usuario', 'password' => 'secreto', 'description' => 'texto'],
        'client_bundle_services' => ['description' => 'texto'],
        'client_voz_services' => ['phone' => 'telefono', 'password' => 'secreto', 'description' => 'texto', 'direction' => 'direccion'],
        'daily_internet_consumptions' => ['client_name' => 'persona'],
        'internet_consumptions' => ['client_name' => 'persona'],
        'client_fiscal_data' => [
            'razon_social' => 'empresa', 'rfc' => 'rfc', 'correo_fiscal' => 'correo', 'codigo_postal_fiscal' => 'codigo_postal',
            'calle' => 'direccion', 'num_exterior' => 'numero', 'num_interior' => 'numero', 'constancia_path' => 'nulo',
            'pending_payload' => 'json', 'contacto_facturacion_nombre' => 'persona', 'contacto_facturacion_telefono' => 'telefono',
            'contacto_facturacion_extension' => 'numero', 'contacto_facturacion_celular' => 'telefono',
        ],
        'billing_addresses' => ['billing_name' => 'persona', 'billing_street' => 'direccion', 'billing_zip_code' => 'codigo_postal'],
        'client_cfdi_invoices' => [
            'rfc_receptor' => 'rfc', 'razon_social_receptor' => 'empresa', 'xml_path' => 'nulo', 'pdf_path' => 'nulo', 'qr_path' => 'nulo',
            'cadena_original' => 'texto', 'sello_cfdi' => 'texto', 'sello_sat' => 'texto', 'respuesta_pac' => 'json',
            'motivo_cancelacion' => 'texto', 'error_mensaje' => 'texto',
        ],
        'client_invoice_cfdi' => ['rfc_receptor' => 'rfc', 'xml_path' => 'nulo', 'pdf_path' => 'nulo', 'motivo_cancelacion' => 'texto'],
        'client_estados_cuenta' => ['pdf_path' => 'nulo', 'error' => 'texto'],
        'client_billing_pauses' => ['motivo' => 'texto', 'evidencia_path' => 'nulo'],
        'client_recurring_cards' => ['openpay_customer_id' => 'documento', 'openpay_card_id' => 'documento', 'card_last4' => 'cuatro_digitos', 'card_exp' => 'texto', 'cardholder' => 'persona'],
        'document_clients' => ['title' => 'texto', 'description' => 'texto'],
        'files' => ['name' => 'archivo', 'path' => 'archivo'],
        'quote_crms' => ['name' => 'persona', 'note' => 'texto', 'memo' => 'texto'],

        // ── Dinero (solo identificadores y texto libre; montos y fechas se conservan) ──
        'payments' => ['comment' => 'texto'],
        'transactions' => ['description' => 'texto', 'comment' => 'texto'],
        'invoices' => ['notes' => 'texto', 'review_reason' => 'texto'],
        'client_invoices' => ['note' => 'texto', 'memo' => 'texto'],
        'client_payment_metadata' => ['notes' => 'texto', 'additional_data' => 'json'],
        'reported_payments' => [
            'titular' => 'persona', 'clave_rastreo' => 'documento', 'referencia_oxxo' => 'documento', 'numero_autorizacion' => 'documento',
            'ultimos4_tarjeta' => 'cuatro_digitos', 'comprobante_path' => 'nulo', 'conciliation_note' => 'texto',
        ],
        'reconciliation_tickets' => ['detail' => 'texto', 'resolution_note' => 'texto'],
        'payment_receipts' => ['file_path' => 'nulo', 'original_name' => 'archivo', 'metadata' => 'json'],
        'payment_clabes' => ['clabe' => 'clabe', 'openpay_id' => 'documento'],
        'payment_instruments' => ['external_ref' => 'documento'],
        'portal_pago_accounts' => ['clabe' => 'clabe', 'cuenta' => 'documento', 'tarjeta' => 'documento', 'titular' => 'persona', 'beneficiario' => 'persona'],
        'portal_pago_payment_links' => ['token' => 'secreto'],
        'portal_pago_payment_reports' => ['clave_rastreo' => 'documento', 'comprobante_path' => 'nulo', 'cep_resultado' => 'json', 'cep_xml_path' => 'nulo'],
        'domiciliacion_subscriptions' => ['openpay_customer_id' => 'documento', 'openpay_card_id' => 'documento', 'openpay_subscription_id' => 'documento'],
        'domiciliacion_subscription_charges' => ['openpay_charge_id' => 'documento', 'openpay_subscription_id' => 'documento'],
        'reminders_configurations' => ['reminder_payment_comment' => 'texto'],
        'cut_installations' => ['comments' => 'texto', 'constance' => 'texto'],
        'cut_suppliers_expenses' => ['comments' => 'texto'],
        'cut_extras_incomes' => ['comments' => 'texto'],
        'general_accounting_incomes' => ['description' => 'texto'],
        'general_accounting_expenses' => ['description' => 'texto'],
        'general_accounting_operations' => ['description' => 'texto'],
        'payment_by_rule' => ['comments' => 'texto', 'signature' => 'nulo'],

        // ── CRM, ventas, referidos y marketing ───────────────────────────────
        'crm_main_information' => [
            'name' => 'persona', 'father_last_name' => 'apellido', 'mother_last_name' => 'apellido', 'email' => 'correo',
            'phone' => 'telefono', 'phone2' => 'telefono', 'nif_pasaport' => 'documento', 'street' => 'direccion',
            'external_number' => 'numero', 'internal_number' => 'numero', 'zip' => 'codigo_postal', 'address' => 'direccion',
            'nombre_comercial' => 'empresa',
        ],
        'crm_lead_information' => ['last_contacted' => 'texto'],
        'marketing_generated_content' => ['input_variables' => 'json'],
        'marketing_multivariant_campaigns' => ['input_data' => 'json'],
        'document_crms' => ['title' => 'texto', 'description' => 'texto'],
        'crm_expediente_contactos' => ['nombre' => 'persona', 'telefono' => 'telefono', 'extension' => 'numero', 'celular' => 'telefono', 'correo' => 'correo'],
        'crm_expediente_representantes' => ['nombre' => 'persona', 'instrumento_numero' => 'documento', 'notaria' => 'texto', 'entidad' => 'texto', 'correo_legal' => 'correo', 'telefono' => 'telefono'],
        'crm_expediente_sitios' => ['nombre' => 'empresa', 'empresa_parque' => 'empresa', 'nave_local' => 'texto', 'calle' => 'direccion', 'num_ext' => 'numero', 'num_int' => 'numero', 'cp' => 'codigo_postal', 'referencias' => 'texto', 'horario_acceso' => 'texto', 'restricciones_seguridad' => 'texto', 'requisitos_ingreso' => 'texto'],
        'crm_expedientes' => ['razon_social' => 'empresa', 'nombre_comercial' => 'empresa', 'rfc' => 'rfc', 'telefono' => 'telefono', 'email' => 'correo', 'web' => 'texto', 'observaciones' => 'texto', 'domicilio_fiscal_calle' => 'direccion', 'domicilio_fiscal_num_ext' => 'numero', 'domicilio_fiscal_num_int' => 'numero', 'domicilio_fiscal_cp' => 'codigo_postal'],
        'crm_expediente_documentos' => ['titulo' => 'texto'],
        'crm_expediente_documento_versiones' => ['archivo_nombre_original' => 'archivo', 'nota_cambio' => 'texto'],
        'crm_contratos' => ['cargos' => 'json', 'firmantes' => 'json', 'anexos' => 'json', 'snapshot' => 'json', 'numero_orden_compra' => 'documento'],
        'crm_propuesta_versiones' => ['snapshot' => 'json', 'motivo' => 'texto'],
        'firma_participantes' => ['nombre' => 'persona', 'correo' => 'correo', 'token_hash' => 'secreto', 'otp_hash' => 'secreto'],
        'dc_contratos' => ['contraparte' => 'empresa', 'objeto' => 'texto'],
        'dc_documentos' => ['titulo' => 'texto', 'archivo_nombre_original' => 'archivo', 'ruta_archivo' => 'archivo', 'contraparte' => 'empresa', 'notas' => 'texto'],
        'dc_documento_versiones' => ['archivo_nombre_original' => 'archivo', 'ruta_archivo' => 'archivo', 'nota_cambio' => 'texto'],
        'ventas_prospectos' => ['nombre' => 'persona', 'telefono' => 'telefono', 'email' => 'correo', 'notas' => 'texto'],
        'prospects' => ['name' => 'persona', 'phone' => 'telefono', 'email' => 'correo', 'address' => 'direccion', 'cp' => 'codigo_postal'],
        'prospect_followups' => ['notes' => 'texto'],
        'referral_prospects' => ['name' => 'persona', 'phone' => 'telefono', 'email' => 'correo', 'address' => 'direccion', 'notes' => 'texto'],
        'client_referral_profiles' => ['referral_code' => 'documento', 'referral_link' => 'texto'],
        'marketing_leads' => ['full_name' => 'persona', 'email' => 'correo', 'phone' => 'telefono', 'whatsapp' => 'telefono', 'address' => 'direccion', 'postal_code' => 'codigo_postal', 'notes' => 'texto', 'raw_payload' => 'json', 'score_reason' => 'texto', 'lost_reason' => 'texto'],
        'evaluaciones_empresariales' => ['nombre_contacto' => 'persona', 'empresa' => 'empresa', 'email_contacto' => 'correo', 'whatsapp_contacto' => 'telefono', 'respuestas_json' => 'json', 'token_publico' => 'secreto'],

        // ── Órdenes, tickets y red (el mapa, sus coordenadas y nombres se conservan) ──
        'tickets' => ['topic' => 'texto', 'reporter' => 'texto', 'phone' => 'telefono', 'phone2' => 'telefono'],
        'ticket_threads' => ['message' => 'texto'],
        'tasks' => ['title' => 'texto', 'description' => 'texto', 'nota_tecnico' => 'texto', 'address' => 'direccion', 'motivo_eliminacion' => 'texto'],
        'task_closures' => ['notes' => 'texto', 'signature_path' => 'nulo', 'photo_path' => 'nulo'],
        'observation_tasks' => ['observation' => 'texto'],
        'cobranza_llamadas' => ['telefono' => 'telefono', 'ami_channel' => 'texto'],
        'olt_onus' => ['name' => 'persona', 'address' => 'direccion', 'contact' => 'texto', 'username' => 'usuario', 'password' => 'secreto', 'voip_ports' => 'json', 'wifi_ports' => 'json'],
        'network_ips' => ['user' => 'usuario', 'password' => 'secreto', 'title' => 'texto', 'comment' => 'texto', 'hostname' => 'texto'],
        'pppoe_mac_aprendidas' => ['username' => 'usuario'],
        'pppoe_csid_reaprender_pendientes' => ['username' => 'usuario', 'error' => 'texto'],
        'clientes_ipv6_prefijos' => ['usuario_pppoe' => 'usuario'],
        'mapared_enlaces_servicio' => ['cliente_nombre' => 'persona', 'cliente_numero_contrato' => 'documento', 'observaciones' => 'texto'],

        // ── Personal, usuarios, proveedores y empresa ────────────────────────
        'users' => [
            'name' => 'persona', 'father_last_name' => 'apellido', 'mother_last_name' => 'apellido', 'email' => 'correo',
            'login_user' => 'usuario', 'password' => 'clave_inutil', 'password_legacy' => 'nulo', 'remember_token' => 'nulo',
            'phone' => 'telefono', 'address' => 'direccion', 'code_postal' => 'codigo_postal', 'rfc' => 'rfc',
            'photography' => 'nulo', 'colony' => 'texto',
        ],
        'system_users' => ['phone' => 'telefono'],
        'talento_colaboradores' => ['birth_date' => 'fecha', 'curp' => 'curp', 'nss' => 'documento', 'emergency_contact_name' => 'persona', 'emergency_contact_phone' => 'telefono', 'notes' => 'texto'],
        'talento_encuestas_atencion' => ['correo' => 'correo', 'telefono' => 'telefono', 'token' => 'secreto', 'comentario' => 'texto'],
        'talento_installation_surveys' => ['comments' => 'texto'],
        'talento_work_orders' => ['notes' => 'texto', 'nota_tecnico' => 'texto'],
        'talento_attendances' => ['notes' => 'texto'],
        'parental_devices' => ['name' => 'texto', 'fcm_token' => 'nulo', 'link_token' => 'secreto'],
        'parental_profiles' => ['name' => 'persona', 'photo' => 'nulo', 'pin_hash' => 'secreto'],
        'fleet_client_alert_contacts' => ['nombre' => 'persona', 'email' => 'correo', 'telefono' => 'telefono'],
        'fleet_client_operators' => ['nombre' => 'persona', 'telefono' => 'telefono', 'licencia_numero' => 'documento', 'notas' => 'texto'],
        'fleet_assignments' => ['operator_name' => 'persona', 'notes' => 'texto'],
        'fleet_vehicles' => ['plates' => 'documento', 'vin' => 'documento', 'motor_number' => 'documento', 'habitual_location' => 'direccion', 'notes' => 'texto', 'gps_sim' => 'telefono'],
        'fleet_devices' => ['sim_number' => 'telefono', 'notes' => 'texto'],
        'fleet_providers' => ['contact_name' => 'persona', 'phone' => 'telefono', 'email' => 'correo', 'address' => 'direccion', 'notes' => 'texto'],
        'suppliers' => ['name' => 'empresa', 'rfc' => 'rfc', 'address' => 'direccion', 'phone' => 'telefono', 'email' => 'correo'],
        'supplier_vendors' => ['name' => 'persona', 'last_name' => 'apellido', 'phone' => 'telefono', 'email' => 'correo'],
        'company_information' => ['legal_representative' => 'persona', 'email' => 'correo', 'atention_client_phone' => 'telefono', 'bank_account' => 'documento'],

        // ── Credenciales: no son datos personales, pero en una copia sobran ──
        'api_integrations' => ['name' => 'texto', 'config' => 'json'],
        'email_settings' => ['mail_username' => 'correo', 'mail_password' => 'nulo', 'mail_from_address' => 'correo'],
        'config_finance_notifications' => ['email_bcc' => 'correo'],
        'mikrotiks' => ['password_api' => 'secreto', 'password_api_ro' => 'secreto'],
        'routers' => ['secret_radius' => 'secreto'],
        'voip_configuracion' => ['sip_secret' => 'nulo', 'callerid_numero' => 'telefono'],
        'voip_troncales' => ['secret' => 'nulo', 'usuario' => 'usuario', 'did' => 'telefono'],
        'voip_extensiones' => ['nombre' => 'persona', 'secret' => 'nulo', 'callerid' => 'texto'],
        'whatsapp_instances' => ['api_key' => 'nulo', 'webhook_secret' => 'nulo', 'phone_number' => 'telefono', 'qr_code' => 'nulo'],
    ],

    // Lo que se deja tal cual A PROPÓSITO (se muestra con la lista para aprobarlo o corregirlo).
    'conservar' => [
        'Coordenadas y geometrías (clientes, órdenes, ONUs y mapa): son el insumo del ensayo.',
        'IDs, relaciones, colonia/municipio/estado, montos, fechas, folios y estados.',
        'Nombres de cajas, equipos, proyectos y nomenclaturas del mapa de red.',
        'MAC, números de serie de equipos e IPs de red.',
        'Referencia de pago interna del cliente y folios de factura.',
        'Catálogos, permisos, roles, configuración y tablas de la Hoja de Ruta/circuito.',
    ],
];
