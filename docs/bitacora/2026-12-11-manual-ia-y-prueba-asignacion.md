## 2026-12-11 08:14 — Generador del manual con IA en dev y prueba de asignación al día

**Generador del manual sin IA (solo dev, dato de configuración):** desde el 8-dic cada regeneración automática del
manual fallaba con «"Generador del manual" no tiene una IA hija asignada». La sección `manual.generador` no tenía hija
porque al sembrar la Base de conocimiento solo se reparten las secciones que ya tenían IA, y esta no tenía. Se le
asignó a la hija «Redactora del sistema» (la que la config de fábrica le destina), lo mismo que hace
Asistente IA → Base de conocimiento → Hijas (`IAHijaSeccion::updateOrCreate` + `Orquestador::olvidar()`).
`IA::configurada('manual.generador')` pasó de no a sí. No se lanzó la regeneración completa (unas 122 llamadas a la
IA): corre sola con la siguiente migración nueva. Las otras secciones de esa hija sin IA (notas de versión, DevTools,
memoria de IA, plan de migración, conflictos de SmartImport) siguen igual, sin decisión.

**OrdenAsignacionAsistenciaTest (fallaba desde #1915):** la prueba (11-nov, #1324) le daba a un usuario solo
`talento.work_orders.manage` y esperaba ver a todos los que marcaron asistencia. Desde #1915 (20-nov) y el ajuste del
3-dic, ver a todos pide además Mostrador o un rol alto (`AlcanceOrdenesService::veTodasPorMostrador`); la lista salía
vacía. No es falla del sistema: se le da el rol Mostrador al usuario de la prueba. 2/2 en megaisp_test, por archivo.
