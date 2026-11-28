# Catálogo de módulos: data-drift dev↔prod (2026-07-01)

> Movido desde `CLAUDE.md` el 2026-11-12 (#1372) sin cambiar el texto. Las reglas que deben llegar cargadas siguen en
> `CLAUDE.md`; esto es detalle e histórico para leer cuando una tarea toque el tema.

## HOJA DE RUTA — Items pendientes

### Catálogo de módulos (form config DB-driven) — data-drift dev↔prod (2026-07-01)

**Contexto:** el generador de contratos ("Generar Contrato" en CRM y Clientes) no pintaba los selectores en dev. El síntoma parecía frontend, pero la causa raíz fue **data-drift**: la config de cada formulario es DB-driven (`Module::getfields()` vía `HelperController::getFieldsByModule`, keyed por `name`), y el row de catálogo `DocumentTemplateClient` (+ sus campos) faltaba en dev porque las migraciones que lo crean fueron archivadas a `database/migrations_old/` y **no corren en un migrate fresco**. `->getfields()` sobre null → 500 mudo → `fieldsJson={}` → form vacío.

| Item | Descripción | Estado | Prioridad |
|------|-------------|--------|-----------|
| **Data-drift catálogo `modules` (RESUELTO)** | Rows `DocumentTemplateClient` (+3 campos type/template/html) y `FiltersTaskCalendar` ausentes en dev. Repuesto con migración **aditiva idempotente** `2026_07_01_000000_restore_document_template_client_module.php` (`firstOrCreate` por row y por campo, `down()` vacío a propósito — reponer catálogo real de prod). Commit `9b961269` (migración) + `373bee93` (guard de null en `HelperController` ×5). Verificado: `getfields()` devuelve los 3 campos, `select-2-type-template` presente, modal pinta en CRM y Clientes. Config replicada 1:1 del dump canónico `sql_test_unit.sql` (module 62). | ✅ **Resuelto** | — |
| **Barrido de guards de null en `HelperController` (RESUELTO)** | Se agregó `abort_if(!$module, 404, ...)` en los 3 hermanos que faltaban (`getColumnsByModule`, `getColumnDtExpandByModule`, `setColumnDtExpandByModule`) → 8 guards totales en el controller. Commit `2d214089`. | ✅ **Resuelto** | — |
| **Catálogo esencial atrapado en `migrations_old/` (PROCESO — la de fondo)** | Causa raíz del bug de hoy: migraciones que crean rows de catálogo (`modules` + campos) fueron archivadas → cada dev nuevo nace con **huecos**, y el síntoma aparece disfrazado de bug de frontend. **Definir política:** mover el catálogo esencial a un **seeder versionado idempotente** que SÍ corra por entorno, o documentar qué rows son canónicos. Sin esto, el próximo módulo repite el patrón. | ⚠️ Pendiente | **Alta** |
| **`json_decode(null)` en `Module.php` (RESUELTO)** | Guard `!== null` en `options` (186) e `inputs_depend` (190) → sin deprecation PHP 8.1 en `getfields()` (verificado: tinker limpio). Solo 186/190 requerían cambio; la **241** (`default_value`) ya era null-safe vía `isset()`+`isJson()`. Commit `1c2f5f3e`. | ✅ **Resuelto** | — |
| **`ComponentFormDefault.vue:356`** | El `v-if` de `select-2-type-template` es el único (~1 de 45) **sin `&& json.include`**. Inofensivo en los flujos actuales (el padre `v-for` ya filtra por `include`), pero inconsistente; muerde a cualquier consumidor que monte el componente sin el wrapper padre. | ⚠️ Pendiente | Media |
| **`DefaultValueRepository.php:35` (RESUELTO)** | `auth()->user()->id` → `auth()->user()?->id` en las **5** ocurrencias (26/35/44/54/64) → sin NPE en CLI/sin-sesión; path HTTP idéntico. Commit `617d03b4`. | ✅ **Resuelto** | — |
| **IDs de módulo divergentes dev↔prod (NOTA)** | Tras el fix, `FiltersTaskCalendar` quedó **id=133 en dev vs id=78 en prod** (auto-increment distinto). No afecta hoy (todo resuelve por `name`), pero si algún código referencia módulos por **id numérico hardcodeado**, esa divergencia podría morder. | 📝 Nota | Baja |
