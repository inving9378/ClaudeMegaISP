# Talento: app de campo, portales y motor de compensación

> Movido desde `CLAUDE.md` el 2026-11-12 (#1372) sin cambiar el texto. Las reglas que deben llegar cargadas siguen en
> `CLAUDE.md`; esto es detalle e histórico para leer cuando una tarea toque el tema.

## App de campo Talento — ciclo de campo completo v1.6

**Stack:** React Native 0.74.5 · Laravel Sanctum (Bearer) · `/home/meganet/TalentoEquipo`
**APK actual:** talento-v1.6.apk (versionCode 106) · `http://192.168.105.11/downloads/talento-v1.6.apk`

### Funcionalidades implementadas (v1.6, 2026-06-05)

| Sub-paso | Descripción | Commit app | Commit backend |
|----------|-------------|-----------|----------------|
| 1 | completarOT con checklist real + gate dBm desde `talento_dbm_thresholds` | — | 2dffdc0 |
| 2 | Firma cliente como evidencia tipo es_firma (vía EvidenciaScreen) | 1db358b | — |
| 3 | POST /ots/{id}/incidencia + `talento_work_order_incidents` + status 'incidencia' | — | 1928802 |
| 4 | PUT /ots/{id}/nota + columna nota_tecnico | — | 1928802 |
| 5 | CierreScreen: checklist obligatorias, semáforo dBm, nota técnica | 1db358b | aaa850f |
| 6 | "No puedo completar" modal con 6 motivos → POST incidencia | 1db358b | — |
| 7 | Botón "Cómo llegar" → geo:/maps con coords/dirección | 1db358b | — |
| 8 | Tarjeta cliente: nombre, dirección, teléfono, plan, referencia | 1db358b | — |
| 9 | OrdenesScreen: historial paginado, filtros estado/fecha, read-only si cerrada | 1db358b | — |
| 10 | Logout en header + 401 → triggerLogout limpio, sin Alert debug | 10e227a/737be43 | — |
| 11 | Camera-only (VisionCamera, sin galería) — ya estaba correcto | — | — |
| 12 | APK v1.6/106, version_codes DB corregidos (1.4→104, 1.5→105, 1.6→106) | fd57d31 | — |
| Config ev. | Pantalla web admin `/talento/config/evidencias` — matriz 15×5 checkboxes | — | f853841/318c24c |

### Pendientes para próximas versiones

- **Pad de firma digital**: requiere `react-native-signature-canvas` (+ `react-native-webview`). Actualmente la firma se captura como foto (VisionCamera, type_id=9).
- **Mi Semana completa**: desglose por OT, gráfico semanal, histórico de compensación.
- **Escáner serial ONT/router**: QR/código de barras → autofill campo serial en evidencia.
- **Modo offline**: cache de OTs del día, outbox de evidencias, sincronización al reconectar.
- **Notificaciones push (FCM)**: alertar al técnico cuando se valida una OT o se asigna una nueva.
- **dbm_tier en evidencias**: backend debe incluir dbm_tier en la respuesta de otEvidencia para que CierreScreen lo muestre correctamente (actualmente usa dbmEv.dbm_tier).

### Notas de integración

- `evidencias_requeridas` viene en `GET /ots/{id}` → array `[{id, nombre, es_firma}]`
- `evidencias` incluye `type_id` y `tipo_nombre` (JOIN con talento_evidence_types)
- El semáforo dBm en CierreScreen lee `evidencias[].dbm_tier`; si el backend no lo incluye, el semáforo no aparece (no bloquea)
- `nota_tecnico` se guarda vía PUT /ots/{id}/nota (también incluido en POST /completar)

### Catálogo de tipos de evidencia (`talento_evidence_types`)

| id | Nombre | varias | req_just | lectura_dbm | es_firma |
|----|--------|--------|----------|-------------|---------|
| 1 | Fachada (número visible) | | | | |
| 2 | NAP + puerto | | | | |
| 3 | Roseta / conector óptico | | | | |
| 4 | Equipo instalado (ONT/router) | | | | |
| 5 | Serial (etiqueta) | | | | |
| 6 | Lectura dBm | | | ✓ | |
| 7 | Tendido / cableado | ✓ | | | |
| 8 | Speedtest | | | | |
| 9 | Firma cliente | | | | ✓ |
| 10 | Empalme / fusión | ✓ | | | |
| 11 | Foto antes | | | | |
| 12 | Foto después | | | | |
| 13 | Equipo retirado + serial | | | | |
| 14 | Punto desconectado / sellado | | | | |
| 15 | Otro | ✓ | ✓ | | |

### Tipos de OT y puntos (`talento_work_order_types`)

| id | Nombre | pts | billable | inicia_garantia | requires_validation |
|----|--------|-----|----------|-----------------|---------------------|
| 1 | Instalación nueva | **9** | ✓ | ✓ | ✓ |
| 2 | Soporte/reparación (garantía) | 3 | ✓ | | |
| 3 | Cambio de equipo | 0 | ✗ | | |
| 4 | Reubicación | 0 | ✗ | | |
| 5 | Baja / retiro | 0 | ✗ | | |

Los **puntos viven en `talento_work_order_types.points`** y se snapshottean en `talento_work_orders.points` al crear la OT. El ledger de compensación solo se escribe cuando un admin valida (status `validated`).

### Matriz de evidencias obligatorias (`talento_ot_type_evidence_requirements`)

| Tipo OT | Evidencias obligatorias (ids) | Notas |
|---------|-------------------------------|-------|
| Instalación nueva (1) | 1,2,3,4,5,6,8,9 | — |
| Soporte/reparación (2) | 11,12,6 | +5 si hubo cambio de equipo (condicional) |
| Cambio de equipo (3) | 13,4,5,6 | — |
| Reubicación (4) | 1,2,6,9 | — |
| Baja/retiro (5) | 13,14,4 | — |

### Umbrales dBm

| Rango | Categoría | Efecto |
|-------|-----------|--------|
| >= -8 | Sobrepotencia | **Bloquea cierre** |
| -9 a -18 | Aviso | Acepta, marca alerta |
| -19 a -23 | Excelente | Alimenta bono de salud de red |
| -24 a -26.99 | Cumplió | Alimenta bono de salud de red |
| <= -27 | Baja señal | **Bloquea cierre** (revisar) |

Umbrales en `talento_dbm_thresholds` (config propia, NO en tabla `settings`).

### Reglas anti-basura (se enforzan en Fase B, NO en Fase A)

1. Un tipo de evidencia **una sola vez** por OT, salvo `permite_varias=true`
2. **GPS obligatorio** (lat/lng) por cada evidencia subida
3. Tipo "Otro" (id=15) **exige** campo `justificacion` no vacío
4. No se puede completar si faltan evidencias **obligatorias** del tipo de OT
5. `potencia_dbm` es campo numérico separado con validación de umbrales (bloquea en sobrepotencia y baja señal)

### Recomendaciones priorizadas

**v1 (implementar ahora):**
- Catálogo de tipos de evidencia con flags (esta Fase A)
- Tipos de OT actualizados con puntos reales e `inicia_garantia`
- Matriz de requeridos por tipo de OT
- Umbrales dBm en tabla propia
- Validación de cierre en backend (Fase B)

**v1.1 (siguiente ciclo):**
- Firma digital del cliente (canvas en app)
- Notificación push al validar (FCM)
- Preview de evidencias en OT Detalle
- Modo offline con sincronización al reconectar

### Fases del módulo de evidencia

| Fase | Contenido | Estado |
|------|-----------|--------|
| A | Modelo de datos: `talento_evidence_types`, tipos OT, `talento_ot_type_evidence_requirements`, `talento_dbm_thresholds` | ✅ DONE (2026-06-05) |
| B | Validación de cierre: checklist obligatorias + gate dBm | ✅ DONE (2026-06-05) |
| C | UI evidencia: EvidenciaScreen (selector tipo, VisionCamera, watermark, GPS) + CierreScreen | ✅ DONE (2026-06-05) |
| D | Bono de salud de red: cálculo con umbrales, escritura en ledger al validar | ✅ DONE (Fase 4b) |
| E | Firma cliente: foto de firma vía VisionCamera (type_id=9). Pad digital pendiente (react-native-webview) | ⚠️ parcial |

---

## PORTAL TÉCNICO WEB (Talento) — Bloque 1 CERRADO

Versión web/PWA de la app de campo (reusa `/talento/api` + servicios Talento; guard web Medussa). Sub-pasos 1–3 DONE (commits **locales, NO pusheados**: `58cb8a5f` shell/permiso, Sub-paso 2 "Mi día", Sub-paso 3 OT+evidencia+firma). Sub-paso 4 ("Mis proyectos", planta externa) **pausado sin código** por hallazgos de seguridad (`ProjectActivityService::submitReport` auto-aprueba y no valida pertenencia → Mis proyectos quedaría SOLO LECTURA; requiere flujo `pending` + gate de pertenencia antes de exponer escritura).

### Cierre de pendientes de prueba (2026-07-02) — ✅ RESUELTOS
- **Tarea de prueba #1686** ("PRUEBA Portal Técnico — Cambio de equipo") **borrada** (hard-delete de `tasks` + su fila huérfana en `task_user`; 0 evidencias/firmas/activaciones asociadas).
- **Seeds de proyecto Sub-paso 4:** confirmado **inexistentes** — `talento_projects` y todas las `talento_project*` en 0 filas, sin seeder committeado (Sub-paso 4 nunca persistió datos). No-op.
- **Permiso temporal de Brandon** (`User#4429`, `login_user=brandon`): `talento.portal_tecnico` era permiso **directo** (dado solo para screenshots) → **revocado** (`revokePermissionTo` + `forgetCachedPermissions`). Sus otros 37 permisos directos intactos. Brandon (roles Vendedor/TECNICO) ya no tiene acceso al portal; el permiso queda solo en super-administrator + DESARROLLADOR.

**Detalle completo del bloque** (sub-pasos, deudas, criterios de aceptación): memoria `project-portal-tecnico-bloque1`.

---

## PORTAL DE COLABORADOR — estrategia de migración + Fase 0

Generalización del Portal Técnico a **Portal de Colaborador** (`/talento/portal`): hogar único para cualquier colaborador (técnico/vendedor/mostrador/embajador) en "modo colaborador" (solo SUS datos, fuera del panel admin). Gate: **`can:portal.colaborador`** (`routes.php:420`, ya aplicado 2026-07-03).

### Estrategia: migración GRADUAL, sin forzar a nadie
El portal reemplaza al admin **fase por fase**. **POR AHORA todos entran al admin como hoy** — nadie cambia de flujo ni pierde su herramienta. Cada tipo de colaborador se "muda" (se le quita acceso admin + redirección al portal) **SOLO cuando el portal cubra TODO su trabajo** (ej: Isaac depende de Scheduling/Tareas → no se muda hasta que el portal tenga esa sección).
- **La redirección post-login automática está DIFERIDA** al paso final de cada tipo (se descartó aplicarla ahora). Diseño validado y guardado para ese momento: **allowlist** de roles de campo (`Vendedor, TECNICO, TECNICO_INSTALADOR, TECNICO_PLANTA, conductor` + `client` neutro) con **admin-primero** — cualquier rol de oficina → dashboard admin (falla-seguro). Verificado: Diana/Ariana/Tere → admin (conservan control); Brandon/Isaac → portal.

### Deuda de estilo
El portal tiene look propio (header verde "Talento Campo") distinto al admin (estilo Splynx). Unificar poco a poco conforme madure — **no urgente**.

### Fase 0 (fundación) — ✅ CERRADA (2026-07-03)
Permiso base `portal.colaborador` + auto-asignación **aditiva** (observer) + `Actor` (identidad inmutable por request) + sidebar componible (`Actor::sections()`) + **gate switch aplicado** (`talento.portal_tecnico` → `portal.colaborador`, routes.php:420) + **botón "Mi portal"** en el dropdown de usuario del topbar (gate `portal.colaborador`, `data-spa-skip`). Redirección auto **DIFERIDA** a la migración final por tipo de colaborador.
- **Validado en vivo con Brandon** (user 4429, colaborador Vendedor): entra al portal, se ve limpio (header verde "Talento Campo", sidebar Mi Talento / Cuenta, 4 sub-tabs de Mi dinero en cero — correcto, tablas vacías), Mi día / Mi dinero / Perfil funcionan.
- **Próximo: Fase A — Material.**

**Hallazgos de exploración como colaborador (Brandon) — para fases futuras:**
- (a) **Embajadores** muestra datos de EMPRESA (dashboard global de 38 embajadores/comisiones), no del colaborador → aislar por colaborador en **Fase E**.
- (b) **Portal de Pago / conciliación** accesible a colaborador (financiero interno) → **revisar aislamiento** (no debería verlo un colaborador de campo).
- (c) Rutas de **Vendedores rotas** (404): `/sellers/prospectos`, `/sellers/statistics`, `/message/reminder` → reconstruir en **Fase D**.
- (d) ✅ Aislamiento admin **OK confirmado**: `/dashboard`, `/cliente/listar`, `/message/inbox` frenan a un colaborador (403) — ese aislamiento ya funciona.

**Deuda menor OPCIONAL (no urgente):** afinar la visibilidad del botón "Mi portal" a colaboradores de campo reales — hoy también lo ven super-admins/DESARROLLADOR que heredan `portal.colaborador` del rol base (inofensivo: entran y ven solo "Cuenta").

### Fase A — Mi material (custodia de equipos) — ⏳ en validación visual
Sección "Mi material" en el portal (SOLO LECTURA, self-scoped por Actor). **No existe `talento_custodia_equipos`** — la custodia es `inventory_item_stocks` (stock polimórfico a `App\Models\User` por `user_id`); reusa `InventoryService` (Inventario).
- **A1** (commit `7abd68e2`): endpoint `GET /talento/portal/material` (gate `portal.colaborador`, user_id resuelto por `Actor::custodia()` → **IDOR cerrado**). Devuelve `en_custodia` / `pendientes_aceptar` / `historial`.
- **A2** (commit `cf7ecfa8`): `Actor::sections()` `material` `built=true` + panel UI: **resumen** (cuenta SOLO `en_custodia` = lo que tiene ahora, + valor de reposición de referencia si hay datos) + **agrupación estado→tipo** (`inventory_item_types.name`) en `q-expansion-item` colapsables. `valor_reposicion` = **INFORMATIVO** (costo de referencia), **NUNCA adeudo**. Solo front; endpoint A1 intacto. ASSET_VER=12.
- **Pendiente de cierre:** captura visual de Irving (Brandon) → recién ahí Fase A CERRADA.
- **Datos de prueba en DEV** (limpiar): `DELETE FROM inventory_item_stocks WHERE id IN (1567,1568);` (TALADRO/CASCO asignados a user 4429).

**Clasificación Herramienta/Material (aplicada — commit `dcb746fd`):** columna nueva `inventory_item_types.categoria` (`herramienta`|`material`|`null`), editable por admin, default `null`=sin clasificar (no se adivina). Backfill idempotente por nombre de los OBVIOS (**15 herramienta / 9 material**); los dudosos quedan `null`. UI "Mi material" agrupa **Categoría → Tipo** (grupo "Sin clasificar" visible como recordatorio). ASSET_VER 13. Brandon: 22 herram / 13 mat / 24 sin clasif.
- ⏳ **Pendiente: clasificar los DUDOSOS** (Irving define herramienta/material o 3ª categoría "equipo de cliente"): `ONT, MODEM, TELEFONOS DE CASA, ACOPLADOR, SPLITTER, CONECTOR, CONECTORES, CABLE, PILAS, PAPELERIA, FLYERS, CARRETE, TENSOR, TENSORES, HOJAS, ELIMINADOR, POWER`.

**Deudas menores registradas (no urgentes):**
- (b) `valor_reposicion` casi no poblado (**2 de 59** en la data real): para tener valor de referencia real en el material, hay que **poblarlo** en el inventario.
- (c) Vínculo **custodia→adeudo→nómina** real (hoy inexistente; el valor es solo informativo): **fase futura**, junto con el **material de campo consumible** (subsistema nuevo).

---

## MOTOR DE COMPENSACIÓN TALENTO — Ventana de la semana de pago (arreglo 2026-07-02)

**Estado: ✅ ARREGLO COMPLETO (DEV, forward-only).** La ventana de pago se corrigió de `Sáb 00:00 → Vie 23:59` (sin corte horario) a **`Sáb 18:00 → Sáb 18:00` con corte inclusivo a las 18:00** (regla real de Irving: lo validado después de las 18:00 del sábado pasa a la semana siguiente).

- **Punto único de verdad:** `app/Modules/Addons/Talento/Support/PayWeek.php` (`boundsFor`, `current`, `lastCompleted`, `transitionStart`). Config en `config/talento.php` (`pay_week.cutover`, `cutoff_hour=18`, `cutoff_minute=0`). **Nadie más deriva la ventana** (los 7 sitios viejos con `startOfWeek(SATURDAY)`/`addDays(6)`/`endOfWeek` fueron repuntados).
- **Cutover = `2026-07-11 18:00`.** Antes del cutover rige la ventana **legacy** `Sáb 00:00 → Vie 23:59` idéntica al motor viejo (histórico ya pagado reproducible e INTACTO — no-regresión numérica verificada al centavo).
- **Semana de TRANSICIÓN de 8 días (Opción 3):** `[2026-07-04 00:00 → 2026-07-11 18:00]` se paga con el **método viejo** en un solo pago. La primera semana nueva arranca `2026-07-11 18:00:01 → 2026-07-18 18:00`.
- **Guard anti-recálculo** en `TalentoLiquidacionController::calcular`: rechaza (422 + mensaje en español) liquidar `period_start` anterior a `PayWeek::transitionStart()` (= cutover − 7d = `2026-07-04`). Guard + `UNIQUE(colaborador, period_start, period_end)` ⇒ imposible duplicar/solapar una semana ya pagada.
- **Filtro por datetime** (no por día): `calculate` y los servicios filtran `validated_at` contra `start_instant`/`end_instant`; `periodDays` derivado de la ventana (7 normal, 8 en la transición; antes `diffInDays+1` daba 8 en la nueva — bug de divisor evitado).
- **Commits:** `221e9a01`+`a18f092b` (helper+config+cutover), `da96436b` (Capa A — 3 servicios de dinero: Liquidation/HealthBonus/ProjectBonus), `90953344` (Capa B — display: avance/ProjectController/DashboardService/compensacionSemana), `73725b8d` (Pieza 1 — transición 8 días), `993ad153` (Pieza 2 — guard).

### ✅ ARRANQUE LIMPIO — el sistema de compensación NUNCA se usó en producción
**Auditoría de PROD (2026-07-02): 0 pagos reales registrados** — `talento_ledger_entries`, `talento_liquidations`, `talento_funds`, `talento_loans` **todas en 0 filas**. Los pagos históricos se hacían **por fuera del sistema**. → **No hay histórico que preservar ni semana de transición que pagar.**

- **La primera semana real de pago por el sistema es `2026-07-11 18:00 → 2026-07-18 18:00`.** No hay datos previos ni semana de transición a liquidar (la nota anterior sobre "pagar `[07-04→07-11]` con método viejo" **YA NO APLICA** — ese escenario no existe).
- **Único paso operativo real** — en PRODUCCIÓN, al desplegar, setear en el `.env`: **`TALENTO_PAYWEEK_CUTOVER=2026-07-11 18:00:00`**. *(El `config/talento.php` ya trae ese valor como **default seguro** si el env falta — verificado; igual conviene el env explícito en prod.)*

### 🧹 Deuda menor OPCIONAL (sin urgencia)
La maquinaria **legacy/transición** de `PayWeek` (modo `Sáb–Vie`, semana de 8 días, guard anti-recálculo) quedó en el código pero es **inalcanzable** (no hay datos pre-cutover que la activen). Funciona correcto como está; se puede **simplificar en el futuro** si se quiere (quitar el modo legacy y la transición, dejar solo `Sáb 18:00 → Sáb 18:00`), sin ninguna urgencia.

### 🐛 Deuda registrada aparte (RESUELTA — commit `c37feef2`, 2026-07-11)
`DashboardService::tecnicoPreview` y `::equipoPreview` (alias "`::team`") truenan por `with('level')` (relación inexistente en `TalentoColaborador`) — **ya corregido**: se agregó la relación `level()` + `level_id` a `$fillable`. Detalle en item #222 (roadmap) → `docs/talento-dashboardservice-level-item-222-verificacion.md`.

---

## Regla de pago por puesto (2026-11-17)

La regla de desempeño de un puesto (rol en Administración) pone también el sueldo de la semana; su mínimo
de puntos es la cuota del pago. **Qué regla le toca a alguien se pregunta a `ReglaDePagoService::vigente()`**,
nunca al historial directo: regla propia de su ficha (excepción) o la de su puesto. Planta interna =
`TECNICO_INSTALADOR`, planta externa = `TECNICO_PLANTA` (los ids de track en `Actor` están al revés).
Borrador automático: `talento:liquidar-semana`, domingo 05:00. Detalle:
`docs/bitacora/2026-11-17-talento-regla-por-puesto.md`.
