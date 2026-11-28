# CONTEXTO MEGAISP — §7. WHATSAPP (dos mundos + unificación por fases)

> Sección del mapa técnico que antes vivía en `CONTEXTO-MEGAISP.md` (dividido el 2026-11-12, #1372, sin cambiar el
> texto). Si algo aquí contradice el código, el código gana: corregirlo aquí. Índice: `CONTEXTO-MEGAISP.md`.

## 7. WHATSAPP (dos mundos + unificación por fases)

### 7.1 Los DOS mundos (hoy separados)

| Mundo | Dónde vive la config | Instancia | Qué hace | Estado |
|---|---|---|---|---|
| **Marketing (VIVO)** | Integration Hub + `App\Models\Marketing\Setting` (`evolution_api_url`, `evolution_instance_name`, api_key del Hub/env) | `meganet-ventas` | Bot de ventas + conciliación de pagos por IA. Webhook Evolution → `/webhooks/marketing/evolution` | Producción, número real |
| **WhatsAppAgent (PANEL)** | `config/whatsapp.php` (env `WHATSAPP_API_URL`=8080, `WHATSAPP_API_KEY`, `WHATSAPP_DEFAULT_INSTANCE`) + tabla `whatsapp_instances` | fila(s) del panel | Panel para conectar/ver/administrar números por QR desde Medussa | Andamiaje completo; estaba vacío |

- **Ambos apuntan al MISMO servidor Evolution (:8080) y comparten la MISMA api_key** (64 chars; el Hub la resuelve igual que `WHATSAPP_API_KEY`). Lo que difería era el mecanismo de config (DB/Hub vs archivo/env) y la tabla.
- El `EvolutionApiService` del **addon** usa la config **global** `config('whatsapp.*')` + `$instance->instance_id` para status/QR (NO las columnas `api_url`/`api_key` de la fila, que son de coherencia/futuro).
- El `EvolutionApiService` de **Marketing** resuelve por Hub/Settings (`__construct(companyId=1)`).

### 7.2 Mapa de archivos (addon WhatsAppAgent)

- Controller líneas: `.../Controllers/WhatsAppInstanceController.php` (`panel/index/store/getQr/connectionStatus/update/destroy/disconnect` + Fase 3: `functionsCatalog/assignFunction/unassignFunction/reassignFunction`). ⚠️ `store()` llama `createInstance` en Evolution → NO usarlo para reflejar la instancia viva (duplicaría). `index()` eager-carga `functions`. `connectionStatus()` persiste `phone_number` (lazy, si vacío) leyendo `ownerJid`. **`disconnect()`** = logout REAL (`POST /instances/{id}/disconnect`).
- Controller funciones (Fase 3): `.../Controllers/WhatsAppFunctionController.php` (catálogo: `panel/index/store/update/toggleExclusive/destroy`, gate `whatsapp_manage_functions` vía `WhatsAppFunctionRequest`).
- Service líneas: `.../Services/EvolutionApiService.php` (`getQrCode/getConnectionStatus/createInstance/sendAndLog` + `getInstanceProfile` → número real `ownerJid` sin `@s.whatsapp.net` + **`disconnect()`** = `DELETE /instance/logout/{instance}`, Evolution **v2.3.7**, per-instance, no-op en fakeMode).
- **Capa de funciones (Fase 3):** `Services/WhatsAppFunctionService.php` (assign/unassign/reassign — reglas en backend, punto único), `Services/WhatsAppLineResolver.php` (`lineForFunction(slug)` — lectura pura, **sin consumidores** hasta Fase 4c). ⚠️ **REGLA RELAJADA (permanente):** una función SÍ puede quedar **sin línea** → `unassign` ya NO bloquea la última asignación; **se eliminaron** los observers backstop y `WhatsAppFunctionException`/`guardInstanceRemoval`. El aviso vive en la UI.
- Modelos/tablas: `Models/WhatsAppInstance.php` (+`functions()`/`functionAssignments()`) + `whatsapp_instances` (api_key cifrada; `webhook_secret` autogen; `phone_number` = número real). `Models/WhatsAppFunction.php` + `whatsapp_functions` (catálogo, `exclusive` bool, softDeletes). `Models/WhatsAppInstanceFunction.php` (pivote plano) + `whatsapp_instance_functions` (`UNIQUE(instance_id,function_id)`).
- UI: `WhatsAppInstanceManager.vue` (líneas: estado, número, QR, checks de funciones con modales mover/reasignar/bloqueo) + `WhatsAppFunctionManager.vue` (catálogo) — ambos registrados en `app.js`, tema claro/oscuro con tokens. Blades `views/{instances,funciones}.blade.php`.
- Rutas: `.../WhatsAppAgent/routes.php`, prefijo `whatsapp`. Catálogo gate `whatsapp_manage_functions`; asignación gate `whatsapp_manage_instances`.
- **Acceso al panel (Fase 4a):** módulo **"WhatsApp" expuesto en el sidebar** (bloque hardcodeado en `sidebar.blade.php`, patrón Portal de Pago, ícono `message-circle`), con 3 submenús: **Líneas** (`/whatsapp/instances`, gate `whatsapp_manage_instances`), **Funciones** (`/whatsapp/funciones`, gate `whatsapp_manage_functions` — **revelado, Fase 3 hecha**), **Conversaciones** (`/whatsapp`, gate `whatsapp_view_conversations`). Padre gateado por `canany` de los tres. `addon-whatsapp-agent` **se mantiene en `$sidebarSuppressed`** (evita duplicado del loop dinámico). El enlace de **`/configuracion` → Mensajería** sigue conviviendo (se limpia después).
- Consumidor automático a vigilar: `PaymentApplicationService::…sendAndLog($phone,$body, null,…)` (notificador SPEI) → `active()->default()->firstOrFail()`. Si una instancia se marca `default_instance=true`, ese path empieza a enviar por ella.

