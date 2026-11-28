## 2026-11-14 03:25 — M-S9 F1–F3 (latiguillos: crear rápido, quitar y editar a la vista) integrados a main de dev

**Autorización:** delegación de Irving en sesión (14-nov 01:15) para Mapa de Red. Guardia M-S0, sesión 3ea8f963.

- **Qué entra:** la rama de integración de #1511, que trae #1461 y #1462 (servidor: respuestas mínimas y sin `$with` global), #1471 (que trae #1469 y #1470: crear rápido, dibujo inmediato, línea elástica, Escape y destinos atenuados), #1472 (selección, barra flotante, Supr y clic derecho) y #1474 (que trae #1473: Deshacer de 6 s, papelera y ojo en el inspector, y «Quitar todas» con vista previa). La terminal unió en una sola `destroy(conn)` el borrado instantáneo de #1469 y la conexión como parámetro de #1472, y quitó `DialogConfirm` del borrado.
- **Choque con main** («Mostrar todos» 3d) en `useMapConnections.js`: se conservan los dos bloques (`asignarVisibleEnLote` y las funciones optimistas). El índice de #1514 depende de `connections.value.length`, así que agregar, quitar o restaurar no lo deja viejo.
- **`PermisosEscrituraTest`:** la cuenta pasa de 77 a **80** (restaurar una conexión, quitar varias y restaurar varias, con el candado de edición que ya existe).
- **Pruebas por nombre** (ConexionesRespuestaDelta, ConexionesBajoDemanda, PermisosEscritura, RendimientoApi, LatiguilloServicio, AsignacionesHilo y SiteRejillas): **27 pruebas, 351 verificaciones, 1 falla**: `test_trazo`, la de siempre (#1371).
- **Revisión en el 8081:** el site 9688 abre sin errores ni capa encima y dibuja sus 296 líneas.
- **No verificado aquí:** el flujo a mano (crear un latiguillo, quitarlo de las cuatro maneras, Deshacer y «Quitar todas»). Las terminales no tienen navegador para hacerlo. Queda para que Irving lo valide en pantalla (#1513).
- **A vigilar:** `buscar` marca 9 consultas (antes 8); la prueba no falla.
- **Para revertir:** `git revert -m 1` del merge, y luego recompilar.
