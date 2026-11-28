## 2026-11-20 11:17 — Orden de Irving: avanzar Mapa de red con las terminales ociosas

**Estado al recibir la orden (11:07):** las seis terminales libres y ningún item despachable (28 candidatos, todos frenados por dependencia o por decisión pendiente).

**Mezcla a main de dev (57f254a56, worktree de integración, sin conflictos):** #1903, #1809, #1900, #1901, #1898, #1905, #1858, #1813, #1852, #1882 y #1902. Las once mezclaban limpio (`git merge-tree` rc 0), según la hoja de #1921. #1882 es solo documentación y mezcló limpio; queda abierto como paraguas de #1893 y #1894. #1892 cerró solo al cerrar #1900, #1901 y #1902. No se mezcló #1857: choca en 7 formularios y main ya resolvió su objetivo. Build del 80: `CIRCUITO_BUILD_MODE=prod deploy/circuito/npm-build.sh`.

**Despacho (11:16):**
- wt-1 → #1904, panel de propuesta de troncales. Preguntas resueltas con la regla permanente: sin migración y sin permisos nuevos; usa los endpoints de #1901 y #1903.
- wt-2 → #1925, modo oscuro del campo «Filtrar» y de los botones de dibujo (hallazgo de #1813).
- wt-3 → #1926, panel lateral tapado a 1900×1000 (hallazgo de #1852).
- wt-4 → #1927, compuerta de rendimiento y pruebas del lote sobre main.
- #1923 (capturas de rutas fijas con hormigas y «Ligar troncal») y #1924 (capturas de #1809, #1905 y #1858) quedan agendados para después del build. wt-5 y wt-6 esperan porque el ritmo topa en 4 terminales sin medición de la cuota.

**Apartados:**
- #1894 espera la decisión de Irving sobre #1687: troncales con buffer incompleto, «fuera por ahora».
- #1875, #1876 y #1877 (Supervisión S1, permisos, nivel C) y #1821 (botón Aprobar/Rechazar, nivel C) están terminados y esperan su merge; no son de Mapa de red y no se mezclaron.

## 2026-11-20 11:26 — Seis terminales y proyecto «Nomenclatura automática»

**Ritmo:** Irving autorizó la mezcla de #1886 (`limite()` usa la medición de cuota de menos de 24 h) y #1887 (comando `circuito:cuota-renovar`). Quedaron en main de dev con a2dc3c398, y el despachador ya cuenta 6 de 6 terminales. En DEV no corre `schedule:run`: para que `cuota-renovar` corra cada 5 minutos falta su línea en el crontab del circuito. El cambio de crontab se negó en sesión, así que queda pendiente de Irving.

**#1926:** se escaló porque `circuito:cabida` dijo «NO CABE» y la nota pedía no descomponer. Se devolvió con la aclaración: bloques con commit en una sola rama. La misma aclaración se agregó a #1923 y #1924.

**Proyecto nomenclatura automática de cajas y alta de cliente** (nivel B, con Canal de respuesta):

| Item | Contenido | Depende de |
|---|---|---|
| #1928 (1/6) | Diagnóstico | — |
| #1929 (2/6) | La caja nace con su nomenclatura | #1928 |
| #1930 (3/6) | Paso de Proyectos a Red y bloqueo de regreso | #1929 |
| #1931 (4/6) | Buscador en crear servicio | #1930 |
| #1932 (5/6) | Conciliación, solo lectura | #1928 |
| #1933 (6/6) | Enlace de la nomenclatura en la ficha a la caja en el mapa | #1931 |

Una dependencia cuenta como cerrada solo con `completado` y `merge_commit`. Por eso cada paso se mezcla a main de dev al cerrar, para que la cadena siga.

## 2026-11-20 11:36 — Cadena de nomenclatura en marcha

