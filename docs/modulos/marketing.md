# Módulo Marketing

> Campañas de marketing con IA: leads, generación de contenido, video MVM, publicación multicanal y agente WhatsApp. `app/Modules/Addons/Marketing/` (+ `app/Models/Marketing/`, `app/Http/Resources/Marketing/`, `app/Observers/Marketing/`) · slug `addon-marketing` (id 129) · addon activo.

## 0. En simple
Es el departamento de mercadotecnia automatizado del sistema: captura clientes potenciales (leads) desde anuncios o formularios, un robot con IA les contesta por WhatsApp, genera videos y textos publicitarios, y publica todo en Facebook/Instagram/WhatsApp/correo.

## 1. Qué es
Módulo de marketing digital con IA integrada: captura y calificación de leads (Meta Ads + formularios propios), un agente conversacional de WhatsApp que atiende prospectos, un motor de generación de video (MVM) con Director Creativo IA, y un publicador multicanal (Facebook, Instagram, WhatsApp Status, Email) con enrutamiento inteligente y métricas.

## 2. Para qué sirve
Le sirve al equipo comercial/marketing de Meganet para no perder leads que llegan por anuncios de Meta o por formularios embebidos en la web: el sistema los captura, los califica con IA (score), y un agente de WhatsApp puede conversar con el prospecto (consultar cobertura, planes, agendar cita) antes de escalar a un humano. Además genera contenido (copy, imágenes, video corto por nicho) y lo publica directamente en los canales del negocio, midiendo resultados (métricas de la publicación) sin que un humano tenga que hacerlo a mano canal por canal.

## 3. Cómo funciona
El módulo tiene una **arquitectura híbrida por fases** (conviven sin unificar):
- **Fases 1-2** (captura/leads): modelos en `app/Models/Marketing/` (`Lead`, `LeadSource`, `LeadForm`, `LeadActivity`, `Pipeline`, `PipelineStage`, `Campaign`, `ContentTemplate`, `GeneratedContent`, `Attribution`…), 18 tablas `marketing_*`.
- **Fases 3-4.5b+** (agente IA, video, integraciones, publicación): `app/Modules/Addons/Marketing/` con `Controllers/`, `Services/`, `Jobs/`, `views/`.

**Flujo de captura de leads:** un anuncio de Meta Ads dispara el webhook público `/webhooks/marketing/meta-ads` (verificación HMAC) o un formulario embebible (`PublicLeadFormController`, `embed.js`) → se crea un `Lead` → `ProcessMetaLeadJob`/`LeadObserver` disparan `LeadScoringService` (usa Claude vía `ClaudeApiClient`) para calificar al prospecto.

**Flujo de conversación WhatsApp (agente IA):** mensajes entrantes llegan al webhook `/webhooks/marketing/evolution` (`EvolutionWebhookController`, instancia Evolution API v2) → `ProcessIncomingMessageJob` resuelve la conversación (`ConversationResolverService`) y, si el modo IA está activo, `AiAgentService` genera la respuesta usando **tools** propias (`AgentTools/`: `CheckCoverageTool`, `QueryPlansTool`, `ScheduleAppointmentTool`, `UpdateLeadTool`, `AssignToHumanTool` — este último escala a un humano) → `SendOutboundMessageJob` envía la respuesta por `EvolutionApiService`. Imágenes/documentos entrantes (p. ej. comprobantes de pago) se descargan aparte con `DownloadWhatsAppMediaJob` para consumo de otros módulos (ver Cobranza/Pagos).

**Flujo de generación de contenido y video (MVM):** `ContentGeneratorController`/`AIContentService`/`ImageGeneratorService` generan copy e imágenes vía IA; el motor de video (`Services/Video/`: `FFmpegService`, `VideoTemplateRenderer`, `KineticTextRenderer`, `AssetLibraryService`, `BrollLibraryService`) arma videos cortos a partir de `VideoTemplate` + `Brand Kit` (logo/colores/tipografías propios del negocio) + banco de b-roll (Pexels) + voz (`Services/Tts/`: `OpenAiTtsDriver`/`PiperTtsDriver`), renderizados async por `RenderVideoJob` en la cola `video-render`. El **Director Creativo IA** (`MultivariantCampaignController`/`GenerateMultivariantCampaignJob`) genera variantes de una misma campaña por **nicho** (`MarketingNiche`) con voz y estilo propios de cada nicho.

**Flujo de publicación multicanal:** `PublishingController` + `Services/Publishing/` (`ChannelManager`, `SmartRouter`, `PostPublisherService`, `TokenRefresher`) enrutan una campaña al canal adecuado según su contenido y publican vía drivers dedicados (`Services/Publishing/Drivers/`: `FacebookPageDriver`, `InstagramFeedDriver`, `InstagramReelsDriver`, `InstagramStoriesDriver`, `WhatsAppStatusDriver`, `EmailBlastDriver`), cada uno implementando `PublishDriverInterface`. `PublishPostJob` ejecuta la publicación async; `FetchMetricsJob`/`FetchAllMetricsJob` recuperan métricas después. `MetaOAuthController` gestiona la conexión de la cuenta de Meta Ads/Facebook/Instagram; `RefreshMetaTokensJob` renueva tokens.

