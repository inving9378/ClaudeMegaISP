## 2026-12-04 16:26 — Mezclas a main de dev autorizadas por Irving: #2374, #2350, #2331 y #2332

Orden de Irving: mezclar a dev, uno por uno, en este orden: #2374, luego #2350 (trae #2324, #2337 y #2318), luego #2331
y #2332 si no chocan. Cada uno con pruebas antes y después y con la compuerta de rendimiento. Solo dev: nada a
producción, sin push. No mezclar #2333, #2334 ni nada de Talento. Si algo choca o una prueba falla, no se fuerza.

Método por item:
1. Mezcla candidata sobre main en `/var/www/megaisp-item2350` (rama temporal `prueba/premezcla-N`).
2. Pruebas «antes» y `RendimientoApiTest` sobre la candidata.
3. Avance de main a esa mezcla bajo `/home/meganet/circuito/merge.lock`, el candado del merge-runner. Si main se
   había movido, mezcla directa sobre el main nuevo.
4. Pruebas «después» en main.
5. Cierre del item con su `merge_commit`.

Pruebas siempre por nombre de archivo. `node --test tests/js/*.test.mjs` da 100/101 en todos los casos. La que falla
(`colorPrincipal`: morado escrito a mano en `IaChatFloat.vue` y `cobranza/colores.js`) ya fallaba en main
`bb27d5ec7`, antes de cualquier mezcla.

### Compuerta de rendimiento (RendimientoApiTest)
| Medición | Línea base (bb27d5ec7) | Con #2350 | Con #2331 | Con #2332 = final (9e695453d) |
|---|---|---|---|---|
| projects | 3 / 5,023.5 KB | 3 / 5,023.5 KB | 3 / 5,023.5 KB | 3 / 5,023.5 KB |
| buscar · buscar_numero · sin_resultados | 12 · 11 · 11 | igual | igual | igual |
| ficha · trazo · trazo_varios_saltos | 3 · 3 · 27 | igual | igual | igual |
| configuracion_site / ligero | 14 / 124.2 KB · 14 / 124.4 KB | igual | igual | igual |
| estructura_site | 11 / 8.4 KB | igual | igual | igual |

7/7 (2,428 aserciones) en las cuatro corridas. Ninguna medición empeora.

### 1) #2374 Inventario Fase 1 — NO mezclado (se mezcló, falló una prueba y se deshizo)
- Mezcla `13ea651ff`. Respaldo previo (permisos y almacenes de dev):
  `/home/meganet/circuito/respaldos/dev-antes-2374-20261204154146.sql.gz`.
- `migrate` en dev y en `megaisp_test`, más `permission:cache-reset`.
- `AccesoAlmacenTest` pasó 2/2. `PermisosMostradorInventarioTest` falló en main ya migrado: «ve los almacenes aunque
  no sea responsable», 0 en vez de 1 o más.
- Causa: con #2374 solo ve todos los almacenes quien es administrador o tiene `inventory_store_view_all`. Ese permiso
  solo lo reciben super-administrator, DESARROLLADOR y Administrador, así que Mostrador deja de ver los almacenes ajenos.
  Contradice la corrección del 2-dic («Mostrador y su supervisor ven todos») y ninguna de q1–q6 de #2374 lo decidió.
- Deshecho: `migrate:rollback` de esa migración en dev y `megaisp_test` (tabla y permiso quitados), main regresado a
  `bb27d5ec7` con `reset --keep` (solo main y la rama temporal contenían la mezcla) y `permission:cache-reset`.
- Comprobado después: la prueba de Mostrador 2/2; `prueba_mostrador` ve 3 de 3 almacenes; #2374 sigue
  `aprobado_irving` esperando merge (nota `mezcla_revertida` en su log).
- Arreglo a decidir por Irving: dar `inventory_store_view_all` a los roles de Mostrador en la migración, o que
  `puedeVerTodos` acepte `inventory_store_view_inventory_store`.

### 2) #2350 — MEZCLADO `e6862da7f` (padres bb27d5ec7 + 2367485d3)
- Une #2324 (ligar por arrastre) y #2337 (un puerto, un cliente en el servidor). Trae #2318 (Fusiones oculto tras la
  clave de configuración, decisión #2370).
- El choque de `connections-request.js` y `AccionesFusion.vue` ya venía resuelto en la rama del 3-dic, conservando los
  dos cambios. Contra main no hubo choques: 34 archivos, sin migraciones. Las ramas de vista previa de #2263, #2290,
  #2301, #2305, #2311, #2312, #2313 y #2320 ya estaban en main por contenido.
- Pruebas antes y después: `CajaEmpalmesApiTest`, `ConexionClientePuertoTest`, `ConexionClientePuertoConcurrenciaTest`,
  `MapaRedBanderasCajaJsTest` y `MapaRedBanderasPendientesJsTest`: 31/31 y 31/31.
- Cerrados con ese commit: #2350, #2324, #2337 y #2370. #2318 tiene el `merge_commit`, pero el modelo lo dejó como
  paraguas porque su seguimiento #2356 (modo oscuro de la bandeja, nivel B) espera merge; cierra solo cuando cierre #2356.

### 3) #2331 Nomenclatura Fase 1 — MEZCLADO `7b3966160`
- Entre la candidata y la mezcla, main avanzó con 3 mezclas de Campañas de otra sesión (CobranzaBlaster, 9 archivos,
  sin archivos en común). Se mezcló directo sobre `8f8fe1498`; Mapa de Red quedó idéntico a la candidata probada.
- Pruebas antes: 37/37 (nomenclatura, diagrama, delta de conexiones, ficha, puerto-splitter, caja de empalme,
  cliente-puerto). Después: 44/44 (las mismas más `CampanasFijasTemporalesTest`).

### 4) #2332 Nomenclatura Fase 3 — MEZCLADO `9e695453d` (avance directo de main a la candidata)
- Sin choques con #2350 ni con #2331 (no comparten archivos) y sin migraciones.
- Agrega `GET`/`PUT /mapa-red/cajas/{layerId}/nomenclatura` (permiso `/mapa-red/**` y candado
  `mapa_red.escribe:caja-servicio`). Quita la clave `mapared.nomenclatura_caja`, que nadie usa.
- Pruebas antes: 37/37. Después: 64/64 (todas las de arriba más `PermisosMostradorInventarioTest`).

### Fuera, por orden de Irving
#2333 (pantalla en blanco al editar splitter, #2368), #2334 (no deja reconectar un cliente inactivo, #2377) y Talento.
Siguen en la vista previa del 8081, que no es main.

### 8081
`preview/mapa-y-marketing`: `75df29dd8` → `11d3c70b4` (main al día, sin choques) y compilado en modo producción con
`deploy/circuito/npm-build.sh`. Conserva lo que ya tenía: #2333, #2334 y el Marketing de Henry. El 80 no se compiló;
lo recompila el merge-runner en su siguiente mezcla automática.

### Revertir (main de dev, sin push)
- #2332: `git revert -m 1 9e695453d`
- #2331: `git revert -m 1 7b3966160`
- #2350 (con #2324, #2337 y #2318): `git revert -m 1 e6862da7f`
- Orden inverso, con la rama main verificada. Ninguna tiene migraciones.
- Para volver a mezclar una rama revertida hay que revertir antes el revert.
- 8081: `git -C /var/www/megaisp-cc reset --keep 75df29dd8` y recompilar.