### 7.3 Decisión: UNIFICAR por fases — **Opción A (ABSORBER)**

Decisión tomada: el módulo "WhatsApp" se construye **sobre el addon WhatsAppAgent** (renombrar/reencuadrar de cara al usuario, exponerlo al sidebar con submenús, y en la última fase jalar el envío de Marketing hacia acá). Menor reescritura y menor riesgo para el envío vivo; el único punto sensible es el switch final del sender, aislable tras flag. (Se descartó "módulo nuevo" por más reescritura/riesgo.)

- **Fase 1 — HECHA (dev):** exponer el panel + **reflejar** `meganet-ventas`. Migración idempotente `2026_07_04_100000_seed_meganet_ventas_instance.php` (firstOrCreate por slug, datos reales de Marketing, api_key cifrada, **`default_instance=false` + `active=true`**, status open/close en vivo). Panel protege la fila de producción (badge "En uso — producción" + Eliminar atenuado + confirmación ⚠️). **Solo refleja; no cablea nada.** Commits `a273b746` (migración) + `5dea9ac5` (panel).
- **Fase 2 — HECHA (dev):** fix dark/light del `WhatsAppInstanceManager.vue` (hardcodes → tokens `dark-light-tokens.css`; conserva verde de marca + blanco del QR). Commit `9e79a8c7`.
- **Fase 4a — HECHA (dev):** menú único "WhatsApp" en el sidebar (ver §7.2). **Solo UI de navegación** — no toca BD ni sender. Commit selectivo de `sidebar.blade.php`.
- **Fase 3 — HECHA (dev):** capa de funciones por línea. Tablas `whatsapp_functions` (catálogo, `exclusive` default true, seed Ventas/Cobranza/Soporte/Atención sin asignar) + `whatsapp_instance_functions`. Reglas en backend (`WhatsAppFunctionService`): mover exclusiva, no duplicar. **REGLA RELAJADA (permanente, decisión de Irving):** una función **puede quedar sin línea** con AVISO (antes se bloqueaba) → observers backstop y excepción **eliminados**; UI: modal de confirmación al quitar la última línea + aviso no bloqueante al borrar línea dueña única + chip "⏸ Sin línea" en el catálogo. Permiso `whatsapp_manage_functions` (5 roles admin). UI: **Gestionar funciones** (`/whatsapp/funciones`) + checks por línea. **Número real** en la tarjeta (`phone_number` del `ownerJid`). **Botón Desconectar** (logout real en Evolution, `DELETE /instance/logout/{instance}`; doble blindaje en producción: modal + teclear el nombre de la instancia). `WhatsAppLineResolver` listo para Fase 4c (sin consumidores). **No toca el sender.** Commits `33f61641`→`c6bb8c62` (nota: 3 borrados quedaron en `b4db263d` por trabajo concurrente).
- **Fase 4c — SWITCH FINAL (pendiente, roadmap 197):** unificar el **sender** — que conciliación y el bot lean la instancia/credenciales desde `whatsapp_instances`/funciones (marcar `default_instance=true` y repuntar consumidores), **detrás de feature flag con fallback a Marketing**. Único punto que toca el envío vivo.
