## 2026-11-18 07:03 — Talento: calidad de la instalación en la regla del puesto (F2b)

Pedido de Irving (plática del 17-nov): premiar cada instalación de planta interna entregada con buena
potencia, comparada con la de su caja, y dejar listo dónde se documenta la potencia de la caja mientras
él la saca en Mapas Beta. Decisión de David (18-nov): usar el bono que ya existía, dentro de la regla.

**Lo que ya existía:** `HealthBonusService` evalúa cada orden al validarse: pérdida = referencia de la
caja − potencia de la ONU del cliente; si es ≤ la pérdida máxima, abona el bono. Monto y pérdida eran uno
solo para todos ($30 y 1 dB en settings). Las referencias se registran en `/talento/cajas` («Registrar
baseline»), pero esa pantalla **no estaba en el menú**. En la copia de producción: 0 referencias y 6
evaluaciones, todas «Sin baseline de caja».

**Qué cambió:**
- `talento_weekly_rules.bono_calidad` y `calidad_max_db`: la regla de sueldo del puesto pone su monto y su
  tolerancia; vacío = los generales (como hoy), 0 = ese puesto no lo cobra. Requiere sueldo en la regla.
- Menú Talento → «Potencia de cajas» (`talento.caja.view`), con la nota de que la regla del puesto manda.
- Sin cambio para nadie hasta que se capture el bono en una regla.

**Pendiente:** que la referencia de cada caja salga sola de Mapas Beta (la mejor potencia de sus clientes),
cuando Irving la tenga; hasta entonces se registra a mano.

**Pruebas** (`megaisp_test`): `BonoCalidadPorPuestoTest` 2/2 nueva (general vs regla del puesto, tolerancia
más estricta). Regresión: `BonoSaludIdempotenteTest`, `AsistenciaPuntualidadTest`, `ReglaDePagoPorPuestoTest`.

Nota: la primera versión de esta bitácora se mezcló vacía (un `$30` dentro de un heredoc sin comillas);
esta es la buena.

Quién: sesión de David (Claude Code).


## 2026-11-18 08:44 — «Potencia de cajas» en el menú lateral

- El menú de Talento es un Blade fijo (`resources/views/module-sidebar/talento.blade.php`); los `children` de
  `module.json` no se pintan ahí, así que la entrada de F2b no salía. Se agrega en el Blade con
  `talento.caja.view` (469ecbc08, merge 95473b53b).
- Pantallas de F2 compiladas en el puerto 80 (build de las 08:37). Revisadas con `prueba_admin`: secciones
  de asistencia, potencia y calificación en el formulario de reglas; ausencias justificadas y semanas en la
  ficha → Asistencia; días no laborables en Asistencia general; menú «Potencia de cajas». Sin errores de
  consola. El modal de validar no se probó en vivo: no había órdenes por validar en la lista.
