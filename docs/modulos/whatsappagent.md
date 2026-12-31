# Módulo WhatsApp Agent

> Mensajería WhatsApp conversacional (Evolution API o API oficial de Meta, por línea) + asistente IA y Agente de Ventas. `app/Modules/Addons/WhatsAppAgent/` · slug `addon-whatsapp-agent` · addon activo. Es el **gateway único** de WhatsApp del sistema (ver `CLAUDE.md` — servicios compartidos únicos).

## 0. En simple
Es el WhatsApp de negocio de la empresa dentro del sistema: recibe los mensajes de los clientes, un robot con inteligencia artificial puede contestar solo, y el equipo de ventas/soporte puede ver y responder los chats desde un panel web.

## 1. Qué es
Módulo que centraliza la mensajería de WhatsApp de todos los números (líneas) del ISP: recibe mensajes vía webhook (de Evolution API o de la API oficial de Meta, según el proveedor de cada línea), los guarda en el sistema, y permite responder desde un panel web o de forma automática con IA.

## 2. Para qué sirve
A vendedores y soporte les da un panel único para ver y responder conversaciones de WhatsApp de cualquier línea, con contexto del cliente (si el número ya es cliente, se vincula automáticamente). A la operación le permite automatizar respuestas frecuentes (agendar instalación, resolver dudas) con un asistente IA que puede escalar a un humano, y le da a **otros módulos** (Conciliación de pagos, notificaciones de Flotas, etc.) un solo canal de envío/recepción de WhatsApp sin que cada uno tenga que integrarse con Evolution por su cuenta.

