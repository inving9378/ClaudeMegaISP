# 2026-12-23 — La eficiencia de «Semana» ya no cuenta el reloj dudoso

## 2026-12-23 10:59 — Mismo filtro que «Puntos»

**Qué se veía:** en Talento › Tiempos de campo › Semana (y en Tiempos del equipo de la app), la eficiencia salía
inflada. Al revisar los puntos el 17-dic salió que casi siempre el reloj de la orden se inicia minutos antes de
cerrarla: 8 h estimadas con 2 min reales. «Puntos» ya no contaba esas órdenes como ahorro, pero «Semana» usaba el
mismo dato sin ese filtro (anotado en `2026-12-17-pedidos-planta-externa.md`).

**Arreglo:**
- `TrayectosService::rango()`: una orden cerrada con reloj dudoso no entra a la eficiencia. Es la misma regla de
  `PuntosHorasService::relojDudoso()`: real menor a la cuarta parte de lo estimado. Se cuenta aparte en
  `eficiencia.reloj_dudoso`. El tiempo en órdenes sí suma esos minutos, porque se trabajaron.
- Web (`TiemposCampo.vue`): debajo de la eficiencia, «N sin contar: reloj dudoso», con la explicación en la leyenda.
- App de campo (master `a34d0f6`, commit `11d5261`): el mismo aviso en Tiempos del equipo. La cifra ya sale bien
  sin recompilar, porque la calcula el servidor. El aviso llega con la siguiente compilación de la app.
- De paso: `PinesEncargadoAppTest` (aviso al supervisor del área al enviar la carpeta) fallaba en `megaisp_test`
  porque el catálogo de categorías está vacío. Ahora siembra el catálogo con `CatalogoDeCarpetasDePrueba`, como
  las pruebas arregladas hoy en `2026-12-23-prueba-catalogo-carpetas.md`.

**Verificación:**
- `PlantaExternaJefeAppTest`, 5/5. Caso nuevo: una orden de 90 min con 75 reales y otra de 8 h con 2 min. Con el
  servicio anterior salían 2 órdenes, 570 estimados contra 77 reales («86 % más rápido»); ahora sale 1 orden, 90
  contra 75, y 1 sin contar.
- `PinesEncargadoAppTest` 10/10 (antes 9/10), `TrayectosPlantaExternaTest` 2/2, `PuntosHorasSemanaTest` 6/6.
- Con la copia de producción en dev, semana del 5 al 12-dic (solo lectura): de 6 personas, 2 tenían órdenes con
  estimado, y todas eran de reloj dudoso (3 y 7). Antes salían como ahorro; ahora dicen cuántas no cuentan y no
  muestran eficiencia.

Llega a producción con la siguiente versión.

## 2026-12-23 11:03 — Mezclado y compilado en el 80

- Merge `78b406405` en main de dev. Compilación de producción del 80 (`npm-build.sh`), sin errores, con los dos
  avisos de siempre. El 80 sirve `talento.915ed675.js` (200) con la leyenda nueva.
- Pruebas desde el checkout principal: `PlantaExternaJefeAppTest` 5/5, `PinesEncargadoAppTest` 10/10,
  `PuntosHorasSemanaTest` 6/6. `TrayectosPlantaExternaTest` da 500 ahí al subir la foto del pin: la carpeta
  `storage/app/talento/recorridos` es de `www-data` con permisos 700, y la sesión corre con otro usuario. Es lo mismo
  que se anotó el 17-dic, no viene de este cambio. En el worktree, con el mismo código, pasa 2/2.
