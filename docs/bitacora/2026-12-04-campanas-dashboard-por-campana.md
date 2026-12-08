## 2026-12-04 — Dashboard de Campañas/Blaster por campaña (pedido de Irving)

**Pedido:** «cambies el dashboard de Blaster porque literalmente es el mismo que el de VoIP; se supone que allí hay estadísticas de las campañas: cuántas contestaron, cuántas no, cuántas realizadas por cada campaña y todas esas métricas, que cada campaña tenga su color y que haya filtros por rango de fechas».

**Qué se hizo** (rama `campanas/dashboard-por-campana`, merge `b877d1fc6`):
1. `cobranza_campanas.color` (1–8): migración `2026_12_04_120000` con relleno por orden + índice `(evento, ocurrido_at)` en `cobranza_llamada_eventos`. Una campaña nueva toma el color que menos usan las vivas o recientes (`CobranzaCampana::colorMenosUsado`); se elige en «Color en el Dashboard».
2. `Services/EstadisticasCampanas.php`: un intento = cada «Originate» de la bitácora; resultado por Uniqueid (ANSWER > BUSY > NOANSWER > FAILED; sin señal → fallida si no salió, en curso si se está marcando, sin dato si no). Duración y grabación del CDR. Resumen, por campaña, por día y por hora.
3. `DashboardController` reescrito: `/cobranza/dashboard/data` y `/llamadas` con rango (7 días por omisión, máximo un año), campañas elegidas y filtros. Sin `voip.grabaciones.escuchar` no viaja el id de la grabación.
4. `CobranzaDashboard.vue` nuevo: rangos rápidos, chips de campaña con su color, cifras, gráfica por día apilada por campaña, «¿A qué hora contestan?», tabla por campaña con avance, lista de llamadas con filtros y reproductor. Paleta en `colores.js` (clara y oscura, validada).
5. Campañas: punto de color junto al nombre, selector de color y «Ver en el Dashboard» con esa campaña.
6. Docs: `docs/modulos/cobranzablaster.md` §5 y `module.json`.

**Pruebas:**
- `tests/Unit/VoIP/EstadisticasCampanasTest.php` (6 pruebas, 61 aserciones) y `HistorialCampanasTest.php` (4) en verde.
- Datos reales de dev (40 días): 31 intentos = 31 «Originate»; 13 contestadas, 6 no contestó, 5 ocupado, 7 fallaron; promedio 16 s; 13 con grabación; 11 ms.
- Rutas con usuario en memoria: filtros, campaña elegida, sin permiso de escuchar, fechas inválidas y rango de 7 años (se recorta a 366 días).
- Pantallas probadas con datos inventados (sin nombres ni teléfonos reales) en claro, oscuro, 1440 y 390 px, vacío, sin central y con error. Arreglado en el camino: la gráfica recibía el número de color en vez del tono; la leyenda de ApexCharts aplastaba la gráfica en celular (ahora es propia); en celular la fila de campañas hacía que la página se moviera de lado (`contain: paint`).

**En dev:** migración aplicada y frontend compilado. **Producción:** sale con la próxima versión (lleva migración).
