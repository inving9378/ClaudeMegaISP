## 2026-11-14 05:00 — M-S8 F3c (#1483): vista Atrás completa, integrada a main de dev

**Autorización:** delegación de Irving en sesión (14-nov 01:15) para Mapa de Red. Guardia M-S0, sesión 3ea8f963.

- **Reconciliación de F3a (#1481) y F3b (#1482)**, la que pidió la guardia: el inspector ya no deshace en el cliente; usa los tokens de Deshacer del servidor (`POST /layers/{site}/asignaciones/deshacer`). Queda una sola forma de asignar y de deshacer.
- **Vista Atrás:**
  - planeado e instalado en el dibujo; la troncal se ve sólida y con punto solo si todos sus hilos están instalados;
  - barra «X de Y» calculada con las asignaciones de la troncal;
  - filtros;
  - marcar por hilo, por tubo o por cable.
- **Solo frontend** (`SiteTroncales.vue`, `TroncalInspector.vue` y `layers-request.js`). Plantillas compiladas y JS validado; la ruta de Deshacer ya estaba en main (#1481).
- **M-S8 F3 queda completa** (#1481, #1482 y #1483). Falta F2 (panel Entradas: #1528 → #1529/#1530 y #1480) y luego F4 (#1441).
- **Para validar a mano (Irving):** en el site 9688, vista Atrás, seleccionar una troncal, asignar un tubo, Deshacer y marcar como instalado.
- **Para revertir:** `git revert -m 1` del merge, y luego recompilar.
