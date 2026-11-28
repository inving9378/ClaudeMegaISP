## 2026-11-14 05:45 — M-S8 F2b: panel «Entradas con cable y tubos» integrado a main de dev

**Autorización:** delegación de Irving en sesión (14-nov 01:15) para Mapa de Red. Guardia M-S0, sesión 3ea8f963.

- **#1479** se construyó sobre una base vieja y chocaba de fondo con lo que entró después. Se rehízo en **#1528** → #1529 (chips de cable y tubos) y #1530 (montar el panel sobre main, respetando los nombres de #1496 y lo de M-S7 y M-S9).
- **Choque con #1483** en `SiteTroncales.vue`, resuelto combinando los dos lados: un solo import; troncales y entradas se cargan en paralelo, luego el resumen de asignaciones (#1483), y se conserva `elegirEntrada` (#1530).
- **Pruebas por nombre** (EntradasRuta, SiteTroncales, PermisosEscritura, RendimientoApi y AsignacionesHilo): **20 pruebas, 328 verificaciones, 1 falla**: `test_trazo`, la de siempre (#1371). Sin rutas nuevas (siguen 81).
- **Captura en el 8081**, vista Atrás del site 9688: racks en espejo, cables dibujados y el panel «Entradas con cable y tubos» con el texto «Sin entradas en este site». Es coherente: el site no tiene entradas registradas en M-S2 («Entradas del cuarto 0»), aunque le entran 7 cables.
- **Libera** #1480 («Conectar a un ODF»).
- **Para validar a mano (Irving):** registrar una entrada M-S2 en el site 9688 y ver el panel con su cable y sus tubos.
- **Para revertir:** `git revert -m 1` del merge, y luego recompilar.

## 2026-11-14 05:56 — M-S8 F2c (#1480): «Conectar a un ODF» integrado a main de dev

- **Qué trae:** el botón «Conectar a un ODF» (`ConectarOdf.vue`), la ruta por rejillas editable y el cable negro grueso en la vista. Usa los endpoints que ya existen; no hay rutas nuevas.
- **Decisión de la terminal, para que Irving la ratifique:** la ruta se amarra a una conexión que ya existe en el lienzo (un puerto trasero con cable). Si el puerto no tiene conexión, no se puede elegir. Crear la conexión desde el diálogo obligaba a adivinar ids de fibra. La ruta editable se da con «desde/hasta» numéricos y una nueva propuesta.
- **Pruebas por nombre** (EntradasRuta, SiteTroncales, PermisosEscritura y RendimientoApi): **15 pruebas, 281 verificaciones, 1 falla**: `test_trazo`, la de siempre (#1371). Los tres componentes Vue compilan.
- **M-S8 F2 queda completa** (#1478, #1528 con #1529/#1530 y #1480). Libera F4 (#1441).
