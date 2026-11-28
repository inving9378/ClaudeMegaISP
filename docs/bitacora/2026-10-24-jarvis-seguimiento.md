## 2026-10-24 14:15 — Los 11 items frenados por el anti-bucle; se aplican los grupos 1, 2 y 3

**Contexto:** continúa la revisión del 2026-10-23 (`2026-10-23-jarvis-seguimiento.md`). Los 11 items
con `bloqueado_por_bucle=true` (#19, #32, #46, #101, #104, #117, #121, #573, #575, #600, #616) sumaban
~200 vueltas vacías y 39 aprobaciones sin elegir opción. Todos esperan algo que «Aprobar» no da: una
decisión, una credencial, un merge o una sesión con alguien presente. Como la llave de IA de dev está
rota, no se generaron briefs con opciones. Aprobar no limpia `bloqueado_por_bucle`.

**Respaldo previo:** `storage/app/circuito/backup-roadmap_items-bucle-g123-pre-20261024_141250.json`
(filas completas de #104, #101, #19, #600, #616 y #575). Es la BD de dev, no producción. Lo autorizó en
sesión quien pidió el trabajo.

**Grupo 1 — cerrado (1):**
- **#104** → `completado`, con `cierre_sin_codigo_motivo`, `reporte_coloquial` y `sin_ui` (la prueba
  fue en la app del teléfono). La prueba ya se había hecho el 2026-08-28 en DEV con la cuenta de prueba
  que eligió Irving y pasaron los 8 pasos (evidencia en 798b8a9b, en main). El item perdió esas
  respuestas en la reconstrucción de ids del 10-sep.

**Grupo 2 — ligados a su dependencia real:**
- **#101** → `depende_de=[72]`. Se liga a #72 y no a #616 porque #616 puede cerrar sin `merge_commit`
  propio, y `estaCerradoParaDependencia()` nunca daría por resuelta una hoja así. #72 sí tiene merge
  (3fe9b2ab) y cierra en cascada cuando cierre #616.
- **#19** → `depende_de=[32]`, más una nota en `comentarios_claude` con la ruta del checklist (las
  terminales decían que no existía). Si #32 se cierra sin código o se reemplaza por otro item, la
  dependencia hay que moverla a ese item.
- Ambos: `bloqueado_por_bucle=false`, `excluir_pool_automatico=false`, `escalaciones_fingerprint=null`.
  Se verificó con `filtrarConDependenciasCerradas()` que el despachador no los toma mientras su
  dependencia siga abierta.
- **#600 — NO se ligó, a propósito.** Es nieto de #570 (#570 → #599 → #600). Con `depende_de=[570]` se
  formaría un candado circular: el guard de paraguas no deja cerrar a #570 mientras #600 siga abierto,
  y #600 esperaría a #570. Se dejó fuera del pool (`excluir_pool_automatico=true`), sin el freno del
  anti-bucle y con el motivo real en `motivo_bloqueo`: «espera el merge de #570 (1b114aee)». Después
  de ese merge hay que quitar el freno a mano.

**Grupo 3 — pasados a «Esperan un insumo tuyo»:**
- **#616** (cuenta y proyecto de Firebase) y **#575** (tarea de seguridad de Irving; el detalle está en el item,
  no aquí, porque el repositorio es público) → `requiere_irving` + `motivo_espera='credencial'`, sin el freno del
  anti-bucle y con lo que falta en `motivo_bloqueo`. Siguen fuera del pool; al entregar el insumo se
  usa «Quitar el freno y aprobar».
- **#46** ya estaba así y no se tocó.

