## 2026-11-18 — Clasificación en paralelo G2 (MapaRed / Mapa de Red) — item #1784

Conteo: **A = 12** (7 destrabados + 5 paraguas sin acción) · **B = 3** · **C = 4**.

### A — destrabados (aprobado_revisor, sin bloqueo, fuera de exclusión del pool)
- #1291 — respuesta de T0 (pin del técnico): solo dev, sin datos de clientes.
- #1333 — #1330 Fase C (rejillas): sus 6 dependencias ya están completadas.
- #1340 — diálogo no reabre al recargar: verificado vigente (`useNodeMap.js` aún importa de `maps/helper/mapUtils`); solo frontend.
- #1704 — S9 pruebas/guía de Caja de servicio: S1–S8 completos.
- #1745, #1746, #1747 — S11-b/c/d presupuesto óptico (UI): S11-a y backend S10 completos.

### A — paraguas, sin acción (se cierran solos al cerrar sus hijos; NO se liberan al pool)
- #1330 (queda #1333) · #1448 (queda #1506) · #1506 (queda #1513) · #1694 (quedan #1704, #1707) · #1707 (quedan #1745–#1747).

### B — frontera dura / necesita a Irving
- #1593 — retiro del módulo Mapas viejo = borrar tablas `map_*` (datos). Ya está en requiere_irving.
- #1513 — validación en pantalla (las terminales no tienen navegador); código ya en main.
- #1687 — troncales con buffer incompleto: apartado por orden expresa de Irving, «no se despacha hasta que lo pida».

Mensaje para Irving (una pregunta):
1. #1593 — «¿Retiramos el módulo Mapas viejo y sus tablas `map_*` a favor de Mapa de Red? Mi recomendación: todavía no; solo cuando Mapa de Red pese <500 KB al abrir (hoy ~12 MB) y se resuelvan los faltantes de F2b.» Pasos: abrir `/roadmap/item/1593`, elegir la opción y aprobar; si es «sí», antes tomar respaldo completo de `map_*` (`mysqldump megaisp <tablas map_*> | gzip > /var/backups/mysql/map_viejo-$(date +%Y%m%d).sql.gz`) y registrar bitácora previa.
2. #1513 — «¿Puedes validar en el 80 o el 8081 el site 9688: crear un latiguillo, quitarlo de las 4 maneras (clic+Eliminar, Supr, clic derecho en puerto, papelera), Deshacer y “Quitar todas”?» Al terminar, marca completado #1513 en la ficha.
3. #1687 — «¿Quieres reactivar ya las troncales con buffer incompleto?» Si sí: en la ficha de #1687 pon `aprobado_irving`; si no, se queda apartado.

### C — propuesta de cierre (la guardia cierra)
- #1603 — respuesta de F0 ya absorbida: #1602 completado y el diseño de Caja de servicio (#1694/S0 #1695) resolvió sus puntos.
- #1585 — entregable hecho: recomendación escrita (#1592) y item de decisión creado (#1593).
- #1272 — F1, F2 y F3 hechos; lo que queda es la decisión de #1593.
- #1677 — E1, E2, E2b, E2c, E3 completados; el remanente vive en #1687.
