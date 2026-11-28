<?php

/**
 * CRM Empresarial — avisos comerciales configurables (item #567, épica #554).
 *
 * TODOS apagados por defecto. Cada aviso tiene su interruptor; el comando
 * `crm-empresarial:avisos` solo corre si `habilitado` está en true.
 * Nunca usan billing_notifications, invoice_emails ni config_finance_notifications.
 */
return [
    'avisos' => [
        // Interruptor general del comando programado.
        'habilitado' => (bool) env('CRM_AVISOS_HABILITADO', false),

        // Interruptores por aviso (interno = notificación al responsable).
        'propuesta_por_vencer'      => (bool) env('CRM_AVISO_PROPUESTA_POR_VENCER', false),
        'documento_legal_por_vencer' => (bool) env('CRM_AVISO_DOCUMENTO_POR_VENCER', false),
        'documento_pendiente_validacion' => (bool) env('CRM_AVISO_DOCUMENTO_PENDIENTE', false),

        // Avisos de #1792 (13b), también apagados por defecto.
        'contrato_pendiente_firma'  => (bool) env('CRM_AVISO_CONTRATO_PENDIENTE_FIRMA', false),
        'contrato_por_vencer'       => (bool) env('CRM_AVISO_CONTRATO_POR_VENCER', false),
        'contrato_renovacion'       => (bool) env('CRM_AVISO_CONTRATO_RENOVACION', false),
        'factibilidad_pendiente'    => (bool) env('CRM_AVISO_FACTIBILIDAD_PENDIENTE', false),
        'prospecto_sin_seguimiento' => (bool) env('CRM_AVISO_PROSPECTO_SIN_SEGUIMIENTO', false),

        // Umbrales en días.
        'dias_contrato_pendiente_firma' => 7,
        'umbrales_renovacion' => [90, 60],      // solo avisa; no genera cargos, tarifas ni facturas
        'dias_factibilidad_pendiente' => 2,
        'dias_prospecto_sin_seguimiento' => 3,
        'umbrales_vencimiento' => [30, 7, 1],
        'dias_documento_pendiente' => 7,

        // Correo externo (Hub Correo): apagado; reservado para un sub-item.
        'correo_externo' => (bool) env('CRM_AVISOS_CORREO_EXTERNO', false),
    ],
];
