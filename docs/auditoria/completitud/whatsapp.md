# Auditoría de completitud — WhatsAppAgent (parte de #3656, padre #3609, item #3764)

Fecha: 2026-12-30. Solo lectura del código; no se cambió nada de la app. Módulo que envía mensajes reales y guarda secretos de webhook y llaves de proveedor: los items nuevos de esta auditoría son de documentación o pruebas de solo lectura; lo que toca envío, permisos o credenciales va al item de decisiones de Irving (sección 4). No hay valores de secretos en este archivo.

## 1. Inventario
- **Código:** `app/Modules/Addons/WhatsAppAgent/` (slug `addon-whatsapp-agent`, v1.0.0) — 6 controladores (Function, Instance, MetaWebhook, Panel, Send, Webhook), 12 servicios + 3 en `Services/AgenteVentas`, 5 modelos, 3 eventos (`WhatsAppMessageReceived`, `TextReceived`, `MediaReceived`), 3 listeners (`IaAutoReply`, `AgenteVentasText`, `SendReferralShare`), 1 job (`SendWhatsAppMessageJob`), 1 contrato de proveedor, 16 migraciones, `system/install.sh` y `purge.sh` (Evolution API), `routes.php`.
- **Pantallas (GET con vista):** `/whatsapp` (conversaciones), `/whatsapp/instances` (líneas), `/whatsapp/funciones` (catálogo de funciones por línea; no está en el menú del `module.json`, solo la alcanza quien conoce la URL).
- **Endpoints:** 33 rutas en `routes.php` — 3 vistas, 3 webhooks públicos (`POST /whatsapp/webhook/{slug}` Evolution, `GET`/`POST /whatsapp/webhook/meta/{slug}` Meta) y 27 de API JSON bajo `/whatsapp/api/*` (conversaciones 7, técnicos 1, salud de Evolution 1, líneas 9 con QR/estado/desconectar/reiniciar, funciones por línea 3, catálogo de funciones 5, envío programático 1). Los webhooks validan `webhook_secret` con `hash_equals` (Evolution) y firma `X-Hub-Signature-256` (Meta).
- **Vue:** `resources/js/components/module/whatsapp/` (WhatsAppPanel, WhatsAppInstanceManager, WhatsAppFunctionManager) y la pestaña de ficha `WhatsAppClientTab` (declarada en `client_tab`).
- **Permisos (6, `module.json`):** `whatsapp_view_conversations`, `whatsapp_send_messages`, `whatsapp_manage_instances`, `whatsapp_manage_functions`, `whatsapp_view_logs`, `whatsapp_use_ia`. `whatsapp_view_logs` no tiene ninguna ruta ni pantalla que lo use.
- **Pruebas:** `tests/Feature/WhatsAppAgent/` — `ContratoWhatsAppAgentTest`, `HumoRutasWhatsAppAgentTest`, `ConsultasWhatsAppAgentListadoTest`; `tests/Unit/WhatsApp/MetaDocumentoPlantillaTest`. Tocan el módulo desde fuera: Marketing (`EvolutionWebhookTest`, `GatewayMessageListenerTest`) y Payments (`AutoApplyFlagContractTest`). `tests/js/`: ninguna de WhatsApp.
- **Docs:** `docs/modulos/whatsappagent.md` (47 líneas, secciones 0–4, vigente: proveedores, webhooks, eventos, agente de ventas, CRM, permisos) y guía de JARVIS `resources/asistente/guia/modulos/whatsappagent.md`.
- **Comandos artisan y tareas programadas propias:** ninguno (el envío corre por cola; la doc lo dice).

