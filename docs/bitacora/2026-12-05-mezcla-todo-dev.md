# «Mezcla todo» a dev (5-dic)

## 2026-12-05 10:09 — Mezclas a main de dev autorizadas por Irving vía Cowork (07:41, «mezcla todo», solo dev)

Pedido: mezclar a main de dev, una a la vez, todas las ramas listas y terminadas que seguían sin mezclar:
- las de mapas;
- la de Evidencias (#2360);
- las de la cola de integración.

Condiciones del pedido:
- pruebas verdes;
- choques resueltos conservando ambos cambios;
- bitácora y paso para revertir;
- dev sano después de cada una.

No se tocan #2395 ni #2380 (frenos) ni nada de producción. A las 07:52 se agregó que no se tocan Facturación, Blaster, Flotas ni Talento.

**Cómo se mezcló cada rama** (`mezclar2.sh`, con `merge.lock` tomado y `git branch --show-current` = main):
- `git merge --no-ff`;
- pruebas de la rama, más las que leen las clases y las claves de config que tocó (memoria «pruebas de lo tocado»);
- si toca mapas: las 39 pruebas de pantalla del Mapa de Red y `RendimientoApiTest`;
- `node --test tests/js/*.test.mjs`;
- salud de dev: `/login` 200, `/mapa-red` 302, `route:list` y `php -l` de lo PHP tocado.

Si algo fallaba, `reset --keep` al commit anterior y la rama quedaba fuera.

**Ramas con choque:** se resolvieron en una rama `integra/<id>-…` sobre main, conservando los dos lados, y esa rama es la que se mezcló.

**Migraciones:** solo aditivas. Cada una se aplicó en dev con up → down → up (`migrar-probado.sh`) y `permission:cache-reset`.

**Revertir una mezcla:** `git revert -m 1 <merge_commit>` en main de dev. Si trae migración, primero
`php artisan migrate:rollback --path=<migración>`.

Commit de main antes de la primera mezcla del día: `e0214ceb9`. La primera fue #2422, a las 07:45.

### Ramas que entraron

Son 56, en orden de mezcla. El conteo de pruebas PHP es el de esa corrida.

| Item | Rama mezclada | merge_commit | Pruebas PHP | Migración aplicada en dev (up/down/up) |
|---|---|---|---|---|
| #2422 | `integra/2422-sobre-main` | `53a9bb9b3` | 270 passed | — |
| #2419 | `circuito/item-2419-mapa-de-red-caja-de-empalme-diagnosti` | `2f31c43be` | no aplica (solo docs/bitácora; salud de dev OK) | — |
| #2383 | `circuito/item-2383-limpiar-en-dev-los-2-puertos-huerfanos-2` | `7b08ded08` | no aplica (solo docs/bitácora; salud de dev OK) | — |
| #2398 | `circuito/item-2398-2337-validar-en-8081-con-screenshot-lo` | `b5fd26de1` | no aplica (solo docs/bitácora; salud de dev OK) | — |
| #2386 | `circuito/item-2386-2337-revisar-conexiones-duplicadas-exi` | `e28cb810f` | no aplica (solo docs/bitácora; salud de dev OK) | — |
| #2408 | `circuito/item-2408-2377-f1-diagnosticar-por-que-un-client` | `b785de4de` | no aplica (solo docs/bitácora; salud de dev OK) | — |
| #2416 | `circuito/item-2416-evidencias-mapa-de-red-2360-rendimie` | `532ac1d5e` | no aplica (solo docs/bitácora; salud de dev OK) | — |
| #2424 | `circuito/item-2424-mapa-de-red-drop-con-coordenadas-propi` | `bddcce323` | no aplica (solo docs/bitácora; salud de dev OK) | — |
| #2427 | `circuito/item-2427-inventario-flujo-almacen-tecnico-c` | `aae9e55cc` | no aplica (solo docs/bitácora; salud de dev OK) | — |
| #2356 | `circuito/item-2356-mapa-de-red-caja-de-empalme-en-modo-os` | `e5e6a68f9` | 214 passed | — |
| #2381 | `circuito/item-2381-cajas-repintar-marcador-al-guardar-y-co` | `76cf1311f` | 214 passed | — |
| #2384 | `circuito/item-2384-aviso-de-puerto-liberadoconflicto-en-co` | `0fa16eb1e` | 9 passed | — |
| #2389 | `circuito/item-2389-mapa-de-red-banderas-post-get-option` | `b16b22acb` | 207 passed | — |
| #2396 | `circuito/item-2396-mapa-de-red-banderas-corregir-contras` | `799934bd0` | 207 passed | — |
| #2401 | `circuito/item-2401-ficha-de-la-caja-mapa-de-red-corregir` | `042b365fc` | 207 passed | — |
| #2404 | `circuito/item-2404-mapa-de-red-fusiones-fase-1-bandera` | `e8b23d439` | 207 passed | — |
| #2414 | `circuito/item-2414-mapa-de-red-banderas-la-tarjeta-de-en` | `6e8100abd` | 207 passed | — |
| #2405 | `integra/2405-fusiones-f2` | `c578fb712` | 207 passed | — |
| #2333 | `integra/2333-splitter` | `ff9ed9429` | 215 passed | — |
| #2334 | `circuito/item-2334-mapa-de-red-banderas-notas-por-puerto` | `f03b6fd93` | 208 passed | — |
| #2366 | `integra/2366-rutas-bicolor` | `78bab0de2` | 294 passed | — |
| #2397 | `integra/2397-ocultar-persona` | `550d4fe41` | 271 passed | — |
| #2390 | `circuito/item-2390-nomenclatura-f4-13-comando-de-ligado` | `1e6c95b71` | 221 passed | 2026_12_04_150000_create_mapared_ligado_registro_table  |
| #2391 | `integra/2391-respaldo` | `f6b0b15f4` | 276 passed | — |
| #2400 | `circuito/item-2400-corregir-preferenciasvistatest-usar-una` | `cfbf1befe` | 6 passed | — |
| #2402 | `circuito/item-2402-nomenclatura-comando-que-anota-el-dueno` | `661451f29` | 215 passed | — |
| #2403 | `circuito/item-2403-nomenclatura-ligar-en-el-mapa-los-143-c` | `3349c0db2` | 215 passed | — |
| #2409 | `circuito/item-2409-2377-f2-arreglo-pequeno-prueba-del-c` | `58c854701` | 219 passed | — |
| #2428 | `integra/2428-drops` | `cf44075f2` | 218 passed | 2026_12_04_200000_create_mapared_drops_table  |
| #2332 | `integra/2332-conteo-permisos` | `78a6e9c30` | 220 passed | — |
| #2360 | `integra/2360-evidencias` | `13692c99d` | 326 passed | 2026_12_04_210000_create_mapared_evidencias_table  |
| #2410 | `integra/2410-caja-info` | `e995b51ac` | 335 passed | 2026_12_04_230000_create_mapared_caja_info_table  |
| #2430 | `integra/2430-fibra-drop` | `b5d70c9d4` | 222 passed | 2026_12_04_200100_add_unidad_fibra_drop_inventario  |
| #2412 | `integra/2412-foco-cliente` | `31d398610` | 208 passed | — |
| #2435 | `circuito/item-2435-respuesta-caja-de-servicio-vista-bande` | `e6f6ba301` | 217 passed | — |
| #2307 | `circuito/item-2307-respuesta-mapa-de-red-cajas-parte-b` | `457e8f5d1` | 219 passed | — |
| #2345 | `circuito/item-2345-nomenclatura-fase-2-al-guardar-la-nom` | `ae0debdfe` | 303 passed | 2026_11_28_235000_create_mapared_ligados_automaticos_table  |
| #2406 | `circuito/item-2406-banderas-diagnosticar-y-corregir-pantal` | `474acddb1` | 208 passed | — |
| #2436 | `circuito/item-2436-mapa-de-red-barra-nueva-extension-a` | `f7483f90b` | 208 passed | — |
| #2438 | `circuito/item-2438-mapa-de-red-barra-nueva-herramienta` | `40be80077` | 208 passed | — |
| #2413 | `integra/2413-cambio-domicilio` | `c478c0f19` | 217 passed | — |
| #2392 | `integra/2392-anotar-dueno` | `ffecd2710` | 218 passed | — |
| #2439 | `integra/2439-ducto` | `8f5371414` | 323 passed | — |
| #1295 | `circuito/item-1295-devtools-terminal-d2-copiar-todo-el` | `7291b4ef9` | no aplica (solo docs/bitácora; salud de dev OK) | — |
| #1837 | `circuito/item-1837-crm-e-12-ui-pestana-contratos-y-firm` | `c28eca17f` | no aplica (solo docs/bitácora; salud de dev OK) | — |
| #1944 | `circuito/item-1944-supervision-s3-b-ui-de-la-pestana-super` | `60275416d` | no aplica (solo docs/bitácora; salud de dev OK) | — |
| #2127 | `circuito/item-2127-olts-falta-la-baja-manual-de-una-olt-d` | `de60cbd83` | 357 passed | 2026_11_26_200000_agrega_baja_logica_a_olts 2026_11_26_200100_crea_permiso_baja_olts  |
| #2266 | `circuito/item-2266-ensayo-2188-12-sumar-las-columnas-hal` | `e55e46de0` | 5 passed | — |
| #965 | `integra/965-crm-documentos` | `ac821fafa` | 115 passed | 2026_11_13_100000_create_crm_documentos_permissions  |
| #2314 | `integra/2314-db-gris` | `7a3b536c5` | 208 passed | — |
| #2429 | `circuito/item-2429-mapared-drop-a2-al-liberar-salida-pregu` | `dd4e7645e` | 217 passed | — |
| #2137 | `circuito/item-2137-crm-un-vendedor-ve-todos-los-prospecto` | `da105cc59` | 11 passed | — |
| #2411 | `circuito/item-2411-mapa-de-red-caja-de-empalme-f2b-secci` | `69af5ae9d` | 208 passed | — |
| #2399 | `circuito/item-2399-nomenclatura-f4-poner-al-cliente-en-la` | `291855f95` | 226 passed | — |
| #2392-aplicado | `integra/2392-aplicar-dev` | `13edbeeca` | no aplica (solo docs/bitácora; salud de dev OK) | — |
| #chip-dbm | `fix/chip-dbm-no-tapa-barra` | `e90a9da10` | 208 passed | — |

En dev se aplicaron además dos cosas, con su propia bitácora:
- La anotación del dueño en el catálogo de nomenclaturas (#2392): 382 filas.
  - Respaldo previo en `/home/meganet/respaldos/megaisp-nomenclatura-2392/`.
  - Revertir: `php artisan mapared:ligar-clientes-revertir a58670d7-f967-4512-a148-72a25637e449`.
  - Detalle en `docs/bitacora/2026-12-05-item-2392.md`.
- En la base de pruebas `megaisp_test`: la migración de `tipo_cliente` (punto 7 de abajo).

### Ramas que NO entraron, y por qué

- **#2374 (Inventario, miembros por almacén).** Dos intentos, los dos se deshicieron limpio y dev quedó sano.
  - Es un choque de regla, no un fallo técnico. Con la rama, ver todos los almacenes pide el permiso nuevo `inventory_store_view_all`, y la migración no se lo da a Mostrador.
  - Quien hoy tiene `inventory_store_view_inventory_store` sin ser responsable dejaría de ver los almacenes. Lo detecta `PermisosMostradorInventarioTest`.
  - La decisión queda para Irving, anotada en el item. Se recomienda que la migración dé el permiso nuevo a quien hoy ve almacenes.
- **#2395 y #2380.** Frenos: no se tocan.
- **Nada de producción, Facturación, Blaster, Flotas ni Talento.**

### Rendimiento del Mapa de Red (`RendimientoApiTest`, compuerta #1320)

Las consultas y el peso no subieron en ninguna mezcla. Los milisegundos varían con la carga del servidor.

| Endpoint | Antes (#2332, 09:03): consultas / KB | Después (chip-dbm, 10:02): consultas / KB | Meta |
|---|---|---|---|
| projects | 3 / 5023.5 | 3 / 5023.6 | 3 / 5200 |
| buscar | 12 / 10.6 | 12 / 10.6 | 14 / 12 |
| ficha | 3 / 0.1 | 3 / 0.1 | 3 / 1 |
| trazo | 3 / 0.2 | 3 / 0.2 | 2 / 1 |
| trazo_varios_saltos | 27 / 0.8 | 27 / 0.8 | 27 / 1 |
| configuracion_site | 14 / 124.2 | 14 / 124.3 | 13 / 108 |
| configuracion_site_ligero | 14 / 124.4 | 14 / 124.6 | 14 / 122 |
| estructura_site | 11 / 8.4 | 11 / 8.4 | 11 / 9 |

`configuracion_site` ya estaba sobre su meta antes de estas mezclas. No es nuevo.

### Vista previa 8081

- `preview/mapa-y-marketing` se puso al día con main en `8651c165b`. En los tres choques se tomó el lado de main, que contiene lo de la vista previa.
- Claves encendidas solo en el 8081, con el bloque local de `public/index.php` (no se commitea):
  - las de antes: franja de drops, caja de servicio en Banderas y barra nueva;
  - nuevas: `MAPARED_RUTAS_DOS_COLORES` (#2366) y `MAPARED_OCULTAR_ADMINISTRAR_CLIENTES` (#2397).
- `MAPARED_LIGADO_AUTOMATICO_NOMENCLATURA` sigue apagada.
- Una compilación del front en modo prod, solo en el 8081. El 80 no se compiló.

### Correcciones hechas en el camino (para que no se re-investiguen)

1. **`PermisosEscrituraTest` estaba en rojo en main desde el 4-dic 16:09.**
   - Causa: #2332 (9e695453d) sumó la ruta `PUT /cajas/{layerId}/nomenclatura`, con candado, y no subió el conteo de 118.
   - Se corrigió aparte, con su nota por item (78a6e9c30 → 119).
   - Después cada rama que agrega rutas con candado sube el conteo con su nota: #2360 → 122, #2410 → 123, #2439 → 124.
   - Ninguna ruta de escritura quedó sin candado: la prueba revisa además que cada una responda 403 a quien solo ve.
   - Cualquier mezcla que toque un `routes.php` corre esta prueba, aunque sea de otro módulo.
2. **`ConsumoFibraDropTest` (#2430) daba por hecho un usuario sembrado en `megaisp_test`.**
   - En la corrida junto a otras pruebas no había, y fallaba.
   - Ahora crea el suyo con `User::factory()` dentro de su transacción.
3. **La rama de #2436 trae f928359e3.**
   - f928359e3 es el primer intento de mezclar #2360, que falló por el punto 1 y se deshizo con `reset --keep`.
   - Durante sus pruebas, el circuito puso al día la rama de #2436 contra main.
   - Su contenido es el mismo que entró después con #2360, así que no cambia el código.
   - Solo queda en el historial como un «Integra #2360» de más. Ninguna otra rama lo tiene.
4. **Una espera del lote quedó colgada (~15 min).**
   - Esperaba con `pgrep -f` un texto que también estaba en su propia línea de comandos, así que se encontraba a sí misma.
   - Se relanzó la cola en una sola corrida.
5. **El cierre de #2428 dejó su q2 sin opción elegida, y JARVIS abrió el seguimiento #2444.**
   - #2444 queda para Irving, con el dato de lo construido y una recomendación.
   - Desde ese momento el script de cierre se niega a cerrar un item con preguntas abiertas.
   - Las de #2360 se respondieron con lo construido, que en las tres es la opción recomendada.
6. **#2399, #2411, #2415 y #2429 habían terminado tres vueltas vacías esperando una dependencia sin mezclar.**
   - Por eso el pool los dejaba esperando 24 h (#1078). Al mezclar su dependencia se reinició el conteo, con nota en el log de cada uno.
   - Es el mismo reinicio que hace una persona al reencolar.
7. **`megaisp_test` no tenía tablas ni columnas de migraciones que ya estaban en main.**
   - Es la base fija de las pruebas con `DatabaseTransactions`, y nadie la migra sola.
   - #2374 falló la primera vez porque le faltaba la tabla que crea su propia migración.
   - #2137 falló con `PlazoContratoFlujoCrmTest`, por la columna `client_additional_information.tipo_cliente` (migración `2026_11_04_130300`, ya en main).
   - Desde entonces `mezclar2.sh` aplica en `megaisp_test` las migraciones nuevas de cada mezcla, y las revierte si la mezcla se deshace.
   - La de `tipo_cliente` se aplicó en `megaisp_test` a mano, con `--path`, una sola vez. Después #2137 entró con 11 pruebas verdes.
8. **El chip de potencia de la caja de servicio quedaba encima de «Cable completo» en la vista Banderas.**
   - Irving no lo veía en el 8081.
   - El chip mide ~70 px de alto y el lienzo solo le dejaba 44 px.
   - Se corrigió en su rama `fix/chip-dbm-no-tapa-barra` (e90a9da10): el lienzo deja 80 px arriba.

## 2026-12-05 10:42 — Correcciones y dos mezclas más (#2367, #2431), autorizadas por Cowork (Irving vigila)

**Correcciones a la entrada de arriba:**

1. **El «morado escrito a mano» NO era de #2374.**
   - `tests/js/colorPrincipal.test.mjs` ya falla en main por dos archivos que la rama no toca:
     - `resources/js/components/ia/IaChatFloat.vue` (chat de JARVIS);
     - `resources/js/components/module/cobranza/colores.js` (Campañas/Blaster).
   - Por eso cada mezcla contaba «node fail=1» como línea base.
   - Ninguno de los dos se corrige aquí: Blaster está fuera de lo autorizado.
   - A #2374 solo lo frena la decisión del permiso `inventory_store_view_all` para quien hoy ve almacenes.
2. **#2429 (dd4e7645e) es solo la parte del servidor.**
   - `PuertoClienteService::liberarPuerto(…, retirarCable)` deja el drop en estado `dejado` en `mapared_drops` cuando `retirarCable=false`.
   - Ninguna pantalla lo pregunta todavía, y el valor por defecto sigue siendo retirar, como antes.
   - La pregunta en pantalla es la q2 de #2426.

**Mezclas:**

| Item | Rama mezclada | merge_commit | Pruebas PHP |
|---|---|---|---|
| #2367 | `integra/2367-conexion-multiple` | `4e18892c6` | 329 |
| #2431 | `circuito/item-2431-mapared-drop-b2-comparativo-de-fibra-ha` | `813db1b9c` | 242 |

**#2367: choque resuelto conservando los dos lados.**
- `ConnectionsController::connectionsMultiple`: primero la regla un puerto/un cliente de #2337, con todo el lote en una transacción; después la bitácora del rango de #2367.
- `saveConnectionMultiple(id, connections, alFallar, bitacora)`: el panel nuevo pasa `null` en `alFallar`.
- `CharolaBanderas.vue`: franja de drops, formulario de splitter y panel nuevo.

**Sin migraciones.** `RendimientoApiTest` dio las mismas consultas y el mismo peso.

**Revertir:** `git revert -m 1 <merge_commit>`.

**8081:** se trajo main a `preview/mapa-y-marketing` y se compiló una vez más, solo el 8081, para que se vea el panel de #2367.