## 3. Cómo funciona
- **Instancias (líneas):** `WhatsAppInstance` (`whatsapp_instances`) representa un número de WhatsApp vinculado vía QR a Evolution API (URL, api_key, `webhook_secret`, estado de conexión y `provider`: `evolution` por defecto o `meta`). `WhatsAppInstanceController` crea/conecta/desconecta/reinicia instancias, expone el QR y un chequeo de salud de Evolution (`/whatsapp/api/evolution/salud`); la línea se guarda aunque Evolution no responda (una línea Meta no lo necesita) y la UI avisa. Cada instancia puede tener una o más **funciones** asignadas (Ventas, Cobranza, Soporte…) vía el catálogo `WhatsAppFunction` (`whatsapp_functions`) y el pivote `WhatsAppInstanceFunction` (`whatsapp_instance_functions`); `WhatsAppFunctionService` es el punto único que asigna/mueve/reasigna funciones (una función `exclusive` solo puede vivir en una línea a la vez).
- **Proveedor por línea:** `WhatsAppProviderFactory` elige el driver según `whatsapp_instances.provider` (interfaz `Contracts/WhatsAppProviderInterface`): `EvolutionApiService` o `MetaCloudApiService` (API oficial; credenciales en el Hub de integraciones, proveedor `whatsapp-oficial`; envía plantillas con `sendTemplate`/`sendDocumentTemplate`). Las plantillas proactivas se catalogan en `config/whatsapp_templates.php`. `WhatsAppLineResolver` resuelve qué línea atiende una función (lectura pura).
- **Entrada (webhook):** Evolution llama a `POST /whatsapp/webhook/{slug}` (ruta pública, autenticada por header `X-Webhook-Secret`/`apikey` contra `whatsapp_instances.webhook_secret`, comparación `hash_equals`). La API oficial de Meta usa `GET`/`POST /whatsapp/webhook/meta/{slug}` (`WhatsAppMetaWebhookController`: handshake `hub.challenge` con verify token y firma HMAC-SHA256 en el POST). Ambas rutas son públicas (`PUBLIC_ROUTES` de `CheckRoutePermission`, exentas de CSRF). `WhatsAppWebhookController` valida y delega en `WhatsAppRouterService::route()`, que distingue eventos de mensaje/conexión/QR. Para mensajes entrantes: dedup por `evolution_message_id`, resuelve el número de contacto, intenta matchear con un cliente existente (`WhatsAppContactMatcherService`, compara últimos 10 dígitos contra `client_main_information.phone/phone2/phone3`), crea/actualiza la `WhatsAppConversation` (`whatsapp_conversations`) y persiste el `WhatsAppMessage` (`whatsapp_messages`, con soporte de texto/imagen/documento/audio/video/ubicación/sticker).
- **Publicación de eventos (gateway → consumidores):** tras persistir un mensaje entrante, el router dispara `WhatsAppMessageReceived` (genérico) más uno especializado por tipo: `WhatsAppTextReceived` (texto) o `WhatsAppMediaReceived` (imagen/documento). Los eventos viajan con las funciones asignadas a la línea (`lineFunctions`) para que cada listener se autogatee. El módulo mismo se suscribe a `WhatsAppTextReceived` vía `IaAutoReplyListener` (cola `default`) para la auto-respuesta de ventas; otros módulos (p. ej. Conciliación de pagos en `Payments`) se suscriben igual, sin tocar el router.
- **Asistente IA:** `WhatsAppIAService` arma el prompt (mensaje + historial + contexto del cliente + datos ya recopilados) y llama al proveedor Claude activo en `ia_proveedores` (driver `claude`). `WhatsAppAutoReplyService` (modo automático, gateado por `config('whatsapp.auto_reply')` + función de línea `ventas`; umbral `auto_reply_min_confidence`, tono `auto_reply_tone`) decide si envía el borrador solo (confianza ≥ umbral) o lo deja guardado en `whatsapp_messages.context` para que un agente humano lo revise/envíe desde el panel (`WhatsAppPanelController::iaAssist`, endpoint manual equivalente).
- **Agente de Ventas (IA), aislado:** `AgenteVentasTextListener` (cola `default`) se suscribe a `WhatsAppTextReceived`; solo actúa si `whatsapp.agente_ventas_enabled` está encendida y la línea tiene la función `agente_ventas` (y NO la genérica `ventas`: si tiene ambas se omite para no responder doble). Usa `Services/AgenteVentas/` (`AgenteVentasIAService`, `AgenteVentasReplyService`, `AgenteVentasDisponibilidadService`, que respeta el tope `agente_ventas_max_instalaciones_dia`) y confianza mínima `agente_ventas_min_confidence`. Cero código compartido con el bot genérico.
- **Puente a CRM:** `WhatsAppCrmService` acumula datos extraídos por la IA en `whatsapp_conversations.collected_data`, crea un lead (`Crm`+`CrmMainInformation`+`CrmLeadInformation`) cuando hay intención de instalación con datos mínimos, resuelve dirección contra los catálogos geo (`states`/`municipalities`/`colonies`), y agenda instalación creando un `Ticket` vinculado al lead.
- **Salida (envío):** `EvolutionApiService::sendAndLog()` es el punto que llama a la API real de Evolution y registra el `WhatsAppMessage` saliente (dirección `out`); el envío efectivo corre por cola vía `Jobs/SendWhatsAppMessageJob`. `WhatsAppGateway` es la **fachada única** de transporte que deben usar los módulos consumidores (envío de texto + descarga/almacenamiento de media entrante en disco privado `private/whatsapp/media`, con validación de tamaño/mime) — ningún otro módulo debe montar su propia integración con Evolution. **Freno maestro de envío:** con `whatsapp.sender_enabled` en `false` (default) el mensaje saliente se marca `skipped` y solo se loguea; no sale nada real.
- **Panel staff:** `WhatsAppPanelController` sirve la vista de conversaciones (`/whatsapp`) y su API (listar, mensajes, enviar, marcar leído, cerrar, sugerencia IA, agendar instalación, listado de técnicos); la pantalla `/whatsapp/instances` (permiso `whatsapp_manage_instances`) gestiona las líneas y `/whatsapp/funciones` el catálogo de funciones (`whatsapp_manage_functions`); los vendedores se filtran por `seller_id` dentro del controller, no a nivel de ruta.
- **Rutas:** todas bajo middleware `web` + `auth` + `check_route_permission`, prefijo `/whatsapp` y `whatsapp.*` como nombre de ruta, salvo los webhooks (`web` únicamente, públicos). Además, `WhatsAppInstanceController` (desconectar, reiniciar, funciones por línea) y `WhatsAppFunctionController` (alta/edición/exclusiva/borrado) validan `can('whatsapp_manage_instances')` / `can('whatsapp_manage_functions')` dentro del controller.
- **Comandos y banderas:** el módulo no define comandos artisan ni tareas programadas propias; el envío corre por cola (`SendWhatsAppMessageJob`, hay que tener el worker activo). Lo controlan las banderas de `config/whatsapp.php` (todas apagadas por default): `WHATSAPP_SENDER_ENABLED` (envío real), `WHATSAPP_AUTO_REPLY` (+ `_MIN_CONFIDENCE`, `_TONE`), `WHATSAPP_AGENTE_VENTAS_ENABLED` (+ `_MIN_CONFIDENCE`, `_MAX_INSTALACIONES_DIA`), `WHATSAPP_FAKE` (simula Evolution), y la conexión `WHATSAPP_API_URL` / `WHATSAPP_API_KEY` / `WHATSAPP_DEFAULT_INSTANCE` / `WHATSAPP_WEBHOOK_BASE_URL`. El histórico de chats atendidos por IA se sigue en `Support/HistorialWhatsApp` hacia el módulo IA (si está instalado).

