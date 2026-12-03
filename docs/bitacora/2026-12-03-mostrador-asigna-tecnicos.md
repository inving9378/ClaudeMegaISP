## 2026-12-03 09:59 — Mostrador y su supervisora ven y asignan órdenes de cualquier técnico

**Qué pasaba (revisado en producción, solo lectura):** la supervisora de mostrador tiene
`talento.work_orders.manage`, `talento.work_orders.view` y `task_add_task`, y le sale «Nueva orden», pero no
podía elegir técnico. `AlcanceOrdenesService::colaboradorIdsVisibles()` le daba solo su propia ficha: el alcance sale
de `supervision_asignaciones` y solo `ROLES_ALTOS` (Administrador, super-administrator, DESARROLLADOR) ven a todos.
No era un permiso faltante, era el alcance de supervisión.

**Decisión:** por código, no por datos (asignarla como supervisora de cada técnico habría que mantenerlo con cada alta).
Los de mostrador también ven las órdenes de los demás técnicos (si no, no verían lo que ellos mismos crean).

**Cambio** (rama `fix/mostrador-asigna-tecnicos`, commit 1144369e3, merge 9a0b74995 en main de dev):
- `AlcanceOrdenesService`:
  - `ROLES_VEN_TODAS = ['Mostrador', 'SUPERVISOR_MOSTRADOR']`;
  - `veTodasPorMostrador()`: con uno de esos roles y `talento.work_orders.manage`, `colaboradorIdsVisibles()` da «todos».
    Se lee de Spatie, fuera de la caché de supervisión: surte efecto sin esperar.
  - El alcance de siempre queda en `colaboradorIdsDelEquipo()`.
- **Se abre:** la lista y el detalle de órdenes, «a quién asignar», quién marcó hoy, horario y carga, editar, mover,
  cancelar, cambiar estado, las órdenes de un ticket y, en la app, la lista de personas para asignar.
- **Sigue por equipo:**
  - validar, calificar, corregir una validada y pedir o cerrar correcciones: `abortarSiOrdenAjena($id, paraValidar: true)`.
    Hacía falta, porque con `validacion_equipo_d4b` apagado este era el único candado de validar;
  - firma, aceptación, activación, alta del cliente y encuesta del flujo de campo:
    `TalentoFieldFlowController::idsColaboradoresGestionables()` usa `colaboradorIdsDelEquipo()`.
- **Sin tocar:** `ROLES_ALTOS`, roles, permisos y migraciones. Un Mostrador sin `talento.work_orders.manage` no gana nada.

**Pruebas** (por archivo, `megaisp_test`):
- `AsignarTecnicosMostradorTest` 5/5 (nueva): Mostrador ve, asigna y crea para un técnico ajeno; la supervisora igual,
  pero validar una orden ajena da 403; quien gestiona órdenes sin esos roles sigue limitado; Mostrador sin manage no
  gana nada; `ROLES_ALTOS` sin cambios.
- Sin cambios: `AlcanceOrdenesSupervisorTest` 4/4, `AlcanceAccionesOrdenesSupervisorTest` 4/4,
  `AsignacionEquipoOrdenesTest` 10/10, `RevisionSupervisorAppTest` 6/6, `MapaCarpetasAppTest` 10/10,
  `CarpetasJefeAppTest` 5/5, `CarpetasArchivarYVariosAppTest` 4/4, `OrdenesDelAreaPlantaExternaTest` 4/4,
  `RutaComoOrdenTest` 2/2, `TiempoEstimadoOrdenesTest` 3/3, `RecorridoGrabadoAppTest` 5/5.

**Comprobado en dev con los usuarios reales de Mostrador (solo lectura):** cuatro veían 1 colaborador (ellos mismos) y
ahora ven los 26 activos; los otros dos ya veían a todos por otro rol.

**Producción:** va con la siguiente versión. No se escribió nada en producción.
