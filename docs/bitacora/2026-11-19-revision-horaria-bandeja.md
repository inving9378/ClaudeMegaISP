## 2026-11-19 16:36 — Revisión horaria: mensajes llanos para Irving (bandeja)

- **#1206** — Talento · Eliminar TYPE_PROJECT_MAP por id cuando todos los tipos de o
  - Toca datos de producción: hay que revisar en prod que todos los tipos de orden tengan proyecto antes de quitar la tabla fija. Recomiendo: tú corres la consulta de solo lectura en prod y me pasas el resultado.
- **#1687** — Mapa de red · entradas al ODF: troncales con buffer incompleto (fuera 
  - Lo dejaste apartado tú (entradas al ODF con troncales incompletas). Sigue sin tocar hasta que digas.
- **#1754** — Fotos · F5b: app InspeccionCalidadScreen reduce la foto a 1600 px ante
  - Es de la app del teléfono: hay que instalar una librería y recompilar el APK, y eso no se hace en el servidor. Recomiendo: que quien compila la app lo haga en su máquina.
- **#1837** — CRM-E 12 · UI: pestaña «Contratos y firmas» del expediente
  - Nivel C: la pestaña «Contratos y firmas» toca firmas y montos de contratos. Recomiendo: apruébalo tal como viene, sin mezclar a main hasta que lo veas.
- **#1868** — Supervisión de equipos · S5: suplente por ausencia (RETENIDO hasta que
  - Retenido por ti (suplente por ausencia) hasta que termine lo anterior de Supervisión. Sigue sin tocar.