**Rutas:** públicas (webhooks + formulario embebible) sin auth; API JSON bajo `/api/marketing/*` con `auth`; panel admin (vistas Blade) bajo `/marketing/*` con `check_route_permission`.

## 4. Qué EXPONE / qué CONSUME

**Expone**
- **Webhooks públicos:** `POST/GET /webhooks/marketing/meta-ads` (verificación + recepción de leads de Meta Ads), `POST /webhooks/marketing/evolution` (mensajería WhatsApp entrante).
- **Formulario embebible público:** `GET public/marketing/lead-form/{slug}`, `POST .../submit`, `GET public/marketing/embed.js` (script para incrustar el formulario en sitios externos).
- **API JSON** (`/api/marketing/*`, auth): leads CRUD + scoring + actividades, lead-forms CRUD, conversaciones (listar/enviar mensaje/asignar/cerrar/toggle-IA), brand-kit, video-templates, generated-content (render/descarga/progreso), multivariant-campaigns, niches, voice-comparator.
- **API de publicación** (`/api/marketing/publishing/*`, auth + permisos): canales, smart routing, publicar/reintentar/cancelar publicación, métricas, dashboard.
- **Panel admin** (`/marketing/*`, Blade + Vue): leads, lead-forms, conversaciones, video-templates/generator/queue, brand-kit, campaign-generator, voice-comparator, publishing (dashboard/setup/queue/campaign), Meta OAuth.
- **14 permisos** declarados en `module.json` (`connect-meta-account`, `create/delete-marketing-campaigns`, `generate/delete/download-video-content`, `manage-brand-assets`, `manage-integrations`, `manage-marketing-niches`, `manage-publication-queue`, `manage-publishing-channels`, `manage-video-settings`, …).
- Entrada de sidebar "Marketing" (top-level, `module-sidebar/marketing.blade.php`, bloque agregado a mano — el sidebar no lee `module.json` dinámicamente).
- **Canal WhatsApp propio** (`EvolutionApiService`, instancia `meganet-ventas`) — lo reusa el módulo **Flotas** para sus notificaciones de geocerca (ver `docs/modulos/flotas.md`), y **Cobranza/Pagos (Conciliación WhatsApp)** para recibir comprobantes de pago por WhatsApp (`DownloadWhatsAppMediaJob`/`ProcessIncomingMessageJob`).

**Consume**
- **Integration Hub** (`app/Services/Core/UsesApiIntegration`) — resuelve credenciales de `anthropic` (Claude, para IA/scoring/contenido), `evolution` (WhatsApp), `openai` (TTS/imágenes) y `pexels` (b-roll de video), con fallback Hub → `.env` → `marketing_settings`; **no** monta clientes HTTP ni keys propias fuera de ese mecanismo.
- **Cola de jobs** (`QUEUE_CONNECTION=database`) — colas `default` (mensajería/leads/publicación) y `video-render` (FFmpeg, timeout largo); requiere sus workers de Supervisor activos.
- **FFmpeg** (binario del sistema) para renderizado de video.
- **Meta Graph API** (`MetaGraphApiService`, `MetaOAuthController`) — API externa de Facebook/Instagram para OAuth, publicación y métricas.
- **Módulo Clientes/Planes** — las tools del agente IA (`CheckCoverageTool`, `QueryPlansTool`) consultan cobertura y catálogo de planes del sistema; `ScheduleAppointmentTool` agenda citas contra el módulo de Scheduling.

## 5. Multiempresa y equipo
**En simple:** cada persona que entra a Marketing lo hace «dentro de una empresa» y con un rol; el sistema decide eso solo, antes de dejarla ver nada.
- **`marketing.empresa`** (`Middleware/ResolverEmpresaActiva`): va después de `auth` en toda ruta autenticada. Fija la empresa activa de la petición. Usuario inactivo → se cierra su sesión (401 en API, login en pantalla). Quien tiene un rol de `marketing.roles_con_acceso` (super-administrator, Administrador, DESARROLLADOR, Mostrador) entra como admin de Meganet. Quien no, necesita la marca del equipo y una fila activa `admin` en Meganet; si no, 403 `sin_empresa` o `sin_acceso`.
- **Hoy la empresa activa siempre es Meganet (id 1)**: se ignora la elegida en sesión y el selector está oculto. La lógica multiempresa (tablas `marketing_empresas` y `marketing_empresa_usuario`, scope y trait) sigue en el código sin borrarse.
- **`marketing.rol:admin,marketing,ventas`** (`Middleware/RequiereRolEmpresa`): exige que el rol de la persona en la empresa activa esté en la lista; si no, 403 `sin_permiso_rol`. Roles posibles: `admin`, `marketing`, `ventas`.
- En `routes.php` hay tres combinaciones: `$V` (admin, marketing y ventas: leads y conversaciones), `$M` (solo admin y marketing) y `$MP` (además exige Meganet como empresa activa: configuración compartida).
- «Empresas y equipo»: `EmpresaController` y `EmpresaUsuarioController` (permiso `marketing.empresas.gestionar`). Solo escriben en `marketing_empresa_usuario`; nunca dan ni quitan roles o permisos del sistema.

