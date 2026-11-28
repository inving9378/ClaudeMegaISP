# Rectificación de permisos y roles (Fases 1, 2, 2.5 y 3a)

> Movido desde `CLAUDE.md` el 2026-11-12 (#1372) sin cambiar el texto. Las reglas que deben llegar cargadas siguen en
> `CLAUDE.md`; esto es detalle e histórico para leer cuando una tarea toque el tema.

## HOJA DE RUTA — Items pendientes

### Rectificación de permisos/roles — Fase 3a (2026-07-07)

**Flip aplicado en dev:** `CheckRoutePermission` ahora honra permisos de **ROL** (directos ∪ rol), no solo directos. Dos commits: `587d467f` (revoca `scheduling_view_calendar` del rol client — último permiso que abría ruta) + `708bcba0` (flip: `PermissionTrait::getPermissionForUserAuthenticated` cambia `$user->permissions` → `$user->getAllPermissions()`, conservando `->pluck('id','name')`). Bypass por nombre de rol (`CheckRoutePermission` línea 59 + short-circuit `isAdmin()` del trait) **intacto**. El flip afecta 3 consumidores del trait (middleware + `allViewHasPermission` + `hasPermissionToView`), todos aditivos. Propiedad: solo SUMA acceso (directos ⊆ directos∪rol) → ningún staff pierde acceso. Prueba de oro verificada en dev (usuario `prueba_flip` rol Vendedor, 0 directos → alcanza `/crm/listar` por rol). **Nota:** en dev el flip es hoy un no-op de *acceso* (todo staff ya carga sus permisos-de-ruta como directos = residuo Fase 3b); su valor es estructural + futuro.

| Item | Descripción | Estado | Prioridad |
|------|-------------|--------|-----------|
| **Replicar flip en PROD** | Correr allá las 2 migraciones/commit de Fase 3a **DESPUÉS** de que Fase 2 + 2.5 estén replicadas en prod (honrar roles ANTES de limpiar los espejos contaminados sería peligroso: abriría rutas por rol a cuentas aún sucias). | ⚠️ Pendiente | **Alta** |
| **Fase 3a-bis — puerta de autorización propia del módulo OLT (RESUELTO — premisa incorrecta)** | Investigado (item #414): la premisa de que `olt_view/onu_add/onu_edit` tienen un verificador propio directos-only es **falsa**. Las rutas OLT pasan por el mismo middleware `check_route_permission` que el resto del sistema (ver `config/route_permission.php:450-500`, ~40 paths bajo `olt_view`/`onu_add`/`onu_edit`), consumen `PermissionTrait::getPermissionForUserAuthenticated()` — **el mismo trait ya flippeado en Fase 3a** (`getAllPermissions()`, commit `708bcba0`) — y por lo tanto ya heredaron el flip sin cambio adicional. La defensa en profundidad inline en `OLTsOnuController` (`auth()->user()->can('onu_add'\|'onu_edit')`, agregada en item #287) usa `Gate::before`→`hasPermissionTo()` de Spatie, que **siempre** evalúa `hasDirectPermission() \|\| hasPermissionViaRole()` — nunca fue directos-only, no requería flip. Verificado empíricamente en tinker (usuario con permiso SOLO por rol → `can()` = true). Detalle en `docs/permisos-olt-item-414-verificacion.md`. Sin cambio de código (nada que arreglar). | ✅ Resuelto | — |
| **Fase 3b — retirar copia rol→directo del `store` + huérfanos** | Quitar la copia de permisos rol→directo del alta de usuarios (`UserController::store` ~163-166) + migrar los 872 huérfanos de los 23 staff. Tras esto el flip deja de ser no-op (los directos redundantes desaparecen y el acceso pasa a resolverse por rol). | ⚠️ Pendiente | Media |

### Rectificación de permisos/roles — pendientes de Fase 2.5 (2026-07-06)

Fase 2.5 aplicada en dev (commits `179b288a` Grupo A + `af85a725` Grupo B): saneadas **395 cuentas espejo** contaminadas → 0 roles de staff y 0 permisos directos (incluidas 71 filas huérfanas). Detección final: **0 espejos contaminados**. Migraciones self-contained portables por selector (rol client + login∈CMI + is_seller=0 + patrón `^Meganet[0-9a-f]{8}$`), con rail por cuenta + pre-flight abort >450.

| Item | Descripción | Estado | Prioridad |
|------|-------------|--------|-----------|
| **CRÍTICO — Replicar saneo de espejos en PROD** | Correr en prod las migraciones `2026_07_06_130000_sanea_espejos_grupo_a_*` y `2026_07_06_130100_barre_directos_espejos_grupo_b` (descubren objetivos por selector, portables). En prod la triple-admin y las mega-admin (super-administrator con cientos de directos) **podrían estar vivas** = exposición real bajo el login gate actual. Verificar antes con el query de detección de Fase 2.5 PASO 0. | ⚠️ Pendiente | **Alta** |
| **De dónde toman directos los espejos al crearse (Fase 3b)** | Neutralizar la fuente que copia permisos rol→directo al crear/editar espejos (copia del `store` línea 163-166 y/o import Splynx) para que nuevos espejos no reciban directos. Hoy inofensivo (el rol client limpio solo copiaría 8 redundantes), pero cerrar la fuente. | ⚠️ Pendiente | Media |
| **Filas huérfanas globales en model_has_permissions/role_has_permissions** | Los espejos tenían filas con `permission_id` de permisos borrados (limpiadas para los 395). Puede haber más huérfanas en otras cuentas/roles (cruft de módulos desinstalados). Barrido global opcional de higiene. | 📝 Nota | Baja |

### Rectificación de permisos/roles — pendientes de Fase 2 (2026-07-06)

Fase 2 aplicada en dev (commit `38c33feb`): rol `client` limpiado de 30→8 permisos (revocados 22 = CRM+seller+task; conservados calendar_filter_*/package/scheduling). Paso 1 (exclusión en reparto) ya estaba en `b9effb5f`. Pendientes (NO ejecutar):

| Item | Descripción | Estado | Prioridad |
|------|-------------|--------|-----------|
| **Replicar revocación del rol client en PROD** | Correr la migración `2026_07_06_120000_revoke_internal_permissions_from_client_role` en prod (idempotente/portable). Antes, verificar con el query de Fase 2 PASO 0 la lista real de permisos del rol client en prod (por si difiere). | ⚠️ Pendiente | Alta |
| **Sanear 10 cuentas contaminadas (client + rol staff)** | En DEV quedan **10** cuentas espejo con rol client Y rol de staff (NO 0 — el incidente no se limpió). Crítica: `Meganet8f3d7255` = super-administrator+DESARROLLADOR+ADMINISTRADOR_COMPLETO. Query de detección en Fase 2 PASO 0 punto 3 (documentado para prod). Saneo = revocar el rol staff a esos *usuarios* (escritura sobre cuentas reales) → merece su propio gate; la lista de Administradores las OCULTA (filtro whereDoesntHave client) → hacerlo por tinker. NO es parte de la limpieza del rol. | ⚠️ Pendiente | **Alta** |
| **Borrar roles muertos (Fase 4)** | `Socio`, `PUBLICADOR`, `conductor` (0 usuarios) ya excluidos del reparto; borrarlos en Fase 4. | ⚠️ Pendiente | Media |

### Rectificación de permisos/roles — pendientes de Fase 1 (2026-07-06)

Guards de seguridad de `UserController` YA aplicados en dev (Fase 1, commits `463b99ed` guard cuenta-cliente, `2c2381fd` update aditivo sin `syncRoles`, `d5e4c353` UI override). Quedan registrados (NO ejecutar aún):

| Item | Descripción | Estado | Prioridad |
|------|-------------|--------|-----------|
| **Verificar `conciliacion.manage` en PROD** | En dev el rol **Mostrador** SÍ porta `conciliacion.manage` (ruta gateada por `permission:` de Spatie, que honra roles) → Diana entra por rol, NO quedó inerte. Falta confirmar que la migración `grant_conciliacion_manage_to_mostrador` haya corrido en prod (allá pudo no ejecutarse). | ⚠️ Verificar | Media |
| **Limpiar ~14 asignaciones huérfanas del rol `client`** | `model_has_roles` del rol client referencia **1139** filas pero solo **1125** tienen `users` correspondiente → ~14 asignaciones apuntan a `model_id` sin fila en `users`. Depurar (read-only primero, validar en prod). | ⚠️ Pendiente | Baja |
| **Consolidación de los 17 roles (Fase 4)** | 3 roles muertos (0 usuarios): `Socio`, `PUBLICADOR`, `conductor`. Duplicado super-admin ES/EN (`super-administrator` 674 perms/6 users vs `Super Administrador` 445 perms/1 user). Varios roles de un solo usuario. Consolidar/limpiar en Fase 4. | ⚠️ Pendiente | Media |