### 3.1 Agente de Ventas — creación de lead en CRM y aislamiento

> Parte 2 de la sección del Agente de Ventas (el flujo conversacional y `collected_data` se documentan aparte). Todos los ejemplos usan datos inventados.

**Cuándo se crea el lead en CRM.** `AgenteVentasReplyService::maybeReply()` hace dos pasos seguidos en cada mensaje:

1. Si la IA devolvió `datos_prospecto`, `WhatsAppCrmService::accumulateData()` los mezcla en `whatsapp_conversations.collected_data` sin pisar valores previos con vacíos.
2. Si la intención es `interes_contratar`, `dando_datos` o `listo_agendar` **y** el orquestador permite la acción `crear_prospecto` (`Orquestador::permite('whatsapp.ventas', 'crear_prospecto')`), llama a `createLeadIfReady()` con la intención histórica `installation_request` (se homologa aquí para no tocar el servicio compartido).

`createLeadIfReady()` solo crea el lead si se cumplen **las tres** condiciones: la conversación aún no tiene `crm_id` (nunca duplica), la intención es `installation_request` o `schedule_visit`, y `collected_data.nombre` no está vacío (mínimo viable; el teléfono sale de `contact_number`). En una sola transacción crea `Crm` + `CrmMainInformation` (nombre, apellidos, correo, calle, números, CP y dirección en texto, `high_date` = hoy) + `CrmLeadInformation` (`source` = `WhatsApp`, `score` = 0, `owner_id` = el `Seller` ligado a `conversation.seller_id`, si hay) y guarda `conversation.crm_id`. Si la transacción falla, registra un warning y devuelve `null` sin romper la respuesta al cliente.

La dirección se resuelve con `resolveAddress()` contra `states`/`municipalities`/`colonies` (colonia por nombre + CP; no adivina). Si salen los tres IDs el lead queda en `crm_status = Nuevo`; si falta alguno, los IDs faltantes quedan en `NULL` y el estado es `Dirección a validar`, para que un vendedor humano la complete antes de agendar.

Ejemplo inventado: Ana Prueba escribe «quiero internet en Calle Falsa 123, Col. Ejemplo, CP 00000»; la IA devuelve intención `dando_datos` con ese nombre y dirección; la conversación aún no tiene `crm_id`, así que se crea el lead con `source = WhatsApp`. Si «Ejemplo» + `00000` no coincide con ninguna colonia, el lead nace como `Dirección a validar`.

**Qué NO hace el agente con el lead.** Agenda la instalación (`scheduleInstallation()`, un `Ticket` «Solicitud de función») solo si la IA confirmó fecha y hora (`registro.listo_para_agendar`), el orquestador permite `agendar_instalacion`, ya existe `crm_id`, hay cupo ese día (`AgenteVentasDisponibilidadService::tieneCupo`, tope `agente_ventas_max_instalaciones_dia`) y el lead no tiene ya un ticket. Nunca crea la cuenta de cliente ni cobra: eso lo hace una persona al concretar la visita.

**Cómo se aísla.** Tres candados independientes, en `AgenteVentasTextListener`:

1. **Bandera global:** `config('whatsapp.agente_ventas_enabled')` (`WHATSAPP_AGENTE_VENTAS_ENABLED`, apagada por default). Con ella apagada el listener sale sin hacer nada.
2. **Función de línea:** el evento debe traer la función `agente_ventas` entre las de la línea (`$event->hasFunction('agente_ventas')`). La crea la migración `2026_09_28_100000_seed_agente_ventas_function` con `firstOrCreate` por `slug`: `exclusive = true` (solo puede vivir en una línea a la vez), `active = true`, `position = 10`, y **sin asignarse a ninguna línea**; se asigna a mano desde `/whatsapp/instances`. Su `down()` la borra definitivamente.
3. **Candado cruzado:** si la misma línea tiene también la función genérica `ventas`, el agente se omite y deja un warning en el log, para que el prospecto no reciba dos respuestas al mismo mensaje.

