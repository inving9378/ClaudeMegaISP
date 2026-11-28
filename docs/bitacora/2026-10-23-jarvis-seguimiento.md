## 2026-10-23 20:40 — Por qué el circuito no avanza los 119 items abiertos + mandato de JARVIS (#625)

**Pedido:** revisar por qué hay tanto trabajo abierto, por qué JARVIS no lo reparte ni lo organiza,
y dejarle a JARVIS la función de llevar cada item a término (salvo lo que espera a Irving) con
seguimiento.

**Estado medido (dev, 20:30):** 621 items, 119 abiertos: 74 paraguas o fuera del pool, 22
aprobados, 12 en progreso, 9 esperando a Irving y 2 esperando al revisor. El freno está quitado.

**Causas encontradas:**
1. **Vueltas vacías en bucle.** 300 vueltas el 22 y 23-oct; ~244 se gastaron en 4 items sin hacer
   nada: #47 (82), #121 (81), #28 (65) y #46 (16). En #28, Irving aprobó a las 19:03 y a las 19:18
   sin elegir opción. La consulta a JARVIS seguía en "DETENTE", así que cada terminal la leía, no
   hacía nada y `soltar-claim` regresaba el item a la cola, donde `ordenCola()` lo ponía primero
   otra vez porque tiene rama. El anti-bucle solo cuenta escalaciones formales, así que no se
   disparó.
2. **5 de 6 terminales ociosas.** 7 de los 11 items despachables no tienen módulo, y los de
   "footprint desconocido" se corren de uno en uno. #28, también sin módulo, ocupaba ese único
   carril (`circuito-despacho-2026-10-23.log`: "wt-2..wt-6 ociosa — footprint_desconocido").
3. **10 reclamos fantasma.** #487 y #535–#543 están `en_progreso` sin `worker_sid` desde el
   16/17-oct. `reap-stuck` no los ve porque filtra `whereNotNull('worker_sid')`. Tienen ocupados
   los módulos Clientes y Facturación y frenan a #482, #483 y #490.
4. **22 items nivel C terminados esperando merge de Irving.** Detrás de ellos hay 11 bloqueados por
   dependencia: 10 de CRM-E esperan a #598/#601/#604, y #622 espera a #620/#623.
5. **Items ya terminados que siguen abiertos**, p.ej. #579/#580/#581 (en main desde V1.68).
6. **Nadie es dueño del avance.** `JarvisService::tick()` solo resuelve consultas y sella
   estimaciones; `JarvisCommand` dice "NO reparte trabajo".

**Hecho en la sesión:**
- #28 se sacó del pool (`excluir_pool_automatico=true` + `motivo_bloqueo` con la pregunta
  pendiente para Irving). Es reversible: quitar el flag.
- Se creó **#625** («JARVIS dueño del avance…»), urgente, `pendiente_revision`, con el diagnóstico
  completo en `description` y el plan en 4 fases en `prompt`: vueltas vacías, reclamos fantasma,
  items sin módulo o terminados sin cerrar, y seguimiento visible con merges ordenados por
  desbloqueo. Respeta las fronteras duras y no crea un segundo despachador.

