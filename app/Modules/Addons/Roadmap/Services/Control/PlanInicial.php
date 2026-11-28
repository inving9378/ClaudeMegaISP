<?php

namespace App\Modules\Addons\Roadmap\Services\Control;

/**
 * #2206 — áreas orientativas del plan maestro (#2198) y a qué área se SUGIERE cada componente del
 * inventario. La sugerencia no se guarda: la etapa de un componente la confirma una persona.
 * El orden de las áreas es el de la lista original; no es una decisión de prioridad.
 */
class PlanInicial
{
    public const ETAPAS = [
        'core' => ['nombre' => 'Núcleo, seguridad e infraestructura', 'componentes' => [
            'core-auth', 'core-usuarios', 'core-configuracion', 'core-layout', 'core-module-manager',
            'core-auditoria', 'core-release', 'core-localizacion', 'core-notifications', 'core-documentacion',
            'dir:core-security', 'ext:identidad-seguridad', 'ext:releases-deploy', 'ext:supervision',
            'addon-roadmap', 'addon-hub', 'addon-devtools',
        ]],
        'clientes-ventas' => ['nombre' => 'Clientes, servicios y ventas', 'componentes' => [
            'core-clientes', 'core-crm', 'addon-crm-empresarial', 'addon-planes', 'addon-vendedores', 'addon-ventas',
            'ext:ventas', 'addon-embajadores', 'ext:contratables', 'addon-firma-electronica',
        ]],
        'facturacion-cobranza' => ['nombre' => 'Facturación, pagos y cobranza', 'componentes' => [
            'ext:facturacion', 'addon-payments', 'addon-portal-pago', 'addon-domiciliacion', 'addon-cobranza-blaster',
        ]],
        'red' => ['nombre' => 'MikroTik, RADIUS y telecomunicaciones', 'componentes' => [
            'ext:mikrotik-red', 'ext:olt', 'addon-gestion-red', 'addon-mapa-red', 'addon-mapas', 'addon-ipv6',
            'ext:monitoreo-dedicados', 'addon-monitoreo-oficial',
        ]],
        'operaciones' => ['nombre' => 'Operaciones y soporte', 'componentes' => [
            'addon-tickets', 'addon-scheduling', 'addon-mensajes', 'addon-whatsapp-agent', 'ext:app-campo',
            'addon-logs-terceros',
        ]],
        'inventarios' => ['nombre' => 'Inventarios y activos', 'componentes' => ['addon-inventario', 'addon-flotas']],
        'administracion' => ['nombre' => 'Administración y finanzas', 'componentes' => [
            'addon-finanzas', 'addon-warroom', 'addon-documentacion-corporativa', 'core-documentos',
            'addon-evaluador-empresarial', 'addon-smart-import-export', 'core-dashboard',
        ]],
        'talento' => ['nombre' => 'Talento y recursos humanos', 'componentes' => [
            'addon-talento', 'addon-empresa', 'addon-manual',
        ]],
        'portal-cliente' => ['nombre' => 'Portal del cliente', 'componentes' => [
            'addon-portal-cliente', 'addon-megafamilia', 'ext:app-clientes',
        ]],
        'automatizacion-ia' => ['nombre' => 'Automatización e inteligencia artificial', 'componentes' => [
            'addon-ia', 'ext:asistente-jarvis',
        ]],
        'telefonia' => ['nombre' => 'Telefonía celular y nuevas líneas', 'componentes' => [
            'addon-voip', 'addon-voz-mayorista', 'dir:core-voice',
        ]],
        'comercial' => ['nombre' => 'Preparación comercial', 'componentes' => ['addon-marketing']],
    ];

    /** Clave de la etapa sugerida para un componente, o null. */
    public static function sugerida(string $claveComponente): ?string
    {
        foreach (self::ETAPAS as $clave => $etapa) {
            if (in_array($claveComponente, $etapa['componentes'], true)) {
                return $clave;
            }
        }

        return null;
    }
}