- **#1928 (1/6):** diagnóstico mezclado (e4cef860d). Su respuesta #1934 se decidió con la opción recomendada. La regla «Proyectos no recibe clientes» aplica a las asignaciones nuevas; los clientes existentes se conservan y #1932 los concilia. El formato único es `D#Z#C#` (`NomenclaturaCaja`, con `:puerto` en `nomenclatures`). Los ajustes se agregaron a las instrucciones de #1929 a #1933. JARVIS creó #1935, un seguimiento de una pregunta automática ya decidida; se cerró como duplicado.
- **#1927:** las cuatro pruebas del lote de Mapa de red pasan sobre main y no hay regresión de rendimiento frente a #1902. Mezclado.
- **Tope por módulo** (`torre_config.paralelo_mismo_modulo`): subió de 5 a 6 para que la sexta terminal pueda tomar trabajo de Mapa de red. Se revierte poniéndolo en 5.

## 2026-11-20 12:11 — Items 7 y 8 de nomenclatura; cadena en marcha

- **Irving autoriza** mezclar a dev cada paso de la cadena al cerrarse.
- **Nuevos:**
  - #1936 (7/8): comando para reclasificar de Proyectos a Red. Dry-run por defecto, respaldo y reversa; en dev solo dry-run. Depende de #1928.
  - #1937 (8/8): ensayo en una copia de producción dentro de dev, sin conectarse a producción. Depende de #1936 y #1930.
  - Copias disponibles: `megaisp_restore` (dump del 24-ago), `megaisp` (datos de producción del 10-nov, ya migrada) y `megaisp_dryrun` (desechable). El ensayo copia `megaisp_restore` dentro de `megaisp_dryrun`.
- **Mezclados:**
  - #1929 (2/6), 2c8ca829f: migración aditiva `nomenclatures.mapared_layer_id`, que ya estaba aplicada en dev. Pruebas 7/7 y RendimientoApiTest 6/6.
  - #1904 (propuesta de troncales), 6bcda9494: se compila el 80.
- **#1923, #1924 y #1932** se cortaron a los 1200 s sin commits. Las dos de capturas exploraban el árbol del mapa. Se devolvieron con la receta `/mapa-red?nodo=network:<id>` más doble clic al centro, que abre la configuración del site. #1932 quedó en pausa por colisión en `config/mapared.php`: ahora no lo toca. Se verificó que ninguna capa cambió de clasificación hoy.

## 2026-11-20 12:49 — Respuestas de Irving al pool, modo oscuro mezclado y enlace directo

- **#1925 (modo oscuro):** se cortó tres veces por tiempo, pero la rama estaba completa: CSS, RendimientoApiTest en verde y capturas de después. Mezclado (eb91f7400); el 80 se compila.
- **#1923 y #1924 (capturas):** cerraron a medias porque no lograron abrir la configuración del site. Se creó #1938, un enlace directo `/mapa-red?nodo=network:<id>&abrir=configuracion`, y las dos capturas dependen de él.
- **Respuestas de Irving (12:40, vía su asistente)** que estaban en `en_progreso` sin terminal: el despachador no las toma en ese estado. La decisión se copió al prompt y pasaron a `aprobado_irving`.
  - #1894: sin dependencias.
  - #1915 (S4.1): sin dependencias.
  - #1916: depende de #1915.
  - #1917: depende de #1915 y #1916.
  - #1918: depende de #1917 y #1713.
- **Conteo para Irving (solo lectura, 12:30):** 42 terminados esperan merge (B 26, C 16, A 0; 16 se ven en pantalla, 26 internos). 19 son seguros para dev, 19 tienen riesgo (dinero, contraseñas, permisos, contacto con clientes, el mecanismo de mezcla o la terminal retirada) y 4 no se pueden mezclar: 2 chocan con main y 2 no tienen commits.

## 2026-11-20 13:23 — Lote autorizado por Irving: 26 items mezclados a dev

**Orden de Irving (13:20):** mezclar a dev los 19 seguros, más Supervisión y los permisos internos que sean aditivos y solo de dev (incluidos Aprobar/Rechazar y los permisos de Administrador). Quedan para Irving, uno por uno: #1751, #1202, #1913, #1156, #1157, #1880, #1920, #561, #566, #1801, #1824 y #1295.