Además, el agente no comparte código ni prompt con el bot genérico (`IaAutoReplyListener` → `WhatsAppAutoReplyService`): tiene su propio listener, `AgenteVentasIAService` y `AgenteVentasReplyService`. Lo único compartido es la plomería de CRM (`WhatsAppCrmService`), por eso se le pasa la intención homologada en lugar de modificarla. Aun con todo encendido, ninguna respuesta sale al cliente si `whatsapp.sender_enabled` está apagada.

## 4. Qué EXPONE / qué CONSUME
**Expone**
- **Vistas** (menú WhatsApp → «Conversaciones» y «Líneas»): `/whatsapp` (panel de conversaciones, `whatsapp_view_conversations`), `/whatsapp/instances` (gestión de líneas, `whatsapp_manage_instances`), `/whatsapp/funciones` (catálogo de funciones por línea, sin entrada de menú).
- **API JSON** bajo `/whatsapp/api/*`: conversaciones (listar/mensajes/enviar/marcar leído/cerrar/`ia-assist`/agendar instalación), técnicos disponibles, instancias (CRUD, QR, estado de conexión, desconectar, reiniciar, salud de Evolution), funciones por línea (asignar/desasignar/reasignar) y su catálogo (CRUD + toggle exclusiva), y `POST /whatsapp/api/send` — envío programático genérico para otros módulos.
- **Webhooks públicos** `POST /whatsapp/webhook/{slug}` (Evolution) y `GET`/`POST /whatsapp/webhook/meta/{slug}` (API oficial de Meta) — los puntos de entrada hacia el sistema.
- **Eventos de dominio** (el contrato real para integrarse sin tocar este módulo): `WhatsAppMessageReceived`, `WhatsAppTextReceived`, `WhatsAppMediaReceived`.
- **`WhatsAppGateway`** (servicio) — fachada de envío de texto + descarga de media, pensada para ser inyectada desde cualquier otro módulo.
- **6 permisos** (declarados en `module.json`): `whatsapp_view_conversations` (ver panel y pestaña de cliente), `whatsapp_send_messages` (enviar, `/api/send`, agendar instalación), `whatsapp_manage_instances` (líneas y asignar funciones), `whatsapp_manage_functions` (catálogo), `whatsapp_view_logs` (logs; sin pantalla propia hoy) y `whatsapp_use_ia` (sugerencia IA).
- **Pestaña de cliente** `WhatsAppClientTab` (declarada en `module.json` vía `client_tab`), visible en la ficha de cliente.

**Consume**
- **Evolution API** (externo, self-hosted; se instala con `system/install.sh`) y **API oficial de Meta** — los dos proveedores de transporte (`EvolutionApiService`, `MetaCloudApiService`); URL/API key de Evolution en `.env` (`WHATSAPP_API_URL`, `WHATSAPP_API_KEY`) o por instancia; credenciales de Meta en el Hub de integraciones.
- **Módulo IA** — proveedor Claude activo (`ia_proveedores`, driver `claude`) para el asistente conversacional (`WhatsAppIAService`).
- **Módulo Clientes** (`ClientMainInformation`/`Client`) — matching de contacto por teléfono.
- **Módulo CRM** (`Crm`/`CrmMainInformation`/`CrmLeadInformation`) — creación de leads desde conversaciones.
- **Tickets** — creación de solicitud de instalación al agendar desde el chat.
- **Catálogos geográficos** (`states`/`municipalities`/`colonies`) — resolución de dirección para el lead.
- **Módulos consumidores del gateway (conocidos):** el addon `Payments` (conciliación de pagos por WhatsApp) se suscribe a `WhatsAppTextReceived`/`WhatsAppMediaReceived` para leer comprobantes reportados por chat, sin integración propia a Evolution. **Embajadores** publica `ReferralShareRequested` y `SendReferralShareListener` lo traduce al gateway (síncrono; el envío real va por cola).

## 4.1 Eventos y listeners

Los tres eventos viven en `app/Modules/Addons/WhatsAppAgent/Events`. Los emite un solo lugar, `WhatsAppRouterService::publish()`, cuando un mensaje entrante ya quedó guardado en `whatsapp_messages`. Llevan solo escalares (ids, slug, texto, funciones de la línea y el nodo crudo de Evolution), así que se pueden mandar a cola. Cada listener se filtra con `hasFunction()`, la función de línea asignada a la instancia.

