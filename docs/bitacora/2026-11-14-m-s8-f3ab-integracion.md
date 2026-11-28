## 2026-11-14 04:50 — M-S8 F3a (#1481) y F3b (#1482): vista Atrás, API de Deshacer e inspector de la troncal, integrados a main de dev

**Autorización:** delegación de Irving en sesión (14-nov 01:15) para Mapa de Red. Guardia M-S0, sesión 3ea8f963.

- **#1481, F3a:** Deshacer de 6 s para asignar, desasignar y marcar hilos (`POST /layers/{site}/asignaciones/deshacer`, con el candado de edición que ya existe). Lo demás de su texto ya existía desde F1 y F2a.
- **#1482, F3b:** `TroncalInspector.vue`, el inspector «Troncal conectada» de la vista Atrás: matriz tubo × hilo, tres modos de asignar y Deshacer. Se construyó sobre los endpoints de F1. La reconciliación con F3a la hace #1483, que ya puede arrancar.
- **`PermisosEscrituraTest`:** 80 → **81** rutas que escriben.
- **Pruebas por nombre** (AsignacionesHilo, SiteTroncales, PermisosEscritura, RendimientoApi y EntradasRuta): **20 pruebas, 328 verificaciones, 1 falla**: `test_trazo`, la de siempre (#1371). Plantillas Vue compiladas.
- **No entra:** #1479 (panel Entradas), que choca de fondo con lo que entró después; se rehace sobre main en #1528.
- **Para revertir:** `git revert -m 1` de cada merge.
