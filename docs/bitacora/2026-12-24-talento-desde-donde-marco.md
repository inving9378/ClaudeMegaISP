## 2026-12-24 — Talento: desde dónde y con qué aparato se marca el inicio del día

**Qué se pidió:** que no se pueda contar como en la oficina quien marca desde su casa. Se decidió no bloquear, sino que el
supervisor vea a qué hora, dónde y desde qué aparato marcó cada quien.

**Qué hay:**
- Cada entrada (web y app) guarda aparato, sistema, navegador o app, y red. Se ve en Talento › Asistencia, columna «Desde dónde marcó»,
  y en el detalle, con enlace al mapa.
- La ubicación escrita a mano queda siempre para revisión. Antes, escribir la dirección de la oficina pasaba como estar ahí, sin aviso.
- Cada sitio de checada puede llevar su red de internet. Marcar desde ella cuenta como estar ahí: sirve para las PC, que casi no tienen GPS.
  Si el GPS es preciso y queda lejos, se señala.
- Migración `2026_12_24_090000`: solo agrega columnas vacías. Las marcas anteriores salen con «Aparato sin registrar».

**Encontrado de paso (rama aparte `fix/talento-asistencia-ubicacion-buscador-fechas`):**
- Con el permiso de marcar se podía mandar por la API la ubicación de otra persona. Ninguna pantalla lo usa.
- El buscador de Asistencia no filtraba.
- «Hoy» y las fechas que varias pantallas de Talento ponen solas (ausencias, comisiones, caja, finiquito, proyectos, rutas) salían del día
  siguiente después de las 6 de la tarde. «Esta semana», en domingo, pedía la semana siguiente.

**A saber:**
- Nada cambia en bonos ni descuentos: una entrada para revisión cuenta igual hasta que alguien la ponga como falta.
- La red de la oficina debe ser propia. Si las casas de clientes con servicio de la empresa salen por la misma dirección, contarían como oficina.
- La app no avisa si el GPS es simulado al marcar entrada (en las fotos de evidencia sí). Requiere versión nueva de la app.
- Decisión de Romelio (24-dic): solo los puestos superiores (administración, Supervisor de Mostrador, desarrollo) corrigen asistencias,
  justifican ausencias y mueven sitios. Migración `2026_12_24_091000`: se los quita al rol Mostrador y a sus cuentas que los tengan directos.
  Al publicar versión, también aplica en producción.
- Mientras una actualización todavía no corre su migración, marcar entrada sigue funcionando (sin guardar el aparato).

## 2026-12-24 — Asistencia: cada quien ve la suya y la de su equipo

- Decisión de Romelio: la asistencia de todos (hora, lugar y aparato) la ve solo quien la gestiona: permiso `talento.attendance.manage` o
  super administrador de Talento (`Actor::gestionaAsistencias()`). Los demás ven la propia y la de su equipo directo.
- Antes bastaba `talento.employees.view`, que Mostrador tiene para la lista de personal. Aplica a la lista, el detalle, las ausencias, el
  resumen semanal, la pestaña «Asistencia» de la ficha y el historial en la app.
- No cambia el mapa en vivo: sigue completo con `talento.employees.view`, porque Mostrador ubica ahí a los técnicos.
- Rama `talento/asistencia-solo-propia-y-equipo`. Sin migración ni pantallas nuevas. Prueba: `AsistenciaPropiaYBuscadorTest`.
