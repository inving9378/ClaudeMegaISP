## 2026-11-18 07:00 — Talento: asistencia y puntualidad en la regla del puesto (F2a)

Sigue a `2026-11-17-talento-regla-por-puesto.md`. Decisiones de David (18-nov): bono si no llega tarde
(con descuento opcional por retardo); un día laboral sin marca puede ser vacaciones, permiso o
incapacidad, así que se registran ausencias justificadas por rango, cada una con o sin goce; los días no
laborables de la empresa se registran una vez para todos; un día sin marca y sin justificar quita bonos
pero no descuenta sueldo.

**Antes:** la asistencia solo sabía «trabajado / no laborable (empresa) / falta», y solo para un día con
entrada marcada: un día sin marca ni siquiera se podía clasificar. En la copia de producción hay 8 marcas.

**Qué cambió:**
- `talento_ausencias` (vacaciones, permiso, incapacidad, no laborable de la empresa; desde/hasta; con goce).
  Endpoints `/talento/api/asistencia/ausencias` (ver: mismo alcance que la lista de asistencia; agregar y
  quitar: `talento.attendance.manage`).
- La regla de desempeño con sueldo lleva hora de entrada, tolerancia, bono de asistencia, bono de
  puntualidad y descuento por retardo. La hora de la ficha de la persona manda; los días laborales son los
  de la ficha o de lunes a sábado. Validaciones: estos bonos requieren sueldo; puntualidad requiere hora.
- `AsistenciaSemanaService`: clasifica cada día (trabajado, retardo, justificado, falta, sin justificar;
  los días que no han llegado no cuentan), guarda la semana en `talento_asistencia_semanas` y deja los
  bonos en el ledger. Corre dentro del cálculo de la liquidación (también en la simulación de «Mi dinero»),
  así que un permiso registrado tarde se refleja al recalcular mientras la semana no esté cerrada.
- Bono de asistencia: sin faltas ni días sin justificar y al menos un día trabajado. Puntualidad: además sin
  retardos. Descuento por retardos: queda «por confirmar» en Reglas de desempeño → Pendientes (confirmar o
  descartar; mismo control que las penalizaciones). Ya confirmado o descartado, no se recalcula.
- Ausencia sin goce: el día se descuenta del sueldo base como una falta (prorrateo de la liquidación).
- Pantallas: sección «Asistencia y puntualidad» en la regla; en la ficha → Asistencia, ausencias justificadas
  y la tabla de asistencia y puntualidad por semana; en Asistencia (general), los días no laborables.

**Pruebas** (`megaisp_test`, por archivo): `AsistenciaPuntualidadTest` 6/6 nueva (semana completa,
retardo con descuento confirmado, día sin marcar, vacaciones y permiso sin goce, día de la empresa,
validaciones). Regresión en verde: `ReglaDePagoPorPuestoTest`, `AislamientoReglasDemoTest`,
`UnidadesUnicasSeriesTest`, `ContratoApiTalentoMobileTest`, `ValidacionSeparadaD3aTest`,
`ValidacionSeparadaD3cTest`, `SoloLecturaTest`.

**Ojo:** casi nadie marca asistencia hoy. Con estos bonos encendidos, quien no marque pierde el bono; vale
avisarle al equipo antes de capturar montos.

**Siguiente:** F2b (calidad de planta interna en la regla) y F2c (calificación 1 a 5 de planta externa al validar).

Quién: sesión de David (Claude Code).
