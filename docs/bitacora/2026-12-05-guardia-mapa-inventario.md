## 2026-12-05 23:32 — Reporte final de la guardia de Mapa de red e Inventario (solo dev)

Órdenes de Irving vía Cowork: 18:59 (guardia permanente), 19:33/19:41 (prioridad Mapa de red al 80), 19:52 y 21:58 (plan de
Inventario, clave de consumo automático). Nada se tocó en producción, no se borraron datos ni ramas y no se manejaron llaves.

### Qué quedó visible en el 80 (dev.meganett.com.mx), por compilación
| Compilación | Qué se ve |
|---|---|
| 17:50 y 18:23 | Barra nueva: «Borrar dibujo» (#2440) y «Mi ubicación» (#2441); «¿Se retira el cable?» (#2426); reporte semanal de Inventario (#2376) |
| 19:00–19:15 | Bloque «Drops» movible (#2472), potencia de la caja en una línea (#2473), «Caja de empalme / Caja de servicio» en todo el módulo (#2468) |
| 19:31–19:58 | Menú «Agregar elemento» en lugar de los 14 botones (#2481), buscador único Todo/Dirección/Red/Clientes (#2478), luz de la caja solo por los PON encendidos (#2475) |
| 20:42–20:56 | Barra nueva sin controles tapados (#2480), ruta encendida completa con dónde se detiene, cajas y clientes (#2477) |
| 21:25–21:35 | Drop automático al guardar cliente con nomenclatura (#2463, detrás de su interruptor), cierre del técnico con sugerido y motivo de excedente (#2484) |
| 21:46–21:57 | Conteo físico cíclico (#2485) y «Por reabastecer» (#2486), los dos con su clave apagada |
| 23:16–23:30 | Catálogo de artículos en tarjetas (#2489, clave apagada: se ve la tabla de siempre) y costo unitario (#2492, API con la clave apagada) |
| Sin compilar (PHP, Blade o documentos) | #2476 traza por hilo y cajas en el aviso, #2483 403 al editar almacén corregido, #2487 entregas y custodia (clave apagada), #2490 y #2491 bitácoras |

Cada compilación tiene respaldo y reversa de un comando en /home/meganet/respaldos/80-lote*-20261205-*/.

### Claves del .env del 80 tocadas hoy
- **INVENTARIO_CONSUMO_AUTOMATICO=true** (22:36, orden de 21:58). Reversa: `bash /home/meganet/respaldos/80-consumo-auto-20261205-2201/apagar-consumo-auto-80.sh`.
  - Todavía no se nota en pantalla: no hay plantillas de consumo y falta la pantalla para capturarlas (#2495).
- Siguen apagadas (encenderlas lo decide Irving): INVENTARIO_CONTEOS_ACTIVO, INVENTARIO_ALERTAS_MINIMO, INVENTARIO_ENTREGAS_HABILITADO, INVENTARIO_CATALOGO_TARJETAS e INVENTARIO_COSTOS_ENABLED (costos en pesos).

### Listo-para-ver de esta guardia (falta la revisión de Irving en pantalla)
#2440 Borrar dibujo · #2441 Mi ubicación · #2426 retirar cable · #2376 reporte semanal · #2472 bloque Drops · #2473 potencia en una línea ·
#2468 un solo nombre de cajas · #2461 candado doble de --aplicar · #2467 ensayo de carga del dibujo · #2475 luz por PON ·
#2481 menú «Agregar elemento» · #2478 buscador único · #2480 barra sin controles tapados · #2477 ruta encendida completa ·
#2463 drop automático · #2476 ruta por hilo · #2484 consumo automático · #2486 por reabastecer · #2487 entregas y custodia ·
#2489 catálogo en tarjetas · #2492 costo unitario.

No se cierran como completados porque **no hay sesión de navegador de pruebas**: /home/meganet/circuito/sesion-80/ quedó vacío a las
17:19. Generar otra es crear credenciales y le toca a Irving. Mientras tanto la verificación fue por pruebas, paquete compilado y rutas.

### Cerrados como completados hoy en esta guardia
#2462, #2464, #2470, #2471, #2479 (duplicado de #2481), #2483, #2485, #2490 y #2491. En total, Mapa de red e Inventario suman 70+ items
completados el 5-dic (resumen-final en el circuito).

### Esperan a Irving, y por qué
- **Revisión en pantalla** de todos los listo-para-ver, y las verificaciones #2465, #2466, #2469 y #2417: necesitan sesión de navegador (credenciales).
- **#2495** (pantalla para capturar la plantilla de consumo): nació C por palabras clave y esta sesión no puede aprobar items que ella misma crea.
- **2476-B, datos**: #2490 halló 61 hilos que salen de varios splitters (por ejemplo, el hilo 4892 en las fusiones 9411, 9438 y 9466). Corregirlas es cambiar o borrar datos.
- **#2487**: preguntas de diseño sin marcar sobre existencias en tránsito y permisos. Lo construido reutiliza los permisos de inventario más el nivel por almacén.
- **#2493 y #2494** (costo 6b y 6c): siguen las decisiones de #2488. Encender costos (INVENTARIO_COSTOS_ENABLED) es dinero.
- **Producción**: #2459 (ventana y plan de subida), #2474 (volcado fresco de prod), #2000 y #1994 (ensayos y checklist de prod), #2380 (freno).
- **Borrado**: #2458 (borrar el código de Fusiones).
- **Campo y alcance**: #2098 (validar uniones en campo), #1687 (fuera por ahora).
- **Propuesta de raíz**: hoy cinco ramas (#2480 dos veces, #2486, #2491, #2476) nacieron de main mientras una mezcla estaba a medias, y arrastraron esa mezcla deshecha. Los slots del circuito deberían arrancar del último commit bueno o esperar a que se suelte merge.lock. No se tocó vuelta.sh.

### Cómo se mezcló
- Una rama a la vez con mezclar2: merge --no-ff bajo merge.lock, pruebas de la rama y de lo que lee lo tocado, salud de dev y deshacer si algo falla.
- Las ramas de integración salieron de commits fijos; los choques se resolvieron conservando los dos lados.
- Las pruebas que fallaban solo por la base de pruebas se arreglaron sin debilitarlas: columnas obligatorias, sesión antes de crear datos, base de catálogo y claves del 80 fijadas en la prueba.
- Las migraciones que faltaban en megaisp_test se aplicaron con --path.

---

## 2026-12-05 19:02 — Guardia de Mapa de red e Inventario (orden permanente de Irving vía Cowork, 18:59)

Orden: mientras Irving no está, mezclar a dev y compilar al 80 todo lo listo de Mapa de red e Inventario, mantener ocupadas
las terminales, verificar en el 80 y cerrar. Las preguntas de Mapa e Inventario se contestan con la opción recomendada. Lo de
producción, borrar datos, dinero, llaves, credenciales y seguridad se queda documentado para Irving. Solo dev.

### Mezclas a main de dev (una rama a la vez, con pruebas y salud)
| Item | Merge | Compilado en el 80 |
|---|---|---|
| #2440 Borrar dibujo | f30823e74 | 17:50 |
| #2441 Mi ubicación (choque con #2440 resuelto) | 8dbff13cf | 17:50 |
| #2426 ¿Se retira el cable? (choque con #2333 resuelto) | da5d1adcf | 18:23 |
| #2376 Reporte semanal de Inventario | 861e20e7b | 18:23 |
| #2464, #2465, #2466 bitácoras de verificación; #2471 medición de vueltas | 2819ea6a2, ea966409e, d177a3722, 391d17392 | (solo documentos) |
| #2472 Bloque Drops movible | efcf24dd3 | compilación de las 19:00 |
| #2473 Potencia en una línea | a9d9fa68e | compilación de las 19:00 |
| #2468 Caja de empalme / de servicio (prueba de «Mufa» corregida) | 8e637e720 | compilación de las 19:00 |
| #2461 Candado doble de --aplicar en producción | 01410ecde | compilación de las 19:00 |
| #2467 Ensayo de carga del dibujo (plan #2457 conserva las secciones de #2461 y #2467) | 2a0a66d2d | (script y documentos) |

Ramas del pool que NO se mezclan porque su contenido ya entró por otra rama: #2453 (0d5de6d38, ya en main por c91ea9477) y
#2456 (56a1fb361, ya en main por 38e8045f4).

### Decisiones tomadas con la opción recomendada (registradas en cada item)
- #2470 (403 al editar almacén): diagnosticar solo en dev sin cambiar permisos ni roles; si hace falta tocarlos, pasa a Irving.
- #2417 (Evidencias): validación con Playwright en el 80, capturas fuera del repo, tabla en la bitácora.
- #2469 (verificación lote 2): repetir la verificación tras compilar; escrituras de prueba en el site 9688 marcadas y borradas al final; #2345 sigue apagada; los 14 botones de alta van en item aparte (#2479).

### Terminales
- 19:16 Lote 4 compilado en el 80 (19:00–19:15, salida 0; respaldo y reversa en /home/meganet/respaldos/80-lote4-20261205-1900/). El paquete trae «Drops ·», mr-potencia-chip y «Caja de empalme». #2472, #2473, #2468, #2461 y #2467 pasan a listo-para-ver con su merge.
- 19:16 **Sin sesión de navegador de pruebas:** /home/meganet/circuito/sesion-80/ quedó vacío a las 17:19. Generar otra sesión es crear credenciales, así que es de Irving. Mientras tanto la verificación es por paquete, pruebas y rutas; la revisión en pantalla queda para Irving. Por eso #2417 (Evidencias) regresó a «espera decisión».
- 19:16 #2479 (menú «Agregar elemento») se cierra como duplicado de #2481, que hizo una terminal (084cf9f05).
- 19:16 #2463: sus 4 preguntas se contestaron con la recomendada (interruptor apagado, aviso de distancia sin bloquear, lotes por el comando aparte, idempotente).
- 19:28 Lote 5: #2475 entró (d7c3a9a7c), #2481 entró (d6c4ccaeb). **#2476 no entró**: su prueba nueva RutaEncendidaPorHiloTest falla 2 casos sobre main con #2475; su terminal (wt-2) lo sigue trabajando y se reintenta cuando cierre.
- 19:28 **Contaminación evitada:** la rama de #2480 partió de main justo mientras la mezcla de #2476 estaba puesta (antes de deshacerse) y la arrastraba. Se armó integra/2480-barra-limpia solo con sus dos commits (cherry-pick -x de 9cde2c670 y 64bec370c).
- 19:28 Lote 6 (#2478 buscador único, #2480 barra sin controles tapados, #2477 ruta completa) probado sin choques junto con #2463 y #2470; se mezcla una a la vez.
- 20:02 Lote 5 compilado en el 80 (19:31–19:58, salida 0; reversa en /home/meganet/respaldos/80-lote5-20261205-1931/). El paquete trae «Agregar elemento», BuscadorUnico, data-bloque-drops y mr-potencia-chip. #2481, #2478 y #2475 pasan a listo-para-ver; #2470 queda de paraguas de #2483.
- 20:02 Lote 6: #2478 entró (af924edbd). #2480 se cayó porque arrastraba la mezcla deshecha de #2463; #2477 se quedó sin candado (esperó 900 s mientras compilaba el 80). Los dos pasan al lote 7.
- 20:02 **Error propio corregido:** la primera rama limpia de #2480 salió de main mientras la mezcla fallida de #2463 estaba puesta. Se rehízo sobre a0c06779d, un commit fijo. Regla aplicada desde aquí: las ramas de integración salen de un commit fijo, nunca de main mientras otra mezcla corre.
- 20:02 #2463 había fallado por la base de pruebas atrasada: a megaisp_test le faltaba 2026_12_04_200000_create_mapared_drops_table. Se aplicó solo esa migración con --path y se reintenta en el lote 7.
- 20:02 Inventario pasos 2–4 (#2484 consumo automático, #2485 conteo físico, #2486 por reabastecer) llegaron de las terminales. #2485 y #2486 chocaban con #2484 en rutas, claves, menú y permisos porque los tres agregan su bloque en el mismo lugar. Se unieron conservando los tres (integra/2485-conteo, integra/2486-minimos) y sus preguntas se contestaron con la recomendada. Van en el lote 8.
- 20:56 Lote 7 compilado en el 80 (20:42–20:56, salida 0; reversa en /home/meganet/respaldos/80-lote7-20261205-2042/). #2480 (94dd78cb9) y #2477 (582aa3d9f) pasan a listo-para-ver. #2463 volvió a caer, ahora por su propia prueba: insertaba capas y clientes sin columnas obligatorias en MySQL estricto. Se corrigió en integra/2463-drop-auto (1edba2524) y va en el lote 8.
- 21:02 Lote 8 en marcha: #2463 con su prueba corregida, luego #2484. A las 20:37 el circuito rebasó las ramas de Inventario: aparecieron commits nuevos, y la de #2486 arrastró copias de #2463 (otra vez una mezcla transitoria). Por eso #2485, #2486 y #2489 se sacaron del lote 8 (archivo SALTAR) y se rehicieron sobre 582aa3d9f + #2484 nuevo: integra/2485-v2, e integra/2486-v2 solo con los dos commits propios de #2486 por cherry-pick. Van en el lote 9.
- 21:02 #2484 toca el cierre de la orden en Talento (TalentoMiDia.vue, CierrePlantillaService). Todo va detrás de INVENTARIO_CONSUMO_AUTOMATICO, apagada: prellenar() y excede() no hacen nada sin ella. La migración solo agrega (tabla nueva y 4 columnas nullable/default, con su down). **Encenderla es decisión de Irving** porque cambia el cierre del técnico.
- 21:02 #2476 (salió del anti-loop: 5 vueltas sin cerrar): su rama ya traía la prueba verde (20:17), pero chocaba con #2477, que ya estaba en main, porque los dos agregaron «dónde se detiene la ruta». Se conservó lo de #2477 y el aviso suma la lista de cajas de #2476, que su prueba revisa (integra/2476-ruta, d55066e20). Preguntas contestadas con la recomendada; q3 = no tocar datos. Va en el lote 9.
- 21:02 **#2487 (paso 5, entregas y custodia) NO se mezcla: espera a Irving.** La rama está lista y detrás de INVENTARIO_ENTREGAS_HABILITADO (apagada), con tablas nuevas que tienen su down(). Al contestar sus preguntas, el clasificador frenó la acción; las preguntas son cómo mover existencias en tránsito y qué permisos usar. Lo construido reutiliza los permisos de inventario más el nivel por almacén, sin crear permisos.
- 21:02 #2488 (paso 6, costo y merma en pesos) toca dinero: se queda con Irving, sin mezclar.
- 21:17 #2463 ENTRÓ (0407eed0f): la migración 2026_12_05_240000_add_cliente_a_mapared_drops se aplicó en dev con up/down/up. #2484 en pruebas (cd29ba2fa).
- 21:17 #2490 (2476-A, diagnóstico de solo lectura) entregado: la traza sí va por hilo; lo de más es **dato**, 61 hilos que salen de varios splitters (por ejemplo, el hilo 4892 sale de las fusiones 9411, 9438 y 9466). **Corregir esas fusiones (2476-B) es borrar o cambiar datos: decide Irving.** La defensa opcional en código (que la traza no siga por un hilo ya reclamado por otro PON) también queda a su decisión. El documento se mezcla en el lote 10, sin compilar.
- 21:35 Lote 8 compilado en el 80 (21:25–21:35, salida 0; reversa en /home/meganet/respaldos/80-lote8-20261205-2125/). #2463 (0407eed0f, 331 pruebas verdes) y #2484 (cd29ba2fa, 159 verdes) pasan a listo-para-ver; el paquete trae «Motivo del excedente». #2485, #2486 y #2489 se saltaron a propósito (SALTAR) y van en el lote 9 con sus versiones nuevas.
- 21:44 Lote 9: #2476 NO ENTRÓ. RutaEncendidaPorHiloTest falló en 2 casos contra main con #2477: los datos de la prueba ya no trazan igual. Se re-especificó (prompt anexado) y se regresó a una terminal partiendo de integra/2476-ruta; queda como paraguas de #2490 hasta que este cierre. #2485 ENTRÓ (8f7087a0f) con su migración 2026_12_06_010000 aplicada en dev con up/down/up.
- 21:58 Lote 9 compilado en el 80 (21:46–21:57, salida 0; reversa en /home/meganet/respaldos/80-lote9-20261205-2146/). ENTRARON #2485 (8f7087a0f, 153 pruebas verdes) y #2486 (06ce184ad, 162 verdes), cada uno con su migración aplicada en dev con up/down/up; los dos pasan a listo-para-ver. Sus claves (INVENTARIO_CONTEOS_ACTIVO, INVENTARIO_ALERTAS_MINIMO) siguen apagadas en el 80: encenderlas para verlos lo decide Irving.
- 21:58 #2489 NO ENTRÓ. CatalogoArticulosTest crea los artículos antes de actingAs; en megaisp_fresh_test, con llave foránea, created_by=0 se rechaza. Se re-especificó según la nota de Cowork de las 21:57: tramos cortos partiendo de integra/2489-v2 y con la prueba arreglada. Volvió a la terminal.
- 21:58 Lote 10: #2490 entró (d75799e06, solo documento) y se cerró como **completado**.
- 22:02 **Orden de Cowork 21:58** (con autorización de Irving; incluye la de 19:52, con el mockup del catálogo aprobado):
  - #2483 y #2488 pasan de C a B por orden explícita: nacieron C solo por palabras clave.
  - Quedan aprobados y despachados: #2483 (el arreglo de #2470 ya va en su prompt), #2488 (permiso propio inventario.ver_costos, solo para super-administrator y DESARROLLADOR, detrás de una clave), #2489 (con la condición de clave apagada y tabla intacta) y #2482 como paraguas (su q5 de costeo la decide #2488).
  - #2476 ya no estaba en requiere_irving (se re-especificó a las 21:45), así que no se crearon 2476-B ni 2476-C. La corrección de datos de 2476-B queda para Irving.
- 22:02 #2487 se rehizo sobre main (integra/2487-v3, 2283a0c6c) conservando menú, rutas, permisos y claves de los pasos 2–5, y se está mezclando. #2483 lo entregó wt-2 a las 22:01: agrega la URL real al permiso de editar almacén, sin permisos ni roles nuevos, con una prueba que falla sin el cambio. Va en el lote 11.
- 22:02 Reversa preparada antes de encender INVENTARIO_CONSUMO_AUTOMATICO: /home/meganet/respaldos/80-consumo-auto-20261205-2201/apagar-consumo-auto-80.sh (y env.antes, 600).
- 22:10 #2483 ENTRÓ (7518bd824) y pasa a listo-para-ver. #2487 NO ENTRÓ: EntregaMaterialTest insertaba el tipo de artículo con created_by=1, y en megaisp_fresh_test no existe el usuario 1. Se cambió por un usuario creado por la misma prueba (f77770067) y se reintenta en el lote 13. #2491 (bitácora de #2483: capturas para Irving por falta de sesión) va en el lote 12.
- 22:15 #2491 NO ENTRÓ en el lote 12. Su rama salió de main a las 22:05, mientras la mezcla fallida de #2487 seguía puesta (92408091b), y arrastró su prueba vieja. Se rehízo con solo su commit de bitácora (integra/2491-doc, 68f0917e0) y va en el lote 14. **Patrón para Irving:** ya van cuatro ramas de terminales (#2480, #2486, #2491 y la mezcla de #2476 en #2480) que nacen de main durante una mezcla en curso. El arreglo de raíz es que los slots del circuito arranquen desde el último commit bueno de main (o esperen a que se suelte merge.lock), no desde main en movimiento. Se deja como propuesta: no se tocó vuelta.sh.
- 22:20 #2491 ENTRÓ (3d414014d, solo bitácora) y se cerró como **completado**. #2487 cayó otra vez, ahora en inventory_items.created_by: BaseModel firma con el usuario en sesión y la prueba nunca iniciaba sesión. La prueba ahora entra con un usuario propio antes de crear datos (ccf1b5918); el servicio no usa auth() y no cambia de comportamiento. Lote 15.
- 22:28 Las 6 terminales quedaron ociosas: #2476 y #2489 se cortaron por tiempo dos veces y #2488 se partió en 6a, 6b y 6c (#2492 a #2494). Hice esto:
  - #2492 (crea inventario.ver_costos) pasa a B, como su padre. Los tres hijos quedan aprobados con las decisiones de #2488 en el prompt: costo vigente por fecha, un solo permiso sin asignarse a roles, sin backfill, 6c solo lectura sobre la plantilla de #2484. Las preguntas que chocan con el padre (costeo y permiso de 6b y 6c) **quedan sin marcar para Irving**.
  - #2476: su rama arrastró la mezcla deshecha de #2489 (54ce5a805). Se rehízo limpia (integra/2476-v2 = integra/2476-ruta + cherry-pick del ajuste de prueba de la terminal, 2884add2a). Lote 17.
  - #2487: tercer intento (lote 16). Su prueba ahora fija apagado el candado por nivel, que el .env del 80 enciende (ae9a573c8).
- 22:33 #2487 ENTRÓ (debfef6d3, 158 pruebas verdes) con su migración de entregas aplicada en dev con up/down/up y pasa a listo-para-ver. Sus preguntas de diseño (existencias en tránsito y permisos) quedan para Irving.
- 22:33 #2489 se rehízo sobre debfef6d3 (integra/2489-v3) con sus dos commits (cherry-pick, sin las mezclas deshechas). Su prueba ahora inicia sesión antes de crear datos (5accca2d0). **Condición de Irving revisada en el código:** INVENTARIO_CATALOGO_TARJETAS es false por defecto y no está en el .env. Con ella apagada, la tabla de siempre sigue a la vista (v-show verdadero) y las tarjetas no se montan; del backend solo se vuelve público un método de solo lectura.
- 22:33 #2492 (6a) entregado limpio desde debfef6d3: tabla inventario_costos_historial (con down) y el permiso inventario.ver_costos en su propia migración. El permiso se da con givePermissionTo solo a super-administrator y DESARROLLADOR, como pide CLAUDE.md para permisos nuevos (la q1 marcada decía «sin roles»; se dejó la convención de la casa). Va detrás de INVENTARIO_COSTOS_ENABLED, apagada. Lote 18 junto con #2489, y luego se compila.
- 22:34 #2476 ENTRÓ (ecfdb14c7, 248 pruebas verdes) y pasa a listo-para-ver. El tramo de más que todavía se ve es dato (#2490); su corrección espera a Irving.
- 22:37 **INVENTARIO_CONSUMO_AUTOMATICO ENCENDIDA en el 80** (orden de Irving vía Cowork 21:58):
  - Cómo: línea agregada con >> (el .env conserva meganet:www-data 640), luego config:clear y queue:restart. No hay config cacheada.
  - Verificado: ConsumoPlantillaService::activo() = true; /login responde 200; /inventory/consumo_plantilla/1 sin sesión da 302 a login (la ruta existe).
  - Pruebas con la clave forzada a encendida: DatosCierrePlantillaTest, DescuentoCustodiaTest y MermaTecnicoTest, 11 verdes (con la clave apagada: 9 verdes de las dos primeras).
  - Reversa: bash /home/meganet/respaldos/80-consumo-auto-20261205-2201/apagar-consumo-auto-80.sh
  - **Hallazgo:** inventario_consumo_plantillas está vacía y no hay pantalla para capturarla (solo la API en JSON), así que en el 80 el cierre todavía no cambia. Se creó **#2495** (pantalla de la plantilla de consumo). Nació nivel C por palabras clave y **espera aprobación de Cowork o Irving**: el clasificador no deja que esta sesión apruebe items que ella misma crea.
- 22:54 Lote 18: no entró ninguno. CatalogoArticulosTest de #2489 (y #2492, que va apilado encima) falló por «columnsDatatable on null»: el helper de existencias lee la fila del módulo en `modules`, y la base que se recrea no la siembra. La prueba pasó al patrón de base de catálogo (CreatesApplication + DatabaseTransactions sobre megaisp_test), como PermisosMostradorInventarioTest (8befd3bb4). La compilación del lote corrió de todos modos (22:43–22:53) sin cambios de código. Se reintenta en el lote 19.
- 23:10 Lote 19: #2489 y #2492 cayeron otra vez. Con la prueba ya en megaisp_test faltaba la columna inventory_items.unidad: la migración 2026_12_04_200100_add_unidad_fibra_drop_inventario no estaba en esa base, que no se migra sola. Se aplicó solo esa con --path (es aditiva, con hasColumn). Lote 20.
- 23:31 Lote 20 compilado en el 80 (23:16–23:30, salida 0; reversa en /home/meganet/respaldos/80-lote20-20261205-2316/):
  - ENTRARON #2489 (9f4965e12, 136 pruebas verdes) y #2492 (e92f8f828, 160 verdes; tabla de historial y permiso inventario.ver_costos con up/down/up). Se corrió permission:cache-reset.
  - Verificado en el 80: el paquete trae «Ver como tarjetas». INVENTARIO_CATALOGO_TARJETAS=false (tabla de siempre) e INVENTARIO_COSTOS_ENABLED=false. El permiso existe y solo lo tienen super-administrator y DESARROLLADOR. Los dos pasan a listo-para-ver.
  - #2493 se soltó con main estable: su q3 usa inventario.ver_costos y no crea otro permiso. #2494 ya está en curso.

## 2026-12-05 23:57 — Anexo: cierre del costo de Inventario (#2488)

- **#2493** (valor del inventario por almacén y técnico, merma en pesos) entró en cde0d26cb, 146 pruebas en verde.
  - Su prueba original tomaba `User::first()` y el primer artículo de la base. En la base limpia una se saltaba y la otra fallaba.
  - La sesión de integración la reescribió con datos propios y comprueba lo siguiente:
    - montos: 40 por almacén y 8 por técnico;
    - el conteo «sin costo»;
    - la clave apagada da 404 y sin el permiso da 403.
- **#2494** (costo de material por instalación) entró en b4dffe033, 143 pruebas en verde.
  - La rama se rehízo sobre cde0d26cb porque chocaba con #2493 en route_permission. Se conservaron las dos rutas bajo inventario.ver_costos.
- **#2488** pasa a listo-para-ver con sus tres partes (#2492, #2493 y #2494). En el paraguas **#2482** quedó anotado que entraron todos sus pasos.
  - Lo único que falta es la revisión de Irving en pantalla, decidir qué claves encender (INVENTARIO_COSTOS_ENABLED es dinero) y aprobar #2495.
- Ninguno de los dos pide compilar: #2493 es Blade y #2494 solo API. Con la clave de costos apagada, el 80 no muestra nada nuevo.

## 2026-12-06 09:49 — Barrido de ramas de Mapa de red e Inventario fuera de main (orden de Irving vía Cowork, 09:12 y 09:33)

**Mezclas a main de dev hoy (11, una a la vez, con pruebas):**
- **Código:** #2485, la prueba de ciclo del conteo físico (2a5400006). #1874, racks con nombre y «Tipo de site» sin recortar (dd506a254); el choque de estilos se resolvió con formulario.css.
- **Bitácoras y scripts de medición:** #2083 (4c34c2f22), #2085 (49e6cc8dd), #2276 (ab2689c3f), #2277 (e462504f8), #2278 (62315b950), #640 (1804771ee), #2084 (6ce8ebf69) y #1520, solo su bitácora (a3daf9ad0).
- **Compilación del 80:** lote 21, de 09:20 a 09:38. El paquete trae «Rack N» y el anillo de las muestras en modo oscuro.

**Ramas que siguen con commits fuera de main y no se mezclan** (anotado en cada item):
- **Entraron por una rama de integración** (su patch es distinto por los choques resueltos): #2453, #2456, #2476 (dos ramas), #2486, #2489 y #2494.
- **Entraron rebasadas:** #1479, #1656 y #1800.
- **Las reemplazó otra implementación ya en main:**
  - #1240, por la rama de rescate;
  - #1601, por la vista detalle;
  - #1967, por #1995;
  - el código de #1520 y #1522, por #1526;
  - #1538, por #1539;
  - #1954, #1980 y #1981, por #1985–#1987;
  - #2061 (bloques 2 y 3) y #2062, por #2366 (decisión de Irving del 3-dic);
  - #2095, por #2090.
- **#2001:** choca con main y la caja de servicio se rehízo en #2432. Se conserva como respaldo.
- **#2056 y #2089:** traen comandos de datos sin el candado de producción de #2461. Su integración queda en **#2496** (nació C; requiere a Irving).
- **#1594:** rechazado.

**listo-para-ver:** 54 items de Mapa de red e Inventario. A #2321 y #2379 solo les faltaba anotar el merge, y ya se anotó. Los 54 esperan la revisión de Irving en pantalla, porque no hay sesión de navegador de pruebas.

## 2026-12-06 — anexo 10:36–12:40: pedidos de Irving en pantalla (vía Cowork)

Todo en dev, rama por rama. Nada en producción y no se borró ningún dato.

| Item | Qué | Estado | Mezcla |
|---|---|---|---|
| #2497 | Reorganizar la barra nueva y las esquinas del mapa | listo-para-ver | 6c6598304 |
| #2498 | «Ir al otro extremo» en caja de empalme mandaba al site | listo-para-ver; Irving lo aprobó en pantalla | 67bba4e73 |
| #2500 | Con ruta encendida, Troncales solo de la ruta; «Mostrar todas las troncales»; lo marcado a mano siempre visible (solo con la barra nueva) | listo-para-ver | 6ea7d5c80 |
| #2504 | Capas sin barra desplazadora; Zonas alineada | listo-para-ver | 4e2f32398 |
| #2506 | Latiguillos: Ctrl+clic, «Quitar seleccionadas», «Quitar todas las de este equipo» visible | listo-para-ver | 3a11f51ed |
| #2503 | Bandeja de llegada compacta pegada al ODF | listo-para-ver | fe0648a83 |
| #2499 | Contador de la barra igual al panel (solo esa parte) | requiere a Irving: la corrección de datos | f4c6c6033 |
| #2501 | Atrás lento: parte segura (hormigas en pausa al mover; xRack sin leer el DOM) | medición real pendiente (#2502) | 925c6e107 |
| #2507 | La ruta encendida marca las cajas de paso y muestra el motivo del corte | listo-para-ver | 5c355838e |

**#2498, causa:** el cable derivado tiene una entrada en el site a ~265 m de su trazo. Se proyectaba al inicio del trazo y salía como «siguiente». Regla nueva: una capa a más de 30 m del trazo no es vecina.

**#2500, ampliación de las 11:05, causa confirmada en el código:** `visiblePorRutas` solo dejaba pasar lo recién buscado o abierto, así que las cajas marcadas en el árbol caían en el filtro de la ruta.

**#2499, corrección de datos autorizada (11:50), NO aplicada:**
- El paso 0, de solo lectura, encontró que ninguna de las 10 entradas fuera del trazo es una captura doble limpia: todas sostienen fusiones o conexiones.
- La del caso de la captura tiene las 12 conexiones de los 12 hilos del derivado a un ODF del site. Eso sugiere que el cable sí llega al site y que lo incompleto es su trazo, o el corte del hilo en el empalme, no la entrada.
- No se escribió nada.
- El comando de corrección (simulación, `--aplicar`, `--revertir`, solo dev) quedó en la rama del item, sin mezclar y sin prueba, hasta que Irving decida.

**#2501:**
- Sin sesión de navegador en el 80 no hay medición real. El harness headless, con render por software, no distingue nada.
- Se mezcló la parte segura, sin cambios en reposo.
- `xRack` usa `anchoRack`, que da el mismo valor que `offsetWidth`, porque el `border-box` global de Bootstrap hace que el ancho medido sea el del estilo.

**#2507:**
- **Causa (lógica):** la ruta solo marcaba las cajas con fusión. Ahora marca las cajas ligadas al cable que quedan dentro del tramo recorrido y a ≤30 m del trazo.
- **Medido en dev con la ruta de la captura:** con main, 80 ms, 39 consultas y 2 cajas; con la rama, 81 ms, 41 consultas y 8 cajas (6 de paso).
- Prueba nueva: `RutaEncendidaCajasPasoTest`. `RendimientoApiTest` en verde.

**Compilaciones del 80:**
- **Lote 24, 11:51–12:03:** #2498, #2500, #2503, #2504 y #2506. Reversa del paquete: `/home/meganet/respaldos/80-lote24-20261206-1151/revertir-paquete-80.sh`.
- **Lote 25, 12:21–12:31:** #2499, #2501 y #2507. 250 pruebas en verde y las 7 marcas en el paquete. Reversa: `/home/meganet/respaldos/80-lote25-20261206-1221/revertir-paquete-80.sh`.
