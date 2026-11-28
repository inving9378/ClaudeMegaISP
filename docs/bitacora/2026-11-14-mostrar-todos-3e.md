## 2026-11-14 04:55 — «Mostrar todos» llega a la meta: 3e-2 (#1521) y 3e-1b (#1526) en main de dev

**Autorización:** delegación de Irving en sesión (14-nov 01:15) para Mapa de Red. Guardia M-S0, sesión 3ea8f963.

| Paso | «Mostrar todos» en el site 9688 (148 cables) |
|---|---|
| Antes de #1442 | 124 s |
| #1442 (sin vigilante profundo) | 19.9 s |
| 3d (#1514–#1516) | 5.7–12.5 s (con mucho robo de CPU) |
| 3e-2 (#1521, posiciones en caché y un redibujado por cuadro) | 3.3 / 3.8 / 4.2 s (st 0–2 %) |
| **3e-1b (#1526, cables en pocos `<path>` por color)** | **0.4–1.2 s hasta estable** (st 2–7 %) |

- **#1526** reaplica #1520 sobre main con la **selección única de M-S9**. El hit-test solo identifica el cable y desde ahí se llama la selección, la barra flotante, Supr y el clic derecho que ya existían. La captura con «Mostrar todos» muestra todos los cables por los pasillos.
- **Nota de medición:** el script cuenta elementos dibujados. Con los cables en pocos trazos cuenta 6 en vez de 296, así que el tiempo de 0.4–1.2 s es «hasta que el dibujo deja de cambiar»; la captura confirma que están todos.
- **#1522 (reactividad residual):** su primer intento dejaba «Mostrar todos» sin dibujar ningún cable. Se detectó al medir, se revirtió de la vista previa y nunca llegó a main. Con la meta alcanzada ya no hace falta.
- **Verificación:** `SvgConnections.vue` compilado; pruebas unitarias MapaRedCargaSiteJs (3) y RuteoPasillosJs (1) OK.
- **Para validar a mano (Irving):** clic en un cable para seleccionarlo y que salga la barra flotante, ahora con los cables agrupados.
- **Para revertir:** `git revert -m 1` del merge de #1526, y luego recompilar.