## 2. Tabla de funciones
| # | Función esperada en un ISP | Estado |
|---|---|---|
| 1 | Recibir mensajes por webhook de Evolution con validación de secreto | hecha |
| 2 | Recibir mensajes por la API oficial de Meta (verificación + firma) | hecha |
| 3 | Elegir proveedor por línea (Evolution / Meta) con interfaz común | hecha |
| 4 | Alta, edición, baja, QR, estado, desconectar y reiniciar líneas | hecha |
| 5 | Panel de conversaciones: listar, ver mensajes, enviar, marcar leído, cerrar | hecha |
| 6 | Vincular el número con el cliente existente (matcher por teléfono) | hecha |
| 7 | Pestaña de WhatsApp en la ficha del cliente | hecha |
| 8 | Envío por cola (`SendWhatsAppMessageJob`) y envío programático `/api/send` | hecha |
| 9 | Gateway único y eventos de dominio para otros módulos (Payments, Marketing) | hecha |
| 10 | Asistente IA: sugerencia de respuesta y auto-respuesta | hecha |
| 11 | Agente de Ventas IA aislado por bandera y por función de línea | hecha |
| 12 | Puente a CRM: datos recopilados, creación de lead | hecha |
| 13 | Agendar instalación / crear solicitud desde el chat | hecha |
| 14 | Catálogo de funciones por línea (asignar, exclusiva, reasignar) | hecha |
| 15 | Descarga y registro de media entrante (imagen, audio, documento) | parcial: se guarda y se emite evento; el panel solo muestra lo básico |
| 16 | Plantillas de mensaje de Meta (envío fuera de la ventana de 24 h) | parcial: hay envío de documento con plantilla, sin catálogo ni pantalla |
| 17 | Salud de Evolution en pantalla (`/api/evolution/salud`) | hecha |
| 18 | Pantalla de logs de mensajes y webhooks (`whatsapp_view_logs`) | falta: el permiso existe sin pantalla ni ruta |
| 19 | Enlace de menú a `/whatsapp/funciones` | falta (la pantalla existe sin entrada de menú) |
| 20 | Pruebas Feature de contrato y humo de rutas | hecha |
| 21 | Pruebas Feature de permisos por ruta (quién puede enviar, gestionar líneas) | parcial: humo y contrato, sin matriz permiso → ruta |
| 22 | Pruebas de los listeners (auto-respuesta, agente de ventas, referidos) | parcial: solo se ejercitan desde Marketing y Payments |
| 23 | Pruebas de firmas de webhook (Evolution y Meta) | parcial: Marketing cubre Evolution; Meta sin prueba propia |
| 24 | Pruebas JS del panel, líneas y funciones | falta |
| 25 | Documentación del módulo (secciones 0–4) | hecha |
| 26 | Doc: mapa permiso → ruta y pantalla, y las 33 rutas | parcial: la sección 4 describe por grupos, no ruta por ruta |
| 27 | Doc de operación (worker de colas, banderas de `config/whatsapp`, instalación de Evolution) | parcial: se nombra, sin guía paso a paso |
| 28 | Guía de JARVIS del módulo | hecha |

**Avance real: 18 hechas + 7 parciales×0.5 + 3 faltan×0 = 21.5 de 28 ≈ 77 %.**