**Sin tocar a propósito (requieren decisión):** los 10 reclamos fantasma de Facturación/Clientes
(pueden ser trabajo de una sesión humana; es frontera de dinero), los 22 merges (son de Irving) y
`roadmap:clasificar-items` (en dry-run asignaría módulo a 118 items de un jalón, lo que equivale a
#589, que espera merge).

## 2026-10-23 20:50 — Se asignan los módulos faltantes (`roadmap:clasificar-items`)

**Respaldo previo:** `storage/app/circuito/backup-roadmap_items-modulo-priority-pre-clasificar-20261023_204308.json`
(id, modulo y priority de las 623 filas). Es la BD de dev, no producción. Lo autorizó en sesión quien
pidió el trabajo.

**Antes de correrlo:** el comando usa una lista fija de id → módulo armada el 2026-07-14. Se comprobó
que los 16 items abiertos que cambiaría correspondan por título al módulo asignado, y todos
correspondían (son items de mayo y junio que conservan su id). Los ids reconstruidos del 10-sep que
ya tenían módulo no se tocan, porque el comando no pisa valores.

**Resultado:** modulo en 118 items y priority en 14. Quedan 5 sin módulo: #533, #595, #596, #597 y
#615. Efecto secundario: `updated_at` de esos 118 quedó en 20:43, aunque las fechas de cierre
(`completed_at`) no cambian. En la ronda siguiente el repartidor mandó #32 a wt-3 y #10 a wt-4 en
paralelo con #624 en wt-2; antes iban de uno en uno.

**Además:** con #28 fuera del pool, las terminales cerraron #9, #18, #81 (merge `a0276d86`) y #85
entre 20:36 y 20:39. Irving aprobó #625 a las 20:42. wt-1 entregó la fase 1 en la rama
`circuito/item-625-…` (5100cd0e, espera merge de Irving) y abrió #626 y #627 para las fases 2 y 3.
En la revisión previa al merge se encontró que `marcarFantasmas()` marca solo #487 y #535–#543 como
trabajo humano, lo que libera Facturación para #482, #483 y #490. Quedó anotado en
`comentarios_claude` de #625.

## 2026-10-23 20:50 — Se liberan los 10 reclamos fantasma de Facturación y Clientes

Ya traían `en_desarrollo_humano=true` y `excluir_pool_automatico=true` puestos a mano y el log vacío,
pero como seguían `en_progreso`, `modulosEnVuelo()` contaba Facturación y Clientes como ocupados.
- **#535–#543 (FR-01…FR-09):** se cerraron como `completado`, porque su `merge_commit` ya está en main
  desde el 17-oct (se verificó cada uno con `git merge-base --is-ancestor`). Cada item lleva una nota
  en `comentarios_claude` con su hash. Su `completed_at` quedó con la hora del cierre, no la del merge.
- **#487:** la rama `feat/clientes-color-estado` trae 2 commits que no están en main (ec2565c6 y
  f23c393e). Se estacionó para merge de Irving (`requiere_irving` + `esperando_merge_irving` +
  `decision_resuelta`); puede chocar con main.
- Resultado: no queda ningún `en_progreso` sin terminal. En la ronda siguiente wt-1 tomó #482 y wt-2
  tomó #490, que es el tope de 2 por módulo. #483 entra cuando uno de los dos termine.

## 2026-10-23 21:05 — Revisión de los 40 items fuera de la cola; se aplican los grupos 1 y 2

**Hallazgo principal:** 11 de los 40 no estaban atorados. Una terminal los investigó y concluyó
"sin código" (ya en main, no reproducible o premisa falsa). Al cerrarlos, el gate
`verificarCierre` los regresó a `aprobado_irving` + `excluir_pool_automatico` porque la terminal no
llenó `cierre_sin_codigo_motivo` (sin rama ni merge) ni `sin_merge_esperado` (rama sin commits). El
log de cada uno lo muestra: `cierre_incompleto` seguido de `flags excluir_pool`. Esto seguirá
pasando mientras el prompt de las terminales no diga cómo se cierra un item sin código; conviene
sumarlo a #626.

**Grupo 1 — cerrados como `completado` (14):**
- **Con `cierre_sin_codigo_motivo`, o `sin_merge_esperado` si tenían rama sin commits:** #17, #37,
  #75, #103, #132, #138, #490, #583, #591 y #614. Antes se verificó que los commits que citan estén
  en main: ddeca79d, 5534a437, 7d06e59f, f93e4a19 y d87747e5.
- **Con `merge_commit`, porque el trabajo entró a main por una sesión:** #574 (f5e3397c, `sin_ui`),
  #579 y #580 (3636ffd3) y #581 (873ab9a2), estos tres con enlace
  `/configuracion/envios-automaticos`.

**Grupo 2 — estacionados para merge de Irving:**
- **#610:** rama `circuito/item-610-flotas-ia-2-prediccion-de-proximos-ser`, 1 commit (2842762d).
- **#496:** el arreglo estaba en dos ramas de rescate, una de wt-6 (7039b86f) y otra de wt-1
  (fc6c3b30), y el item apuntaba a una rama de otro item viejo. Se pasó 7039b86f a la rama limpia
  `circuito/item-496-monitoreo-env-config-raiz` (aee8daa7) desde main. En main,
  `config:auditar-env` marca solo esa línea y la rama la quita; `config('monitoreo.auto_seed_demo')`
  sigue dando null.

**Sin tocar:**
- **Grupo 3 (13):** esperan algo de Irving o una acción fuera del circuito: #28, #47, #82, #495,
  #503, #514, #515, #517, #522, #523, #524, #533 y #544.
- **Grupo 4 (11):** Irving los aprobó pero siguen excluidos: #545–#553, #576 y #577. Se le pregunta
  antes de regresarlos a la cola.

**Resultado:** 94 abiertos de 630.