**Sin tocar:** el grupo 4 (decisiones: #32, #117, #121 y #573) y la lista de la pestaña de merges
(solo muestra 80 ramas, así que no se ven 10 items que esperan merge). Siguen frenados por el
anti-bucle #32, #46, #117, #121 y #573.

**Resultado:** 103 items abiertos de 684.

## 2026-10-24 14:25 — Grupo 4: preguntas con opciones para Irving + item para la pestaña de merges

**Respaldo previo:** `storage/app/circuito/backup-roadmap_items-grupo4-pre-20261024_142009.json` (filas
completas de #32, #117, #121 y #573). BD de dev.

**Preguntas escritas a mano** con `RevisorService::aplicarPreguntas()` (el mismo que usa el brief
automático, que no corre porque la llave de IA de dev está rota). Todas las preguntas llevan
`requiere_irving=true`, así que ni el autopilot ni JARVIS pueden contestarlas (verificado en el log:
no hubo decisión automática). Cada item lleva en `comentarios_claude` un bloque «BRIEF DE DECISIÓN
(C, escrito en sesión)» con el contexto; con ese bloque, `circuito:brief-c` ya no lo vuelve a
procesar.
- **#573** (meses bloqueados), 4 preguntas: hasta dónde se corrige hacia atrás, si se cobra el mes en
  que se bloqueó, qué pasa con lo ya cobrado y si se cambia el cargo hacia adelante con interruptor.
  Las cifras de dev (~15-oct) están en el item, no aquí: el repositorio es público.
- **#117** (timbrado CFDI), 2 preguntas: construir ya la conexión de pruebas apagada o esperar, y
  qué proveedor. Al proveedor no se le pone recomendación, porque depende del precio y del contrato.
- **#121** (pago de roles no técnicos), 2 preguntas: esquema (fijo, fijo + bono por metas, o puntos)
  y de dónde salen los montos (pantalla de configuración o comentario). No se inventan montos.
- **#32** (panel del padre), 1 pregunta: cerrarlo y abrir un item solo para «apps permitidas» con
  sesión presencial, reducirlo en el mismo item, o darle a las terminales espacio en el proyecto de
  la app.
- Los cuatro quedaron `requiere_irving` + `motivo_espera='decision'` (bandeja de decisiones), sin
  el freno del anti-bucle, con `excluir_pool_automatico=false` (al aprobar con opciones vuelven
  solos a la cola) y sin los `worker_sid` viejos que quedaban en #32 y #573.

**Item nuevo #696** (nivel A, Roadmap / Circuito CC, prioridad alta): la pestaña de merges debe mostrar
siempre los items que esperan merge, no solo las 80 ramas más recientes. Al crearlo había 112 ramas
no archivadas; quedan fuera #21, #30, #78, #99, #100, #108, #109, #126, #482 y #483, los diez con
`esperando_merge_irving=1`. Como es nivel A en `pendiente_revision`, wt-2 lo tomó segundos después
de crearlo (comportamiento normal del despacho).

**Ya no queda ningún item abierto frenado por el anti-bucle, salvo #46** (espera las cuentas de Meta,
ya clasificado como insumo).

## 2026-10-24 14:35 — Los 3 items sin nivel de riesgo; cancelaciones que no se sostuvieron (#701)

**Respaldo previo:** `storage/app/circuito/backup-roadmap_items-sin-nivel-pre-20261024_142853.json` (filas
completas de #14, #74, #468, #630, #643 y #67). BD de dev.

**Hallazgo:** de los 3 items "sin nivel", #14 y #74 ya estaban cancelados (status `cancelled`) desde
mayo y junio, pero su `estado_aprobacion` quedó en `pendiente_revision`. #67 es trabajo de servidor
(root, claves de Servnet, llamada real con costo). Además, #468, #630 y #643 tenían el mismo desfase.

**Causa del desfase en #630/#643** (cancelados por Irving el 23-oct a las 21:35 y 23:43):
`circuito:priorizar-seguridad` corrió a las 06:20 y los regresó a `requiere_irving` sin dejar entrada
en `log`. Hay tres fallas juntas:
- Filtra `whereNotIn('status', ['done','cancelado'])`, pero el valor real es `cancelled`. El mismo
  filtro equivocado está en `circuito:destrabe` y en `circuito:brief-c`, que les anexaron brief a las
  06:24 y 06:30.
- Solo excluye los estados `aprobado_*`, no los estados cerrados.
- Al cancelar con comentario, `decidir` reemplaza `comentarios_claude` completo. Eso borró la marca
  ⟪SEG-TRIAGE⟫ que evitaba reprocesarlos.

**Grupo 1:** #14, #74, #468, #630 y #643 → `cancelado`, con nota en `comentarios_claude` y una
entrada `estado_alineado` en `log`. Se usó `cierreManualIrving=true` porque se reaplican cancelaciones
ya decididas; sin eso, el guard (1b) re-escalaría #643 por su rama. #643 conserva 464a17a0 sin mergear
a propósito (lo absorbió #654) y sale de la pestaña de merges (`esperando_merge_irving=false`).

**Grupo 2:** #67 → nivel C, `requiere_irving` + `motivo_espera='frontera_produccion'`, fuera del pool,
con los 5 pasos de servidor en `motivo_bloqueo`. Visto sin root: el proceso que escucha AMI no está
instalado en supervisor ni corriendo. `/etc/sudoers.d/asterisk-www-data` existe desde el 29-may y
conviene que Irving confirme su alcance. El dialplan no se puede leer sin root.

**Grupo 3:** item **#701** (nivel A, prioridad alta): corregir el filtro en las tres pasadas, excluir
los estados cerrados, dejar en `log` los cambios de estado de priorizar-seguridad y solo evaluar el
reemplazo de `comentarios_claude` en `decidir`.

**De paso:** #696 (pestaña de merges) ya entró a main (merge 057938ce, código 2f3c6430). La lista ya sale
completa porque el servidor la arma. El contador nuevo de la pantalla no se ve hasta compilar el
frontend en el checkout principal: el último bundle es de las 13:36.

**Resultado:** 98 items abiertos de 695.
