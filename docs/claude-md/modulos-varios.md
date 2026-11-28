# Base de datos, SmartImport y módulos menores

> Movido desde `CLAUDE.md` el 2026-11-12 (#1372) sin cambiar el texto. Las reglas que deben llegar cargadas siguen en
> `CLAUDE.md`; esto es detalle e histórico para leer cuando una tarea toque el tema.

## BASE DE DATOS

### Importación de BD de producción (proceso activo al 2026-05-23)
- Errores esperados/controlados:
  - `bundles` — `Field 'title' doesn't have a default value` → fila rechazada, sin daño
  - Duplicate PK (1062) en múltiples tablas → filas ya existentes, omitidas correctamente

- **Problema pendiente — cascada de fallos:**
  - `bundles.title` es NOT NULL → rechaza filas de bundles del dump
  - → `client_bundle_services` falla con `Attempt to read property "id" on null`
  - → `client_custom_services` falla con FK violation 1452 (`client_bundle_service_id`)
  - **Solución:** `ALTER TABLE bundles MODIFY COLUMN title VARCHAR(255) NULL;`
  - Aplicar antes de reimportar si los bundles son datos reales de producción

### Sistema de módulos (import/export)
- `ModuleRepository::MODULES_FOR_IMPORT` — lista de módulos importables
- Modelos implementan `getRequestAndStoreMethod()` para integración con SmartImport
- Reglas de validación en `ComunConstantsController::RULES`

### SmartImport — consistencia del merge inteligente (2026-06-06)
- Modo SMART = upsert por identidad: tablas identidad-por-PK (clients, bundles, client_bundle_services…) mergean por `id` y lo **preservan**; tablas de catálogo (`permissions`, `roles`, `migrations`, `system_settings`, marcadas `identity_priority=>override` en `config/smart_import.php`) mergean por **llave de negocio**.
- **Fix 1062**: `flushBulkMergeRows` descartaba mal la PK — ahora, si el merge va por llave de negocio (la PK no está en `$keys`), **descarta la PK del dump** antes del upsert (helper `primaryKeyColumns()`), evitando el choque `ON DUPLICATE` entre PRIMARY y la única de negocio. Detalle completo + verificación en `app/Modules/Addons/SmartImportExport/CHANGELOG-merge-consistency.md`.
- Pendiente decisión: remapeo de `permission_id`/`role_id` en pivotes del dump (ver changelog).

---

## MÓDULOS IMPORTANTES

### DevTools (`app/Modules/Addons/DevTools/`)
- Vista: `views/index.blade.php` → `@extends('core-layout::master')`
- **Fix aplicado:** `DevtoolsPanel.vue` — `position: fixed` → `relative`, `height: calc(100vh - 70px)`
- **Pendiente:** ocultar mini-sidebar duplicado (`.dt-sidebar`) sin romper layout

### MegaFamilia (`app/Modules/Addons/MegaFamilia/`)
- 16 tablas `parental_*` creadas
- Rutas cargadas via `ModuleServiceProvider`
