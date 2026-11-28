## 2026-11-14 02:36 — «Mostrar todos»: fase 3d (#1514, #1515, #1516) integrada a main de dev

**Autorización:** delegación de Irving en sesión (14-nov 01:15) para Mapa de Red. Decisión de #1509 (opción recomendada): integrar la mejora parcial, registrar la medición y seguir optimizando.

- **#1514:** índice único equipo→conexiones con `toRaw` (una pasada) para los ojos de `ChangeConnectionsState`.
- **#1515:** `redrawConnections` usa índices `Map` sobre datos crudos, sin `find` reactivo por conexión.
- **#1516:** «Mostrar todos» cambia `visible` en lote.
- **Medición de la guardia** (Playwright con perfil de CPU, 8081, site 9688, 148 cables, hasta quedar estable):

  | Momento | Tiempo |
  |---|---|
  | Antes de #1442 | 124 s |
  | Con #1442 | 19.9 s |
  | Con 3d, corrida 1 | 12.5 s |
  | Con 3d, corrida 2 | **5.7 s** |

  La variación entre corridas es el robo de CPU de dev (30–50 %). Ahora domina `(program)` (4.3–5.8 s: dibujo y acomodo del SVG) y la reactividad bajó a `get` 1.7–3.8 s. La meta de < 2 s sigue pendiente: siguiente paso registrado como item aparte.
- **Verificación:** plantillas Vue compiladas con `@vue/compiler-sfc`; `node --check`; pruebas unitarias MapaRedCargaSiteJs (3) y RuteoPasillosJs (1) OK. Captura sin errores ni capa encima. #1516 ya había corrido RendimientoApiTest 5/5.
- **Para revertir:** `git revert -m 1` de cada merge, y luego recompilar.
