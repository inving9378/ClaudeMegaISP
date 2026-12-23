## 2026-12-21 — Talento › Reglas de desempeño: pulido de la pantalla

Solo frontend (`TalentoReglasDesempeno.vue`); mismas APIs, campos y permisos.

- **Pendientes:** las evaluaciones sin penalización en la regla (en dev, 13 de 21) tenían «Confirmar», que el
  servidor rechaza. Ahora van aparte, sin botón, y no cuentan en el número de la pestaña.
- **Carga:** las reglas esperaban a tres catálogos antes de pedirse; ahora todo se pide a la vez. Un fallo de
  carga dice qué pasó y ofrece «Reintentar» (antes: «Sin reglas definidas»).
- **Ventana de la regla:** `ModalSimple` (foco, Escape, las burbujas ya no tapan «Guardar» en el celular), secciones
  con título, cuota junto a su penalización, errores en su campo, aviso al cerrar con cambios sin guardar.
- **Puesto o penalización que ya no se ofrece:** la regla lo conserva al editar (antes el selector salía vacío).
- **Permisos:** sin `talento.reglas_desempeno.manage` ya no se muestran Nueva, Editar ni Guardar.
- **Celular:** cada fila es una tarjeta; antes había que deslizar la tabla para llegar a «Confirmar».

**Por revisar (dato, no código):** la regla «Tecnico PI» usa «Escalera mal colocada o insegura» ($250) como penalización
por no llegar a la cuota; hay 8 descuentos propuestos con ese concepto.
