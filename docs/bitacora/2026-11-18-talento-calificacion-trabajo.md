## 2026-11-18 07:08 — Talento: calidad del trabajo calificada por el supervisor (F2c)

Pedido de Irving (plática del 17-nov): en planta externa, un espacio para la calidad del trabajo. Decisión de
David (18-nov): el supervisor califica de 1 a 5 al validar; la regla del puesto paga un bono si el promedio
de la semana llega al mínimo.

**Qué cambió:**
- `talento_calificaciones_trabajo`: una calificación por orden (tarea), del responsable (en órdenes de equipo,
  el principal), con quién calificó.
- `talento_weekly_rules.bono_calificacion` y `calificacion_minima` (1 a 5, obligatorio con el bono; requiere
  sueldo en la regla). Sin bono en la regla, nadie ve las estrellas.
- Web, «Validar orden»: si la regla del puesto de quien la hizo usa la calificación, salen 5 estrellas y no
  deja validar sin elegir. `GET /talento/api/ordenes/{id}/calificacion` dice si se pide.
  `POST …/validate` acepta `calificacion` (fuera de 1 a 5 → 422 y la orden no se valida).
- App: `POST /talento/api/revision/ordenes/{id}/validar` acepta `calificacion` y el detalle trae
  `pide_calificacion`, pero **no la exige**: la app 1.33 no la manda. Las estrellas en la app van en la 1.34.
- Liquidación: `CalificacionTrabajoService::evaluar()` corre en el cálculo de la semana; promedio de las
  órdenes calificadas validadas en la semana ≥ mínimo → bono (`bonus_calidad_trabajo`), con la nota del promedio.
  Las órdenes sin calificación no cuentan.

**Pruebas** (`megaisp_test`): `CalificacionTrabajoTest` 4/4 nueva (promedio que paga, promedio bajo y otra
semana, validar en la web con calificación válida e inválida, otro puesto sin estrellas y mínimo obligatorio).

**Pendiente:** estrellas en la app (1.34), junto con lo que pida la otra parte de la plática.

Quién: sesión de David (Claude Code).