## 6. Campañas 360
**En simple:** un asistente le pide a la IA una estrategia completa y piezas listas (textos, imágenes, videos) para una campaña; la persona las revisa y las manda a producir.
- **Asistente** (pantalla `/campanas-360/nueva`, `Campana360Controller`): alta, edición, ficha, borrado y cambio de estado (`POST /api/marketing/campanas-360/{id}/estado`; estados en `CatalogosCampana360::ESTADOS_CAMPANA`).
- **Generar** (`Campana360GeneracionController`): `POST .../{id}/generar` crea la estrategia y las piezas con IA (`Services/Campanas360/`: `GeneradorEstrategia`, `GeneradorPiezas`, `RepartoPresupuesto`, `ValidadorPiezas`); `GET .../{id}/progreso` informa el avance; `PUT .../{id}/estrategia` guarda ajustes a mano.
- **Piezas** (`Campana360PiezaController`): `PUT` edita una pieza, `POST .../piezas/{piezaId}/regenerar` la rehace con IA, y `POST .../piezas/{piezaId}/producir` la manda a producir; si es video, `GuionAMvm` y `ProductorVideoCampana` la pasan al motor MVM. Esas tres rutas llevan `throttle:6,1`.
- **Videos** (`Campana360VideoController`): `.../videos/{videoId}/ver` y `.../miniatura`.
- Todas las rutas de Campañas 360 son `$M` (admin y marketing).

## 7. Campañas piloto
**En simple:** antes de mandar una campaña A/B por correo a toda la lista, se prueba con una lista interna y se mide quién abre y quién da clic.
- API `/api/marketing/pilot-campaigns` (`PilotCampaignController`, `$M`): listar, crear, ver, borrar, `POST /{id}/dry-run`, `POST /{id}/send` y `POST /{id}/sends/{sendId}/mark-converted`.
- **Dry-run** (`PilotCampaignService::dryRun`): no envía nada; cuenta destinatarios por variante, valida el SMTP y arma una vista previa renderizada.
- **Tracking** (públicas, sin sesión, `PilotCampaignTrackingController`): `GET /marketing/pilot/track/open/{token}.gif` registra la apertura (pixel) y `GET /marketing/pilot/track/click/{token}` registra el clic y redirige. El token es alfanumérico y único por envío.
- La ficha muestra por variante: enviados, abiertos, clics y convertidos (la conversión se marca a mano).

## 8. Cronograma automático
Definido en `app/Console/Kernel.php`; requiere el cron de `schedule:run` y el worker de la cola `default`.

| Tarea | Frecuencia | Qué hace |
|---|---|---|
| `marketing:publish-due` (`MarketingPublishDueCommand`) | cada minuto, sin traslape | Toma las publicaciones en estado `queued` sin fecha o con `scheduled_for` vencida y despacha un `PublishPostJob` por cada una |
| `RefreshMetaTokensJob` | diario 03:45 | Renueva los tokens de Meta antes de que venzan |
| `FetchAllMetricsJob` | cada 4 horas | Recupera las métricas de las publicaciones ya hechas |

## 9. Rutas de Leads: legacy vs modulares
Detalle y plan de retiro: `docs/marketing-leads-rutas-legacy-vs-modular.md`.

| | Canónico | Legacy (sin consumidores) |
|---|---|---|
| Modelo | `App\Models\Marketing\Lead` | `App\Modules\Addons\Marketing\Models\Lead` |
| Controller | `MarketingLeadController` | `LeadController` |
| Prefijo de ruta | `leads`, `lead-forms` | `leads-legacy` |
| Scoring | `LeadScoringService` vía `ScoreLeadJob` | `LeadQualifierService` |
| Observer | `LeadObserver` (registrado) | ninguno |
| Uso en la UI | Sí (Kanban/CRM) | Ninguno |

Las rutas legacy siguen registradas (`leads-legacy/table`, `{id}`, `{id}/qualify`, `{id}/status`, `{id}/assign`); su retiro está pendiente de confirmar con Irving que nada externo las usa.

---
_Doc viva generada por el Circuito CC (pool de documentación del sistema). Read-only sobre el código, aditiva. Sin secretos._