| Evento | Quién lo emite | Quién lo escucha | Efecto |
|---|---|---|---|
| `WhatsAppMessageReceived` (base; los otros dos lo extienden) | `WhatsAppRouterService::publish()`, una vez por cada mensaje entrante | Nadie lo escucha directamente hoy; queda para suscriptores genéricos | Contrato común. Escuchar la clase base recibe también texto y media. |
| `WhatsAppTextReceived` | `WhatsAppRouterService::publish()`, si el tipo NO es `image` ni `document` | `IaAutoReplyListener` (WhatsAppAgent); `AgenteVentasTextListener` (WhatsAppAgent); `ConciliationTextListener` (Payments); `GatewayMessageListener::handleText` (Marketing) | Respuesta automática de ventas con IA (línea con `ventas`, `WHATSAPP_AUTO_REPLY`); agente de ventas (línea con `agente_ventas`, apagado por bandera); continúa la identificación de conciliación en curso (línea con `conciliacion`); Marketing solo observa y registra en modo `shadow` (línea con `ventas`). |
| `WhatsAppMediaReceived` | `WhatsAppRouterService::publish()`, si el tipo es `image` o `document` | `ConciliationListener` (Payments); `GatewayMessageListener::handleMedia` (Marketing) | Descarga el comprobante y lo manda a conciliación (línea con `conciliacion`); Marketing solo observa y registra en modo `shadow` (línea con `ventas`). |

Listeners del módulo, uno por fila (registrados en `ModuleServiceProvider::boot()`):

| Listener | Evento que escucha | Efecto | Bandera que lo enciende |
|---|---|---|---|
| `IaAutoReplyListener` (cola `default`) | `WhatsAppTextReceived` | Respuesta automática de ventas con IA, best-effort (un fallo no propaga). Calla si la línea también tiene `agente_ventas`. | `config('whatsapp.auto_reply')` (env `WHATSAPP_AUTO_REPLY`, apagada por defecto) **y** función de línea `ventas`. |
| `AgenteVentasTextListener` (cola `default`) | `WhatsAppTextReceived` | Agente de Ventas (IA) aislado vía `AgenteVentasReplyService`. Se omite, con aviso en log, si la línea también tiene `ventas`. | `config('whatsapp.agente_ventas_enabled')` (env `WHATSAPP_AGENTE_VENTAS_ENABLED`, apagada por defecto) **y** función de línea `agente_ventas`. |
| `SendReferralShareListener` (síncrono) | `ReferralShareRequested` (lo emite Embajadores, no el gateway) | Traduce la intención de compartir a envíos de texto por `WhatsAppGateway::sendText` y devuelve el resumen enviados/fallidos; el envío real va por cola. | Sin bandera propia: corre siempre que Embajadores emite el evento. El envío real lo frena `whatsapp.sender_enabled`. |

Un mensaje de texto o de media dispara dos eventos: el base y el especializado. `IaAutoReplyListener` y `AgenteVentasTextListener` se excluyen entre sí cuando una línea tiene `ventas` y `agente_ventas` a la vez, para no contestar dos veces.

## 5. Rutas y permisos (ruta por ruta)

Derivado de `app/Modules/Addons/WhatsAppAgent/routes.php` (33 rutas). «Permiso» es el que valida el código: la columna dice dónde se aplica (**ctl** = `can()`/`authorize` dentro del controlador; **menú** = solo oculta la entrada del menú; **—** = sin chequeo propio).

**Públicas** (middleware `web`, sin login; listadas en `PUBLIC_ROUTES`)

| Ruta | Método | Permiso | Qué hace |
|---|---|---|---|
| `/whatsapp/webhook/{slug}` | POST | — (secreto `X-Webhook-Secret`/`apikey`) | Entrada de mensajes y eventos de Evolution |
| `/whatsapp/webhook/meta/{slug}` | GET | — (verify token) | Handshake `hub.challenge` de la API oficial de Meta |
| `/whatsapp/webhook/meta/{slug}` | POST | — (firma HMAC-SHA256) | Entrada de mensajes de la API oficial de Meta |

**Staff** (`web` + `auth` + `check_route_permission`, prefijo `/whatsapp`)

