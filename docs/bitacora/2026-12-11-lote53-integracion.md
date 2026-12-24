## 2026-12-11 18:37 — Lote 53: «Para mergear» mezclado a main de dev y compilado en el 80

**Orden de Irving en el chat (11-dic 17:21).** Mezclar a main de dev todo lo que esté listo y en verde en «Para mergear», incluido el arreglo de la caja de paso cuando pasen sus pruebas, y luego compilar el 80. Condiciones:
- solo dev, nada a producción;
- un item a la vez, con RendimientoApiTest cuando aplique;
- lo que falle o dependa de otro se deja fuera.

Lo hizo la sesión de integración (CC, persona irving). Producción no se tocó.

### Qué entró (17 mezclas)
Todas con `mezclar2.sh`: pruebas por nombre de lo tocado y de lo que lo lee, tests/js si toca JS, RendimientoApiTest si toca PHP de mapas, y la salud del 80.
- **Mapa de red:**
  - #2811 caja de paso sin corte falso (c93f6e58a);
  - raquetas: #2797 F2b (fbdff2b82), #2798 F2c (2d65ad6e5; rama rehecha con cherry-pick, ver abajo) y #2787 F3a (2e7c22c0c);
  - #2810 potencia de caja F1a (c9552dc9b);
  - #2812 botón del Excel de materiales (6f90daaed);
  - #2814 buscador del árbol sin descarga completa al teclear (89230a819);
  - #2768 bandeja de llegada F3 (9727cb8ad);
  - #2813 la barra nueva queda como única, sin el interruptor de prueba (89f43c7f1).
- **Solo bitácoras:** #2802 (46cbec06f), #2803 (ebb0ae54c) y #2804 (c9738e82b).
- **Inventario:** #2450, la unidad en «Mi material» (4b239d915).
- **Tema:**
  - #2741 contraste AA (c75324898) y #2747, su respuesta (75c0eea50);
  - #2742 etiquetas en modo oscuro (7d833516f);
  - #2762 prueba colorPrincipal (3a2090c16). Con ella, la prueba JS «no queda morado escrito a mano», que fallaba desde hace días, ya pasa.

Los 17 quedaron en `listo-para-ver` con su `merge_commit`. Ninguna mezcla trajo migraciones, así que la base de dev no se tocó.

### Qué quedó fuera y por qué
- **Fallaron sus pruebas.** Se deshicieron solas y volvieron a su terminal con la causa (`devuelto_a_la_cola`):
  - #2796 Raqueta F2a: PermisosEscrituraTest cuenta 127 rutas que escriben y espera 124. Faltan sus 3 rutas nuevas.
  - #2793 «Mover a otra carpeta»: `permissons` sin declarar en ProjectsComponent.vue, la misma errata que traía #2704.
  - #2795 conciliación de ducto/túnel y barra en seis grupos: `iniciarMoverTrazo` sin declarar en mapUtils.js. #2710, #2712 y #2713 van dentro de ella y esperan.
  - #2746 ficha de Proveedores: rompe ProveedorComprasSeguimientoTest, que en main pasa 3/3. Su migración NO se aplicó en dev.
- **Chocan con main** (ramas viejas que hay que rebasar; siguen esperando): #1801 (CRM), #2192 y #2249 (Talento).
- **No se intentaron, por regla:**
  - #2799: decisión de Irving, sin mezcla a main.
  - #1156 y #1157: contraseñas.
  - #1913, #2114 y #2255: permisos; las dos últimas crean permisos nuevos.
  - #2250 y #2251: montos de liquidación y comisiones, y alcance sobre datos ajenos.

### Rama de #2798 rehecha
La rama `circuito/item-2798-*` traía adentro la mezcla fallida de #2685 del lote 52, porque nació durante esa mezcla transitoria. Se creó `integra/item-2798-raqueta-f2c` desde main (2f5068ea6) con `cherry-pick -x d57d5a37b`, su único commit propio, y se mezcló esa.

### Verificado
- **Pruebas PHP por mezcla:** 213 a 320 en verde.
- **Pruebas de #2811:** con la mezcla solo corrieron 4 archivos. Después, en main, se corrieron por nombre RutaEncendidaCompletaTest, RutaEncendidaPorHiloTest y RendimientoApiTest: 11/11 OK.
- **RendimientoApiTest:** dentro de sus metas, igual antes y después de cada mezcla del lote.
  - projects: 3 consultas, ~5024 KB.
  - buscar: 12 consultas, 10.6 KB.
  - configuracion_site: 17 consultas, ~124 KB, ya desde la primera medición del lote y sin cambio por ninguna mezcla. En el lote 52 (#2771) marcaba 14: la subida es de algo mezclado entre lotes y no se atribuyó a este.
- **tests/js:** 245 OK y 0 fallas tras #2762.
- **Compilación:** `npm-build.sh` en modo prod, rc=0 (18:11–18:24). Cachés limpias y `queue:restart`.
- **Navegador:** 5 cargas de /mapa-red con la cuenta de prueba, sin errores en consola, con árbol y barra única, sin la tira «Probar nueva barra». Inventario y la Torre abren sin errores.

### Diagnóstico aparte: troncales de más con ruta encendida
Pedido de Irving a las 17:27. Solo lectura; se registró el item #2817 (nivel B).
- El site es hoja en el árbol: marcarlo marca 1 elemento. En un navegador limpio no se reproduce el «18 marcados».
- El filtro «Solo de rutas encendidas» deja pasar cualquier troncal marcada, venga de un clic propio, de una rama, de marcas recordadas o de otra ruta encendida.

### Cómo regresarlo
`/home/meganet/respaldos/80-lote53-20261211-1811/revertir-lote53.sh`
- Regresa el paquete JS del 80.
- Trae los `git revert -m 1` de cada mezcla, en orden.
