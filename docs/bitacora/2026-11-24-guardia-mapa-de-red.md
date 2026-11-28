## 2026-11-24 18:48 — Guardia M-S0: mezcla y medición de Mapa de red (tarde)

Solo dev. Producción no se tocó.

**Mezclado a main de dev** (pruebas por nombre en verde en el worktree de integración antes de cada merge):
- #2015 tramo e de la caja de servicio (402a65f35): adaptador `CajaCalculoService` de solo lectura y dibujo de la pestaña Derivación. Pruebas: CajaEmpalmesApi 7/7, CajaServicioCalculo 4/4, Diagrama/CajaServicio/Charola/Splitter JS, ConexionTraseraEntrada 10/10, Rendimiento 6/6.
- #2024 y #2025, script `deploy/circuito/medicion/ducto-lienzo.cjs` (c5edf1b66 y 470679c18): lee etiqueta, verde, aviso y Deshacer reales, y limpia en `finally`.
- #1873 primera tarjeta de OLT (229b6ae7d). DisposicionReconfigurar 7/7.
- #2026 fila de acciones del panel lateral sobre los botones flotantes (55f715fb3). Relleno inferior de 92 px.
- #2027 encuadre al abrir cuando un tubo del ducto queda fuera de vista (626c3a2d7). PanLienzo 8/8, DuctoLienzo 4/4, Cascada 11/11, Rendimiento 6/6.

**Compilación del 80:** 18:23 → 18:34 con main en 626c3a2d7.

**Mediciones en navegador real (80, sesión compartida de prueba):**
- Ducto en el site de prueba: 100/100 en 1366 y 1920, claro y oscuro, incluido «ducto en vista inicial». Asignaciones de hilo antes 0, después 0. Antes de compilar daba 91/97: dos fallas de vista inicial a 1366 y un arrastre de buffer intermitente a 1920 que la limpieza en `finally` dejó en cero.
- Panel lateral: los cuatro botones de la fila de acciones quedan libres de los botones flotantes en los cuatro casos. Capturas en `/home/meganet/circuito/capturas-panel-detalle/fila-acciones-*.png`.

**Canal de respuesta revisado antes de cerrar** (las dos quedan en la bandeja de Irving, retenidas con `manual` y fuera del pool):
- #2028 (de #2015): potencia de entrada fija en 5 dBm estimada y supuesto «misma charola» sin confirmar.
- #2029 (de #1873): la regla «2 tarjetas → 0, 5 → 1» aplica a toda OLT, no solo al site de prueba.

**Rollback:** revertir el merge correspondiente con `git revert -m 1 <hash>`. #1873 además tiene el respaldo de la corrida de disposición para `--deshacer`.

**Pendiente de Irving:**
- visto bueno visual del panel lateral, la caja de servicio (paraguas #2010 abierto hasta entonces) y la serie del 8081;
- decidir #2028 y #2029.

## 2026-11-24 21:02 — Guardia M-S0: caja de servicio legible en modo oscuro (#2030, #2031, #2032)

Al medir el tramo e (#2015) en el 80 se vio que la pestaña Derivación no se leía en oscuro y su texto medía 5–6 px. Se corrigió en tres vueltas bajo el paraguas #2010:
- #2030 (497cdb604): lienzo y filas del splitter en oscuro, texto a ~12 px y SVG a todo el ancho; script `deploy/circuito/medicion/caja-derivacion.cjs`.
- #2031 (87f682e58): pestañas y franja inferior en oscuro.
- #2032 (46cbb63b2): faltaba `.q-drawer__content` con `bg-grey-3` (columnas laterales). La medición de #2031 dio un falso verde porque leía `.q-drawer`; ahora lee el color visible con `elementsFromPoint`.

Medición final en el 80 (20:59): 4 de 4 en 1366 y 1920, claro y oscuro. En oscuro, fondo lateral y franja con luminancia 0.01, pestaña activa 15.5:1, texto mínimo 11.6 a 12.6 px y SVG al 100 % del ancho.

Además, #1837 se destrabó: tenía un bloqueo cruzado con su paraguas #566. Quedó en la vista previa 8081 sin mezclar a main. #568 (reparto de permisos comerciales) se frenó para que no se suelte solo.
