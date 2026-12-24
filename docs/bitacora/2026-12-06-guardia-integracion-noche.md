## 2026-12-06 19:25 — Guardia de integración, noche: orden de las 18:29 (Cowork, con OK expreso de Irving)

Solo dev. Nada de producción, dinero, llaves, credenciales, datos reales, GPS ni OwnScopeFilter. Las demás claves apagadas de Inventario siguen apagadas.

**1. Mezclas a main de dev, rama por rama y con pruebas:**

| Item | Commit | Qué es |
|---|---|---|
| #2549 | 04d305890 | Verificación del 80 (bitácora) |
| #2556 | 5a5817ca3 | Menú «Ítems» → Stock |
| #2555 | bdf094a5e | Capas a 1366 con el Árbol abierto |
| #2530 | 36f6be6b6 | Z2: vista solo de zonas para Vendedor. Permiso general `mapared.zona_cobertura.view`, solo up en dev |
| #2558 | 6df60fe0c | Diagnóstico de Stock (bitácora) |
| #2553 | e1cbe99ed | Guard `--env=testing` |
| #2559 | cef8e79db | Tarjeta «Inventario» de Administración → Stock |
| #2560 | 11952ee97 | Stock monta lista, filtros y modales al usarlos |
| #2550 | f1f8f1496 | Dependencia en listo-para-ver con merge en main |
| #2552 | cfbaccfbf | Reanudar pausa no reabre listo-para-ver |
| #2561 | 8d76a151d | El scheduler no hereda las claves del .env |
| #2562 | f8ffa9846 | Pruebas MergeRunner* con candados temporales |
| #2564 | 1f83df9d8 | Diagnóstico de las pruebas MergeRunner* (bitácora) |
| #2563 | 446314a11 | Verificación de los lotes 32 y 33 (bitácora) |

**Compilaciones del 80** (prod, rc=0, login 200):
- Lote 32, 18:38–18:51: #2555, #2530, #2556.
- Lote 33, 18:59–19:12: #2560.

Respaldos en `/home/meganet/respaldos/80-lote3{2,3}-*`, con `revertir-paquete-80.sh`.

**Verificación en el 80 (#2563):** los 5 puntos OK.
- Stock: 8 XHR al cargar (antes 28); cada modal trae su artículo.
- Ítems y la tarjeta abren Stock, sin 403.
- Tablero: visible en unos 7 s.
- Capas completo a 1366.
- Z2 con demo_vendedor: solo consulta.

**Tropiezo y arreglo:** #2550, #2552 y #2561 se deshicieron la primera vez.
- 2 de las fallas eran de pruebas MergeRunner* que usaban el merge.lock real, tomado por la propia mezcla.
- Las otras 7 venían de la fase 1 (#1724): leía el diff en el repo real y no en el temporal de la prueba.
- Se reintentaron corriendo esas pruebas fuera del candado y comparándolas con main. Las tres entraron.
- #2562 lo arregló de raíz; entró sin excluir pruebas (28 OK dentro del candado). #2565 se cerró como cubierto.

**2 y 3. Circuito:** #2550, #2552 y #2553 están en main. #2553 hizo primero el diagnóstico y luego el arreglo; su causa de fondo la arregló #2561. Durante la espera nadie hizo rollback de migraciones en dev: el script de mezcla de la sesión quedó solo con up.

**4. Clave del tablero (#2545):** en esta sesión directa.
- Se respaldó el .env sin mostrarlo y se encendió SOLO `INVENTARIO_TABLERO_HABILITADO`, agregada con `>>`. El .env conserva meganet:www-data 640.
- Se corrieron config:clear, route:clear y queue:restart. Sin config:cache.
- Medido en el servidor: página 700 ms; datos entre 83 y 204 ms.
- Apagar: `bash /home/meganet/respaldos/env-tablero-20261206-1832/apagar-tablero.sh`

**Pendiente de observar:** la primera vuelta lanzada después de #2561 (19:19). No ha habido ninguna porque la cola estaba vacía.

## 2026-12-07 00:52 — Orden escrita de Irving de las 22:18 (vía Cowork): claves de pantalla de Inventario y vista Cuadro | Lista

Solo dev. Las claves que envían mensajes o tocan costos y pagos siguen APAGADAS: REPORTE_SEMANAL_ENVIO_REAL, ENTREGAS_COLABORADOR, ALERTAS_MINIMO, CONTEOS_ACTIVO, COSTOS_ENABLED y COMPRAS_SEGUIMIENTO_HABILITADO.

**#2567: claves encendidas a las 22:19.** Antes, #2567 había llegado dentro de un item (21:44) y no se ejecutó: el cambio del .env exige la orden en el chat.
- Se respaldó el .env sin mostrarlo, en `/home/meganet/respaldos/env-inventario-pantallas-20261206-2219/`.
- Se encendieron FICHA_ARTICULO_COMPLETA, CARACTERISTICAS_ARTICULO, PROVEEDOR_FICHA_HABILITADO, ALMACEN_PASOS_HABILITADO, CAMBIOS_DESGASTE y ENTREGAS_HABILITADO.
- Se corrieron config:clear, route:clear y queue:restart, sin config:cache.
- Para apagar una: `bash …/apagar.sh INVENTARIO_<CLAVE>`.
- `/inventory/cambios_desgaste` sigue en 404 a propósito: necesita ENTREGAS_COLABORADOR.

**Mezclas y compilaciones:**

| Item | Commit | Qué es |
|---|---|---|
| #2573 | 817152d85 | Interruptor Cuadro \| Lista y lista compacta |
| #2574 | e22db8113 | Etiquetas «En existencia», «Por agotarse» y «Agotado» |
| #2575 | 000205fb7 | Vistas Blade de Inventario: estilos y scripts fuera de `#init-vue`, evento `megaisp:vue-montado`, spa-nav copia los `<style>` |
| #2576 | da06a7f67 | Ficha de artículo con prefijo `fda` y tema oscuro |
| #2583 | a1d368eb5 | Tablero y alta de almacén legibles en oscuro; solo Blade, con view:clear |
| #2569, #2581, #2582 | 428f722b0, 6d542cc03, 0d3665671 | Bitácoras de verificación |

- Lote 34 (22:30–22:40): #2573 y #2574.
- Lote 35 (22:55–23:05): #2575 y #2576.
- Las dos compilaciones con rc=0 y respaldo en `/home/meganet/respaldos/80-lote3{4,5}-*`.

**Verificaciones en el navegador del 80, solo lectura:**
- #2569 encontró las fallas que arreglaron #2575 y #2576. También mostró que el OK de #2563 al tablero era falso: midió antes del montaje de Vue. Desde entonces se espera a `#init-vue.__vue_app__` + 2 s.
- #2581 revisó por URL directa, en claro y oscuro: todo OK salvo el tablero en oscuro, arreglado en #2583.
- #2582 revisó por SPA: todo OK y sin fuga de estilos.

**Para Irving:** #2578, rendimiento general. app.js pesa 20 MB y tarda unos 4.6 s antes de montar cualquier pantalla; el tablero solo aporta unos 0.2 s. Es una decisión de arquitectura, retenida.

**Circuito:**
- La primera vuelta lanzada después de #2561 arrancó bien (22:21).
- #2574 arrancó sola con su previo en listo-para-ver, sin quitar la dependencia a mano: es el arreglo #2550 funcionando.
- Las cadenas de seguimientos de preguntas (#2570, #2572) se cortaron marcando `opcion_elegida` en #2567, #2570 y #2572.
