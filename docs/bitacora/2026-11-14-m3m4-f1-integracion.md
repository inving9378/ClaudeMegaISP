## 2026-11-14 02:05 — M3 F1b (#1446) y M4 F1a (#1445) integrados a main de dev

**Autorización:** delegación de Irving en sesión (14-nov 01:15) para Mapa de Red. Guardia M-S0, sesión 3ea8f963.

- **#1445, M4 F1a:** `PuertoPonResumenService` calcula el resumen de un puerto PON (cajas, clientes, potencia) con una consulta por lote a `olt_onus`. Su prueba fallaba porque creaba capas sin las columnas obligatorias de `mapared_layers`; la guardia dio el diagnóstico y la terminal la corrigió (`e19c8e348`). Todavía no está conectado a ninguna ruta: eso es #1447 (M4 F1b), que crea un permiso nuevo y queda para Irving.
- **#1446, M3 F1b:** la búsqueda de NAP usa la columna indexada `nombre_gen` (#1444): primero por prefijo y luego por «contiene». **Cambio de comportamiento a favor:** antes, la búsqueda sobre el JSON distinguía mayúsculas y minúsculas (cotejo binario); ahora no. La comprobación de la columna quedó en caché, así que `buscar` vuelve a 8 consultas.
- **Pruebas por nombre en un solo proceso:** PuertoPonResumenService, BusquedaNapsIndice, RendimientoApi y PermisosEscritura. Resultado: **15 pruebas, 233 verificaciones, 1 falla**: `test_trazo`, la de siempre (#1371).
- **Compuerta #1320:** sin cambio (`configuracion_site` 13 consultas; `buscar` 8; `ficha` 3).
- **Para revertir:** `git revert -m 1` de cada merge.
