# 2026-11-29 — Talento: las llamadas de los grupos de timbrado suman puntos

## Pedido
Irving: que las llamadas que contestan los asignados a un grupo de timbrado sumen puntos en Talento, para que su
trabajo se note y puedan ser evaluados. Decisiones de Irving:
- **Las dos:** suman puntos al pago de la semana (como las órdenes) y hay una métrica «Llamadas» en Reglas de
  desempeño (mínimo, bono o penalización por puesto).
- **Puntos por llamada configurables**, 1 por omisión; cada llamada vale lo que estaba vigente cuando entró.
- **Cuentan las entrantes de grupo contestadas, de cualquier duración.**

## Cómo quedó
- `HistorialLlamadasService::normalizar()` dice por qué grupo entró cada llamada (`grupo_id`, de `dcontext grupo-N`).
- `LlamadasAtendidasService` (Talento): llamadas entrantes, de grupo, contestadas por una extensión con dueño, por
  usuario y ventana de pago. Las lee del CDR (lo mismo que el Dashboard de llamadas), sin copia aparte. Las que pasa
  la asistente de voz cuentan para quien las contestó; las que atendió solo la asistente no son de nadie.
- `LiquidationService::countBillableUnits()` (el conteo único del pago, desglose, tablero, app y regla «Técnico»):
  fuente 4 = puntos de llamadas. También en los caminos viejos del tablero y de la calificación compuesta.
- Si la central no se puede leer: `calculate()` se detiene para quien tiene extensión en un grupo (mejor no calcular
  que pagarle de menos; el borrador del domingo lo marca como error) y la regla «Llamadas» se evalúa en la siguiente
  corrida en vez de dejarle un 0.
- Puntos por llamada: setting `talento_puntos_por_llamada` con historial (`desde`, `puntos`, `por`); se editan en
  Talento → Reglas de desempeño (tarjeta «Llamadas de los grupos de timbrado»), con los permisos de ver/gestionar
  reglas.
- Métrica `llamadas` en `talento_weekly_rules.metric_type` (migración `2026_11_29_150000`, solo agrega el valor).
- «Mi dinero» muestra cuántos puntos son de llamadas y cuántas contestó; «Mi equipo» y la evaluación las nombran
  «llamadas contestadas».

## Pruebas
- `tests/Unit/Talento/LlamadasAtendidasTest.php` (qué cuenta, historial de puntos, suma por persona) y
  `HistorialLlamadasNormalizarTest` (grupo de entrada).
- Pruebas de Talento relacionadas (regla por puesto, asistencia, aislamiento, calificación, encuesta, unificación,
  PayWeek): en verde.
- Datos reales de test (solo lectura): semana del 7 al 14 de noviembre, el colaborador con la extensión de la cola
  contestó 4 llamadas → 4 puntos; las 2 de una extensión sin dueño no cuentan.

## Notas
- La extensión se asigna a quien la tiene HOY: si se le pasa a otra persona, al recalcular una semana vieja abierta
  sus llamadas cuentan para el nuevo dueño. Las semanas cerradas no cambian.
- En prod llega con la versión; la migración corre sola.