- **#1873** — Seguimiento: pregunta sin resolver de #1782
  - Lo dejaste para ti (seguimiento de #1782). Tiene una opción que no se puede deshacer; espera tu respuesta.
- **#1876** — Supervisión S1b: endpoints de supervisores/subalternos (marcar, quitar
  - Nivel C de permisos (marcar y quitar supervisores). Tiene tres opciones que no se pueden deshacer. Recomiendo: apruébalo con la regla de tu especificación S1 y que la terminal siga.
- **#1877** — Supervisión S1c: CRUD del catálogo de áreas + asignar/quitar áreas a s
  - Nivel C de permisos (catálogo de áreas y asignarlas). Tiene una opción que no se puede deshacer. Recomiendo: apruébalo con tu especificación S1.
- **#1878** — Seguimiento: pregunta sin resolver de #1585
  - Pregunta si se retira el módulo viejo «Mapas». Es decisión de negocio. Recomiendo: solo ocultarlo con un interruptor, sin borrar nada, y decidir el borrado después.
- **#1894** — Mapa de red · Entradas al site: troncales con buffer incompleto (hilos
  - Retenido por el tema de #1687 (troncales incompletas). Se libera cuando cierren #1892 y #1893.
- **#1904** — Mapa de red · Panel de propuesta de troncales en «Dispositivos y conex
  - Nació sin plan y pide crear un permiso y una columna nueva para «confirmar troncal». Recomiendo: que lo aprueben en la Torre con plan mínimo o que lo canceles.
- **#1914** — [RESPUESTA] Mapa de red #1800 — visto bueno visual y ratificar colores
  - Pide tu visto bueno visual del #1800 (íconos con color en modo oscuro) y que ratifiques los colores. Solo tú puedes darlo. Recomiendo: ver la captura y aprobar la paleta actual.
- **#1915** — S4.1 Órdenes de Talento: visibilidad por equipo del supervisor
  - Supervisión S4.1 (quién ve las órdenes de su equipo): son permisos y nació sin la parte S4 de tu especificación. Recomiendo: copiarle tu texto S4 y decidir con las tablas de S0.
- **#1916** — S4.2 Reprogramar/cancelar/eliminar solo sobre el equipo (403 fuera)
  - Supervisión S4.2 (bloquear acciones fuera del equipo): son permisos con opciones que no se pueden deshacer. Recomiendo lo mismo: copiarle tu texto S4.
- **#1917** — S4.3 Bandeja «Cancelada, pendiente de supervisor» para el supervisor d
  - Supervisión S4.3 (bandeja de canceladas para el supervisor): nació sin descripción. Recomiendo: copiarle tu texto S4 y que arranque solo lectura.
- **#1918** — S4.4 Autorización de cierres con alerta roja por el supervisor directo
  - Supervisión S4.4 (autorizar cierres con alerta roja): son permisos y una tabla nueva. Recomiendo: copiarle tu texto S4 y que lo apruebe la Torre.

### Soltados con la regla permanente de Irving (opción recomendada, solo dev, sin frontera dura)
- Al pool (10): #1809, #1839, #1844, #1852, #1857, #1858, #1903, #1906, #1881, #1920. En #1881 se eligió la opción 1 (lo que tiene pantalla no se mezcla solo: queda listo-para-ver hasta el visto bueno de Irving), que es la regla vigente; la recomendada la contradecía.
- Respondidos y cerrados sin código (10): #1879, #1888, #1889, #1890, #1891, #1895, #1907, #1908, #1909, #1919. Son seguimientos de preguntas cuyos items padre ya están en main de dev. En #1890, #1891 y #1909 se eligió la opción que no escala, porque Irving ya dio la regla y el padre ya está mezclado.
- Devuelto (1): #1289, por un conflicto en TalentoMobileApiController al mezclar.

### Quedan con Irving (24)
#67, #82, #522, #1059, #1061, #1133, #1180 y #1279 ya tenían su mensaje del 18-nov. Los otros 16 van arriba.

### #876
El código está en main desde el 27-oct (8a8afa0db). Sigue abierto como paraguas porque le falta #972, que aplica la matriz de permisos en dev y es nivel C. Ese es el único freno de #911, y #911 frena a #912, #930, #931 y #932.

Nada en producción. Nada se mezcló a main en esta revisión.

## 2026-11-19 19:41 — Reconciliación: terminales ociosas desde las 17:56

**Lo que se vio:** ninguna vuelta corría desde las 17:56; el `--dry` daba 0 vueltas con 31 candidatos frenados (4 por dependencia, 12 por dependencia sin cerrar, 15 no despachables).

**Por qué (verificado en logs e items):**
- Cuatro items soltados a las 16:30 (#1839, #1858, #1844, #1809) dieron dos vueltas sin cierre, y por eso pasaron a la bandeja. Dos ya tenían la rama completa, pero las terminales no cerraron por el visto bueno visual de Irving. Las otras dos no supieron cómo hacer las capturas.
- #1906 regresó a la bandeja porque su terminal preguntó a JARVIS si podía generar una sesión de prueba, y la palabra «contraseña» lo escaló como frontera dura de «credenciales».
- `aprobado_revisor` no se despacha con la Torre inactiva. #1333, #1836 y #1845 llevaban horas así.
- Lo que el reporte de las 16:30 llamó «diecisiete en fila» eran cadenas con dependencias abiertas, no items tomables. La cadena del novecientos once no la frena solo el ochocientos setenta y seis: el #911 se dividió hoy en #1911, #1912 y #1913, y los tres están terminados esperando la mezcla de Irving. El resto de las cadenas (#1200, #1862 S1b/S1c, #554) son de nivel C o permisos, y se quedan con Irving.

**Lo que se hizo (solo dev, regla de opción recomendada):**
- Se devolvieron al pool con `aprobado_irving` nueve items: #1906, #1839, #1844, #1809, #1858, #1845, #1836, #1847 y #1333. Cada uno lleva una nota: las capturas están autorizadas sin consultar a JARVIS (cuenta `prueba_admin` sin tocar su contraseña, `deploy/circuito/captura-evidencia.js`), y el item se cierra siempre como listo-para-ver sin mezclar.
- #1858 lleva la opción que recomendó su terminal: solo `EquipoAcercamiento` pasa a scoped, junto con su regla oscura.
- Se desataron las ramas que conservaban los slots ociosos wt-2, wt-4, wt-5 y wt-6 (`git checkout --detach`, sin cambios de archivos).
- A las 19:41 el cron lanzó cuatro vueltas: wt-1 #1906, wt-2 #1847, wt-3 #1844 y wt-4 #1845. Quedan cinco en fila. El ritmo topa en 4 terminales porque no hay medición de la cuota (regla del 30-oct).
- No se crearon items nuevos, porque sí había trabajo tomable. No se mezcló nada a main.

## 2026-11-19 23:43 — Revisión de las 23:38: seis horas sin cierres

**Diagnóstico (base y logs):**
- A las 23:38 no corría ninguna vuelta. El `--dry` daba 0 vueltas; el cron y el despachador funcionaban, pero no había nada despachable.
- Los nueve devueltos a las 19:40 sí se trabajaron entre 19:41 y 21:18: hubo commits y capturas en ocho. Aun así, cada vuelta contó como vacía y el item regresó a la bandeja.
- **Causa: la nota de la guardia.** Decía «cierra con `circuito:reportar --tipo=cierre`», y ese comando solo agrega un reporte; no marca `completado` ni pasa por `circuito:integrar`. Además, en dos vueltas se acabaron los 1200 s de una vuelta B porque el build tarda más de 10 minutos.
- #1333 tiene `en_desarrollo_humano`: es un candado humano y no se tocó.
- #1194 y #1742 vaciaron su vuelta a las 22:26 y 22:33. #1742 cae en la frontera de producción y se queda con Irving.

**Lo que se hizo:**
- #1809, #1836, #1839, #1844, #1845, #1847 y #1858 pasan a «Esperan tu merge» como listo-para-ver, con la rama y la carpeta de capturas en `motivo_bloqueo`, sin mezclar. El auto-merge de B y C sigue en pausa.
- #1906, que era solo de capturas, se cerró sin merge; sus 6 capturas están en `/home/meganet/circuito/capturas-1906`.
- Se crearon #1921 y #1922: hojas de solo lectura para que Irving revise los 31 items B que esperan su visto bueno. Cada hoja dice qué cambia, la ruta, las capturas, si la rama mezcla limpio y qué pruebas corrieron. #1922 cayó en «posible duplicado» de #1921 y se descartó, porque cubre otra lista.
- A las 23:43 el cron lanzó wt-1 con #1921 y wt-2 con #1922.