| Ruta | Método | Permiso | Qué hace |
|---|---|---|---|
| `/whatsapp` | GET | `whatsapp_view_conversations` (menú) | Panel de conversaciones |
| `/whatsapp/instances` | GET | `whatsapp_manage_instances` (menú) | Pantalla de gestión de líneas |
| `/whatsapp/funciones` | GET | `whatsapp_manage_functions` (menú lateral) | Pantalla del catálogo de funciones |
| `/whatsapp/api/conversations` | GET | `whatsapp_view_conversations` | Lista conversaciones (el vendedor solo ve las suyas por `seller_id`) |
| `/whatsapp/api/conversations/{id}/messages` | GET | `whatsapp_view_conversations` | Historial de una conversación |
| `/whatsapp/api/conversations/{id}/send` | POST | `whatsapp_send_messages` | Envía un mensaje en la conversación |
| `/whatsapp/api/conversations/{id}/mark-read` | POST | `whatsapp_view_conversations` | Marca la conversación como leída |
| `/whatsapp/api/conversations/{id}/close` | POST | `whatsapp_view_conversations` | Cierra la conversación |
| `/whatsapp/api/conversations/{id}/ia-assist` | POST | `whatsapp_use_ia` | Sugiere respuesta con IA |
| `/whatsapp/api/conversations/{id}/schedule-installation` | POST | `whatsapp_send_messages` | Agenda instalación (crea ticket) desde el chat |
| `/whatsapp/api/technicians` | GET | `whatsapp_view_conversations` | Técnicos disponibles para el selector del modal |
| `/whatsapp/api/evolution/salud` | GET | `whatsapp_manage_instances` | Chequeo de salud de Evolution |
| `/whatsapp/api/instances/functions-catalog` | GET | `whatsapp_manage_instances` (ctl) | Catálogo de funciones asignables a una línea |
| `/whatsapp/api/instances` | GET | `whatsapp_manage_instances` | Lista las líneas |
| `/whatsapp/api/instances` | POST | `whatsapp_manage_instances` | Crea una línea |
| `/whatsapp/api/instances/{id}` | PATCH | `whatsapp_manage_instances` | Edita una línea |
| `/whatsapp/api/instances/{id}` | DELETE | `whatsapp_manage_instances` | Borra una línea |
| `/whatsapp/api/instances/{id}/qr` | GET | `whatsapp_manage_instances` | QR para vincular el número |
| `/whatsapp/api/instances/{id}/status` | GET | `whatsapp_manage_instances` | Estado de conexión |
| `/whatsapp/api/instances/{id}/disconnect` | POST | `whatsapp_manage_instances` (ctl) | Cierra la sesión real en Evolution (logout) |
| `/whatsapp/api/instances/{id}/restart` | POST | `whatsapp_manage_instances` (ctl) | Reinicia la conexión sin logout |
| `/whatsapp/api/instances/{id}/functions` | POST | `whatsapp_manage_instances` (ctl) | Asigna una función a la línea |
| `/whatsapp/api/instances/{id}/functions/{functionId}` | DELETE | `whatsapp_manage_instances` (ctl) | Quita la función de la línea |
| `/whatsapp/api/instances/{id}/functions/{functionId}/reassign` | POST | `whatsapp_manage_instances` (ctl) | Mueve la función a otra línea |
| `/whatsapp/api/functions` | GET | `whatsapp_manage_functions` | Lista el catálogo de funciones |
| `/whatsapp/api/functions` | POST | `whatsapp_manage_functions` (ctl) | Crea una función |
| `/whatsapp/api/functions/{id}` | PATCH | `whatsapp_manage_functions` (ctl) | Edita una función |
| `/whatsapp/api/functions/{id}/exclusive` | PATCH | `whatsapp_manage_functions` (ctl) | Activa/desactiva «exclusiva» |
| `/whatsapp/api/functions/{id}` | DELETE | `whatsapp_manage_functions` (ctl) | Borra una función |
| `/whatsapp/api/send` | POST | `whatsapp_send_messages` | Envío programático para otros módulos |

**Mapa de permisos (los 6 de `module.json`)**

| Permiso | Rutas / pantallas |
|---|---|
| `whatsapp_view_conversations` | `/whatsapp`, listar/mensajes/mark-read/close de conversaciones, técnicos, pestaña de cliente |
| `whatsapp_send_messages` | `conversations/{id}/send`, `schedule-installation`, `/api/send` |
| `whatsapp_use_ia` | `conversations/{id}/ia-assist` |
| `whatsapp_manage_instances` | `/whatsapp/instances` y todo `/api/instances*` y `evolution/salud` (incluye asignar/quitar/reasignar funciones) |
| `whatsapp_manage_functions` | `/whatsapp/funciones` y `/api/functions*` |
| `whatsapp_view_logs` | **Ninguna ruta.** Está declarado en `module.json`, en la migración de permisos y en el editor de roles («Ver logs», hijo de `whatsapp_view_conversations`), pero no hay pantalla ni endpoint que lo use |

