## 2026-11-14 00:20 — Integración a main de dev del lote listo (orden de Irving en sesión)

**Orden de Irving (14-nov, en sesión):** «mientras tanto mergea lo que consideres que ya está correcto».
Solo dev, sin escrituras en producción. La guardia M-S0 (#1403) eligió qué entraba con un criterio fijo:
se verifica con pruebas o con datos, no toca dinero, seguridad, permisos ni los frenos del circuito, y
no deja una pantalla a medias.

### Entró a main (un merge por item, desde la rama `integra/lote-14nov`)

| Item | Qué es | Cómo se verificó |
|---|---|---|
| #1438 | M-S8 F1: troncal dentro de la entrada, asignación hilo→puerto con planeado/instalado e historial | 24 pruebas (asignaciones, troncales, rejillas, rutas que escriben, carga bajo demanda, rendimiento). `PermisosEscrituraTest` pasa de 70 a **74** rutas que escriben; las 4 nuevas devuelven 403 a quien solo ve. |
| #1465 | Arreglo de los 500 de `/cliente/payment_today` y `/cliente/suspend_today` | Faltaban dos variables en la vista. Cambio de 7 líneas. |
| #1458 | M-P0 F0: instrumentación de rendimiento | `RendimientoRegistroTest`. Interruptor propio `RENDIMIENTO_REGISTRO`, **apagado por defecto**, que no depende de `APP_ENV`. La carga perezosa solo se registra en log, nunca lanza error. |
| #1463 | `circuito:cabida` no detiene un item que ya no se puede descomponer | `CabidaProfundidadMaximaTest`. |
| #1444 | M3 F1a: columna generada `nombre_gen` (virtual) e índice en `mapared_layers` | En dev: 7,041 capas, 0 con JSON inválido y 0 nombres de más de 191 caracteres. **Antes de producción** repetir esa revisión allá: si una fila falla, el índice no se crea y la migración se cae. |
| #1466, #1467 | Torre: lecturas de `settings` en memoria por 2 s y `/api/roadmap/circuito/estado` en caché de 5 s, que se invalida al guardar o borrar un item | Respuesta comparada antes y después (ver abajo). |
| #1459, #1460 | M-P0 F1 y F2: inventario e informe | Solo bitácora. |

Pruebas del lote en un solo proceso: RendimientoRegistro, CabidaProfundidadMaxima y SeguimientoItemArbol
(13 pruebas, 67 verificaciones, OK). Con #1438 ya se habían corrido 24 pruebas más; solo falló
`test_trazo`, que es la falla de siempre (#1371).

### Se retuvo (y por qué)

- **Serie M-S7 (#1412–#1432):** lienzo nuevo a medias; entra completa cuando cierre la Tanda 1 (#1450 y #1443) y Irving la vea en el 8081.
- **#1461, #1469 y #1470 (M-S9):** cambian lo que responde el servidor al guardar un latiguillo, y la pantalla todavía no está adaptada del todo. Esas rutas las usan también otras pantallas del mapa. Esperan a que cierre M-S9 F2 para probar el flujo completo.
- **#1407 (acercamiento) y #1377 (mufa):** cambios de pantalla que nadie ha visto; no están en el 8081.
- **Nivel C y frenos del circuito** (#576, #629, #631, #876, #965, #1085, #1156, #1157, #1198, #1345, #1366, #1416, #1424, #1436): dinero, seguridad, permisos o los frenos del propio circuito. Los decide Irving.

## 2026-11-14 01:10 — Segunda tanda (misma autorización de Irving, criterio del lote)

| Item | Qué es | Cómo se verificó |
|---|---|---|
| #1487 | M-P0 F4a: diagnóstico del piso de cada pantalla (el menú lateral evalúa ~139 permisos a ~1.3 ms cada uno: 475–650 ms sin consultas) | Solo bitácora. |
| #1488 | M-P0 F4b: `Client::statusClients()` con `pluck` en vez de cargar toda `client_main_information`, y se quita el atributo `status` de `<Datatable-Client>`, que el componente declara pero nunca lee | Revisado que `DatatableClient.vue` no lee `status`; las demás vistas que reciben `statusClients()` obtienen el mismo arreglo `client_id → estado`. Medido en el puerto 80: `/cliente/payment_today` y `/cliente/suspend_today` bajan de **541 a 321 KB** (−41 %) y siguen en 200; `/cliente/listar` responde 200 con 321 KB. |

También el 14-nov: la guardia pasó a la sesión b8e09690 (retomada desde DevTools) y sus scripts viven en `~/.local/state/megaisp/guardia-m-s0/`, fuera del repo.
