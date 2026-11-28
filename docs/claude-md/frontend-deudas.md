# Deudas de frontend: jQuery global y estado singleton

> Movido desde `CLAUDE.md` el 2026-11-12 (#1372) sin cambiar el texto. Las reglas que deben llegar cargadas siguen en
> `CLAUDE.md`; esto es detalle e histórico para leer cuando una tarea toque el tema.

## HOJA DE RUTA — Items pendientes

### Deuda técnica frontend — antipatrón jQuery en componentes Vue

| Item | Descripción | Estado | Prioridad |
|------|-------------|--------|-----------|
| **Sidebar "Notificaciones pendientes" → 404 (preexistente)** | El link del menú **Finanzas** `/finanzas/notificaciones-pendientes` (`module-sidebar/finanzas.blade.php`, gateado por `facturacion.notif.gestionar`) **no tiene ruta registrada** → 404. Bug previo a la conciliación WhatsApp; detectado al integrar la cola de Tere (Fase 6). Revisar/crear la pantalla o quitar el link. | ⚠️ Pendiente | Baja |
| **Auditar `$(document).on` global en componentes Vue** | Antipatrón: handlers jQuery delegados en `document` dentro de `onMounted` con **IDs de botón compartidos** entre componentes y **sin `.off()`** → se acumulan handlers stale al navegar la SPA y un clic dispara instancias muertas. Detectado en `shared/TextTemplate.vue` y `shared/ContractTemplate.vue` (corregido ahí, commits 669a40bf + b4ba27d2). **Falta auditar el resto del codebase** por el mismo patrón. | ⚠️ Pendiente | Media |
| **Limpiar duplicación benigna de `#generateContract`** | `$(document).on("click", "#generateContract")` en `CrmTemplate.vue` y `PlantillasClientes.vue` usa el mismo antipatrón, pero **solo re-abre el modal** (sin consecuencia: NO duplica contratos). Aplicar el mismo fix (namespace + `.off()`) **junto con** la auditoría del item anterior. | ⚠️ Pendiente | Baja |

### Estado singleton module-level que se filtra entre pantallas SPA

| Item | Descripción | Estado | Prioridad |
|------|-------------|--------|-----------|
| **Ficha de cliente mostraba datos del cliente anterior (RESUELTO)** | Navegar de la ficha de un cliente a la de otro mostraba los datos del anterior hasta F5. Causa raíz: `hook/crudHook.js` exporta `dataForm`/`fields`/`fieldsJson`/`allFields` como **singletons module-level** compartidos por ~60 CRUDs; el bundle JS **no se recarga** en navegación SPA (spa-nav solo intercambia `#init-vue` + remonta), así que arrastraban el registro previo. Agravado porque `InformationClientCrud` cargaba datos **solo en onMounted** sin `watch(props.id)`. Fix acotado al módulo cliente (commits `7041b920`+`a04da21c`): **A** — cuerpo de carga extraído a `loadClient(id)`, ejecutado en `onMounted` **y** `watch(() => props.id)`, con **token anti-race compartido** (`clientLoadToken` en `info/comun_variable.js`) que impide que una carga lenta del cliente previo pise al actual (chequea antes de escribir `dataForm`) + try/catch en los awaits que antes abortaban la carga; **B** — `resetCrudForm()` (nuevo, aditivo en `crudHook`) llamado en `ClientCrud.onUnmounted` (raíz de la ficha, **no** en el tab: `q-tab-panels` desmonta el panel inactivo). Seguro para los ~60 CRUDs: el reset corre entre vistas y cada uno repuebla `dataForm` en su propio `onMounted`. | ✅ Resuelto | — |
| **Mejora futura (NO hecha): matar la clase entera** | Opción C (reset global de estado compartido en `spa-nav` al navegar) y Opción D (refactor de los singletons de `crudHook` a un composable con estado por-instancia) eliminarían de raíz toda la familia "singleton module-level que se filtra entre pantallas". Se dejaron fuera del fix del cliente por blast radius (~60 componentes). | ⚠️ Pendiente | Media |