**Notas verificadas en código**
- `/whatsapp/funciones` **no está en el `menu[]` de `module.json`**; solo aparece como «Funciones» en el bloque hardcodeado de `sidebar.blade.php` y solo para quien tenga `whatsapp_manage_functions`.
- La columna «Permiso» sin «(ctl)» o «(menú)» es el que corresponde por diseño del módulo (`module.json` → `api_endpoints`), **pero `config/route_permission.php` no tiene ninguna entrada de WhatsApp**: el middleware `check_route_permission` deja pasar a administrador/desarrollador/super-administrator y a nadie más. Para el resto de roles solo cuentan los `can()` dentro de los controladores. Queda anotado como hallazgo; no se cambió nada (cambiar quién ve qué está fuera del alcance de este item).
- Las rutas de conversaciones y `/api/send` no hacen `can()` en el controlador; el vendedor se limita por `seller_id`.

## 6. Operación

### 6.1 Worker de colas que envía (`SendWhatsAppMessageJob`)

- **Quién lo encola:** `EvolutionApiService` crea el mensaje en `whatsapp_messages` con estado `pending` y despacha `SendWhatsAppMessageJob::dispatch($message->id)`.
- **Cola:** no define una propia; va a la cola `default` de la conexión que diga `QUEUE_CONNECTION` (en `config/queue.php`, si falta la llave, la conexión es `sync` y el envío ocurre en el mismo request). La conexión `database` usa la tabla `jobs` con `retry_after` de 300 s.
- **Reintentos:** `tries = 3`, `backoff = 30` s entre intentos, `timeout = 60` s por intento.
- **Qué hace:** recarga el mensaje; si ya no existe o su estado no es `pending`, sale sin hacer nada (idempotente). Si está `pending`, llama a `sendTextViaApi()`.
- **Si agota los intentos:** `failed()` marca el mensaje como `failed` y guarda el texto del error en `error_message`.
- **Cómo se arranca y supervisa:** lo consume el worker general de colas del sistema (`php artisan queue:work`, bajo Supervisor). No hay un worker exclusivo de WhatsApp. Tras cambiar código o configuración hay que correr `php artisan queue:restart`, porque el worker en memoria no recarga solo. Un mensaje que se queda en `pending` indica worker caído o cola atascada; uno en `failed` trae su causa en `error_message`.

### 6.2 Banderas de `config/whatsapp.php`

Solo nombres de llaves; los valores viven en `.env` y no se documentan aquí.

| Llave de config | Variable de entorno | Qué enciende / para qué sirve | Por defecto |
|---|---|---|---|
| `api_url` | `WHATSAPP_API_URL` | Dirección interna de Evolution API vista desde Laravel (debe ser local, no la IP pública) | apunta a localhost |
| `api_key` | `WHATSAPP_API_KEY` | Credencial de Evolution (secreto; solo en `.env`) | vacía |
| `default_instance` | `WHATSAPP_DEFAULT_INSTANCE` | Nombre de la instancia usada por defecto | `meganet` |
| `webhook_base_url` | `WHATSAPP_WEBHOOK_BASE_URL` | Base a la que Evolution devuelve webhooks a Laravel | localhost |
| `fake` | `WHATSAPP_FAKE` | Modo simulado: Evolution se finge (QR, estado de conexión, etc.) | apagada |
| `sender_enabled` | `WHATSAPP_SENDER_ENABLED` | **Freno maestro del envío real de texto.** Apagada: el mensaje queda `skipped` y solo se registra en el log lo que se habría enviado. Encenderla en prod es decisión aparte de Irving | apagada |
| `auto_reply` | `WHATSAPP_AUTO_REPLY` | Auto-respuesta con IA del bot genérico: si la confianza supera el umbral, envía el borrador solo | apagada |
| `auto_reply_min_confidence` | `WHATSAPP_AUTO_REPLY_MIN_CONFIDENCE` | Umbral de confianza de la auto-respuesta; por debajo solo guarda borrador para revisión humana | 0.80 |
| `auto_reply_tone` | `WHATSAPP_AUTO_REPLY_TONE` | Tono de las respuestas automáticas | `friendly` |
| `agente_ventas_enabled` | `WHATSAPP_AGENTE_VENTAS_ENABLED` | Enciende el cerebro del Agente de Ventas (IA); independiente de `auto_reply` | apagada |
| `agente_ventas_min_confidence` | `WHATSAPP_AGENTE_VENTAS_MIN_CONFIDENCE` | Umbral de confianza del Agente de Ventas | 0.80 |
| `agente_ventas_max_instalaciones_dia` | `WHATSAPP_AGENTE_VENTAS_MAX_INSTALACIONES_DIA` | Tope estimado de instalaciones nuevas por día al agendar | 5 |

