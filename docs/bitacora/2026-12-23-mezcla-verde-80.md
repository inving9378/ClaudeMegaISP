## 2026-12-23 13:24 — Mezcla a dev de lo que estaba en verde y una sola compilación del 80

Orden de Irving vía Cowork (23-dic 12:49), persona irving, solo dev. Una rama a la vez, con las excepciones de la ronda
de 3316.

**Antes de empezar:**

- Potencia (3331), ruta del cliente (3341 y 3344) y capas Postes y Clientes (3348) ya estaban en main de dev desde el 22-dic
  (b122b2a88).
- El paquete que servía el 80 lo había compilado otra sesión a las 11:03 y ya los traía.

**Mezclado** (cada rama en su propia mezcla, con las pruebas del área tocada, node y la salud de dev):

| Item | Qué es | Merge |
|---|---|---|
| 3339 | Selector de caja en la ficha (3155): cercanía o distrito/zona/caja, con zona, distancia y nomenclatura completa | e1b7d8c50 |
| 3292 | SFP dual: al mover una conexión el par se mueve junto, y se muestra el motivo de un rechazo | eb97bf050 |
| 3334 | RendimientoApiTest mide la ruta encendida con clientes y postes ficticios | 0ca770922 |
| 3237 | Caja de empalme: un solo campo de modelo | 2bc3539a4 |
| 3322 | Caja de servicio: botones de captura sin «Guardar» bajo 1600 px | e1cdcb55d |
| 3332 | Modo oscuro: pestañas de la ventana de caja y botones de zoom | e867b5397 |
| 3357 | Hoja común: pestañas y botones con icono de Quasar ya no se estiran en filas de Bootstrap | 68092ee90 |
| 3325 | mapared:clientes-ficticios --borrar suelta puertos en formato nuevo y viejo | 2c82d4c41 |
| 3293, 3295, 3321, 3327, 3329 | Solo bitácoras | d6ce03cd6, cf937257c, f43d27788, 581e4a67e, 30d2dbb66 |

**Dos arreglos en el camino:**

- 3332 chocaba con 3322 en la misma línea de estilos del modo oscuro: los dos agregaban el mismo selector. Se resolvió
  en `fix/item-3332-sobre-3322`, dejando una sola línea.
- 3325 falló su prueba la primera vez. La base de pruebas no traía usuarios y `clients.created_by` no admite null. La
  prueba ahora crea su usuario si falta (`fix/item-3325-prueba-usuario`) y pasó: 234 pruebas.

**Quedaron fuera:**

- 3254: migración de permisos de Inventario.
- 3336: quita el candado de producción (#2461) a la corrida trimestral de potencia. Es seguridad de producción y espera a
  Irving.
- 3305: rutas nuevas de la API de la app de Talento, con una pregunta pendiente de Irving.
- 3281: toca Clientes y sus pruebas no se corrieron.
- 3021: espera a Irving.
- Igual que en 3316: 3130 (espera el OK de Irving), 3058, 3095, 3118, 3149, 3187, 3127, 3128, 3135, 3136, 3162 y 3241.
- 3060, 3070 y 3071: chocan con main.
- 3320 sigue abierto como paraguas, con la pregunta de la capa Municipios y el disco. Su rama ya entró con 3339.
- Las preguntas de 3345, 3354 (margen de 1.5 dB) y 3355 (regla de Postes y Clientes) siguen esperando a Irving. No se dan
  por aprobadas.

**Compilación del 80:**

- Una sola, de 13:18 a 13:23, en 96c1583bf, con 0 errores y 0 imports faltantes. /login 200 y /mapa-red 302.
- Respaldo en /home/meganet/respaldos/80-final10-20261223-1318.
- Lleva todas las mezclas de esta ronda. Después solo entraron bitácoras de otra sesión.
- Disco: 98 % usado, 3.4 GB libres. No se borró nada.

**Qué probar (Ctrl+F5):**

1. Ficha del cliente, servicio de internet: en el selector de caja, las cajas salen por cercanía o por distrito, zona y
   caja, con su distancia.
2. Mapa de red, caja de servicio, en pantalla menor a 1600 px: los botones dicen «antes» y «después».
3. Modo oscuro: las pestañas de la caja de empalme y de servicio y los botones de zoom se leen.
4. Caja de empalme, pestaña Información: un solo campo de modelo.
5. ODF con SFP dual: al mover una conexión, el par se mueve junto.
6. Cualquier pantalla con pestañas o botones con icono: ya no salen estirados.

## 2026-12-23 21:37 — Segunda ronda: seis ramas más y otra compilación del 80

Orden de Irving vía Cowork («vigila»): la sesión CC mezcla, compila y reparte trabajo a las terminales; no revisa con el
navegador.

**Incidente de permisos (item 3379):**

- Al ajustar el archivo de una sesión de prueba, un `find storage/framework/sessions -user meganet -mmin -5 -exec chmod 660`
  de esta sesión incluyó la carpeta, que quedó en 2660.
- Durante medio minuto el buscador del mapa dio «Permission denied». El vigilante la regresó a 2770 y quedó en 2775.
- No se borró nada.

**A las terminales**, con el diagnóstico en el prompt:

- 3378, el selector de caja al crear servicio de internet: lo trabaja 3383, que absorbe la prueba de 3384.
- 3377, la esperada de la barra contra la del panel: lo trabaja 3380, que absorbe las fases de 3381 y 3382.

**Mezclado:**

| Item | Qué es | Merge |
|---|---|---|
| 3374 | dBm y fecha legibles en modo oscuro en la tarjeta de cliente (cierra 3373) | 92d8dd51d |
| 3326 | clientes-ficticios escribe cmi.id en el puerto | 7a75a4ddc |
| 3328 | Propuesta de disco: script de solo lectura (no borra nada) | 2ee75d915 |
| 3362, 3363, 3365 | Solo bitácoras | a68c0a25b, 3efb55384, 82f08a140 |

**Quedaron fuera:**

- 3311: lo está trabajando una terminal.
- 3021: espera una decisión de Irving y verse en pantalla.
- Las mismas exclusiones de la primera ronda.

**Compilación:** de 21:29 a 21:37, en 82f08a140, con 0 errores. /login 200 y /mapa-red 302. Respaldo en
/home/meganet/respaldos/80-final11-20261223-2129.

**Qué probar (Ctrl+F5):** en modo oscuro, en la ventana de configurar caja, el dBm de las tarjetas de cliente se lee.
