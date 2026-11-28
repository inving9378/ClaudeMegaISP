## 2026-11-17 16:13 — Talento: una sola regla por puesto que también pone el sueldo (F1)

Pedido de Irving en la plática con David (16/17-nov): las reglas se crean una vez por puesto, no persona
por persona; a un técnico (Brandon) no le salió pago al cerrar la semana.

**Por qué no le salía pago** (copia de producción del 10-nov en dev):
- La liquidación toma el sueldo y la cuota de una regla de compensación asignada a cada persona; Brandon no
  tenía ninguna (sueldo 0, cuota 0). El «salario base» de su ficha no lo usa el cálculo.
- La liquidación no se calculaba sola (0 liquidaciones en la base).
- La regla de desempeño «Técnico PI» (solo en producción) da bono, no sueldo, y se aplica por rol: todos los
  técnicos tienen el rol TECNICO y lo de PI está escrito a mano en «departamento», que no se usa.
- Puntos: instalación 9, garantía 3 (3 garantías = 1 instalación). 72 puntos = 8 instalaciones a la semana;
  4 al día por 6 días serían 216. Lo decide quien captura la regla; la pantalla ahora muestra la equivalencia.

**Decisiones (David, 17-nov):** la regla va por puesto; una sola pantalla (Reglas de desempeño); la
liquidación sale sola como borrador. Puesto = rol en Administración (#923, 21-oct), así que se crearon
dos roles en vez de revivir el catálogo de puestos.

**Qué cambió:**
- Roles `TECNICO_INSTALADOR` («Técnico de planta interna») y `TECNICO_PLANTA` («Técnico de planta
  externa»), con los permisos de TECNICO (migración; nadie cambia de rol solo). Los identificadores de track
  de `Actor` quedaron al revés del vocabulario de Irving: nota en el código, no se renombraron.
- `talento_weekly_rules.base_salary`: la regla de desempeño pone el sueldo de la semana del puesto; con
  métrica «Técnico» su mínimo de puntos es la cuota del pago (cada punto arriba = sueldo ÷ cuota, como antes).
  Un solo sueldo por combinación de puestos; calidad de señal no paga sueldo.
- `ReglaDePagoService`: decide la regla de cada quien. Manda el último renglón del historial: con datos =
  regla propia (excepción; las asignaciones de antes también cuentan); sin datos o sin renglones = la del
  puesto. Liquidación, desglose de «Mi dinero», tablero, puntuación, app y Liquidaciones («sin regla»)
  leen de ahí. El historial acepta `rule_id`/`data` nulos (migración).
- Ficha → Compensación: qué regla le toca y de dónde, regla propia (sueldo, cuota, desde) y quitarla.
  La pantalla general de Compensación busca a la persona; ya no hay catálogo de reglas aparte.
- Reglas de desempeño: «Puesto» en lugar de «Rol base», sección de sueldo, cuota con su equivalencia en
  órdenes. Menú: «Reglas de desempeño».
- `talento:liquidar-semana` (domingo 05:00, después de evaluar reglas a las 04:00): borrador de la semana
  cerrada para quien tiene regla. No cierra ni paga.

**Pruebas** (`megaisp_test`, por archivo): `ReglaDePagoPorPuestoTest` 8/8 nueva. Regresión en verde:
`AislamientoReglasDemoTest`, `UnidadesUnicasSeriesTest`, `ContratoApiTalentoMobileTest`,
`ActorTrackUnicoTest`, `ValidacionSeparadaD3aTest`, `ValidacionSeparadaD3cTest`, `SoloLecturaTest`.

**Para que en producción le salga pago a Brandon** (tras publicar la versión):
1. Administración → Usuarios: ponerle el rol «Técnico de planta interna» (y a cada técnico el suyo).
2. Reglas de desempeño: editar «Técnico PI», elegir el puesto «Técnico de planta interna» y capturar el sueldo
   de la semana y la cuota.
3. El domingo sale su liquidación como borrador; se revisa, se cierra y se paga en Liquidaciones.

**Siguiente (F2):** asistencia, puntualidad y calidad del trabajo en la regla; calidad de planta interna con
la potencia de la caja (cuando Mapas Beta la tenga); encuesta de mostrador; órdenes de la semana en la app.

Quién: sesión de David (Claude Code).
