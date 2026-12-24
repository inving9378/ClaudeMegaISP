# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

Usuario principal: la Dirección de Meganet (Irving). Usa el panel para supervisar la operación completa del ISP: clientes, cobranza y finanzas, red, el War Room y la Hoja de Ruta del circuito de mejora continua.

El sistema también tiene personal operativo con roles propios y un Portal Cliente para suscriptores, pero ninguno de los dos quedó confirmado como audiencia principal de diseño.

## Product Purpose

MegaISP es el sistema de gestión de Meganet Telecomunicaciones para operar su ISP. Concentra clientes, facturación y pagos, CRM, planes (Internet, VoIP, Custom, Bundle), integración MikroTik, OLT/ONU, mapa de la red de fibra, tickets, inventario, vendedores y comisiones, y agendamiento.

El éxito se mide en que la Dirección pueda ver y decidir sobre toda la operación desde un solo lugar.

## Positioning

Herramienta interna, hecha a la medida de la operación de Meganet. No se vende ni se licencia a otros ISPs. Su diferencia es que modela los procesos reales de Meganet, no los de un ISP genérico.

## Operating Context

- Aplicación web de escritorio, servida en la red de Meganet (DEV y PROD separados).
- Arquitectura modular: módulos Core y Addons que se instalan, actualizan y desinstalan desde `/admin/modules`; cada addon declara su menú, permisos y tarjetas en `module.json`.
- Permisos por rol (Spatie) que deciden qué ve cada usuario, incluido el sidebar.
- JARVIS: el asistente del sistema (widget flotante) que consulta clientes, pagos y tickets y prepara cambios que el usuario confirma.
- Circuito de mejora continua: Hoja de Ruta con items que trabajan agentes y aprueba la Dirección.

## Capabilities and Constraints

- Stack fijo: Laravel 10, Vue 3, Quasar cargado como UMD (no npm), Blade y Font Awesome 5 Free. No se introducen frameworks de UI nuevos.
- Los botones `q-btn` de Quasar usan Material Icons; el resto de la interfaz usa Font Awesome 5 (validar nombres contra `public/assets/css/icons.min.css`).
- Modo oscuro obligatorio: toda pantalla funciona en claro y oscuro mediante `data-layout-mode` y el ref `darkMode` de `resources/js/hook/appConfig.js`. No se usa `prefers-color-scheme`.
- Terminología: «JARVIS» es el nombre visible del asistente; «Hoja de Ruta», «circuito», «War Room», «MegaFamilia», «Embajadores» son nombres propios del sistema.
- Servicios compartidos únicos: WhatsApp, mapas e IA tienen un solo proveedor en el sistema; ninguna pantalla monta el suyo.

## Brand Commitments

- Marca: Meganet Telecomunicaciones. Logo oficial en `public/images/logo_meganet_oficial.png`.
- Toda la interfaz en español (México).
- JARVIS es el único nombre del asistente frente al usuario.

## Evidence on Hand

- Logos de Meganet en `public/images/` (`logo_meganet_oficial.png`, `logo-sm.svg` y variantes).
- No hay testimonios, casos de éxito ni métricas publicables: no inventarlos.

## Product Principles

1. La Dirección ve la operación completa sin cambiar de herramienta.
2. Lo que existe se conecta, no se duplica: un solo servicio por capacidad.
3. Cada módulo se integra por su contrato (`module.json`), no con excepciones a mano.
4. Ninguna acción con efecto real (dinero, red, permisos) se ejecuta sin confirmación humana.
