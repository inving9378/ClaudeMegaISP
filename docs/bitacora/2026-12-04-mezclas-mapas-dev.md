# Mezclas a dev de las ramas de mapas listas (4-dic)

## 2026-12-04 23:39 — Lote 2418/2423/2432/2433/2434 en main de dev

Pedido de Irving vía Cowork (22:51, dev): mezclar una a la vez las ramas listas de mapas. Criterio:
- cierre hecho;
- pruebas verdes;
- sin choque;
- aprobado_irving.

Cada mezcla se hizo con `merge.lock` tomado y `git branch --show-current` = main. Después de cada una corrieron:
- las 39 pruebas de pantalla del Mapa de Red;
- las pruebas que tocaba la rama;
- `RendimientoApiTest`;
- `node --test tests/js/*.test.mjs`.

Si fallaban, `reset --keep` al commit anterior.

Rendimiento de referencia en main antes de empezar: 7/7. projects 5023.5 KB, configuracion_site 124.2,
configuracion_site_ligero 124.4, estructura_site 8.4, con las mismas consultas que la base de #1247.

| Item | merge_commit | Pruebas | Rendimiento | Estado del item |
|---|---|---|---|---|
| #2418 paneles «Entrada» tras clave | 1ed1b3fdf | 214 verdes | igual a la base | completado |
| #2423 franja de drops (clave apagada) | 38860c762 | 214 verdes | igual a la base | paraguas: cierra con #2426 |
| arreglo de prueba de #2418 | 198275179 | 14 verdes (CajaEmpalmes*) | — | — |
| #2432 caja de servicio vista Banderas (clave apagada) | 2746777ed | 223 verdes | mismas consultas; +0.1/+0.2 KB en 4 medidas | paraguas: cierra con #2435; compuerta pendiente de Irving |
| #2433 mapa a la altura de la ventana | d6f118742 | 214 verdes | igual a la base | completado |
| #2434 barra nueva (clave apagada) | b50f27d54 | 214 verdes | igual a la base | paraguas: cierra con #2437 |

Node quedó en 100/101 en todas. La única falla es la del morado, que ya existía.

**Tropiezo:** el primer intento de #2432 (23:16) se deshizo solo. `CajaEmpalmesApiTest` comparaba la lista
exacta de `caja_empalme`, y #2418 le había agregado `mostrar_paneles_entrada`. Esa prueba no corrió al mezclar
#2418 porque la rama no la tocaba. Se arregló en la rama `fix/2418-prueba-lectura-caja-empalme` (198275179) y
#2432 entró al segundo intento.

**Pausadas** (motivo anotado en el log de cada item como `mezcla_pausada`; no se les cambió el estado):

| Item | Motivo |
|---|---|
| #2422 | Choca con #2432 en `ServiceBoxConfiguration.vue`. |
| #2435 | Choca con #2432 en `ServiceBoxConfiguration.vue`. |
| #2426 | q2 y q3 son de Irving y no tienen opción elegida. |
| #2428 | q2 (cómo se modela el origen del drop) es de Irving y está sin elegir; la rama no usa ninguna de las dos opciones. |
| #2430 | Guarda la longitud del drop en `mapared_enlaces_servicio`, mientras #2428 la guarda en `mapared_drops`. Va junto con #2428. |
| #2419 | Es paraguas de #2422; su rama es solo bitácora. |
| #2424 | Es paraguas con hijos abiertos (#2425 → #2428-#2431); su rama es solo bitácora. |

**No se tocaron:**
- #2429, #2431 y #2436, porque están en requiere_irving;
- #2395 y #2380, que siguen con freno;
- #2427, que es de Inventario y no de mapas.

**No se aplicó ninguna migración:** las dos del lote son las de #2428 y #2430, que quedaron pausadas.

**8081:** monta las 5 ramas y está compilado (23:32). El detalle está en la bitácora del 8081.

**El 80 no se compiló:** su JS sigue siendo el anterior.

**Revertir una mezcla:** `git revert -m 1 <merge_commit>` en main de dev.
