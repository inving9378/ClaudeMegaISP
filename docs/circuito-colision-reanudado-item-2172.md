# #2172 — `colision_reanudado` devuelve a la cola un item con su vuelta viva

Diagnóstico y propuesta, solo dev, solo lectura. **No se cambió el orquestador.**

## Causa

`RoadmapCircuitoService::reanudarColisionesResueltas()` (lo llama `SchedulerCommand` cada minuto,
tras `detectarColisionesEnVuelo()`) decide solo mirando al **ganador**. Si la colisión está
«resuelta», al perdedor le borra la marca y `worker_sid` y lo regresa a `aprobado_*`.

- No mira al **perdedor**: ni `worker_sid`, ni `slotLibre()`, ni `circuito_live:wt-N`, ni el
  registro de PID.
- La pausa no mata ni detiene la vuelta. El agente se entera solo si corre `circuito:estado-item`
  o `circuito:integrar`; si la marca ya se quitó, lee «libre» y sigue editando.
- Con el item aprobado, sin marca y sin dueño, el candado de reclamo lo ve libre y otra terminal
  lo toma. La rama sigue abierta en el worktree de la primera.

### Variante: pausa y reanudación en el mismo ciclo

La cláusula de #983 da por resuelta la colisión si el ganador tiene `excluir_pool_automatico`,
aunque esté `en_progreso` con su vuelta viva. #2176 quedó así a las 23:37 del 26-nov (retención de
la guardia sobre un item en curso): #2174 se pausó y reanudó a las 23:39, 23:40, 23:41 y 23:42, y
wt-2 lo reclamó cuatro veces con wt-3 trabajándolo.

## Cuántas veces (logs de vuelta del 13-nov 01:02 al 27-nov 22:39)

Fuente: 836 archivos `vuelta-*.log` (1591 vueltas por item, de «modo POR-ITEM» a «fin de la
vuelta»; sin fin, la fecha del archivo) cruzados con el `log` de cada item.

| Medida | Valor |
|---|---|
| Eventos `colision_reanudado` en todo el historial | 265 (166 items) |
| Eventos dentro de la ventana de logs | 230 |
| …emitidos con una vuelta del item todavía viva | **61** (49 items) |
| Arranques de una 2ª terminal con la 1ª viva (todas las causas) | 56 (38 items) |
| …precedidos por `colision_reanudado` | **40** (34 items), 11 261 s simultáneos (≈3 h 8 min) |
| …precedidos por `timeout_reanudable` | 10 |
| …`vuelta_con_avance_sin_cierre`, `devuelto_al_pool` o sin evento | 6 (no diagnosticados) |

Ejemplos del item: #2169 (26-nov 22:07, wt-1 viva, entra wt-2, 224 s), #2161 (22:14, 426 s) y
#2174 (23:39–23:42, cuatro veces).

Los 10 de `timeout_reanudable` vienen de items que ya tenían un duplicado (#1571, #1865, #1967,
#1976, #2020, #2057, #1993). `circuito:parquear-timeout` no recibe `--sid` (a diferencia de
`cerrar-vuelta` y `soltar-claim`): cuando una vuelta duplicada vence, puede soltar el reclamo de la
otra y encadenar un tercer arranque.

## Propuesta (no aplicada)

1. **Conservar el reclamo si el dueño sigue vivo.** En `reanudarColisionesResueltas()`, antes de
   reiniciar: si el item está `en_progreso`, tiene `worker_sid`, `slotLibre(sid)` es falso y el
   registro `jarvis/pids/<sid>.json` apunta a ese item (o no se puede leer), solo quitar
   `colision_pausada_por/at` y anotar `colision_levantada_vuelta_viva`. Estado y `worker_sid`
   quedan. Al terminar la vuelta deciden `cerrar-vuelta`, `parquear-timeout` o `soltar-claim`, como
   hoy; si algo quedara colgado, `reap-stuck` lo suelta cuando el slot queda libre.
   El registro de PID es necesario porque en pool continuo el flock sigue tomado al pasar a otro item.
2. **`circuito:integrar` pausado:** no borrar `worker_sid` ni regresar el estado mientras ese mismo
   dueño siga vivo (hoy abre el mismo hueco entre la pausa y el fin de la vuelta).
3. **Ganador excluido pero vivo:** que `excluir_pool_automatico` no cuente como «resuelta» si el
   ganador está `en_progreso` con vuelta viva. Corta el ciclo por minuto. Respeta la intención de
   #983 (ganador congelado sin nadie).
4. **`parquear-timeout --sid`:** no tocar el item si `worker_sid` ya es de otra terminal.

Pruebas a sumar: dueño vivo conserva reclamo; dueño muerto vuelve a la cola; ganador excluido y
vivo no libera; timeout de una terminal ajena no suelta. `ReanudarColisionesParaguasMergeadoTest`
usa `wt-9`, sin archivo de lock, así que `slotLibre` da libre y no debería cambiar.

## Relación con #2247

El cambio 1 va después de la decisión «resuelta» y no toca la cláusula de `merge_commit` (#9990567)
ni la regla de dependencia sobre paraguas mezclado. El cambio 3 sí edita esa condición: solo la
parte de `excluir_pool_automatico`; conviene que el ganador con `merge_commit` siga liberando.

## Recomendación

Aplicar 1, 2 y 4 juntos (aditivos y acotados). El 3 puede ir en el mismo cambio; sin él ya no hay
vueltas duplicadas, pero queda ruido de pausa y reanudación cada minuto en el log.
