## 2026-11-26 17:54 — Retoma tras el apagado de dev (cambio de memoria en Proxmox)

Sesión de Claude Code a pedido de Claude Cowork, con autorización de Irving. Solo dev.

**El apagado (paso 1, solo lectura):**
- Irving apagó la VM a propósito desde Proxmox para cambiarle la memoria. Fue un apagado ordenado:
  systemd llegó a `shutdown.target` a las 17:30:57 y el equipo arrancó a las 17:33.
- MySQL 8.4.6 se detuvo limpio: volcó `ib_buffer_pool` a las 17:31, cerró `binlog.000099` y arrancó
  `binlog.000100` a las 17:35; carga del buffer pool completa a las 17:35:35. No hubo recuperación por
  apagado sucio. (El registro de errores va al journal del sistema, que este usuario no puede leer; la
  evidencia son los archivos de `/var/lib/mysql`.)
- Memoria: `MemTotal` 28,107,344 kB = 26.8 GiB visibles (27 GiB asignados en Proxmox menos lo que
  reserva el kernel). Swap 2 GiB sin usar. CPU: siguen 4 vCPU.
- **CPU robada por el hipervisor: 36–53 %** (`vmstat`, columna `st`, 17:45). La carga llegó a 13 con
  dos terminales. El cuello de botella es la CPU, no la memoria.
- El circuito relanzó solo, a las 17:36 (watchdog → scheduler), las dos vueltas que estaban en curso:
  wt-1 con #2087 y wt-2 con #2136. Sin freno puesto: `circuito_pausado=0` desde el 10-nov; la única
  pausa vigente es la del auto-merge B/C (Irving, 12-nov), ajena a #2019 y no se tocó.

**Integridad (paso 2, solo lectura):**
- Las 777 tablas de `megaisp` y las 703 de `megaisp_test` abren; `CHECK TABLE` OK en roadmap_items,
  settings, jobs, failed_jobs, migrations, users y tablas de permisos. Sin migraciones pendientes.
- main limpio en `8175cf4b6` (solo `PRODUCT.md` sin rastrear, del 12-nov). Ninguna mezcla, rebase o
  cherry-pick a medias en ningún worktree. 14 worktrees de una sesión anterior vivían en `/tmp` y el
  reinicio los borró (sus ramas `integra/*` siguen en git); no se podó nada.
- `megaisp_ensayo` existe pero está vacía: el dry-run de #2102 (wt-3, 17:28) corrió contra base vacía.

**Retoma (paso 3):**
- #2019 ya estaba integrado (`920b42130`, 16:52) y completado; force_delete solo administradores.
  No hay caché de config ni de rutas en el principal: no hacía falta `config:clear`.
- #2082 (enlace directo a caja) integrado a main en `d25b4f52b`: mezcla limpia con `8175cf4b6`;
  en el árbol mezclado `node --test tests/js/*.test.mjs` 49/50 (la única falla pide `.git`, ausente en
  el extracto; en main pasa) y los harness permitidoMapa, permitidoMapa2 y reservaCapas en verde.
  Item con `merge_commit` y fuera del pool; se cierra al validar `caja-empalme.cjs 9770` en el 80.
- Compilación del 80: una sola vez, esperando carga < 6 y > 4 GB libres, con el comando del
  MergeRunner (`CIRCUITO_BUILD_MODE=prod npm-build.sh` + view/route/config clear, permission:cache-reset
  y view:cache).

## 2026-11-26 18:22 — Ventana de compilación del 80 y mezclas (pedido de Irving vía Cowork, 18:15)

