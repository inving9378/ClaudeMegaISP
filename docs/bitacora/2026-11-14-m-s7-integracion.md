## 2026-11-14 01:58 — Serie M-S7 (lienzo del site: Dispositivos y conexiones) integrada a main de dev

**Autorización:** delegación de Irving en sesión (14-nov 01:15, «decide por mí durante la resolución del
proceso de mapa de red») y su orden de mezclar lo que termine y pase pruebas (00:50). Lo hizo la guardia M-S0
desde la sesión 3ea8f963. Solo dev, sin escrituras en producción.

- **Qué entra:** la vista previa `vista/rediseno-site` (8081) completa, que ya combinaba con sus choques resueltos:
  - Tanda 1: #1412, #1414, #1419, #1420, #1429, #1431, #1433, #1434, #1443, #1450, #1451 (incluido en #1452), #1452, #1494, #1495 y #1496.
  - Tanda 2: #1415, #1417, #1418, #1423, #1430, #1432 y #1442.
  La diferencia real contra main son 18 archivos (pantalla y pruebas unitarias JS), sin migraciones, rutas nuevas ni borrados.
- **Choque resuelto en la vista previa** al traer #1443: la cuenta de `PermisosEscrituraTest`. Se dejó la de la vista y la prueba pasa con el árbol mezclado.
- **Captura 1600×1000 del site 9688 en el 8081 (01:53):**
  - sin capa encima ni errores;
  - panel con «Entradas del cuarto / Rejillas / Cables que entran / Racks y equipos»;
  - marcas de entrada sobre el borde izquierdo;
  - el minimapa no las tapa.
  - Detalle pendiente, abierto como **#1501**: la barra de zoom y la leyenda tapan la cuarta marca.
- **Pruebas por nombre en un solo proceso:** MapaRedCargaSiteJs, RuteoPasillosJs, MapaRedAcercamientoJs,
  EnrutadorRejillas, RendimientoApi, PermisosEscritura, ConexionesBajoDemanda, SiteRejillas, SiteTroncales,
  SiteInfo, DisposicionSite, DisposicionLienzoSite, EntradasRuta y AsignacionesHilo.
  Resultado: **58 pruebas, 536 verificaciones, 1 falla**: `test_trazo`, la de siempre (#1371).
- **Compuerta de rendimiento (#1320)**, sin cambio contra main:

  | Medida | Main | Con M-S7 |
  |---|---|---|
  | configuracion_site | 13 consultas · 119.4 KB | 13 consultas · 119.3 KB |
  | projects | 3 | 3 |
  | buscar | 8 | 8 |
  | ficha | 3 | 3 |
  | trazo | 5 (#1371) | 5 (#1371) |

- **Después del merge:** `npm run prod` en el checkout principal (puerto 80).
- **Para revertir:** `git revert -m 1 <merge de M-S7>`, y luego recompilar.