**Mezclados** (integración en `integra/lote-20nov-1330`, avance rápido de main a 73ccd50d2):
- Los 19 seguros: #1839, #1752, #1756, #1921, #1922, #1366, #1766, #972, #1773, #1896, #1897, #1911, #1912, #1289, #1836, #1844, #1845, #1847 y #1451.
- Mapa de red terminado: #1926.
- Permisos y Supervisión: #1769, #1777, #1875, #1876, #1877 y #1821.
- Conflicto en `config/route_permission.php` entre las copias de S1a dentro de S1b y S1c. Se resolvió con la unión: rutas de `supervision.asignar` (S1b) y de `supervision.areas.editar` (S1c).
- Migraciones aplicadas en dev: permisos de OLTs, serie de la evidencia de Talento, permisos de rutas sensibles (#1769) y `roadmap.visto_bueno`. Las de Supervisión ya estaban. Luego `permission:cache-reset`, `route:clear`, `config:clear`, `view:clear` y `queue:restart`. El 80 se compila.
- #1289 quedó mezclado pero abierto como paraguas de #1742.

**Cerrados sin mezcla:** #1772 y #971. La punta de su rama ya estaba en main y se registró como su `merge_commit`.

**No mezclados:**
- #1729: rutas de metas e historial de Talento, que caen en compensación.
- #1857: se recomienda descartarlo. Choca en 7 formularios, va 232 commits atrás y main ya resolvió su objetivo (2ff7c6473).
- #965: documentos del expediente CRM. Choca solo en `module.json`, pero es de nivel C y toca datos de clientes; queda para Irving y no se descarta.

## 2026-11-20 18:24 — Bases de prueba por terminal, bloqueados y lo que espera mezcla

**Bases por terminal** (Irving corrió `bases-prueba-por-terminal.sh --apply` a las 17:12; respaldo de permisos en `/var/backups/mysql/grants-megaisp_user-20261120-171200.sql`):
- El guard ahora detecta el slot `/home/meganet/circuito/wt-N`. Ahí la suite usa solo `megaisp_wtN_test`, o `megaisp_wtN_fresh_test` para las pruebas que recrean la base, con candado propio `/tmp/megaisp-pruebas-wtN.lock`. Rechaza la compartida y la de otra terminal. Fuera de los slots nada cambia. `MEGAISP_TERMINAL=wt-N` sirve para verificar desde fuera.
- Las 8 pruebas que exigían el nombre `megaisp_test` ahora exigen una base de pruebas.
- Mezclado en ba973078f.
- Verificación:
  - Cada `megaisp_wtN_test` recibió una copia de `megaisp_test` (699 tablas) y pasó `OrdenesD5aTest` 3/3.
  - Cada `megaisp_wtN_fresh_test` migró (763 tablas) y pasó `TroncalesCercanasTest` 2/2.
  - `megaisp_test` sigue con 699 tablas; `megaisp`, `megaisp_pilot` y `prodcopy_mapas_20261011` no se tocaron.

**Bloqueados (pedido de Irving 17:30), 167 abiertos sin terminal:**
- 16 terminados que esperan mezcla.
- 1 espera a un item terminado: #1917, que espera a #1916.
- 28 en cadenas con un item abierto. Los que más liberan:
  - #911 (5): espera a #1913, que es de Irving.
  - #876 (3).
  - #1200 (3): espera a #1202, que es de Irving.
- 22 esperan una respuesta o decisión de Irving.
- 37 tocan la frontera: producción, dinero, credenciales o nivel C.
- 60 apartados: 35 solo humano, 30 paraguas con hijos, 7 en desarrollo humano y otros.
- Se cerraron 16 en contabilidad (sin tocar main): 13 con la rama ya en main y 3 paraguas sin hijos abiertos.
- #1824 (encadenar sobre la rama previa) no está mezclado: no se usó.

**Orden de Irving 17:34** (mezclar lo listo: solo A o B, no visible, sin permisos, dinero, contraseñas, datos de clientes ni producción): **ninguno cumple.**
- #1824 pasa los filtros, pero Irving lo reservó para decidirlo uno por uno.
- #1932 lee datos de clientes.
- Los demás están excluidos o son visibles.
- La vista previa del 8081 (rama `preview/para-ver`, nunca va a main) se rehízo con los visibles: #561, #566, #1801, #1157, #1202, #1295, #1913, #1933 y #1953 a medias.

**Ensayo en copia de producción (#1937):** `megaisp_restore` no es fiel a producción. No tiene `users`, `voip_*` ni `mapared_layers`, y las migraciones fallan. Escalado a Irving: hace falta un respaldo fresco de producción que él saque.
