# Auditoría de completitud — Marketing (item #3654, parte de #3609)

Fecha: 2026-12-29. Solo lectura del código; no se tocó la app. Módulo: `app/Modules/Addons/Marketing/` (+ `app/Models/Marketing/`, `app/Console/Commands/Active/MarketingPublishDueCommand.php`).

## Inventario

- Rutas: ~170 en `routes.php` — webhooks públicos (Meta Ads, Evolution), formulario embebible, tracking de pilotos, API `/api/marketing/*` (leads, lead-forms, conversaciones, brand-kit, video, multivariante, nichos, voces, pilotos, dashboard, Campañas 360), API `/api/marketing/publishing/*`, panel `/marketing/*` (≈25 pantallas con vista), empresas/equipo.
- Pruebas: 72 archivos en `tests/Feature/Marketing/` (Fase 0 empresas/roles, Fase 1 navegación/dashboard/permisos, Fase 2 Campañas 360, conversaciones, agente IA, video, TTS). En `tests/js`: ninguna de Marketing.
- Documentación: `docs/modulos/marketing.md` (49 líneas, no cubre Campañas 360, empresas/equipo, pilotos ni el scheduler `marketing:publish-due`).
- Schedule: `marketing:publish-due` (cada minuto), `RefreshMetaTokensJob` (03:45), `FetchAllMetricsJob` (cada 4 h).
- Items previos en la Hoja de Ruta: #46 (cuentas Meta, aprobado), #2995, #3016, #3425 (pruebas rotas por empresa/permiso). Ninguno cubre lo de abajo.

## Tabla de funciones

| Función | Estado |
|---|---|
| Captura de leads Meta Ads (webhook + job) | hecha (1 prueba, sin escenarios de firma inválida/duplicado) |
| Formulario embebible público | hecha (1 prueba) |
| CRUD de leads + actividades + asignación | hecha |
| Scoring de leads con IA | parcial — 0 pruebas de `LeadScoringService`/`LeadQualifierService` |
| Editor de formularios (lead-forms) | hecha (1 prueba) |
| Conversaciones WhatsApp + agente IA + tools | hecha (bien probada) |
| Descarga de media entrante (`DownloadWhatsAppMediaJob`) | parcial — 0 pruebas |
| Brand Kit | hecha (1 prueba) |
| Plantillas y generación de video MVM, TTS, nichos | hecha |
| Campañas multivariante / Director Creativo | hecha |
| Campañas 360 (asistente, piezas, producir) | hecha |
| Generador de contenido y campañas clásicas | parcial — rutas legacy (`leads-legacy`, `templates`) conviven con las modulares |
| Publicación multicanal (drivers, SmartRouter, PostPublisher) | parcial — 0 pruebas de servicios/drivers |
| Cola/reintento/cancelación de publicaciones | parcial — sin prueba funcional |
| Programación de publicaciones (`PublicationSchedulerService`, `publish-due`) | parcial — sin pruebas ni doc |
| Métricas de publicación (`FetchMetrics*`) | parcial — 0 pruebas |
| Renovación de tokens Meta | parcial — 0 pruebas |
| OAuth Meta | parcial — 1 prueba de acceso |
| Campañas piloto (dry-run/envío/conversión/tracking) | hecha (5 archivos tocan) |
| Dashboard de Marketing | hecha |
| Empresas y equipo (multiempresa) | hecha |
| Pruebas de frontend (Vue) | falta |
| Documentación completa del módulo | parcial |
| Reporte de conversión lead→cliente / costo por lead | falta |
| Exportación de leads (Excel/CSV) | falta |

Hechas 12 · parciales 10 · faltan 3 → 25 funciones. Avance real = (12 + 10×0.5) / 25 = **68 %**.

## Items nuevos

