## 2026-12-21 08:07 — Torre: pendientes de técnicos (planta externa e interna), fallas y cierres

Persona: david. Pedido: «revisa la torre de control y corrige todo lo que tenga con los técnicos». Alcance elegido:
fallas y cierres (sin la unificación UNI-T ni proyectos nuevos). Solo dev.

**Panorama:** 76 pendientes abiertos de técnicos (Talento casi todos), 71 apartados del circuito (excluir_pool o
solo_humano). Unos 13 esperan decisión de Irving (dinero, puntos, Scheduling, fotos) y 3 un insumo de fuera (Firebase,
librería nativa + recompilar la app).

**Corregido**
- #2994 (+ #2996, #2997, #2998, #2999, #3012, #3013): CorreccionEvidenciasTest daba 403. No era de permisos: desde
  #1915 el supervisor solo valida y pide correcciones en órdenes de su equipo, y la prueba usaba un supervisor sin
  equipo. Prueba corregida (el técnico queda en su equipo) y caso nuevo del supervisor de otro equipo (403). 8/8.
  Mezcla 0cf9032d3. Las ramas de #2998/#2999/#3012/#3013 (14-dic) llegaron a la misma causa y quedan sin mezclar.

**Cerrados sin cambios de código**
- #2450, #2487, #2493, #2610, #2959, #3047 (estaban en «listo para ver», ya mezclados): pantallas revisadas en el 80
  con un usuario temporal ya borrado (/talento/custodia, /inventory/entregas, /inventory/inventory-valuation,
  /inventory/merma_tecnico) sin errores; ProveedoresComprasEntregasConsultasTest 4/4. #2487, #2493 y #3047 ya están
  completos en la V1.143 (producción); #2450 y parte de #2959 salen en la próxima versión. En Merma por técnico el
  bloque de valor responde 404 a propósito mientras los costos unitarios estén apagados.

**Revisado y anotado, sigue abierto**
- #2371: el código ya está corregido (7025db391, 4-dic) y en producción desde la V1.116. Queda solo su q3 (dinero,
  Irving): qué hacer con las liquidaciones de quien tiene extensión en un grupo de timbrado entre la V1.107 y la V1.116.

**Hallazgo (sin cambio de código):** en dev (copia de prod del 10-dic), 17 de las 29 personas que pueden validar
órdenes no tienen rol alto y ninguna tiene equipo registrado (supervision_asignaciones vacía; 34 de 36 colaboradores
activos sin supervisor_id). Con la regla de #1915 solo validan o piden correcciones en sus propias órdenes. Si alguien
que no es administrador supervisa técnicos, hay que registrarle su equipo.

**No tocados (fuera del alcance elegido):** UNI-T (#862 y sus sub-pendientes, incluidos 4 «listo para ver» en rama:
#2192, #2249, #2255, #2261), bandeja del supervisor (#2114), crear órdenes desde la app (#1288), «Mi inventario» en la
app (#2551), un solo buscador (#1303), «Enviar ubicación» (#3125), y los que esperan a Irving o un insumo.
