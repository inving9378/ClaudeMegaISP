## 2026-11-13 20:55 — Respuestas a «Tu bandeja» de Panorama (7 items frenados)

Revisión en sesión con Irving. Ninguna escritura en producción.

| Item | Qué esperaba | Respuesta |
|---|---|---|
| #1408 | Lista de «detalles» del acercamiento M-S5 (#1406) | Cerrado como duplicado: la lista ya está en #1407 (M-S5b), que sale cuando se mezclen #1398, #1399 y #1402. La validación visual va con el merge de #1401. |
| #1396 | Rediseño de la pestaña Información del site | Cerrado como duplicado: lo entregó completo #1397 (M-S1), que espera el merge de Irving. |
| #1389 | Prueba de Talento que dependía del `.env` | Hecho en sesión (ver `2026-11-13-item-1389.md`). |
| #1059 | Tanda 1 de Facturación en producción | Irving confirma que no se ha corrido. Sigue en su bandeja, sin cambios. |
| #1394 | Revisión de 22 integraciones sin aprobación | Sigue en la bandeja. Lo revisa Irving en una sesión con él. |
| #82 | GPS Ruptela físico | Sigue esperando el equipo físico. Sin hardware no hay trama real con que verificar. |
| #561 | Dos `.docx` de referencia (propuesta y contrato) | Sigue esperando los archivos en `docs/referencias/contratos-empresariales/` (no versionados). La carpeta está vacía. |

Los cierres de #1408 y #1396 llevan `cierre_sin_codigo_motivo`, `reporte_coloquial`, `sin_ui` y una
entrada `cierre_duplicado` en su log. No se tocó `solo_humano` ni se escribió `aprobado_irving`.

## 2026-11-13 21:15 — Árbol de Panorama, paso 1: 23 items detenidos que no esperaban un merge

Revisión en sesión con Irving. Ninguna escritura en producción. No se escribió `aprobado_irving` ni
se quitó `solo_humano`.

**Cerrados sin código (5 + 1):**
- #1247 y #1238: paraguas con todas sus fases completadas.
- #1409: los permisos de Marketing ya existían.
- #1335: las decisiones de la Fase 0 de #1330 ya estaban aplicadas.
- #1341: Mapas viejo se deja vivo.
- #1421: seguimiento automático que generó el cierre de #1409. Se contestó su pregunta para que no se encadene otro.

**Decisiones registradas y liberadas para el circuito.** Las tres se construyen en rama y el merge es de Irving, porque el auto-merge de B/C sigue en pausa:
- #1345 (cargo encimado al cambiar el día de cobro): B + D. Recalcular la fecha de pago y la de corte detrás de un interruptor apagado, y avisar en pantalla. Sin A. Los históricos solo se listan.
- #1060 (corte del prepago personalizado en los días 29-31, de #544): anclar al día original, con el último día del mes solo en los meses cortos, detrás de un interruptor apagado. Se le quitó la espera de #1059, que era orden de tandas y no dependencia de código.
- #1195: preferencias de vista por usuario también en Clientes, conservando sus filtros y su estado en el historial.

**Decididos y todavía retenidos:**
- #1279: Irving importa en producción. Antes, la verificación en dev #1422 (nueva, la trabaja una sesión).
- #1339, #1340 y #1343: por lotes chicos después de mezclar la serie M-S.

**Siguen esperando:**
- #1217 y #1218: las 4 preguntas abiertas de la política de descomisión (§6).
- #1333, #1371 y #1407: los merges de la serie M-S y de #1334/#1338.
- #101 y #703: Firebase y el repositorio de la app.
- #46: cuentas de Meta.
- #1051: Fase 4 de #988.
- #1388: recordatorio agendado.