ITEM | Marketing · Pruebas de LeadScoringService y LeadQualifierService | A | Crear tests/Feature/Marketing/LeadScoringServiceTest.php: con ClaudeApiClient simulado (nunca llamada real), cubrir puntaje dentro de rango, respuesta inválida de la IA (cae a puntaje por defecto sin lanzar) y que ScoreLeadJob guarda score y actividad. Archivos: app/Modules/Addons/Marketing/Services/LeadScoringService.php, LeadQualifierService.php, Jobs/ScoreLeadJob.php. Prueba que lo da por terminado: LeadScoringServiceTest en verde. Decisión recomendada: si el servicio no deja inyectar el cliente, agregar un constructor con valor por defecto (aditivo) en vez de refactorizar.
ITEM | Marketing · Pruebas de SmartRouter y PostPublisherService con drivers simulados | A | Crear tests/Feature/Marketing/PublicacionServiciosTest.php sobre Services/Publishing/SmartRouter.php y PostPublisherService.php con drivers falsos que implementan PublishDriverInterface (sin red, sin Meta real): enrutado por tipo de contenido, publicación exitosa registra estado, fallo del driver deja la publicación en error y reintentable. Prueba: PublicacionServiciosTest en verde. Decisión recomendada: registrar los drivers falsos con el contenedor dentro de la prueba, sin tocar código de la app.
ITEM | Marketing · Pruebas de cola de publicaciones (reintentar, cancelar, estados) | A | Crear tests/Feature/Marketing/PublicacionesColaApiTest.php contra PublishingController (rutas publications.retry/cancel/show/index): reintentar solo desde error, cancelar solo en pendiente, 404 de otra empresa, respuestas JSON. Con PostPublisherService simulado. Prueba: PublicacionesColaApiTest en verde. Decisión recomendada: probar el comportamiento actual; si hay una transición inválida que hoy se acepta, anotarla en la bitácora como hallazgo sin cambiarla.
ITEM | Marketing · Pruebas del comando marketing:publish-due y PublicationSchedulerService | A | Crear tests/Feature/Marketing/PublicarPendientesCommandTest.php para app/Console/Commands/Active/MarketingPublishDueCommand.php y Services/PublicationSchedulerService.php: publicaciones vencidas se encolan una sola vez, las futuras no, y con dos corridas seguidas no se duplica. Usar Queue::fake. Prueba: PublicarPendientesCommandTest en verde. Decisión recomendada: solo pruebas; si falta idempotencia, registrar sub-item.
ITEM | Marketing · Pruebas de métricas y renovación de tokens Meta (jobs con HTTP simulado) | A | Crear tests/Feature/Marketing/MetaJobsTest.php con Http::fake: FetchMetricsJob/FetchAllMetricsJob guardan métricas y toleran error 4xx sin romper la cola; RefreshMetaTokensJob/TokenRefresher renuevan solo tokens por vencer y marcan el canal como inválido si Meta rechaza. Datos inventados. Prueba: MetaJobsTest en verde. Decisión recomendada: no leer ni imprimir tokens en ninguna aserción.
ITEM | Marketing · Pruebas del webhook de Meta Ads: firma inválida, duplicados y payload vacío | A | Ampliar o crear tests/Feature/Marketing/MetaAdsWebhookTest.php sobre Controllers/MetaAdsWebhookController.php y Jobs/ProcessMetaLeadJob.php: firma HMAC inválida → 403 sin crear lead, mismo leadgen_id dos veces → un solo lead, payload sin entradas → 200 sin error. Prueba: MetaAdsWebhookTest en verde. Decisión recomendada: secreto de prueba inventado vía config en la prueba.
ITEM | Marketing · Pruebas de DownloadWhatsAppMediaJob y SendOutboundMessageJob | A | Crear tests/Feature/Marketing/MediaWhatsAppJobsTest.php con Http::fake y Storage::fake: media entrante se guarda y se liga al mensaje, falla de descarga reintenta sin duplicar, tipos no permitidos se rechazan. Archivos: Jobs/DownloadWhatsAppMediaJob.php, Jobs/SendOutboundMessageJob.php. Prueba: MediaWhatsAppJobsTest en verde. Decisión recomendada: sin envíos reales, todo simulado.
ITEM | Marketing · Pruebas de la API de leads y del formulario público (validación y límites) | A | Crear tests/Feature/Marketing/LeadsApiValidacionTest.php sobre MarketingLeadController (store/update/assign/score) y PublicLeadFormController::submit: campos obligatorios, correo/teléfono mal formados → 422, slug inexistente → 404, honeypot o doble envío no crea dos leads, asignación a usuario de otra empresa rechazada. Prueba: LeadsApiValidacionTest en verde. Decisión recomendada: si hoy se acepta un dato inválido, dejar la prueba marcada con el comportamiento real y abrir sub-item con circuito:sub-item.
ITEM | Marketing · Exportar leads a CSV con los filtros de la lista | A | Agregar GET /api/marketing/leads/export bajo el mismo middleware de leads.index ($V, sin permiso nuevo) en app/Modules/Addons/Marketing/routes.php y método export() en Controllers/MarketingLeadController.php: mismos filtros que index, columnas fijas (id, nombre, origen, estado, score, asignado, creado), CSV en streaming con límite de 5,000 filas y escape de fórmulas (=,+,-,@). Botón «Exportar» en resources/js/components/module/marketing/MarketingLeads.vue. Prueba: tests/Feature/Marketing/LeadsExportTest.php en verde. Decisión recomendada: CSV, no Excel, para no cargar la librería de Excel.
ITEM | Marketing · Reporte de leads por origen y conversión a cliente | A | Agregar a Services/Dashboard/DashboardMarketingService.php un método porOrigen() (leads, calificados, convertidos y tasa por LeadSource en el rango de fechas) y exponerlo en GET /api/marketing/dashboard/por-origen bajo $M (permiso existente); tabla simple en resources/js/components/module/marketing/dashboard/. Sin costo por lead (no hay datos de gasto confiables). Prueba: tests/Feature/Marketing/DashboardPorOrigenTest.php en verde. Decisión recomendada: solo conteos y porcentajes, sin dinero.
ITEM | Marketing · Pruebas de JavaScript de utilidades de Marketing | A | Crear tests/js/marketingUtilidades.test.mjs (formato de los .test.mjs existentes en tests/js) para las funciones puras de resources/js/components/module/marketing/ (insignias de estado/score de lead, formato de fechas de la línea de actividad). Si la lógica está dentro de .vue, extraerla a resources/js/components/module/marketing/kit/utilidades.js sin cambiar comportamiento. Prueba: node tests/js/marketingUtilidades.test.mjs pasa. Decisión recomendada: extraer solo lo que se pueda probar sin montar Vue.
ITEM | Marketing · Completar docs/modulos/marketing.md (Campañas 360, empresas, pilotos, publicación programada) | A | Agregar a docs/modulos/marketing.md las secciones que faltan: multiempresa y equipo (middleware marketing.empresa, marketing.rol), Campañas 360 (asistente, piezas, producir), campañas piloto (dry-run, tracking open/click), cronograma (marketing:publish-due, RefreshMetaTokensJob, FetchAllMetricsJob) y tabla de rutas legacy vs modulares (ver docs/marketing-leads-rutas-legacy-vs-modular.md). Solo lectura del código; sin secretos. Terminado: el archivo con las 4 secciones y sin placeholders. Decisión recomendada: texto en simple, mismo estilo del archivo.
ITEM | Marketing · Retirar rutas legacy sin consumidores (leads-legacy y templates) tras verificarlo | A | Greppear en app/ resources/ routes/ config/ y tests/ consumidores de marketing.leads-legacy.* y marketing.templates.* (routes.php líneas ~260-272) y de LeadController/MarketingController::templates*. Si hay cero consumidores fuera de la definición, borrar las rutas y métodos muertos y dejar la prueba tests/Feature/Marketing/RutasLegacyRetiradasTest.php que confirma 404/ruta inexistente. Si hay consumidores, no borrar: registrar el hallazgo en la bitácora. Decisión recomendada: borrar solo con cero consumidores confirmados.

## Decisiones para Irving

Se registra en el item «Marketing · Decisiones de Irving (auditoría de completitud)»:
1. Publicación real en Facebook/Instagram/WhatsApp Status (#46: cuentas Meta y primera publicación): requiere credenciales y es envío real. Recomendada: mantener apagado hasta que Irving conecte las cuentas.
2. Costo por lead / retorno de campaña: requiere gasto publicitario real (dinero). Recomendada: no construirlo hasta definir de dónde sale el gasto.
3. Quién ve el módulo (roles con `marketing.leads.*` y `marketing.empresas.gestionar`): #3425 detectó que 4 roles lo tienen. Recomendada: dejar como está hasta que Irving confirme la matriz.
