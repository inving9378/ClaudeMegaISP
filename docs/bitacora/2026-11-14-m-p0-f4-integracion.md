## 2026-11-14 02:13 — M-P0 F4c/F4d/F4e (#1489, #1497, #1490, #1491) integrados a main de dev

**Autorización:** orden de Irving en sesión (14-nov 00:50): mezclar lo que termine y pase pruebas, con el criterio del lote. Lo hizo la guardia M-S0 (sesión 3ea8f963).

- **#1489 + #1497 (Flotas y Torre):**
  - `/flotas/api/vehiculos` calcula el próximo servicio y los vencimientos de documentos en 2 consultas agrupadas, en vez de 3 por vehículo.
  - `/api/roadmap/torre` lee `torre_config` una vez por ráfaga (85 consultas → 1).
  - La guardia retuvo #1489 (01:01) porque cambiaba un resultado: tomaba el MIN de la fecha de próximo servicio en vez del último mantenimiento. **#1497 lo corrige** con `ROW_NUMBER` por vehículo, igual que el accesor. El choque en `FleetVehicleController` se resolvió con la versión de #1497, que ya trae los commits de #1489.
- **#1490:** bitácora con los EXPLAIN y los índices propuestos. Solo documento; no se aplica ningún índice.
- **#1491 (Fase 4 de #1457):** `TopeQueriesRutasClaveTest` fija un máximo de consultas en las rutas clave.
- **Pruebas** (IndexVehiculosAgrupado y TopeQueriesRutasClave): **5 pruebas, 31 verificaciones, OK**. La primera corrida dio 500 en `/cliente/listar` porque el worktree temporal no tenía compilado `public/js/app.js` (la vista calcula su `filemtime`). Con los archivos compilados enlazados pasa, y en el servidor real la ruta responde 200.
- **Para revertir:** `git revert -m 1` de cada merge.