## 3. Items nuevos
ITEM | WhatsAppAgent · Documentar ruta por ruta y mapa de permisos | A | Agregar a `docs/modulos/whatsappagent.md` una tabla «ruta | método | permiso | qué hace» con las 33 rutas de `app/Modules/Addons/WhatsAppAgent/routes.php` y una nota de que `whatsapp_view_logs` no tiene ruta y `/whatsapp/funciones` no está en el menú. Solo se lee código y se escribe doc. Terminado cuando todas las rutas y los 6 permisos aparecen y `tests/Unit/Asistente/TopeGuiaTest.php` sigue en verde. Decisión recomendada: derivar la lista de `php artisan route:list --path=whatsapp`.
ITEM | WhatsAppAgent · Documentar operación: worker, banderas y plantillas de Meta | A | Agregar a `docs/modulos/whatsappagent.md` una sección «Operación» con: el worker de colas que envía (`SendWhatsAppMessageJob`), las banderas de `config/whatsapp.php` (qué enciende cada una y su valor por defecto), qué hace `system/install.sh` y `purge.sh` (leer, sin ejecutar) y cómo funciona el envío con plantilla de Meta (`MetaCloudApiService`). Sin valores de llaves: solo nombres. Terminado cuando la sección existe y `TopeGuiaTest` pasa.
ITEM | WhatsAppAgent · Pruebas de firma de webhook de Meta y de matriz permiso → ruta | A | Crear `tests/Feature/WhatsAppAgent/FirmaWebhookMetaTest.php` y `PermisosRutasWhatsAppAgentTest.php` (solo pruebas nuevas, contra `megaisp_test`, datos inventados): firma válida/inválida/ausente en `WhatsAppMetaWebhookController`, y que cada ruta de `/whatsapp/api/*` responda 403 sin su permiso. No cambia código de la app. Correr por nombre de archivo, nunca el directorio.
ITEM | WhatsAppAgent · Documentar eventos, listeners y qué hace cada uno | A | Agregar a `docs/modulos/whatsappagent.md` la sección «Eventos y listeners»: tabla «evento | quién lo emite | quién lo escucha | efecto» para `WhatsAppMessageReceived`, `WhatsAppTextReceived`, `WhatsAppMediaReceived` y los listeners `IaAutoReplyListener`, `AgenteVentasTextListener`, `SendReferralShareListener` (`app/Modules/Addons/WhatsAppAgent/Events` y `Listeners`), incluyendo qué bandera de config enciende cada listener. Solo lectura de código y escritura de doc. Terminado cuando los 3 eventos y los 3 listeners aparecen y `tests/Unit/Asistente/TopeGuiaTest.php` sigue en verde. Decisión recomendada: una fila por listener, sin copiar código.
ITEM | WhatsAppAgent · Documentar el modelo de datos del módulo | A | Agregar a `docs/modulos/whatsappagent.md` la sección «Tablas»: `whatsapp_instances`, `whatsapp_conversations`, `whatsapp_messages`, `whatsapp_functions`, `whatsapp_instance_functions`, con sus columnas relevantes y estados (incluido `skipped`, de la migración `2026_07_12_090000`, y las columnas de media de `2026_07_08_210000`), leídas de las 16 migraciones de `app/Modules/Addons/WhatsAppAgent/migrations/` y de los modelos. Nombrar solo columnas, nunca valores de secretos. Terminado cuando las 5 tablas están y `TopeGuiaTest` pasa. Decisión recomendada: tabla «columna | tipo | para qué».
ITEM | WhatsAppAgent · Documentar el Agente de Ventas IA paso a paso | A | Agregar a `docs/modulos/whatsappagent.md` la sección «Agente de Ventas»: flujo de un mensaje (`AgenteVentasTextListener` → clases de `Services/AgenteVentas`), qué datos recopila (`collected_data` de `2026_05_22_200100`), cuándo crea lead en CRM (`WhatsAppCrmService`), y cómo se aísla por bandera y por función de línea (`2026_09_28_100000_seed_agente_ventas_function`). Solo lectura de código. Terminado cuando la sección existe y `TopeGuiaTest` pasa. Decisión recomendada: un diagrama de texto de 6-8 pasos.
ITEM | WhatsAppAgent · Pruebas del vinculador de número con cliente | A | Crear `tests/Feature/WhatsAppAgent/ContactMatcherWhatsAppAgentTest.php` para `WhatsAppContactMatcherService`: números con y sin lada/prefijo, `phone`/`phone2`/`phone3`, sin coincidencia y coincidencia doble, con clientes inventados creados por la propia prueba y base `megaisp_test`. No cambia código de la app; si encuentra un bug, registrarlo con `circuito:sub-item` y marcar la prueba con `markTestIncomplete`. Correr por nombre de archivo, nunca el directorio.
ITEM | WhatsAppAgent · Pruebas del resolvedor de línea | A | Crear `tests/Feature/WhatsAppAgent/LineResolverWhatsAppAgentTest.php` para `WhatsAppLineResolver`: qué línea se elige según función asignada, línea exclusiva, línea inactiva y sin línea disponible, con instancias inventadas (sin llamar a ningún proveedor). Solo prueba nueva contra `megaisp_test`; correr por nombre de archivo.
ITEM | WhatsAppAgent · Pruebas del catálogo de funciones por línea | A | Crear `tests/Feature/WhatsAppAgent/FuncionesLineaWhatsAppAgentTest.php` para `WhatsAppFunctionService` y `WhatsAppInstanceFunction`: asignar, quitar, marcar exclusiva y reasignar una función entre líneas (`routes.php:79-88`), verificando que una función exclusiva no queda en dos líneas. Datos inventados, base `megaisp_test`, sin llamadas externas. Correr por nombre de archivo.
ITEM | WhatsAppAgent · Pruebas del job de envío con proveedor simulado | A | Crear `tests/Feature/WhatsAppAgent/EnvioJobWhatsAppAgentTest.php` para `SendWhatsAppMessageJob`: con el contrato `WhatsAppProviderInterface` sustituido por un doble en el contenedor, comprobar que el mensaje pasa a enviado, que un fallo del proveedor queda registrado sin romper la cola y que no se llama a ningún proveedor real. Datos inventados, base `megaisp_test`. Correr por nombre de archivo.
ITEM | WhatsAppAgent · Pruebas del listener de auto-respuesta con IA simulada | A | Crear `tests/Feature/WhatsAppAgent/IaAutoReplyListenerTest.php`: disparar `WhatsAppTextReceived` con la IA sustituida por un doble (nunca el adaptador real) y comprobar que responde solo cuando la bandeja de la línea y la bandera lo permiten, y que un mensaje propio o de una línea sin función no genera respuesta. Datos inventados, base `megaisp_test`. Correr por nombre de archivo.
ITEM | WhatsAppAgent · Pruebas del reparto de referidos por WhatsApp | A | Crear `tests/Feature/WhatsAppAgent/SendReferralShareListenerTest.php` para `SendReferralShareListener`: con el gateway sustituido por un doble, comprobar qué mensaje se arma, a quién y que no se envía dos veces el mismo referido. Datos inventados, base `megaisp_test`, sin envío real. Correr por nombre de archivo.

## 4. Para Irving (item aparte, `requiere_irving`)
- Decidir qué hacer con `whatsapp_view_logs` (permiso sin pantalla): construir la pantalla de logs de mensajes y webhooks o retirar el permiso (toca permisos y roles).
- Entrada de menú para `/whatsapp/funciones` (decide quién ve la gestión de funciones por línea).
- Completar la gestión de plantillas de Meta (catálogo y pantalla): toca envío real y costo por conversación.
- Revisar que el webhook de Evolution rechace sin secreto en producción y que la rotación de `webhook_secret` y de llaves esté documentada (credenciales).
- Pruebas JS del panel de conversaciones (cambia el flujo de envío si se refactoriza).