- **Compilación del 80:** una sola, con `d25b4f52b` (trae #2096, #2082, #1865 y #2019). Arrancó a las 18:05:10 con
  carga 5.22 y 22 GB libres; terminó a las 18:19:18, rc=0, en 848 s (webpack 13.8 min). `app.js` de 18.5 MB
  publicado a las 18:18:52; la página sirve `app.js?v=1795738732`. Responden 200 /mapa-red,
  /mapa-red?nodo=caja:9770, /supervision/equipos, /cliente y /administracion/rol.
- **Freno de mano** (`circuito:pausar`) de 18:16:31 a 18:21:55: la vuelta en curso de wt-1 (#2140) terminó sin
  tomar otra. Al soltarlo, `circuito:scheduler --dry` planea solo #2141 (MapaRed) en wt-1.
- **#1998** a main en `2b3f45dd8` (solo PHP, 14 archivos): código de `ensayo:anonimizar` y `poblar-bd-ensayo.sh`.
- **#2136** a main en `040962092` y **#2087** en `68ea38065`, después de compilar: mezclas limpias, árbol igual al
  simulado; `node --test tests/js/*.test.mjs` 56/56 y `MapaRedCajaServicioJsTest` 5/5 sobre main. Ambos items
  completados; la respuesta #2139 no bloquea (su opción A ya es #2140 y #2141). **Su JS todavía no está en el 80:**
  entra en la siguiente compilación.
- Sesión compartida de medición del 80 (`sesion-80/prueba_admin.json`) regenerada a las 17:54 para la cuenta de
  prueba, sin tocar contraseñas; vence a las 19:54.

## 2026-11-26 18:47 — Mediciones en el 80 recién compilado (solo lectura, 1366 claro y oscuro salvo donde se dice)

Registros en `/home/meganet/circuito/logs/mediciones-80-20261126-1822/`.

| Medición | Script | Resultado |
|---|---|---|
| Buscador (#2096, «después») | `SOLO_REALES=1 buscador-unico.cjs` | 20/20 |
| Hueco del mapa (#2090) | `hueco-mapa-2090.cjs` | 12/12 |
| Árbol manda (#2048) | `arbol-manda.cjs 9688 4083,4087` | 50 pasan, 3 puntos fallan en cada combinación; cortada a los 600 s |
| Troncales / puertos (#2040) | `numero-puerto.cjs 9688` | 20/20 (no mide «troncal conectada a su organizador») |
| Cable completo (#2041) | `ducto-lienzo.cjs 9688` | 43/55: 6a/6b ya venían de #2044; 7c es nueva |
| Ruta encendida (#2049) | `ruta-encendida.cjs 9688` | 18/18 |
| Caja de empalme (#2082, #2070) | `caja-empalme.cjs 9770 despues` y `prueba` | 4/4 y 4/4 (1366 y 1920); fusionar y Deshacer con escrituras simuladas |

- Cerrados: #2082, #2070 y #2049. Con nota y abiertos: #2040 y #2041.
- Hallazgo registrado como **#2143** (árbol manda y cable 7c; sin línea base del árbol en el 80).
- Tiempo de la compilación para planear ventanas: 848 s (14.1 min) con carga 5 y dos terminales en reposo.

## 2026-11-26 19:13 — Copia a megaisp_ensayo, segunda compilación del 80 y despacho de #2143

- **megaisp_ensayo:** poblada de 18:48 a 18:59 (642 s; 777 tablas, 1349 MB). `--dry-run`: 271,635 filas a borrar y
  1,515,429 valores a sustituir; nada anonimizado. La decisión de aprobar la huella y anonimizar quedó en **#2146**,
  retenido para Irving (`automatizacion_override=manual`, fuera del pool; `despachable()` = no). #1998 completado.
- **Segunda compilación del 80** (pedida por Irving vía Cowork): freno de mano de 18:57:52 a 19:08:44. Arrancó a las 18:59:19
  con `ad2762dce` (trae #2136 y #2087), carga 5.79; terminó a las 19:08:27, rc=0, en 548 s. `app.js?v=1795741688`.
- Separador (#2136) en el 80, `arrastre-separador-2136.cjs`: durante el arrastre 0 renders, 0 maquetados y 0
  `invalidateSize`; al soltar 1 `invalidateSize` y un render por componente; 38 cuadros/s en claro y 26 en oscuro con
  carga ~10.
- **#2143:** antes del freno, wt-1 lo tomó (18:48) y, como `circuito:cabida` dio NO CABE, lo dividió en **#2144** (árbol
  manda) y **#2145** (cable completo). Ambos aprobados por Irving vía Cowork y despachados al soltar el freno:
  #2144 → wt-2, #2145 → wt-3 (19:08:52).
- **#2131** («SOLO HUMANO · root»: quitar a meganet del grupo mysql, chmod 750 y reiniciar) lo aprobó `jarvis-ya-decidido`
  a las 19:08:45 y cayó en wt-1. Su vuelta solo verificó en solo lectura (sudo pide contraseña); cortarla no fue posible
  desde esta sesión. Retenido para Irving (manual, fuera del pool).

## 2026-11-26 19:29 — #2147 «Copiar enlace» de la caja: aprobado y primero en la cola

- Irving lo aprueba vía Cowork y lo quiere ya. Aprobado con la delegación (`aprobado_irving`, prioridad alta, urgente) y
  despachable: queda en la cabeza del pool (`[2147, 912, 930, 931]`). Las tres terminales están en mapa de red
  (wt-1 #2140, wt-2 #2144, wt-3 #2145); lo toma la primera que se libere.
- Nota a la terminal: la ficha lateral ya trae «Copiar enlace» (`ElementSidePanel.vue`, `enlaceNodo`, ~línea 440 y 709)
  con `?nodo={classification}:{id}`; comprobar si sale para cajas y si coincide con `caja:N` antes de duplicar. El
  portapapeles en HTTP plano ya lo cubre `bootstrap.js` (#16).

## 2026-11-26 19:37 — #2147 despachado, #2144 re-encolado, #2145 integrado, #2146 huella nueva, #2148 y retenciones

- **#2147** (Copiar enlace): lo tomó wt-2 a las 19:29:23.
- **#2144** (árbol manda): la vuelta de wt-2 se cortó a los 1200 s sin commit, pero dejó causa provisional y el paquete
  anterior en `/home/meganet/circuito/paquete-anterior-8baa52483/js/app.js`. Re-encolado (urgente, `vueltas_vacias=0`);
  lo tomó wt-3 a las 19:32.
- **#2145** (cable completo): 6a/6b/7c eran del guion, no regresión. Integrado en `aa34cd615` (solo `ducto-lienzo.cjs` y
  bitácora; no hace falta compilar). Decisiones de pantalla en #2149.
- **#2146:** `modem_sn` en la lista (`b74210b36`), huella `42263454f0b00e37`, dry-run 271,635 / 1,521,018. Sin anonimizar.
- **#2148:** queda en la fila. Paso 3 cambiado a «solo propuesta, sin código», con la evidencia reunida.
- **Retenciones:** `excluir_pool_automatico` y `bloqueado_por_bucle` no aguantan: `jarvis-ya-decidido` los borra al
  aprobar (lo hizo con #2131 a las 18:52, 19:08 y 19:14). #2131 y #2146 quedaron con `origen_bloqueo='humano'` (#2131
  también `solo_humano=1`): `evaluarYaDecidido` ya no los aprueba y `despachable()` = no.
- **Corrección a la sección de mediciones de las 18:4x:** `ducto-lienzo.cjs` en su versión anterior NO era solo lectura.
  En 1366 claro y oscuro creó y borró una entrada temporal en el site 9688 de dev (pasos 5b/5c). El guion verificó que el
  site quedó igual (entradas, conexiones e historial). La versión de #2145 ya no escribe salvo con `ENTRADA_TEMPORAL=1`.

## 2026-11-26 19:56 — #2150 (caja de empalme con banderas) aprobado y etapa 1 en cola

- Irving aprobó en el chat #2150 (vía Cowork; la vía externa no puede fijar `aprobado_irving`). Leído completo, con la
  adenda de las 19:55: entradas sin número fijo, capacidad que solo avisa, lado y orden con migración aditiva,
  número de entrada estable y banderas hacia el centro.
- Para que vaya en etapas y no se descomponga en cascada: #2150 queda como especificación madre (`aprobado_irving`,
  fuera del pool) y se creó **#2151 = etapa 1** (cables como tarjeta y banderas cable → buffers → hilos). Alcance cerrado,
  convive con la vista «Fusiones» validada (no la quita), sin migraciones, «NO descompongas», compuerta de rendimiento
  y medición en la caja 9770. Aprobado, urgente y primero en la cola; las tres terminales estaban en mapa
  (#2140, #2144, #2147).
- Etapas siguientes (se crean al cerrar la anterior): 2 fusiones por arrastre con calidad en dB, 3 splitter,
  4 hormigas y persistencia, y la de lado y orden de entradas con migración. **Ojo:** al cerrarse la última hija, el
  circuito completa solo al padre (`paraguas_cerrado`); crear la etapa siguiente antes de cerrar la anterior.
- #2001 no se toca ni se mezcla.

## 2026-11-26 20:03 — #2151 en terminal y #2152 (clientes de rutas encendidas) aprobado

- **#2151** (etapa 1 de #2150) lo tomó wt-1 a las 20:02:16. #2150 sigue fuera del pool.
- **#2152** aprobado por Irving en el chat (vía Cowork): urgente y primero en la cola; las tres terminales están en mapa
  (wt-1 #2151, wt-2 #2147, wt-3 #2144). Nota a la terminal: el panel «Rutas encendidas» solo recibe conteos por caja
  (`RutaEncendidaService`, ~línea 410-435: n = max(clientes por puerto, enlaces activos + nomenclatura)). Para filtrar la
  capa Clientes, ese mismo cálculo debe devolver los ids de cliente de los mismos orígenes. Cambio chico de backend y
  frontend; compuerta de rendimiento obligatoria.

## 2026-11-26 20:06 — #2152 en terminal; #2144 y #2140 integrados; sesión del 80 renovada

- **#2152** lo tomó wt-3 a las 20:05:17. En curso: wt-1 #2151, wt-2 #2147, wt-3 #2152.
- **Sesión compartida del 80** renovada a las 20:06 (vencía a las 19:54; #2144 no pudo medir 1920 por eso). Vence a las 22:06.
- **#2144** integrado en `76f3d0fe5`: solo `arbol-manda.cjs` y bitácora. Las 3 fallas eran del guion, también con el
  paquete anterior; 8 combinaciones en 464 s. Falta 1920 de los puntos nuevos: #2153.
- **#2140** integrado en `470860715`: tema oscuro de la caja de servicio (`CajaServicio.vue`, `DialogoAsignar.vue`,
  `PopoverFusionar.vue`). **Su JS aún no está en el 80.**
- `node --test tests/js/*.test.mjs` sobre main: 56/56.

## 2026-11-26 20:33 — #2154 y #2156 aprobados (Irving vía Cowork); #2155 retenido

- **#2152** sigue en progreso en wt-3 (segunda vuelta desde las 20:31).
- **#2154** (bandera de cable en tres columnas): aprobado, prioridad alta, en la cola. Nota de coordinación: #2151
  (etapa 1 de #2150, en wt-1, rama `circuito/item-2151-caja-de-empalme-etapa-1-de-2150-cabl`) hace las banderas de
  la caja; #2154 hace el componente compartido para el site sin tocar `JunctionBoxConfiguration.vue` ni
  `CharolaFusiones.vue`; la caja lo adopta en una etapa posterior. Nota también en #2150 y #2151.
- **#2156** (mover equipos entre racks): aprobado como especificación madre (fuera del pool). **#2157 = etapa 1**:
  diagnóstico y migración solo aditiva (unidad de inicio, unidades y tabla de unidades libres; relleno con el orden
  actual, sin cambio visible). migrate/rollback solo en megaisp_test; la guardia aplica la migración al mezclar.
  Cabeza de la cola: `[2154, 2157, …]`.
- **#2155** (respuesta de #2148 con la corrección del atajo): freno humano (`origen_bloqueo=humano`) para que el propio
  `jarvis-ya-decidido` no la suelte; `despachable()` = no. Diagnóstico de #2148: `circuito:destrabar-bandeja` carga
  el item sin `automatizacion_override` ni `solo_humano`, «manual» se lee como «hereda»; el atajo no mira
  `solo_humano` ni el rótulo y borra `excluir_pool_automatico`. Alcance: 32 items y 93 aprobaciones del atajo.

## 2026-11-26 20:52 — #2158 aprobado; medición de la lentitud de «Configurar site» (sin cambiar nada)

- **#2158** aprobado por Irving vía Cowork, prioridad alta, primero en la cola (después de #2154, que ya corre en wt-1).
  Terminales: wt-1 #2154, wt-2 #2157, wt-3 #2152.
- **Máquina (20:48):** carga 9.96/8.55/8.76 en 4 vCPU; `vmstat`: robo de CPU 32–56 %, CPU libre 1–9 %. Lo que más
  consume: webpack de una terminal (75 %), Chromium de medición (~93 %), mysqld (46 %), sesiones de Claude.
- **Site 9688** (3 racks, 17 equipos, 1,390 puertos). Servidor (curl, 3 veces cada uno): `configuration` 3.5 MB en 0.99–1.77 s;
  `?ligero=1` 2.6 MB en 0.83–4.29 s; `?ligero=1&estructura=1` 220 KB en 1.17–2.40 s. Con gzip el ligero viaja en 85 KB
  (la red no es el problema).
- **Navegador** (sonda de solo lectura `/home/meganet/circuito/logs/mediciones-80-20261126-1822/sonda-site.cjs`, 1366, en esta misma máquina cargada): de clic en
  «Dispositivos y conexiones» a estable 13.3 s (12.3 s hasta ver equipos). CPU en tareas 10.7 s: estilos 2.7 s
  (48 recálculos), maquetado 0.3 s, script 0.2 s; 10 tareas largas que suman 10.0 s, la mayor de 7.7 s.
  DOM: 8,630 elementos (4,475 en el diálogo), ~2,500 de puertos, 962 botones, 9,222 listeners JS, 165 MB de heap.
  Peticiones: `configuration/9688` (estructura, 214 KB) 11.9 s dentro del navegador; `ducto-lineas` se pide **dos veces**
  (1.6 s y 9.6 s). Al abrir el mapa, `/projects` baja 7.3 MB (11.2 s).
- Lectura: son las dos cosas. El servidor está saturado por las terminales y el hipervisor, y las respuestas varían
  de 1 a 4 s. Pero la pantalla en sí es pesada (miles de elementos, un botón por puerto, 48 recálculos de estilo y una
  tarea de 7.7 s), y eso se sentirá aun con la máquina libre. No se cambió nada.

## 2026-11-26 21:02 — Freno de mano mientras Irving revisa; #2161 y #2162 aprobados; cuatro items de rendimiento sin aprobar

- **Freno de mano** (`circuito:pausar`) puesto a las **20:59:28** a pedido de Irving vía Cowork: mientras revisa pantallas no
  arrancan vueltas nuevas. Las que ya corrían (wt-1 #2154 y wt-3 #2158, tomadas a las 20:59:18–19) terminan su item;
  su trabajo queda en sus ramas. Se suelta cuando Irving avise.
- **#2161** (conexiones por vista y aviso en Frente) aprobado por Irving, prioridad alta, en la cola después de #2158.
- **#2162** (bandeja de llegada y pérdida de fusión) aprobado como especificación madre (fuera del pool).
  **#2164 = etapa 1** (diagnóstico, bandeja en Atrás y colocación hilo por hilo, sin migraciones), aprobada, después de #2161.
  Cola al soltar el freno: `[2161, 2164, …]`.
- **Rendimiento de «Dispositivos y conexiones»**, registrados a pedido de Irving SIN aprobar (nivel B, freno humano, manual,
  fuera del pool; `despachable()` = no y `evaluarYaDecidido` = no). Cada uno trae la medición de referencia y la sonda:
  - **#2165**: puertos con un solo manejador de eventos.
  - **#2166**: bajar los recálculos de estilo.
  - **#2167**: quitar la petición duplicada de `/ducto-lineas`.
  - **#2168**: cargar el árbol del mapa por ramas.
- 16 vCPU sobre 4 núcleos físicos (prod comparte host): decisión de Irving aparte.

## 2026-11-26 21:06 — Noche: freno quitado, orden de Irving, #2151 y #2147 integrados, etapa 2 de #2150

- Freno de mano **quitado a las 21:03:01** (Irving: correr las tres terminales sin pausa). Las vueltas de las 20:59 de
  #2154 y #2158 se toparon con el freno antes de trabajar y soltaron el slot sin perder nada; se re-despacharon.
- Orden de la noche (urgente + posición): #2154 (1), #2169 etapa 2 de #2150 (2), #2158 (3), #2161 (4), #2164 (5), #2152 (9).
  En curso a las 21:04: wt-1 #2152, wt-2 #2154, wt-3 #2158.
- **#2151** integrado en `e419a225d` y **#2147** en `8cab13e03` (mezclas limpias; node --test 59/59;
  MapaRedBanderasCajaJsTest 3/3; MapaRedPermitidoMapaJsTest 9/9). Antes de cerrar #2151 se creó **#2169** (etapa 2 de #2150:
  fusionar en «Banderas»), para que #2150 no se complete solo.
- **#2157** se detuvo por su regla de paro: el relleno cambiaría lo visible. Decisión en **#2159** (recomendado A: solo la tabla
  de unidades libres, sin relleno), preguntada a Cowork.
- Reporte para Irving: `docs/bitacora/2026-11-26-noche-reporte-para-irving.md`.

## 2026-11-26 21:28 — #2152 integrado; respuestas a la bandeja de Irving

- **#2152** integrado en `fd2cd24f7` (backend `RutaEncendidaService` y frontend). Sobre main: node --test 60/60,
  MapaRedClientesDeRutasJsTest 1/1, RutaEncendidaTest 15/15; RendimientoApiTest 7/7 en la rama. Capturas copiadas a
  `/home/meganet/circuito/capturas-2152/`. Pregunta **#2170** retenida para Irving (freno humano).
- **#2159, #2160 y #2163** estaban en `en_progreso` sin terminal y ocupaban lugares del módulo MapaRed
  (`CIRCUITO_PARALELO_MISMO_MODULO=3`). Pasan a `requiere_irving` con freno humano y fuera del pool.

## 2026-11-26 21:58 — #2154 integrado y tercera compilación del 80

- **#2154** integrado en `9dc53a0a1` (`BanderaCable.vue` compartido; node --test 60/60, MapaRedCascadaEntradasJsTest 13/13).
  Nota en #2169 para que la caja lo adopte.
- **Compilación del 80:** la espera halló ventana a las 21:34:57 (carga 5.54, 20 GB libres); rc=0 a las 21:54:17 en 1160 s
  (webpack 8.7 min; el resto esperó el turno de compilación que tenía una terminal). Main `347dd2620`: entran #2140, #2151,
  #2147, #2141, #2152 y #2154. `app.js?v=1795751633`; las pantallas responden 200.
- `caja-empalme-banderas.cjs 9770` contra el 80: 0 fallas en 1366 y 1920, claro y oscuro; sin errores ni escrituras.
  Nodos: «Fusiones» 1,611; banderas cerradas 218; cable abierto 562; buffer abierto 716.

## 2026-11-26 22:11 — #2158 integrado; doble despacho de #2169 registrado

- **#2158** integrado en `0fe319284` (node --test 60/60, MapaRedHilosPuertoJsTest 1/1, MapaRedCascadaEntradasJsTest 13/13,
  ConexionCableCompletoTest 6/6; RendimientoApiTest 7/7 en la rama; vista trasera 745 → 692 ms). 1920 pendiente (#2171, lo mide
  la guardia tras compilar; retenido).
- **Falla del circuito:** #2169 pausado por colisión a las 22:00:06 y reanudado a las 22:07:03 volvió a la cola con la vuelta de
  wt-1 (desde las 21:57:32) aún viva; wt-2 lo reclamó a las 22:07:53 y quedó en main sin rama. No se cortó nada (sin permiso
  para cortar vueltas); al mezclar se toma la rama con trabajo. Registrado como **#2172** para Irving (retenido).

## 2026-11-26 22:13 — Sesión del 80 vencida otra vez; #2169 re-encolado; #2149 retenido; compilación en curso

- La sesión compartida del 80 venció a las 22:06: #2169 no pudo medir en navegador y escaló a Irving por la frontera
  «credenciales». Renovada a las 22:12 (vence 00:12) y **renovación automática cada 100 min** durante la noche (6 veces).
- **#2169** (etapa 2 de la caja): código, build de la rama y pruebas en verde (BanderasCaja 4/4, FusionesCaja 4/4, Cascada 13/13,
  Permitido 9/9, RendimientoApiTest 7/7). Consulta respondida: recompilar la rama, medir los cuatro combos y dejarla lista.
  Re-encolado (urgente, posición 2).
- **#2149** ([RESPUESTA] decisiones de pantalla para Irving) se despachó en wt-3 y pausaba a #2161 por colisión: freno humano
  (la vuelta en curso termina y su rama se conserva; no se retoma ni se mezcla sin el OK de Irving).
- Compilación del 80 en curso desde las 22:11:53 (carga 3.70) con `a0df908d6` (trae #2158).

## 2026-11-26 22:27 — Cuarta compilación, #2161 y #2173 integrados, #2158 medido a 1920

- **Compilación del 80** (con #2158): 22:11:53 → 22:22:36, rc=0, 643 s. `app.js?v=1795753336`.
- **#2173:** `MapaRedRejillasVisiblesJsTest` estaba en rojo en main desde #2067 (25-nov 21:01; buscaba `espejo.value`,
  renombrado a `rejillasEnVista`). El comportamiento no cambió; prueba actualizada en rama `fix/2173-prueba-rejillas-visibles`
  e integrada en `c81e0595e` (2/2; Enrutador 5/5, DibujoRejilla 3/3, RutaRejilla 9/9). Lección: al integrar lo de mapa
  correr también las pruebas Unit de rejillas, no solo las del item.
- **#2161** integrado en `bdd487e14` (node --test 60/60, VistaConexiones 2/2, RejillasVisibles 2/2, Cascada 13/13, HilosPuerto 1/1).
  Doble despacho repetido (wt-1 y wt-2 a las 22:14): anotado en #2172.
- **#2158 a 1920** en el 80 (`hilos-puerto.cjs 9688 10557 217`, BUNDLE = paquete publicado): puntos 1–5 pasan en claro y
  oscuro; 6–8 sin medir (el guion no encuentra «Frente» a 1920). Anotado en #2171 para revisión a ojo.

## 2026-11-26 22:37 — #2169 integrado (validación en el 80 pendiente) y etapa 3 de #2150

- Antes de cerrar la etapa 2 se creó **#2174** (etapa 3 de #2150: splitter en «Banderas»), urgente, posición 2.
- **#2169** integrado en `e59a3c604`: fusionar en «Banderas» con tres modos, rombo con calidad en dB (umbrales en
  `config/mapared.php → calidad_empalme_db`, por defecto 0.10 y 0.30), vista previa y Deshacer. Reorganiza
  `CharolaFusiones.vue` (extrae `AccionesFusion.vue`). Sobre main: 40 Unit MapaRed y node 60/60 en verde.
  **Se cierra al validar en el 80** «Fusiones» (`caja-empalme.cjs 9770 despues/prueba`) y «Banderas»; si «Fusiones» falla,
  se revierte la mezcla.
- Compilación: la de las 22:31 (con #2161) sigue; la de #2169 queda en fila detrás.

## 2026-11-26 23:02 — #2164 integrado (validación en el 80 pendiente); etapa 2 de #2162; espera de compilación corregida

- La espera de compilación de las 22:36 usaba `pgrep -f 'npm run prod'`, que coincidía con su propia línea de comando: nunca
  habría arrancado. Detenida y reemplazada por un guion sin `pgrep` (el turno lo da el `flock` del MergeRunner).
- Quinta compilación (con #2161): 22:31:05 → 22:42:43, rc=0. `vista-conexiones.cjs 9688 10557` en el 80: 8/8 en 1366 claro y oscuro.
- Sexta compilación (con #2169) en curso desde las 22:52:44.
- Antes de cerrar la etapa 1 de #2162 se creó **#2175** (etapa 2: colocar un buffer en una fila), urgente, posición 5.
- **#2164** integrado en `3af419a8a` (bandeja de llegada en Atrás y colocación hilo por hilo): prueba JS 5/5 y
  RendimientoApiTest 7/7 en la rama; sobre main, 41 Unit MapaRed y node 60/60 en verde. Se cierra al validar en el 80.

## 2026-11-26 23:26 — Sexta compilación y cierre de #2169

- Sexta compilación (con #2169): 22:52:44 → 23:11:30, rc=0, 1126 s.
- En el 80: «Fusiones» sin regresión (`caja-empalme.cjs 9770 despues` 4/4, igual a la base; `prueba` 4/4) y «Banderas» 0 fallas
  en los cuatro combos. **#2169 completado.** #2150 sigue con la hija viva #2174 (splitter).

## 2026-11-26 23:43 — Séptima compilación; #2164 cerrado; #2174 devuelto; etapa 4 de #2150

- Séptima compilación (con #2164): 23:04:51 → 23:37:16, rc=0, 1945 s (carga alta). `bandeja-llegada.cjs 9688 10531 180` en el 80:
  puntos 1–7 en los cuatro combos, sin errores. **#2164 completado**; #2162 sigue con la hija viva #2175.
- Antes de revisar #2174 se creó **#2176** (etapa 4 de #2150: hormigas y recordar banderas), retenido hasta que #2174 entre.
- **#2174 (splitter) NO se mezcla todavía:** con el paquete de su rama (dev, 22:52), `caja-empalme.cjs 9770 prueba` falla con
  errores de Vue («reading 'css'», «setting '__vnode'»); en main pasa 4/4. Causa probable: `BufferRoute.vue:39`
  `colors[fiber.number - 1].css` sin `% 12` (el modo prueba usa buffers de 24 hilos). Devuelto a la cola con esa instrucción.

## 2026-11-27 23:57 — #2174 y #2176 integrados (validación en el 80 pendiente); etapa 5 de #2150

- **#2174** (splitter): su terminal corrigió el índice de color (`382f185be`, `% 12` en `BufferRoute.vue` y `RouteComponent.vue`) y validó
  con su paquete: modo prueba 4/4 sin errores, después 4/4 igual, banderas 0 fallas. Integrado en `374de37a5`.
- **#2176** (hormigas solo con OLT y banderas recordadas) se despachó antes de retenerlo y se apiló sobre #2174. Integrado en
  `b79e6641c`. Agrega la ruta de solo lectura `GET /mapa-red/api/rutas-encendidas/caja/{id}/pasos` (mismo grupo
  `auth` + `check_route_permission` que sus hermanas; `route:clear` hecho).
- Sobre main: 41 Unit MapaRed, node 60/60 y RutaEncendidaTest 16/16 en verde. Se cierran al validar en el 80.
- Antes de cerrar la última hija se creó **#2177** (etapa 5 de #2150: lado y orden de entradas, con migración aditiva;
  migrate/rollback solo en megaisp_test, la guardia la aplica al mezclar).
- Doble despacho otra vez (23:39–23:42, #2174): colision-check pausa/reanuda cada minuto; anotado en #2172.

## 2026-11-27 00:11 — #2175 integrado; etapa 3 de #2162; octava compilación

- Antes de cerrar la etapa 2 de #2162 se creó **#2178** (etapa 3: pérdida de fusión por hilo, suma del cable y total de la ruta;
  migración aditiva solo en megaisp_test si hace falta).
- **#2175** (buffer por fila; la fila completa se exige también en el servidor, en la misma ruta y candado) integrado en
  `0b3c0663c`: sweep Unit MapaRed y node en verde, ConexionTraseraEntradaTest 14/14, ConexionCableCompletoTest 6/6. Se cierra al
  validar en el 80.
- Octava compilación (con #2174 y #2176): 23:57:50 → 00:10:23, rc=0, 753 s. Validación de la caja 9770 en el 80 en curso;
  compilación con #2175 en fila.

## 2026-11-27 01:11 — #2177 integrado y migrado en dev; atrasados aprobados de menor a mayor riesgo

- **#2177** integrado en `77dfb1d03`. La prueba `PermisosEscrituraTest` contaba 112 rutas de escritura con candado y #2177 sumó la
  número 113 (`PUT /mapa-red/api/layers/{id}/entradas-colocacion`, con `mapa_red.escribe:contenido-site`). Conteo actualizado en la rama
  `fix/2177-conteo-rutas-escritura` → `6ddc0bd53` (5/5). CajaEntradasColocacionTest 7/7.
- **Migración en dev** `2026_11_27_000000_add_colocacion_a_entradas_de_caja` aplicada a las 00:59, después de respaldar
  `mapared_layers` y `mapared_layers_routes` en `/home/meganet/circuito/respaldos/megaisp-antes-2177-20261127-0059.sql.gz` (gzip -t OK).
  Tres columnas nulas; ningún dato cambió (2,319 entradas con lado y orden vacíos).
- **#2175** validado en el 80 (56/56) y cerrado.
- **Atrasados aprobados (orden de Irving, de menor a mayor riesgo; no hay nivel A):**
  - Mezclados: #2130 (`415119c17`) y #2106 (`a05311b48`), solo docs y guiones; #2073 con #2069 (`8a4939d96`; RendimientoClientesTest 3/3,
    RutasAuxiliaresPermisoTest 3/3, LecturaNotificacionesTest 5/5; ficha en el 80: 0.36–0.55 s); #1202 (`11a1c96c6`, 3 líneas).
  - Devueltos a la cola por chocar con main: #1857 y #1933.
  - Documentados sin mezclar (seguridad, permisos, visto bueno visual o nivel C): #1085, #1156, #1157, #876, #1913, #1918, #1801,
    #1295, #1944, #965, #1837, #2127.
  - Pruebas en rojo que ya venían: ChoqueAgendaOrdenesTest (403 al reprogramar/editar) y MiDiaTareasGeneralesTest (corre contra
    megaisp_fresh_test).

## 2026-11-27 01:38 — #2178 integrado y migrado; cierres de #2177, #2150 y #2162

- **#2178** integrado en `707fee08a`. Migración `2026_11_27_100000_add_perdida_fusion_db_to_mapared_asignaciones_hilo` aplicada en dev a las
  01:12 tras respaldar `mapared_asignaciones_hilo` (`/home/meganet/circuito/respaldos/megaisp-antes-2178-20261127-0112.sql.gz`).
  PermisosEscrituraTest pasa a 114 (`24410c528`, rama `fix/2178-conteo-rutas-escritura`). Sobre main: PotenciaEntradaCajaTest 10/10,
  ConexionTraseraEntradaTest 15/15, ConexionCableCompletoTest 6/6, 41 Unit MapaRed y node 60/60.
- Compilaciones: décima 01:02→01:12 (#2177); undécima 01:16→01:24 (#2073, #1202 y #2178). El 80 tiene todo lo de pantalla de main.
- En el 80: #2177 colocación 0 fallas y «Fusiones» igual; #2178 `bandeja-llegada.cjs` 63/64 (el borde del puerto tarda en cambiar
  de color → **#2179**, retenido para Irving).
- **Cierres:** #2177 (primero lo rechazó `jarvis:verificarCierre` por falta de `merge_commit`; corregido), **#2150** y **#2162**
  (madres; `cierre_sin_codigo_motivo` con sus etapas).
- Lección: al cerrar, anotar siempre `merge_commit` y verificar con `fresh()` que el estado quedó en completado.

## 2026-11-27 01:42 — #1857 y #1933 integrados tras resolver sus conflictos

- **#1857** (estilos scoped en 7 formularios de mapared/devices) en `f31941b5a`: 41 Unit MapaRed y node 60/60; sin revisión en navegador.
- **#1933** (enlace de la ficha del cliente a la caja de su nomenclatura) en `392b5032a`: registra la ruta de lectura
  `/cliente/nomenclatura-cajas/de-cliente/{id}` bajo `client_view_client` (permiso existente). NomenclaturaEnlaceFichaClienteTest 4/4,
  RutasClientesPermisoTest 5/5, RutasCore2019PermisosTest 5/5. `route:clear` hecho.
- Compilación del 80 con ambos en curso.

## 2026-11-27 02:03 — Auto-merge de B y C encendido en dev (pedido de Irving vía Cowork, ~02:00)

- **Antes de reanudar**, freno humano (`origen_bloqueo=humano`, fuera del pool) a los items reservados para Irving: #876, #965, #1085,
  #1156, #1157, #1295, #1801, #1837, #1913, #1918, #1944, #2127 y #2001 (no se mezcla).
- `circuito:automerge-bc reanudar` a las **02:03:35**: «Auto-merge de items B y C: activo».
- Comprobado con `JarvisService::elegibleAutoMerge` sobre todo lo que espera mezcla: ninguno elegible (C por nivel; #1295 por freno
  humano; #1801, #1918 y #1944 por preguntas `requiere_irving`).
- Ojo: con el auto-merge activo, el MergeRunner mezcla los B terminados (con su regresión) y lanza él mismo la compilación del 80 al
  terminar de drenar la cola, sin esperar ventana de carga.
- #2177 y #2178 confirmados: `merge_commit` 77dfb1d03 y 707fee08a en main; migraciones aplicadas (lotes 658 y 659); compilados en el
  80 desde la 01:49 (`4c9d771c5`).

## 2026-11-27 02:11 — Aprobaciones de Irving de las 02:08 (vía Cowork)

- **Rendimiento del mapa, uno por vuelta y en orden:** #2165 (suelto) → #2166 → #2167 → #2168 → #2179 (agendados; la guardia los
  suelta al cerrar el anterior). Sin freno humano, `aprobado_irving`. Compuerta RendimientoApiTest y sonda antes y después.
- **Respuestas decididas con código:** #2160 (opción A) y #2163 (A1 y B1), aprobadas y en cola.
- **Cerradas sin código:** #2170 (opción A; la captura de ubicaciones queda como trabajo de datos en **#2180**, retenido),
  #2171 (#2158 ya en main; a 1920 pasan 1–5), #2159 (opción A).
- **Racks (#2156):** #2157 mezclado como documentación (`36b29e423`) y cerrado. Nuevos: **#2181** migración aditiva de la tabla de
  unidades libres (sin relleno; unidad 1 arriba; migrate/rollback solo en megaisp_test), **#2182** etapa 2 mover y reordenar,
  **#2183** etapa 4 unidades libres (agendado hasta que #2181 esté en main). Hallazgo «Información muestra 0 U»: **#2184** (B, sin aprobar).
- **No se tocan:** #2001, #2146, #2000, #2098, #2153, #2155, #2131, nivel C, seguridad, dinero, llaves.
- Mis mezclas manuales toman `/home/meganet/circuito/merge.lock` (el del MergeRunner), que ahora mezcla los B por su cuenta.

## 2026-11-27 02:23 — Liberaciones de Irving de las 02:17–02:20 (vía Cowork); se quedan 3 terminales

- **Carril «Dispositivos y conexiones» del site (una rama a la vez por área):** #2165 (en curso) → #2149 (decisiones 1A, 2 sin ocultar,
  3A; reanuda desde su bitácora) → #2182 → #2184 (tras #2181) → #2166 → #2167 → #2168 → #2179 → #2183. Agendados; la guardia los suelta.
- **Libres, en otras áreas:** #2181 (migración de unidades libres), **#2186** nuevo (listado por ruta de clientes sin ubicación, con
  permiso propio a super-administrator y DESARROLLADOR; primer paso de #2180), #2146 (OK final al anonimizado, solo megaisp_ensayo),
  #2155 (corrección del atajo jarvis-ya-decidido; no suelta items con freno humano ni solo_humano, con prueba), #911 (UNI-T N2 al pool).
- **#2153:** opción A; la guardia corre `arbol-manda.cjs` a 1920 claro y oscuro (en curso).
- **Siguen sin tocar:** #2185 (se suelta al cerrar #2146), #2000, #2098, #2131, #1200, #2001, nivel C, seguridad, dinero y llaves.
- Terminales: se quedan en 3 (Irving).

## 2026-11-27 02:35 — Revisión final de las 13 mediciones contra el 80 (01:50–02:35)

| Medición | Resultado |
|---|---|
| buscador-unico (1366) | 20/20 |
| hueco-mapa-2090 (1366) | 12/12 |
| caja-empalme 9770 despues / prueba | sin fallas ni errores (4 combos) |
| caja-empalme-banderas 9770 | 0 fallas |
| caja-empalme-colocacion 9770 | 0 fallas, 9 escrituras simuladas |
| numero-puerto 9688 (1366) | 20/20 |
| ruta-encendida 9688 (1366) | 18/18 |
| vista-conexiones 9688 10557 | 18/18 |
| hilos-puerto 9688 10557 217 (1366) | 10/12 → guion corregido: 20/20 |
| bandeja-llegada 9688 10531 180 | 77/80 (borde del puerto tarda: #2179, en el carril) |
| arrastre-separador-2136 | sin fallas |
| ducto-lienzo 9688 (1366) | 33/33 |

- `hilos-puerto.cjs` quedó viejo con #2161: cambiaba a Frente antes de pulsar «Ver dónde» y el panel ya no se ofrece en Frente para cables
  de entrada. Corregido en la rama `fix/hilos-puerto-tras-2161` → `ec19e6f23`: 20/20 a 1366 (incluye los puntos 6–8 de #2158, nunca
  medidos antes). 1920 en curso.
- **#2153** ratificado: `arbol-manda.cjs` a 1920 claro y oscuro 59/59 (CASO DOS pasa). Cerrado.
- Sin regresiones atribuibles a las mezclas de la noche.

## 2026-11-27 02:43 — #2160 integrado; el auto-merge sigue en «fase 1» (solo nivel A)

- `elegibleAutoMerge` responde «Fase 1 de la mezcla automática: solo nivel A (B queda manual hasta la fase 2)»: aun con la pausa B/C
  quitada, los B los mezcla la guardia (bajo `merge.lock`).
- **#2160** en `841a038a3` (solo CSS; 32/32 en navegador y RendimientoApiTest 7/7 en la rama; sweep en verde sobre main). Cerrado.
- `hilos-puerto.cjs` corregido: 20/20 a 1920 también; #2158 y #2171 validados por completo.

## 2026-11-27 02:58 — #2165 integrado; turno de #2149 en el carril del site

- **#2165** en `914ce0e38` (puertos con escuchas delegadas; sonda 9688/1366: estable 12.4→4.9 s, botones 962→172, listeners
  10,708→3,795, tarea larga 9.1→3.0 s, recálculo 6.0→1.0 s; RendimientoApiTest 7/7). Sweep sobre main: 41 Unit MapaRed, node 64/64.
- Carril del site: soltado **#2149** (agendado → libre).

## 2026-11-27 03:17 — #2163 y #2181 integrados; migración de #2181 esperando el candado de esquema

- **#2163** en `2f71526d5` (CSS de «Fusiones», A1; B1 sin código). Cerrado. Hallazgo nuevo **#2187** (rótulos blancos en oscuro), para Irving.
- **#2181** en `b5aaa9482` (tabla aditiva `mapared_rack_unidades_libres`, modelo y validación; RackUnidadesLibresTest 4/4 sobre main).
- La migración en dev esperó el **candado de esquema (#915)**, que es global entre worktrees y lo tenían las corridas de phpunit de
  las terminales; mi `timeout 300` la cortó sin aplicarla. Relanzada sin tope: aplica en cuanto toma el candado. #2181 se cierra después.

## 2026-11-27 03:18 — #2181 migrado y cerrado; #2146 anonimizado e integrado; #2185 suelto

- Migración de #2181 aplicada en dev a las 03:16:57 (esperó el candado de esquema); #2181 cerrado.
- **#2146** en `226a9a853` (huella aprobada en `config/ensayo.php`). megaisp_ensayo anonimizada 03:04–03:11; dry-run previo idéntico;
  después 0 filas a borrar y 1,517,229 valores en formato falso. Pruebas Ensayo 15/15. Queda como madre de **#2188** (datos reales fuera de
  la lista: `import_export_logs.ai_analysis`, `olt_onus.wifi_ports`, `api_integrations.name`, `document_templates.html`), retenido para Irving.
- **#2185** suelto (orden de Irving): pasos 1, 2, 3 y 5; las capturas con la app contra megaisp_ensayo esperan #2188.

## 2026-11-27 03:19 — #2149 integrado; turno de #2182

- **#2149** en `563689f41` (solo `ducto-lienzo.cjs` y bitácora). La terminal dio 1A por cumplida con la regla de #2161 (aviso «Los cables de
  entrada se conectan por Atrás» con «Ir a Atrás») y retiró el aviso dentro del panel, que ya no podía verse: desviación reversible
  anotada para Irving. 1366 claro 33/33; la guardia corre 1366 oscuro y 1920 claro y oscuro.
- Carril del site: soltado **#2182** (mover equipos entre racks).
- Matriz de #2149 completada por la guardia contra el 80: 1366 oscuro 34/34, 1920 claro 33/33, 1920 oscuro 34/34; 0 fallas (5b omitido: entrada temporal apagada).

## 2026-11-27 03:30 — #911 integrado (queda como madre); #2189 retenido; compilación 03:26

- **#911** en `2806ca4ef` (entradas con `config_flag` en el bloque dinámico del menú; icono Feather person→user). SidebarDedupeIntegrityTest 1/1.
  Queda abierto como madre de #1913 (C, permisos) y #2189 (B, permisos y decisión de diseño), ambos para Irving.
- **#2189** (asignar `portal.colaborador` a 4 cuentas activas; pestañas que N1 no lista): freno humano.
- IconosFontAwesomeExistenTest, ajeno a #911: icono «rule» inexistente en Auditoria/admin_cards y permiso denegado al recorrer
  `storage/app/talento/media/t_1696` (entorno). Pendiente documentado.
- Compilación del 80 (con #2165, #2163 y #2181): 03:12:22 → 03:26:17, rc=0.

## 2026-11-27 03:32 — #2155 integrado y cerrado

- **#2155** en `4f8a67d05`: predicado único `RoadmapItem::retenidoPorPersona()` (solo_humano, manual, sesión supervisada, freno humano,
  rótulo en el título) en «ya decidido», carril mecánico, política de la Torre y auto-merge; el destrabe carga items completos (ids con
  ORDER BY y luego `whereIn` sin orden, para no llenar el sort buffer); «manual» frena también el reclamo.
- Sobre main: AtajosRespetanRetencionHumanaTest 24 + 1 omitida a propósito, VueltasVaciasTest 9/9, BloqueoBucleVigenteTest 5/5,
  EvaluarYaDecididoEscalarTest 6/6; `circuito:scheduler --dry` sin errores.
- Efecto: #1203, #1204 y #1205 (aprobados en «manual») dejan de ser despachables. Anotado para Irving; no se cambió su automatización.

## 2026-11-27 03:39 — #2185 integrado y cerrado; #2193 retenido

- **#2185** en `370c58d5e` (bitácora y `docs/nomenclatura-checklist-publicacion.md`; sin código). Ensayo sobre megaisp_ensayo anonimizada:
  6 migraciones sin fallos, reclasificación 1,754 (en seco, aplicar, revertir, aplicar), liga 10,896 filas / 681 cajas.
- **#2193** (capturas del ensayo): freno humano hasta que Irving decida #2188.
- #2182 volvió a la cola: colision-check lo pausó a las 03:28 por `MapaRed/routes.php` (lo toca también #2186) y la vuelta cerró con 1 commit.
  Sigue en cuanto #2186 termine. wt-1 tomó #2190 (UNI-T N3.1, aprobado por el revisor, nivel B).

## 2026-11-27 03:43 — #2190 integrado y cerrado; #2187 sigue por #2194

- **#2190** en `c7ed3eb57`: GET `/talento/portal/mis-tareas` de solo lectura tras el interruptor `mi_espacio_listas_n3` (apagado → 404).
  Sobre main: route:list, MisTareasPortalTest 8/8, SidebarDedupeIntegrityTest 1/1; sin sesión 302 al login. Sin permisos nuevos en la app.
- **#2187** (Fusiones en oscuro) lo creó Cowork a las 03:01 y el destrabe lo re-aprobó a las 03:04 (técnico seguro, antes de #2155); wt-3 lo
  convirtió en madre de **#2194** (CSS de `CharolaFusiones.vue`). Se quita de las decisiones para Irving: «Fusiones» sigue en uso.

## 2026-11-27 03:59 — Cowork 03:45: tres terminales; #2186 y #2194 integrados

- **#2185 ya estaba hecho** (03:38, `370c58d5e`) cuando llegó el pedido de liberarlo.
- Para mantener tres terminales se soltaron del carril (apartados solo por la guardia, no por Irving): **#2166** (sigue a #2165 en la cadena de
  rendimiento, uno por vuelta) y **#2184** («Información» con 0 U). Quedan apartados #2167, #2168, #2179 (cadena de rendimiento, uno por vuelta
  por orden de Irving) y #2183 (después de #2182). #2192 espera por dependencia (#2191, para Irving).
- **#2186** en `cd5d12865`: migración del permiso `mapa_red.clientes_sin_ubicacion.ver` aplicada 03:55 (respaldo de permisos antes;
  solo super-administrator y DESARROLLADOR); `permission:cache-reset` (el primer intento dio «Unable to flush cache», el segundo sí).
  Sobre main: RutaEncendidaTest 19/19, PermisosEscrituraTest 5/5, RendimientoApiTest 7/7, 41 Unit MapaRed, node 66/66.
- **#2194** en `a766ffffd` (2 líneas de CSS solo en oscuro). Compilación del 80 lanzada en ventana.

## 2026-11-27 04:12 — #2184 integrado; #2179 suelto; wt-3 sin trabajo despachable

- **#2184** en `86ee45c1e`: «Información» suma `DisposicionRack::alto` de cada equipo (4 racks de dev pasan de 0 U a 2/2/12/6). SiteInfoTest 8/8 sobre main.
- #2182 pausado por colision-check (gana #2166, ambos tocan `SiteConfiguration.vue`); vuelve al cerrar #2166.
- Soltado **#2179** (Irving lo aprobó aparte de la cadena 2165→2168; la guardia lo había puesto al final) → wt-1.
- wt-3 queda sin trabajo despachable. Los 16 candidatos esperan algo de Irving: #2191 (revisor con confianza media; de él dependen #2192 y
  #934), #911 abierto como madre de #1913 (C) y #2189 (de él dependen #912, #931, #932 y #933), y los que están en su bandeja.
  #2167 y #2168 siguen uno por vuelta detrás de #2166; #2183 después de #2182.

## 2026-11-27 04:16 — #2166 integrado y cerrado; turno de #2167

- **#2166** en `455812486` (solo `SiteConfiguration.vue`): `@property` sin herencia para `--mr-pan-x/y`, `--mr-mx/my` y `--mr-paso`
  (verificado que solo las leen `zoomCaja` y `workspace`, que las ponen) y `medirVista` una vez por cuadro. Medición de la terminal: estilos
  al abrir 1237/912 → 610/517 ms; clic a estable 6.5/4.8 → 4.8/4.1 s; arrastre 7.2–12.3 s → 0.17–0.23 s. Sobre main: 41 Unit MapaRed, node 66/66.
- Soltado **#2167** (cadena de rendimiento) → wt-3. #2182 reanudó en wt-2. Compilación del 80 en ventana.

## 2026-11-27 04:42 — #2166 validado en el 80

- Compilación 04:27 → 04:38 (`936f5639e`). ducto-lienzo 9688 a 1366 claro: 33/33.
- Sonda del site 9688 a 1366 (carga 5.6): **clic a estable 3.9 s** (12.4 s al empezar la noche → 4.9 s con #2165 → 3.9 s con #2166);
  estilos 796 ms; tarea larga máxima 2.1 s. (La clave `estable` de la sonda es absoluta desde la carga, no desde el clic: el dato
  comparable es `dispositivos_ms.pared`.)

## 2026-11-27 04:48 — Cowork 04:43: #2088 adelantado; #2040 y #2041 validados y cerrados

- wt-2 y wt-3 sin trabajo porque **colision-check** pausó #2167 (`DuctoPuertos.vue`) y #2182 (`layers-request.js`) detrás de #2179 (wt-1).
  Es el planificador, no una decisión de Irving; vuelven al cerrar #2179. #2168 espera a que #2167 se mezcle.
- **#2088** adelantado del 17-dic (Cowork, autorización de Irving): `mapared.rejillas_visibles=false` (la variable no está en `.env`; desde el
  25-nov solo #2043 tocó el interruptor, y lo dejó apagado) y `ConectarOdf.vue` no lo importa nadie. Suelto.
- **#2040** validado en el 80 (solo lectura, 1366 claro y oscuro): 4 rótulos «Conectada a …», los mismos 4 que devuelve `entradas-cables`;
  la quinta troncal que contó #2037 ya no está conectada en dev. Capturas en `/home/meganet/circuito/capturas-troncal-organizador/`. Cerrado.
- **#2041** validado con ducto-lienzo 9688 en las 4 combinaciones (33–34 pasan, 0 fallas) y de nuevo tras #2166. Cerrado.

## 2026-11-27 04:51 — #2179 integrado; tres terminales otra vez

- A las 04:50 no corría ninguna terminal: #2179 había terminado (rama lista, fuera del pool) y, mientras no se mezclara, colision-check
  mantenía pausados a #2167, #2182 y #2088.
- **#2179** en `412fdd6ac` (frontend y `bandeja-llegada.cjs`): borde del puerto de hasta 10 s → 350–600 ms (1366 claro y oscuro, medición
  de la terminal). Sobre main: 41 Unit MapaRed, node 66/66. Compilación del 80 en ventana; la guardia mide 1920 después.
- 04:51: wt-1 #2167, wt-2 #2182, wt-3 #2088. #2182 y #2088 tocan los dos `layers-request.js`: colision-check puede pausar a uno.

## 2026-11-27 05:20 — Cowork 05:20: #2168 suelto solo para diagnóstico

- #2179 ya estaba mezclado y cerrado (04:51, `412fdd6ac`; en el 80 desde las 05:11).
- #2167 y #2182 pausados otra vez por colision-check, ahora detrás de #2088 (`SiteRejillas.vue`, `SiteConfiguration.vue`, `layers-request.js`).
- **#2168** suelto para **diagnóstico y propuesta sin código** (#2167 aún sin mezclar; el cambio va después, uno por vuelta, con su
  compuerta) → wt-1. wt-2 sin trabajo: lo demás despachable choca con #2088 y #2192 espera a #2191 (bandeja de Irving).

## 2026-11-27 05:26 — #2168 diagnóstico integrado; decisión en #2196; #2195 retenido

- **#2168**: wt-1 midió el árbol (14,043 nodos, 7,256 KB, 915 KB gzip, ~3.6 s en frío) y propuso opciones en **#2196** (B recomendada).
  Bitácora mezclada en `580904139` (sin código). #2168 sigue abierto: espera #2196 y que #2167 se mezcle.
- **#2195** (de #2088): ratificar que las líneas ducto → puerto vayan siempre por pasillos. Ambos con freno humano, para Irving.

## 2026-11-27 05:33 — #2088 integrado; #2179 medido en el 80; #2182 devuelto por conflicto

- **#2088** en `6d43c6ea2`: retiro de la UI de rejillas (3 commits; PHP y config solo comentarios). Sin referencias colgadas. Sobre main:
  SiteRejillasTest 5/5, 39 Unit MapaRed (dos archivos de prueba se fueron con el código), node 66/66. Cambio visible a ratificar en #2195.
- **#2179** en el 80 (paquete de las 05:11): bandeja-llegada 98/100; las 2 que no pasan son 1920 claro «campo y puerto a la vez»: juntos,
  pero en 1102 y 1340 ms (tope 1000) con carga 12–15. Sin escrituras ni errores.
- **#2182** listo en su rama pero en conflicto con #2088 (`SiteConfiguration.vue`, `layers-request.js`) y sin subir PermisosEscrituraTest
  (114 → 115, ruta POST mover-rack). Devuelto a la fila con instrucciones → wt-2. #2183 sigue después de #2182.
- Compilación del 80 en ventana (con #2088).

## 2026-11-27 05:46 — #2167 integrado; cadena de rendimiento en espera de #2196

- **#2167** en `5f40ae8e8` (`DuctoPuertos.vue`, `SiteRejillas.vue`): ducto-lineas 2 → 1 petición al abrir; clic a estable 4.9 → 4.3 s (terminal).
  Sobre main: 39 Unit MapaRed, node 66/66.
- Con #2165, #2166 y #2167 cerrados, la cadena de rendimiento sigue en #2168, que espera la decisión de Irving en #2196.
- Terminales: wt-2 #2182 (rebase). wt-1 y wt-3 sin trabajo despachable: #2183 va después de #2182; #2191, #2195, #2196 y #2188 son de Irving.

## 2026-11-27 05:57 — #2182 integrado; #2183 suelto

- **#2182** en `110d79467` tras rebase sobre #2088 y #2167 (sin código de rejillas de vuelta; PermisosEscrituraTest 115). Sobre main:
  MoverEquipoRackTest 4/4, PermisosEscrituraTest 5/5, 40 Unit MapaRed, node 66/66. Sin migraciones.
- **#2183** (marcar unidades libres) suelto → wt-1. La compilación del 80 en curso arrancó antes de #2182: va en la siguiente.

## 2026-11-27 06:14 — 80 compilado con #2088, #2167 y #2182; validados

- Compilaciones 05:48 (#2088), 05:59 (#2167) y 06:07 (#2182, `d5510ae0b`).
- ducto-lienzo 9688 a 1366 claro y oscuro: 67/67. mover-equipo-rack (paquete publicado, mover-rack simulado) 1366/1920 claro/oscuro: 36/36,
  sin errores ni escrituras ajenas.

## 2026-11-27 06:28 — #2183 integrado; arnés de carga del site corregido; #2156 completo

- **#2183** en `933c66d70` (3 rutas de escritura más: PermisosEscrituraTest 118). Sobre main: UnidadesLibresPantallaTest 4/4,
  PermisosEscrituraTest 5/5, MoverEquipoRackTest 4/4, RackUnidadesLibresTest 4/4.
- El barrido encontró **MapaRedCargaSiteJsTest** en rojo: #2183 sumó `unidadesLibres`/`cargarUnidadesLibres` a `loadData` y el arnés de Node
  no los simulaba. Corregido solo en la prueba (rama `fix/2183-arnes-carga-site`, `97a13735a`). Barrido 40/40, node 66/66.
- **#2156** (especificación de racks) cerrado: etapas #2157, #2182 (incluye reordenar en el mismo rack, punto 8 del recorrido), #2183, más #2181 y #2184.
- Compilación del 80 en ventana (con #2183).

## 2026-11-27 06:38 — #2183 en el 80 y validado

- Compilación 06:27 → 06:35 (`d0d3b592a`). unidades-libres-rack.cjs 9688 1841 1842 1845 con el paquete publicado (escrituras simuladas),
  1366 y 1920, claro y oscuro: 28/28, sin errores ni escrituras ajenas.
- 06:20: `circuito:priorizar-seguridad` dejó consejos en #2098, #2114 y #2135 (no frenan); nada que hacer.

## 2026-11-27 08:43 — #2198 Control de desarrollo, Fase 0: aprobado y despachado

- Cowork (08:41, con autorización expresa de Irving) aprueba el Control de desarrollo completo. La guardia pasa #2198 a aprobado_irving sin frenos; wt-1 lo reclama a las 08:43.
- Fase 0 es solo lectura: entrega la bitácora del item y registra las Fases 1 a 6 retenidas (sin origen_item_id para no volver paraguas a #2198, con depende_de entre fases).
- Al cerrar la Fase 0, la guardia revisa las fases registradas y las aprueba con el mismo OK de Irving, en orden, hasta tres terminales donde sean independientes.
- wt-2 y wt-3 siguen libres: no hay otro item despachable (todo lo demás espera dependencia o decisión de Irving).

## 2026-11-27 08:52 — #2198 mezclado y cerrado; Fases 1 a 6 aprobadas y encadenadas

- La Fase 0 terminó a las 08:50: solo su bitácora (293 líneas, revisada: sin datos de clientes ni secretos). Mezclada en c1abf0c93 y cerrada con ese commit.
- Registró 12 partes (#2199–#2210) con depende_de entre ellas, sin origen_item_id, y un [RESPUESTA] #2211 con seis decisiones de dirección.
- La guardia aprobó las 12 con el OK de Irving (aprobado_irving, dentro del pool). Mientras Irving no conteste #2211, cada parte trabaja con la opción recomendada (todas conservadoras y reversibles). #2211 queda retenido de verdad (freno humano + manual).
- El planificador solo suelta #2199 (las demás esperan su dependencia). wt-1 la reclamó a las 08:52. wt-2 y wt-3 esperan a que #2199 se mezcle: 1.b (#2200) y 2.a (#2201) dependen de ella y van en paralelo.

## 2026-11-27 09:04 — #2199 (Fase 1.a) mezclado, migrado y cerrado

- Mezclado en 43a91e982: tablas devctl_components, devctl_component_history y devctl_component_items, permisos roadmap.control.{view,tecnico,inventario} (solo super-administrator y DESARROLLADOR) y el comando roadmap:control-descubrir.
- Respaldo de permisos antes: /home/meganet/circuito/respaldos/megaisp-permisos-antes-2199-202611270902.sql.gz. 4 migraciones aplicadas en dev y, por ruta, en megaisp_test, porque sus pruebas usan DatabaseTransactions sobre el esquema ya migrado. megaisp_test trae además ~150 migraciones viejas sin aplicar, ajenas a esto: no se tocaron. permission:cache-reset (al segundo intento).
- Pruebas sobre main: ControlDescubrimientoTest 10/10, ControlPermisosTest 4/4, ColaCircuitoTest 5/5, HojaDeRutaSinVistaBacklogTest 1/1, DependenciaGateTest 10/10. SeguimientoItemArbolTest y DependenciaGateDespachoTest fallan igual sin este cambio. El revisor del circuito aprobó #2212 y lo partió en #2213 y #2214.
- roadmap:control-descubrir --aplicar en dev: 71 componentes, todos candidatos; 1,321 vínculos sugeridos; 71 registros de historial. La segunda corrida no cambió nada.
- #2201 (2.a) estaba en pausa por choque con #2200 (1.b), pero los archivos en común eran los de #2199 que ambas ramas heredaron. Hoy no comparten archivos: se quitó la pausa. Terminales: wt-1 #2213, wt-2 #2200, wt-3 #2214; #2201 sale en el siguiente hueco.

## 2026-11-27 09:17 — #2213, #2214 y #2201 (Fase 2.a) mezclados; alta de la Fase 2.c (#2216)

- #2213 (358a46b27) y #2214 (d962b3f04): solo pruebas. DependenciaGateDespachoTest cierra los predecesores como exige el gate de cierre; SeguimientoItemArbolTest se alinea con #1824. Su origen, #2212, se cerró solo. Las 5 pruebas de regresión de la Hoja de Ruta pasan en main.
- Las terminales de #2213 y #2214 preguntaron si trabajar aunque la cabida dijera «no cabe» y jarvis lo escaló a Irving como «spec contradictorio». No era decisión suya: la guardia contestó (sí, por bloques, sin descomponer) y los devolvió a la cola.
- #2201 mezclado en 23b71991d, con respaldo de permisos antes (megaisp-permisos-antes-2201-202611270915.sql.gz). 5 migraciones aplicadas en dev y en megaisp_test. Metodología v1 activa: 10 dimensiones con pesos que suman 100 y 20 criterios. Niveles M0–M5 sin aprobar. Permisos roadmap.control.{evaluar,configurar}. Pruebas sobre main: 13/13, 10/10, 10/10, 4/4 y la regresión completa.
- La 2.a dejó sin fase la captura por web de calificaciones, funcionalidades y metodología. La guardia registró y aprobó la Fase 2.c (#2216, depende de #2200 y #2201) y la sumó a las dependencias de la Fase 6 (#2210).
- Ahora todas las fases dependen de #2200 (1.b, en wt-2). wt-1 y wt-3 esperan.

## 2026-11-27 09:54 — #2215, #2200 (1.b) y #2202 (2.b) mezclados, compilados y validados en el 80

- #2215 (99dff677c): npm-build.sh dejaba en app.js las rutas de los fragmentos asíncronos (332/418/677: canvg, dompurify y apexcharts de dependencias) apuntando al staging borrado: 404 en el 80 desde la compilación de las 08:02. Lo corrigió la guardia con una línea que reescribe la ruta antes del swap, igual que ya se hacía con mix-manifest. Verificado con la compilación real: 0 rutas de staging y los tres fragmentos responden 200.
- #2200 (f4086a9c0): pestaña «Control de desarrollo» en /releases (solo con roadmap.control.view; apagada en producción por configuración). En el 80, claro y oscuro, a 1366 y 1920: 71 componentes, expediente con «Sin información», sin porcentajes, sin errores de consola. /releases antes: carga 6.5–7.2 s, estable 8.6–10.3 s; después: 7.2–7.3 s y 9.7–9.9 s, la misma franja.
- #2202 (5b00db081): evidencias, certificación humana y revalidación. Respaldo de permisos y 3 migraciones aplicadas en dev y en megaisp_test; nuevo permiso roadmap.control.certificar. Pruebas sobre main: 12 archivos en verde. 80 compilado a las 09:52. La sección «Evidencias y certificación» se validó en claro y oscuro.
- Sonda de solo lectura: /home/meganet/circuito/logs/sonda-control-desarrollo.cjs. Aborta toda escritura de /api/roadmap/control y no se intentó ninguna. Capturas en /home/meganet/circuito/capturas-control-20261127/, fuera del repo.
- Choques: las ramas encadenadas heredan los archivos de la fase anterior y colision-check las pausa en falso. Se quitó la pausa solo a las ramas cuyos commits propios no comparten archivos: #2201 y #2205. #2204 y #2216 esperaron a #2202 por un choque real (EvaluacionComponentes y el expediente).

## 2026-11-27 11:01 — Foco en Mapa de red; #2203, #2205, #2207 y #2206 integrados; #2218, #2221 y #2222 aprobados

- #2205 (3.c, 2f014fd95): dependencias entre componentes, análisis y grafo SVG. 196 sugerencias «por confirmar» en dev. Validado en el 80 en claro y oscuro.
- #2203 (3.a, 4dfad2cff): resumen, matriz y exportación con el permiso roadmap.control.exportar. Validado en el 80: sin cifra global ni porcentajes; el CSV lleva BOM y el Excel abre bien.
- #2207 (4.b, ae104c16a): hallazgos, deuda y control de crecimiento; permiso roadmap.control.priorizar. #2206 (4.a, 8d42ce589): motor de prioridades, plan de consolidación y siguiente mejor acción. Había quitado su migración duplicada del permiso tras la nota de la guardia. Pruebas sobre main en verde; falta compilar el 80 y validar en el navegador, porque la compilación espera a que la carga baje de 6.
- 10:35–10:52, órdenes de Irving vía Cowork:
  - Control de desarrollo queda en pausa. #2208 y #2210 retenidos; #2209 y #2216 retenidos con su avance en rama. #2204 y #2206 los terminan sus terminales.
  - #2218 aprobado (10:38): bandeja de llegada fija, líneas y ruta encendida; verde APC, azul UPC; todos los organizadores son APC por ahora.
  - #2221 aprobado (10:46): abrir un equipo en su lugar del rack; va después de #2218.
  - #2220 (selector APC/UPC) retenido hasta que Irving lo apruebe.
  - #2222 aprobado (10:52), prioridad baja: orden del listado de Órdenes de trabajo de Talento.
- A #2220 y #2221 se les quitó origen_item_id=2218: un hijo abierto deja al origen de paraguas y no lo deja cerrar. El orden quedó en depende_de.
- #2217 (seguimiento de #2202) se cerró: era una pregunta técnica que ya resolvió la implementación.
- 10:58: wt-1 tomó #2218 y wt-2 tomó #2222. wt-3 sigue con #2204, que termina.

## 2026-11-27 11:09 — Decisiones de Irving de las 11:01–11:07 (vía Cowork)

- #2223, Permisos Fase 0: aprobado. Es nivel C pero solo de lectura, con prioridad baja. Lleva candados: no puede aplicar migraciones, cambiar permisos ni editar route_permission; deja un [RESPUESTA] retenido con el origen solo en el texto.
- #2196 cerrado con la opción B. La implementación va en #2224 (etapa 0, línea base) → #2225 (servidor aditivo) → #2226 (pantalla tras interruptor) → #2227 (validación en el 80) → #2228 (encendido en dev). Una etapa por vuelta, encadenadas con depende_de y sin origen_item_id. #2167 ya estaba en main.
- #2195 cerrado con la opción A ratificada: las líneas ducto → puerto van por pasillos.
- #2220 aprobado (11:07) para ir en paralelo con #2218: se quitó su depende_de y quedó urgente. Los organizadores existentes quedan APC. Tiene nota de coordinación con #2218.
- #2098, #1687, #2180 y #2000 no se tocaron; se verificó que no cambiaron.
- Fila: #2220 → #2221 (espera a #2218) → #2224…#2228 → #2223 en tiempos muertos. #2222 ya va en wt-2.

## 2026-11-27 15:05 — Tarde: Mapa de red integrado y validado en el 80 (orden de Irving 11:54: mezclar y compilar lo listo)

Todo mezclado en main de dev, compilado en el 80 y validado en el navegador sin escrituras:
- #2220 (d44a4a2a8) tipo de conector APC/UPC; #2218 (bd60762cd) bandeja de llegada fija, líneas hilo→puerto y ruta encendida (56/56 con su guion); #2221 (ef5931e27) abrir el equipo en su lugar del rack (32/32; desplegar 1.9–2.6 s contra 3.5 s de la pantalla aparte); #2236 (0f0ca969c) un elemento sin ubicación válida ya no rompe el dibujo (con el paquete anterior daba «reading 'lat'», con el nuevo no).
- Árbol del mapa (opción B de #2196): #2224 línea base (3a81d7845), #2225 servidor (7fb13c3aa), #2226 pantalla tras interruptor (82005d42b; ?arbol=ligero / ?arbol=completo comprobado), #2227 validación PARCIAL (cfbd1c025): «No encender todavía». Se registró #2241 para completarla; #2228 (enciende para todos) quedó retenido, con su rama lista pero SIN mezclar, hasta que #2241 dé «Se puede encender».
- Talento: #2222 (0375d1e1b) Órdenes de trabajo por número y flechas por columna. Diagnósticos de solo lectura: #2229 geolocalización (3bf5e3941; decisiones en #2232), #2223 permisos (e9249b27c; decisiones en #2233), #2237 coordenadas vacías (5c14b5034).
- Control de desarrollo, hasta la pausa: #2204, #2206, #2207 validados; corrección de la guardia en el expediente (2ec3fc070). Corrección de la guardia en npm-build.sh (#2215, 99dff677c): los fragmentos asíncronos ya no apuntan al staging.
- Para Irving: #2230, #2232, #2233 y #2234 retenidos. #2239 lo reaprobó solo el destrabe del circuito (14:08); cambia lo que se guarda y se revisa con cuidado antes de mezclar. #2231 espera a #2001.
- Choques falsos de colision-check: archivos heredados al encadenar ramas y salida de compilación en public/js/. Se quitaron a mano solo tras comparar los commits propios.
- Los seguimientos automáticos (#2217, #2242, #2243) vienen de cerrar con preguntas sin opción elegida; quedaron marcadas en #2235 y #2242.

## 2026-11-27 16:27 — Cierre de la tarde: árbol ligero encendido, coordenadas validadas, regresión de 96 hilos corregida

- #2241 (fb2d80f4c) completó la validación del árbol ligero: «Se puede encender», con la condición de que el guardado mande los mismos campos. Se comprobó con el paquete publicado: arbol-ligero-edicion.cjs dio IGUAL en caja, ruta, poste y carpeta. Después se mezcló #2228 (3b94cfeba): árbol ligero por defecto en dev; un navegador limpio pide /projects/esqueleto y ?arbol=completo vuelve atrás.
- #2239 (c0f563990): regla de forma de coordenadas al guardar. El destrabe la reaprobó solo; se revisó antes de mezclar: marker {lat,lng} y 7,045 filas compatibles. #2240 (b90a49a5b): la importación omite lo mal formado; se validó el aviso con una subida simulada. #2238 se cerró como paraguas.
- AceptacionCable96Test estaba en rojo desde #2175/#2178 (22 consultas, tope 20). No salió antes porque el barrido de la guardia solo corre pruebas Unit. Se corrigió en #2245 (9fbe23ba2): 18 consultas.
- La etapa 4 del árbol arrancó antes de que la 3 terminara. Matar su vuelta fue denegado; quedó retenida y su rama no se mezcló hasta el visto bueno.
- Bucle de seguimientos automáticos (#2242→#2243→#2244→#2246): se cortó marcando opcion_elegida en las preguntas de toda la cadena.
