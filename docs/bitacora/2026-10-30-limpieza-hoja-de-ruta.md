## 2026-10-30 20:30 — Modo limpieza de la Hoja de ruta: una sola cola, orden de toma, ritmo por cuota

**Pedido de Irving:** que las terminales tomen solas lo que se libera hasta vaciar la Hoja de ruta, con un conteo
único en toda la Torre, ritmo medido para no quemar el plan Max y la lista de lo que solo él destraba.

**Por qué Jarvis decía «1 en cola» y la Hoja de ruta ~80:** Jarvis leía la ronda del despachador
(`queSigueTotal`, solo lo tomable); la Hoja de ruta llamaba «en cola» a todo lo aprobado sin terminal, aunque
estuviera apartado, esperando a otro o fuera paraguas (#1122 ya lo había acotado por item).

**Hecho (merge e2af586cc, rama `circuito/limpieza-cola`):**
- `ColaCircuitoService`: tomable = lo que el despachador tomaría (su ronda + espera de turno de módulo);
  bloqueado con causa (dependencia, paraguas, espera creciente, espera merge, decisión, insumo, anti-bucle,
  apartado, sesión, sin aprobar, agendado); en curso. Lista de lo que solo Irving destraba ordenada por cuántos
  pendientes libera (directos o en cadena). Coherencia con la Hoja de ruta: 0 diferencias.
- Lo usan: chip «Cola» en la cabecera de la Torre (`/api/roadmap/torre/cola`), Jarvis (`estado_circuito` y su
  resumen), el despachador (es su propio cálculo).
- Orden de toma: urgente → desbloquea a otros → nivel A, B, C → prioridad → sin dependencias.
- Ritmo: máximo 6; 4 sin medición; 0 tomas nuevas con cuota semanal > 80 % (aviso en la bandeja que se cierra
  solo). La cuota se lee de los `rate_limit_event` de cada vuelta (stream-json de #1117), sin depender de la
  línea de estado.
- Dependencias: completado con `sin_merge_esperado` + motivo cuenta como cerrado (#647 frenaba a #648).
- Dos fallos: la primera vuelta vacía vuelve a la cola con la espera creciente; la segunda va a la bandeja.

**Foto al aplicar (20:05):** 0 tomables · 99 bloqueados · 2 en curso. Bloqueados: 31 dependencia, 28 apartados,
12 paraguas, 9 insumo, 8 decisión, 7 espera merge (todos nivel C), 1 sesión, 1 espera creciente, 1 anti-bucle,
1 sin aprobar.

**Nota:** `tests/Feature/Roadmap/DependenciaGateDespachoTest.php` ya fallaba en main antes de este cambio.
Sin escrituras manuales en la base para esta tarea (solo código).

## 2026-10-30 21:45 — Corte de la primera hora + bloqueo falso «cierre sin merge»

**Corte (21:24):** 0 de 6 terminales con trabajo; cola 0 tomables / 98 bloqueados / 2 en curso
(#534 y #544, por una persona); cuota semanal 25 %, ventana de 5 h 31 %. En la hora no se cerró
nada: todo lo vivo estaba bloqueado.

**Revisión de las 30 «espera a otro pendiente»:** todas las cadenas terminan en algo de Irving,
salvo una que era un bloqueo falso:
- #563–#569 (CRM-E 09 a 15) esperan la sección 8 (#562), que espera a su parte #1119.
- #1119 (nivel B, aprobado por Irving a las 19:48) tenía el código terminado en su rama. La
  terminal lo marcó `completado` sin pasar por `circuito:integrar`; el candado de cierre
  (`verificarCierre`) lo aparcó fuera del pool sin worker, y `circuito:cerrar-vuelta` ya no lo veía
  porque no seguía `en_progreso`. Quedó «apartado» en vez de «espera merge». Al #708 le pasó lo
  mismo.

**Arreglo (rama `circuito/limpieza-cola-4`, commit 937c99bf0, merge 02af0f841):** `cerrar-vuelta`
detecta ese caso: cierre bloqueado en esta vuelta, rama con commits y sin merge. Lo manda a
`circuito:integrar`, con sus reglas de siempre: A/B a la fila del runner, C o auto-merge apagado a
«Esperan tu merge». Prueba nueva en `VueltasVaciasTest` (falla sin el arreglo; 7/7 con él).

**Rescate (BD de dev, con nota en el log de cada item):**
- #708 y #1119 → `circuito:integrar` (nivel B aprobado por Irving): encolados al runner.
- #570 → «Esperan tu merge». Su rama está lista desde el 22-oct, pero toca permisos de rutas
  (`config/route_permission.php`), así que el merge lo decide Irving y no la fila automática.
- #1115 (IA económica paso 2) se queda apartado. Irving pidió arrancar el paso 2 hasta validar el
  paso 1, y su merge ya dio conflicto a las 19:57.

**Ritmo:** la cuota se mide en cada vuelta. Sin vueltas en la última hora, el dato tiene más de
60 min y el tope baja a 4 por precaución, como dicta la regla. Vuelve a 6 en cuanto corre la
primera vuelta.

Por: sesión Claude Code, persona irving.

## 2026-10-30 22:30 — Corte de la segunda hora + «libera N» no veía las secciones por posición

- Corte: terminales 0 de 6 · cola 0 tomables / 95 bloqueados / 2 en curso (#534 y #544, ambos
  trabajo humano, sin terminal) · cuota semana 25 % → ritmo de vuelta en 6.
- Cerrados en la hora: #562, #563, #708, #1119 (y #1024 integrado). El rescate del «cierre sin
  merge» funcionó: #563 salió solo tras cerrar #562.
- La cadena del CRM empresarial se detuvo en #564: espera la sección 7 de #554, que es **#561**
  (nivel C, `requiere_irving`, `adjunto_faltante`). Faltan los dos .docx de referencia (propuesta y
  contrato dedicado) en `docs/referencias/contratos-empresariales/`; el directorio está vacío
  también en el checkout principal. «Meter al circuito» se pulsó el 27 y el 29 de octubre; las dos
  veces la terminal volvió a encontrar el directorio vacío y lo regresó a la bandeja.
- **Defecto:** #561 no aparecía en la lista de «lo que solo Irving destraba», porque el conteo
  «libera N» solo seguía `depende_de` y paraguas, no la posición dentro de la fase. Arreglado en
  `ColaCircuitoService::cuantosDestraba` (rama `circuito/limpieza-cola-5`, commit 7c0800cba, merge
  378048091) con una prueba que falla sin el cambio. Ahora #561 sale con «libera 6».
- Nuevo en la lista: #1125 (decisión, nivel B, hijo de #1024), que libera 8.

## 2026-10-31 17:40 — La cola vuelve a moverse tras las decisiones de Irving

- Noche del 30 al 31 sin vueltas: cola 0 / 95 / 2, todo esperaba a Irving.
- 17:31: Irving aprueba y mergea en lote. Cerrados: #489, #494, #570, #1024, #1025, #1072, #1124, #1125.
- Corte 17:40: terminales 4 de 6 (#545, #546, #998, #82) · cola 3 tomables / 85 bloqueados / 6 en curso ·
  cuota semana 25 %. Las 2 terminales libres no toman #547–#549 porque Facturación ya tiene 2
  terminales (tope por módulo).
- Varias re-aprobaciones terminaron vacías porque piden algo que solo Irving puede dar: producción
  (#67, #522), la rama de #988 sin mergear (#992, #995, #1002), sesión supervisada (#972, que no cabe
  en una vuelta), «lo hace Irving» (#1007) o permisos nivel C (#965). Van a un segundo intento con
  espera creciente y, si vuelven a quedar vacías, pasan a su bandeja con la causa (regla de 2 fallos).
- #561 se metió al circuito por tercera vez sin los dos .docx: no hay adjunto amarrado y la carpeta
  sigue vacía.

## 2026-10-31 18:40 — corte: 33 cerrados en la hora, la cola baja de 95 a 83 bloqueados

- Entre 17:40 y 18:40 se cerraron 33 items y entraron 12 merges a main (Irving aprobó y mergeó desde la Torre; las terminales trabajaron Facturación #545–#549, Paso 3/4/5 de #1063, FR-H3/H6/H7, #1139/#1144, #600/#599, #578, #1056).
- Foto 18:40: terminales 0 de 6 · cola 0 tomables / 83 bloqueados / 2 en curso (#534 y #544, trabajo humano) · cuota semana 28 % · ritmo 6.
- Por qué 0 de 6: no queda nada tomable. 19 items terminaron vacíos una vez (fallo 1 de 2) y vuelven solos entre 18:41 y 19:04: #28, #46, #47, #503, #533, #553, #575, #577, #971, #998, #1000, #1006, #1010, #1047, #1061, #1126, #1133, #1138, #1141. Los que vuelvan a salir vacíos pasan a la bandeja con la causa (regla d).
- Segunda vuelta vacía → «Esperan tu decisión» (18:33–18:39): #965, #972, #992, #995, #1002, #1007, #522.
- Esperan merge (8): #987, #1083, #1090, #1127, #1140, #1148, #1150, #1151.
- Insumo: #82 (GPS físico), #561 (los 2 Word como adjunto), #1059 (producción, lunes).

## 2026-10-31 19:40 — corte: la cola se secó; defecto de la regla d corregido

- Foto 19:39: terminales 0 de 6 · cola 0 tomables / 81 bloqueados / 2 en curso (#534, #544) · cuota semana 28 % · ritmo 6.
- Cerrados en la hora: #503 (solo instructivo; el UPDATE en PROD es de Irving), #902 (paraguas), #1010 (se cerró SIN aplicar: el interruptor vive en el .env del principal), #1138. Merge de #577 (programa diario `auth:rehash-passwords --todos`; el item sigue abierto por #1153).
- Segundo intento de los 19: casi todos salieron vacíos otra vez y pasaron a «Esperan tu decisión» con la explicación de la terminal (#28, #46, #47, #533, #553, #575, #971, #998, #1000, #1006, #1047, #1061, #1126, #1133, #1141).
- Defecto: el carril mecánico de Jarvis re-aprobó #1000 a las 19:12, cinco minutos después de su 2.ª vuelta vacía (19:07). Corregido en `TorreAutomationPolicy::estadoInicial` (punto único de todos los actores automáticos): con `vueltas_vacias >= 2` y sin aprobación humana, devuelve `requiere_irving`. Rama `circuito/limpieza-regla-d-sin-reaprobacion`, commit d424897a4, merge 1742da0e1. Prueba nueva en VueltasVaciasTest (8/8 OK; sin el arreglo falla). #1000 regresó a la bandeja con entrada en su log.
- Lectura: la cola ya no baja sola; lo que queda depende de una decisión, un insumo o un merge de Irving, o de otro pendiente.

## 2026-10-31 23:30 — el arreglo de la regla d no cubría el destrabe automático

- Foto 23:23 (15 min después de la única vuelta de la noche, 23:08 wt-1): terminales 0 de 6 · cola 0 tomables / 81 bloqueados / 2 en curso · cuota semana 28 % · ritmo 6.
- La vuelta de 23:08 fue #1000 otra vez: el carril mecánico lo había re-aprobado a las 19:48, después de la restauración de las 19:43, y salió de su espera creciente a las 23:07. La terminal no tocó nada y lo escaló (velocidad contratada vs. la cola del router: toca cobro y un equipo de producción).
- Causa: `circuito:destrabar-bandeja` carga los items con `COLUMNAS_NECESARIAS` y ahí no estaba `vueltas_vacias`. El contador llegaba `null` → 0 y la política lo dejaba pasar. Siguió re-aprobándolo cada 6 minutos (23:12, 23:18, 23:24). Es la misma forma que #893 (`requiere_sesion_supervisada`).
- Arreglo: se suma la columna y `RoadmapItem::agotoVueltasVacias()` la lee de la BD si el item viene sin ella. Prueba nueva con las columnas del destrabe, con y sin el contador; sin el arreglo falla. VueltasVaciasTest 9/9 OK, más AprobarSueltaFrenoAutomatico, ColaCircuito, EnColaSoloTomable y las 3 unitarias puras del destrabe. Commit 692856150, merge d8efece41.
- #1000 regresó a «Esperan tu decisión» con entrada en su log. Era el único item con 2 vueltas vacías en estado aprobado.
- Pendiente aparte (no tocado): el carril mecánico tampoco mira `bloqueado_por_bucle` / `excluir_pool_automatico`. La terminal los había puesto en #1000 a las 23:08 y aun así lo re-aprobó a las 23:12. Con la regla d ya no pasa en este caso, pero un item marcado por el anti-bucle con menos de dos vueltas vacías sí puede volver.
