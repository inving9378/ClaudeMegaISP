## 2026-12-04 14:46 — Circuito: foco del pool en Mapa de Red e Inventario; se corta la cascada de descomposición

Pedido de Irving: que el circuito gaste tokens solo en lo que corresponde. Solo dev; producción no se tocó.

### 1. Fuera del pool (mecanismos existentes, por item)
No hay filtro de módulos para el pool: `modulos_manuales` es del auto-merge y `auditor.excluir_modulos` es del auditor.
Se usaron los dos frenos por item que ya existen:
- `excluir_pool_automatico=1`.
- `automatizacion_override='manual'`. Es el freno «retenido por una persona» (#2155): lo respetan el reclamo, el destrabe y toda aprobación automática, y «Quitar el freno y aprobar» no lo borra.

| Item | Por qué | Antes |
|---|---|---|
| #2352, #2353, #2354, #2355 | VoIP: lo atiende Romelio en su terminal | excl=0, hereda |
| #67 | CobranzaBlaster (único vivo) | excl=1, hereda |
| #1133 | Firebase: espera credenciales de Irving | excl=0, hereda |
| #2394 | Arreglo del estimador (abajo): fuera del foco, lo decide Irving | excl=0, hereda |

Cada item guarda en su `log` el evento `fuera_del_pool_foco` con los valores de antes.
Aviso: un item nuevo de VoIP o CobranzaBlaster sí entraría al pool, porque no hay filtro por módulo. Hay que marcarlo igual al crearlo.

### 2. Prioridad en la cola
- `urgente=1` (el botón 🔥 de la Torre, solo cambia el orden) en 25 items de Mapa de Red e Inventario: 2307, 2314, 2315,
  2316, 2321, 2343, 2348, 2349, 2360, 2365, 2366, 2367, 2368, 2370, 2374, 2376, 2377, 2381, 2383, 2384, 2386, 2387, 2388, 2389, 2390.
  Ninguno era urgente antes; el log de cada uno tiene el evento `urgente_foco`.
  - Sin urgente a propósito: #2380, #2382 y #2385 repiten trabajo ya hecho (#2305 ya está en main y en el 8081; las
    ramas 2318, 2324, 2331, 2332, 2333, 2337 y 2338 ya están en `preview/mapa-y-marketing`; #2385 es lo que hizo #2350).
  - Tampoco #2345, cuya rama está completa y espera la revisión de Irving (corrió 2 veces seguidas), ni #2342, cuyo trabajo
    (#2338) ya está en main.
- #2373 (pedido padre de Inventario con sus 3 fases abiertas): `aparcarComoParaguas()`, el mismo método de
  `circuito:cerrar-vuelta`. Antes estaba en el pool con `excluir_pool_automatico=0` y una terminal habría repetido las fases.
- #2376 (Fase 3): `depende_de=[2374,2375]`, antes null. La cola ordena el nivel A→B→C, así que la Fase 3 (B) salía antes que la
  Fase 1 (C). Ahora #2374 sube al frente por «desbloquea a otros».
- Cola resultante: #2374 (Inventario), luego Mapa de Red urgente, y al final Finanzas, IA, DevTools y CRM.

### 3. Cascada de descomposición (`circuito:cabida`)
- Desde las 14:22, casi todo item de Mapa de Red salía «NO CABE (historico_excede_umbral)» y se descomponía sin código.
  - 7 items → 15 sub-items en 5 minutos (#2378–#2392).
  - #2378 y #2379 repetían trabajo ya en main.
- Causa: `EstimadorTiempo::medianaHistorica()` mide `completed_at − trabajo_iniciado_at`, que incluye la pausa del 29-nov y la
  espera de la revisión. Daba 71,174 s para Mapa de Red/B, contra un umbral de 480 s.
- Provisional: se agregó `CIRCUITO_CABIDA_UMBRAL_SEGUNDOS=999999` al `.env` de dev, al final y sin crear archivo nuevo
  (meganet:www-data 640 y el mismo inodo). La config no está en caché y el puerto 80 respondió 200. Respaldo privado en
  `/home/meganet/circuito/respaldos/env.antes-cabida-*`.
- Comprobado: `circuito:cabida` da CABE para #2365, #2366, #2368 y #2374.
- Arreglo de fondo: item #2394 (requiere_irving, retenido).

### 4. Gasto repetido (vueltas del 15 al 29-nov: 1,323 vueltas, $658.89 de referencia; plan de suscripción)
| Causa | Vueltas | Peso |
|---|---|---|
| Avance parcial cortado por tiempo y reanudado (217 reanudaciones; cada una recarga el contexto, unos $0.29 como mínimo) | 447 | 26.5 % (unos 10 % de recarga) |
| Pausado por colisión con otro item en vuelo (214 pausas, 191 reanudaciones) | 129 | 13.8 % |
| Descompuso sin código (cabida) | 108 | 5.6 % (4-dic: 38 % de las vueltas) |
| Escaló a Irving tras gastar la vuelta | 107 | 5.4 % |
| Ya estaba hecho o duplicado | 46 | 2.3 % (4-dic: 29 %) |
| Mismo item dos vueltas seguidas sin código | 61 | 2.7 % |
| Revisor (con 2.ª opinión de Opus en 93 de 107 items), válvula y reaper (38 re-encolados) | — | menos del 1 % (unos 80 mil tokens) |

### Cómo revertir
- Fuera del pool: `UPDATE roadmap_items SET excluir_pool_automatico=<antes>, automatizacion_override='hereda' WHERE id IN (2352,2353,2354,2355,67,1133,2394)`.
  En #67, «antes» es 1; en los demás, 0. También se puede hacer desde la Torre, con el selector de automatización y «Quitar el freno».
- Urgentes: `UPDATE roadmap_items SET urgente=0, urgente_at=NULL, urgente_by=NULL WHERE id IN (<los 25 de arriba>)`, o el 🔥 de la Torre.
- #2376: `depende_de=NULL`. #2373: `excluir_pool_automatico=0` (solo si se quiere que una terminal tome el padre).
- Cabida: borrar del `.env` las 2 líneas que empiezan con «# 2026-12-04 (sesion irving)» y `CIRCUITO_CABIDA_UMBRAL_SEGUNDOS`,
  editando el archivo en su lugar (no con un Edit que lo reemplace: cambia el grupo y tumba el sitio).

## 2026-12-04 15:17 — Corrección de Irving: freno a los demás módulos (sin borrar, cancelar ni cambiar estado)

Pedido: frenar en el pool todo lo abierto que no sea Mapa de Red ni Inventario, guardando el valor previo, y que el pool
no tome otros módulos aunque se acabe el trabajo de esos dos. Aclaración posterior: el freno es solo para el pool; lo
que una persona trabaja a mano (rama o terminal que no es del pool) queda fuera.

### Filtro por módulo: no existe
- El pool (`RoadmapItem::sqlElegibleParaPool` + `scopeDespachable`) no filtra por módulo; tampoco `torre_config`.
  `jarvis.automerge.modulos_manuales` es solo de mezcla automática y `auditor.excluir_modulos` solo del auditor.
- Por eso el freno va item por item: `excluir_pool_automatico=1`, sin tocar `estado_aprobacion` ni `status`. Cada item
  lleva en su `log` el evento `freno_foco_modulo` con `antes.excluir_pool_automatico`.
- Un item NUEVO de otro módulo nace sin freno (sesiones de personas, Cowork/MCP, seguimientos de JARVIS) y el destrabe
  aprueba los `requiere_irving` en minutos: hay que frenarlo al crearlo o dejarlo en `requiere_irving` con override manual.

### Aplicado
- Frenados por el foco (32): 934, 935, 936, 1203, 1204, 1205, 1869, 2189, 2193, 2208, 2210, 2211, 2232, 2233, 2252, 2253,
  2254, 2256, 2257, 2258, 2259, 2265, 2267, 2268, 2273, 2274, 2291, 2358, 2359, 2362, 2363, 2364 (todos tenían 0).
  Lista en `/home/meganet/circuito/respaldos/freno-foco-modulo-20261204.txt` (fuera del repo).
- Frenados un momento y devueltos a su valor (20, `freno_foco_modulo_revertido`): son `solo_humano` (trabajo de personas;
  el pool ya no los toma): 1231, 1232, 1234, 1236, 1288, 1303, 1323, 1328, 1382, 1384, 1385, 1386, 1387, 1392, 1393, 1394,
  1422, 1740, 1868, 2131.
- Sin tocar: #2261 (Talento, listo-para-ver con terminal asignada; el pool no toma listo-para-ver); #1291 (módulo
  «Mapa de Red», es del foco); los 93 de otros módulos que ya tenían freno.
- Trabajo de personas: ningún item frenado tiene rama, worktree, terminal, `en_desarrollo_humano` ni candado de otra
  persona. Henry (Marketing) y David (planta externa) trabajan en sus worktrees sin item abierto de esta lista. #2358 y
  #2359 tienen la rama `fix/correo-facturas-item-2358-2359`, mezclada a main el 29-nov (V1.108): el trabajo ya está
  hecho y solo falta cerrarlos. #2362 tiene `ia/padre-base-conocimiento`, mezclada el 3-dic y firmada «Irving MegaISP».
- Pool después: solo Mapa de Red (22 despachables) e Inventario (2).
- Auditor APAGADO (`torre_config.auditor_activo` 1 → 0, vía `TorreConfigService::update`): con la cola bajo 3 sale a
  buscar trabajo en todos los carriles (Talento, Finanzas…) y sus hallazgos nivel A se despachan solos. La compuerta
  «Auditor» queda en ámbar con el botón «Encender el auditor».
- Barrido sin disparo: `CIRCUITO_BARRIDO_RACHA_MIN=999999` agregada al final del `.env` de dev (mismo inodo y grupo
  www-data; respaldo privado en `/home/meganet/circuito/respaldos/env.antes-barrido-*`). El barrido no mira
  `auditor_activo` y con la cola en 0 exploraría cualquier módulo.
- #2375 (Inventario Fase 2): `depende_de` null → [2374] (evento `depende_de_foco`). Usa la tabla de miembros de la
  Fase 1: ahora se encadena sobre la rama de #2374 en vez de arrancar de main sin ella; su mezcla espera a #2374.

### Inventario (#2373–#2376)
- #2373: paraguas (lo aparqué al mediodía); no se aprueba, se cierra cuando cierren sus fases.
- #2374: una terminal lo terminó 14:47–14:53 (rama `circuito/item-2374-inventario-fase-1-lista-de-miembros-p`,
  2 commits, 10 archivos, migración `create_inventory_store_members_table` + permiso «Ver todos los almacenes», prueba
  `AccesoAlmacenTest`). Es nivel C: espera el merge de Irving (`esperando_merge_irving=1`). No sale en «Tu bandeja»
  (esa lista es de decisiones); sale en la Torre en «🔀 Esperan tu merge» y en la pestaña «Para mergear»
  (`/releases?tab=integracion`), botón «✓ Mergear a dev». La mezcla NO corre `migrate`: después hay que correr
  `php artisan migrate` y `php artisan permission:cache-reset` en `/var/www/megaisp`; hasta entonces la lista de
  almacenes falla para quien no es administrador (`accesiblesPara` consulta la tabla nueva).
- #2375: aprobado por Irving 14:45; despachable, ahora encadenado a #2374.
- #2376: espera a #2374 y #2375.

### Revertir
- Freno: por cada id de `freno-foco-modulo-20261204.txt`, `excluir_pool_automatico` = `antes` del evento
  `freno_foco_modulo` de su log (en los 32 era 0).
- Auditor: Torre → Configuración → auditor activo, o el botón «Encender el auditor» de la compuerta.
- Barrido: borrar las 2 líneas del final del `.env` de dev (comentario + `CIRCUITO_BARRIDO_RACHA_MIN`), sin cambiar su grupo.
- #2375: `depende_de` = null.

## 2026-12-04 18:56 — Auditor y barrido encendidos, limitados a Mapa de Red e Inventario; frenos de revisión

Pedido de Irving (vía Cowork, 4-dic). Solo dev.

- No existía forma de limitar por módulo: el auditor y el barrido toman su lista de
  `AuditorService::modulosCandidatos()` (carriles fijos de `config/circuito.php`, sin MapaRed).
  Se agregó `circuito.auditor.solo_modulos` (env `CIRCUITO_AUDITOR_SOLO_MODULOS`): si se define,
  reemplaza a los carriles; vacío = como antes. Rama `foco/auditor-solo-modulos` (`43baa66c7`),
  mezclada a main de dev en `4c537a500`; prueba `tests/Feature/Roadmap/AuditorSoloModulosTest.php` 4/4.
- `.env` de dev (mismo inodo, meganet:www-data 640; respaldo
  `/home/meganet/circuito/respaldos/env.antes-auditor-solo-modulos-*`):
  - se quitaron las 2 líneas del freno del barrido (`CIRCUITO_BARRIDO_RACHA_MIN=999999`); vuelve a regir
    la línea 203 de antes (`=0`);
  - se agregaron 2 líneas: comentario + `CIRCUITO_AUDITOR_SOLO_MODULOS=MapaRed,Inventario`.
- `torre_config.auditor_activo` 0 → 1 (TorreConfigService).
- Verificado: `modulosAAuditar()` = [MapaRed, Inventario]; el barrido elige MapaRed; `circuito:auditor --forzar`
  (dry-run) escanea solo esos 2 y crearía 5 items mecánicos de MapaRed. Fuera de esa rotación el auditor
  solo crea, si la flota se para por dependencias, un aviso para Irving en «Roadmap / Circuito CC».
- Frenos (solo `excluir_pool_automatico`, sin cambiar estado, evento en el log):
  - #2395 y #2380 (`freno_revision_8081`): cambiarían la rama del 8081 mientras Irving revisa;
  - #2418 (`freno_espera_dibujo_irving`): Irving lo dejó en requiere_irving a propósito; sin freno el
    destrabe lo aprobaría solo.
- Revertir:
  - auditor: Torre → Configuración → apagar (o `auditor_activo=0`);
  - límite por módulo: borrar las 2 líneas de `CIRCUITO_AUDITOR_SOLO_MODULOS` del `.env` (sin el límite,
    con el auditor encendido vuelve a recorrer TODOS los módulos);
  - barrido: volver a agregar `CIRCUITO_BARRIDO_RACHA_MIN=999999` al final del `.env` (con `>>`);
  - código: `git revert -m 1 4c537a500` (sin el env no cambia nada);
  - frenos: `excluir_pool_automatico=0` en #2395, #2380 y #2418.