**Notas**
- Ninguna respuesta automática llega al cliente si `sender_enabled` está apagada: es el candado final de todo envío real, incluidos los del Agente de Ventas.
- Tras cambiar el `.env`: `php artisan config:clear` y `php artisan queue:restart`.

### 6.3 Instalador y desinstalador del sistema (`system/install.sh` y `system/purge.sh`)

Documentado leyendo los scripts; no se ejecutaron. Ambos viven en `app/Modules/Addons/WhatsAppAgent/system/`, los dispara el add-on («Instalar dependencias» / quitar) y reciben `MEGAISP_ROOT` del llamador.

- **`install.sh`** instala Evolution API **nativo, sin Docker**. Carga `deploy/system/lib.sh` y, como root (`as_root`), corre `deploy/provision/install.sh` con `ALLOW_PROVISION=1` y `PROVISION_HIDE_KEY=1`. El instalador es idempotente. La guarda por `APP_URL` sigue activa: **en dev aborta** sin tocar la Evolution de dev (prod comparte hostname con dev, por eso necesita `ALLOW_PROVISION`). `PROVISION_HIDE_KEY` evita imprimir la API key porque la salida queda guardada en la página; la llave ya queda escrita en el `.env` de MegaISP como `WHATSAPP_API_KEY` (no se documenta su valor).
- **`purge.sh`** es lo inverso: corre `deploy/provision/uninstall.sh` (también como root, con `ALLOW_PROVISION=1`). Antes de borrar **respalda** la base de Evolution en `/var/backups/megaisp` y el `.env` de MegaISP. En dev aborta por la misma guarda de `APP_URL`.
- **Precaución:** `purge.sh` quita Evolution del servidor (el canal WhatsApp por Evolution deja de funcionar); solo se corre con decisión explícita y en el servidor que corresponda.

### 6.4 Envío con plantilla de Meta (`MetaCloudApiService`)

`MetaCloudApiService` implementa `WhatsAppProviderInterface` para la API oficial (Cloud API). Al construirse resuelve la integración `whatsapp-oficial` del Hub (`UsesApiIntegration`): el token de acceso viene del valor de la integración y, de su `config`, `phone_number_id`, `api_version` (por defecto `v21.0`), `app_secret` y `verify_token`. Nada de esto está en el código ni en este doc.

- **Por qué plantilla:** fuera de la ventana de 24 h desde el último mensaje del cliente, Meta solo permite mensajes proactivos con una **plantilla pre-aprobada**. `sendText`/`sendMedia` sirven dentro de la ventana.
- **`sendTemplate($to, $nombre, $idioma, $variables)`:** arma `type: template` con `name` y `language.code`; si hay variables, un componente `body` con parámetros de texto **posicionales** (`{0}`, `{1}`… del catálogo). El destinatario pasa por `normalizeRecipient()`. Meta resuelve el cuerpo aprobado por su cuenta: **no se manda el texto, solo nombre + variables**.
- **`sendDocumentTemplate(...)`:** igual, pero con encabezado DOCUMENTO. Primero `uploadMedia()` sube el PDF a `/{phone_number_id}/media` y devuelve un `media_id` (vence a los 30 días; hasta 100 MB), así el PDF viaja sin publicar URL; luego la plantilla lleva el header `document` con ese id y el nombre de archivo, más el `body` con variables.
- **Catálogo:** `config/whatsapp_templates.php` guarda por plantilla `name`, `category` (p. ej. `utility`), `lang` (`es_MX`), `header` (opcional, `document`) y `body` con marcadores `{0}`, `{1}`. Para Meta, el `body` es la **referencia para redactar y someter** la plantilla en Business Manager; el `name` debe coincidir exacto (minúsculas, guión bajo) con la aprobada. Con Evolution, que no tiene plantillas reales, ese mismo `body` se rellena y se manda como texto libre. Las de prefactura y factura pagada son propuestas aún no sometidas a Meta.
- **HTTP:** todo envío pasa por `post()` a `graph.facebook.com/{version}/{phone_number_id}/messages` con timeout de 15 s y 3 reintentos solo ante respuestas 5xx. Registra en el canal de log `evolution` estado, destinatario y tipo (no el contenido). Un 4xx lanza `RuntimeException` con el mensaje de Meta (plantilla inexistente o sin aprobar, idioma que no coincide, número de variables incorrecto, etc.).

---
_Doc viva generada por el Circuito CC (pool de documentación del sistema). Read-only sobre el código, aditiva. Sin secretos._
