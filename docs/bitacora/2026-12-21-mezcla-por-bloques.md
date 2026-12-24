## 2026-12-21 13:33 — Mezcla por bloques de Mapa de red e Inventario y compilación única del 80

Orden de Irving vía Cowork (21-dic 12:38), persona irving, solo dev.

**Inventario:** 107 ramas de items de Mapa de red e Inventario sin mezclar. Simulación de mezcla contra main
(git merge-tree): 30 con contenido nuevo, 11 ya contenidas en main, 65 chocan con main.

**Bloque 1** (merge bfe6013fa, 13:00): 2095 2804 3063 3092 3134 3166 3193 3203 3219 3222 3242 3248 3263 (bitácoras),
3181 (puerto dual desde el site), 3265 (hormigas con hilo y buffer del mismo color). PHP 213 en verde, node 470/0.

**Bloque 2** (merge 438ddac7e, 13:19): 3131 (exigir coordenadas), 3174 (importador de postes), 2499 (entradas
fuera del trazo). PHP 245 en verde.

**Antes:** n34 (b4e1dd4a0, pestañas de la caja, 3253) y n35 (9a51e091f, mejora parcial del buscador, 3248).

**Compilación única del 80:** 13:20–13:33 en 438ddac7e, 0 errores, /login 200, /mapa-red 302.
Respaldo en /home/meganet/respaldos/80-final1-20261221-1320.

**Fuera, por las excepciones de la orden:** 3058 (no se toca), 3095 (migración de permiso), 3118 (producción),
3149 (permisos de ruta y Talento), 3187 (directiva de permisos), 3127 y 3128 (tocan clientes, Talento y
configuración fuera del módulo; 3128 con migración en la raíz), 3135, 3136 y 3162 (circuito y pruebas, fuera de
Mapa e Inventario), 3130 y 3021 (sin terminar). Las 65 que chocan son ramas del 16-dic hacia atrás; no se mezclaron.

**Terminales:** de 6 a 4 a las 11:3x; de vuelta a 6 a las 13:3x.

## 2026-12-21 19:11 — Rondas por bloques de la tarde (b4 a b9) y compilaciones del 80

Órdenes de Irving vía Cowork (21-dic 17:0x y 17:59: despachar lo aprobado y mezclar lo verde), persona irving, solo dev.

**Bloques:** b4 c74735a7f (3249 y 3251 sobre ramas de arreglo), b5 ad8f6ee4f (3274 y 3298), b7b eef5dcaa4 (3255, 3256,
3257: Historial de la caja), b8 5b0b67cca (3275, entradas fijas F1), b9 c4b8e5d18 (3299, potencia por hilo F2).
Migraciones aplicadas en dev: mapared_layer_pon_port, mapared_drop_rutas, mapared_fiber_power_readings y la columna
mapared_modelos_caja.entradas.

**Compilaciones del 80:** 16:34, 17:17, 18:39 (eef5dcaa4) y 19:08 (c4b8e5d18). Todas con 0 errores, /login 200 y /mapa-red 302.

**Arreglos de pruebas (sin cambios de la aplicación):**
- fix/3251-conteo-candado y fix/3298-conteo-candado: PermisosEscrituraTest cuenta 138 y luego 139 rutas de escritura con candado.
- fix/3275-modelocaja-test (f35ec5b3a): ModeloCajaTest recreaba mapared_modelos_caja y la dejaba sin la columna «entradas»;
  ModelosCajaApiTest, que corre después, fallaba con «Unknown column». Ahora vuelve a subir la migración posterior.

**Pruebas apartadas de la corrida porque ya fallan en main sin las ramas** (comprobado corriéndolas solas en main):
Talento/ChoqueAgendaOrdenesTest (403 al reprogramar), Talento/MiDiaTareasGeneralesTest (su seeder exige megaisp_test y la
prueba usa la base que se recrea) y Scheduling/ReprogramacionOrdenesTest (type_id inválido). Quedan para arreglarse aparte.

**Destrabes de dependencias:** 3299 y 3300 dejaron de esperar al paraguas 3250; 3277 (F3) corre a la vez que 3276 (F2),
como dice su texto. 3300 quedó pausada sola por colisión de archivos con 3277 (las dos tocan CharolaBanderas.vue);
se libera al terminar 3277.

**Respuestas:** 3280 (icono solo en Modelos de caja, opción 1a) y 3306 (miniaturas como están, 2a) cerradas con la
recomendada. 3305: la pregunta 2 queda como está; la 1 (selector de caja en la app de campo) es trabajo nuevo y espera a Irving.

## 2026-12-21 20:26 — Quinta ronda (b10 a b14): entradas fijas completas y potencia por hilo completa

Orden de Irving vía Cowork (21-dic 17:59 y 20:0x), persona irving, solo dev.

**Bloques:** b10 062704ff2 (3277, interfaz de charolas), b11 7b2502a43 (3300, potencia del buffer completo e historial),
b12 9765b7100 (3276, comando de renumeración), b13 dc0860217 (3278, aplicar en dev), b14 a9be2f81a (arreglo de la prueba).
Cerrados los paraguas 3250 (entradas fijas) y 3262 (potencia por hilo): todas sus fases mezcladas.

**Compilación del 80:** 19:43–19:48 en 7b2502a43, 0 errores, /login 200, /mapa-red 302. Lo mezclado después solo toca
el servidor; no hace falta otra compilación.

**F4 en dev:** 30 cajas en el respaldo y 48 entradas con número anterior (columna input_anterior, aditiva). Respaldo de
tablas antes de escribir y respaldo del comando antes de confirmar; la terminal probó --deshacer. Nada en producción.
Respuestas: 3309 (F4 solo las claras, opción A) y 3278 (q1 a q3, opción 1; el reetiquetado en campo de producción lo
decide Irving).

**Incidente evitado:** EntradasRenumerarTest borraba toda la carpeta storage/app/mapared/renumerar al empezar y al
terminar; al correr en el checkout principal durante la mezcla se llevó la copia del respaldo. El original seguía en el
slot wt-2. Se copió a /home/meganet/respaldos/mapared-renumerar-entradas-20261221 (con el respaldo de tablas previo) y se
devolvió al checkout principal (respaldo idéntico, 555 líneas en «revisar a mano»). Arreglo 5f606fbc2: la carpeta sale de
config('mapared.renumerar_dir') y la prueba usa una carpeta temporal propia.

## 2026-12-21 20:43 — Sexta ronda (b15) y compilación del 80

Orden de Irving vía Cowork (21-dic 12:38 y 17:59), persona irving, solo dev.

**Bloque b15** (40ec9f901, 20:32): 3291 (SFP dual sin línea simple al crear), 3296 (lectores que cruzaban clients.id con
client_main_information.id en la luz esperada contra la real y en la auditoría de nomenclatura), 3313 (seguimiento de la
potencia por hilo). PHP 285 en verde (incluye RendimientoApiTest), node 481/0. Sin permisos ni rutas nuevas.

**Compilación del 80:** 20:32–20:42 en 40ec9f901, 0 errores, /login 200, /mapa-red 302.

**Pendiente:** 3303 (verificación de 3296): las pruebas ya pasaron en b15; falta revisar en navegador el botón de ruta de
luz del cliente en la ficha.
