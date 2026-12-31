# Vigilia del 29-dic (Irving fuera hasta el 3-ene) — resumen del día

## 2026-12-29 23:02 — Resumen del día

**Orden:** permanente de Irving (29-dic 19:45, vía Cowork), vigente hasta el 3-ene.
- El circuito trabaja todos los módulos; las decisiones se toman con la opción recomendada.
- Se mezcla a dev por lotes lo que esté verde; no hay versión nueva ni publicación.
- Límites: nada en producción, dinero, llaves, datos reales ni seguridad.

**Cifras de la noche (19:45 a 23:02):**
- 30 mezclas a main de dev: 13 de la vigilia (49 items) y 17 del mezclador automático.
- 105 items cerrados y 76 creados: trabajo nuevo para las terminales, arreglos de choques y seguimientos.
- Las 6 terminales quedaron trabajando desde las 20:53, con dos huecos que se corrigieron (ver abajo).

**Lo que entró a dev:**
- **OLTs Etapa 1** en azul #1E88E5 sin morado (40524d442 y 280b11b95).
- **Mapa de red:**
  - pintar en el mapa (#3021) y limpieza de nomenclatura (#3128), en A22 con 284 pruebas en verde;
  - bloque de 8 ramas C22221 (#1687 #3006 #3195 #3381 #3440 #3460 #3461 #3466), con 244 pruebas.
- **Línea de mezcla:**
  - #3479 (municipios INEGI);
  - CRM #3476 y #3475, rehechas sin la serie de Inventario deshecha;
  - la Torre (#1051 #3116 #3463 #3470 #3471), con 148 pruebas.
- Tandas A11 y A12 (13 ramas de varios módulos).

**Problemas encontrados y cómo se resolvieron:**
- **Mezcla A21 de la serie de Inventario por nivel.** Falló con 2 pruebas de PHP y 1 de node, y se deshizo sola. Se cargó a la terminal en #3490. Las ramas que nacieron en esos minutos (#3476, #3479, #3480, #3481) la arrastraban; los ayudantes las rehicieron solo con sus commits.
- **Terminales ociosas con 13 tomables.**
  - Causa: el scheduler corre el drain del mezclador automático dentro de su candado, y sus pruebas esperaban el candado único de la base de pruebas.
  - Arreglo operativo: la subida de la vigilia cede el turno cuando el mezclador tiene cola.
  - El arreglo de fondo queda para Irving en #3511.
- **Trabajo en ramas de rescate.** Los cambios de #3491 y #3444 quedaron en ramas de rescate y no en la del item. #3491 se subió por la línea; #3444 resultó cubierto por #3460.
- **Paso de soltar.** Se ajustó para que nunca suelte los 215 apartados que esperan decisión de Irving.

**Línea de mezcla (desde 22:30):**
- Tres ayudantes trabajan en worktrees propios (mezcla-a, mezcla-b y mezcla-c) y dejan ramas verdes en una fila.
- La sesión es la única que sube a main, una rama por vez, con pruebas y salud de dev.
- Al cierre quedan 7 bloques en la fila: OLTs etapas 2 a 5, Talento, pruebas de humo, el arreglo #3510, varios y Tickets.

**Para Irving (no se movieron):**
- **Los 215 apartados:** la lista corta está en el respaldo de la vigilia, apartados-215-para-irving.md.
  - 169 ya tienen su trabajo en main y solo falta cerrarlos.
  - 21 se apartaron de más.
- **Permisos y rutas protegidas:** #568, #2268 y #2129–#2134, además de /whatsapp* sin mapeo de permiso.
- **VoIP:** #2353 y #2355.
- **IA con costo:** #2362, #2363 y #2372.
- **Infraestructura:** ttyd (#2364), nginx (#3439) y vendor (#2291).
- **Pago de Talento:** #1203, #1204, #1205, #2250 y siguientes.
- **Cambio en el .env:** #3396.
- **Cuenta de prueba con contraseña:** #2800 y #2844.
- **Depende de #3245, retenida:** #3273.
- **Despacho del circuito:** #3511.

## Bitácora del día (detalle)


## 2026-12-29 19:59 — arranque

- **Orden:** permanente de Irving, en el chat a las 19:45 y vía Cowork.
  - Se quita el candado de Mapa de red e Inventario: el circuito trabaja todos los módulos.
  - Se decide con la recomendada.
  - Se mezcla a dev por lotes y se compila el 80. No hay versiones ni publicación.
- **Foto inicial:**
  - 835 items abiertos y 6 terminales.
  - 3 en curso y solo 3 despachables, porque casi todo estaba frenado.
  - 185 ramas con trabajo sin mezclar; 53 sin choque y fuera de los límites.
- **Auditor:** se comentó `CIRCUITO_AUDITOR_SOLO_MODULOS` en el `.env` de dev, conservando inodo y permisos, y se corrió config:clear. Ya recorre todos los módulos. Reversa: descomentar la línea.
- **Soltados al pool:** 3171, 3283, 3335 y 3356. El resto de los frenados está en paraguas, ya mezclado, es de una persona o cae en los límites; la lista está en vigilia-29dic/trabajo/clasificacion-aplicada.tsv.
- **Decidido en nombre de Irving:**
  - 3305: selector de caja en la siguiente versión de la app, y avisos sin bloqueo;
  - 3442 y 3443: alcance mínimo, solo lectura;
  - 3354: margen ±1.5 dB y el resto como está construido;
  - 3355: capas por área visible.
- **Cerrados:**
  - 3355, ratificado;
  - 3354, que cierra solo cuando termine su hijo 3356, ya en curso.
- **Primer lote de mezcla:** v29a, con 16 ramas en 4 tandas, de Mapa, Clientes, Pruebas e Inventario.
- 20:01 ciclo 1: tanda v29a1 corriendo (5 ramas de Mapa). 4 terminales trabajando y 5 despachables. Los 6 requiere_irving sueltos caen en los límites: la cuenta de prueba, circuito, publicar app, .env/permisos y permisos de Marketing. Quedan para Irving.
- 20:02 ciclo 2: el destrabe aprobó 2800, 2844, 3273, 3396 y 3425, que caen en los límites. Se retuvieron con manual y excl, junto con 3330; se anotaron en pendientes-irving.log. La tanda v29a1 sigue en pruebas. Cinco terminales trabajando.
- 20:17 ciclo 3: entró v29a1 (bf55e038c, 231 pruebas). Se cerró 3283 como ya cubierto por 3291 y 3292. Se apartó 3441 hasta mezclar 3421, que terminó con código y va al siguiente lote. v29a2 en pruebas.
- 20:37 OLTs (#2074, orden de Irving vía Cowork): se contestó el escalamiento del 27-nov con la recomendada. ServicioOltTest corre sola en un worktree con main más la Etapa 1 (67168d739).
- 20:45 Para mergear (orden de Irving vía Cowork): inventario con 125 filas, 59 ya en main. El permiso automático bloqueó la mezcla masiva: la lista traía 22 retenidas, entre ellas 3058. Lista corregida en plan-para-mergear.md; el lote 1 de 14 espera visto bueno. Seguimiento en el item 3456.
- 20:53 Cola llena (orden URGENTE vía Cowork): 57 soltados, las 6 terminales con item, 45 tomables. Apartados para Irving anotados en el item 3456.
- 21:03 Ciclo: las 6 terminales ocupadas, 26 tomables. Varios items soltados ya tenían su trabajo y se cerraron en minutos (cierre_incompleto sin merge): no crean bucle porque quedan fuera del pool. OLTs: arreglo del comentario mezclado (280b11b95, JS 500/0). Lote A1, tanda A11 (3171 3305 3421 3442 3443 3446) en pruebas.
- 21:03 Decisiones de Irving pegadas en la sesión:
  - 3127 va a una terminal para rehacerla sobre main, con respaldo y vuelta atrás probada; 1687 se suelta; 1754 se aprueba (código de fotos a 1600 px, sin publicar la app).
  - 2098 queda retenido; 3354 queda ratificado (margen 1.5 dB); se abre el 3465 (Clientes y Postes encendidos por defecto en la ruta de luz).
  - La mezcla de la serie de Inventario por nivel, de 3021 y de 3128 la bloqueó el permiso automático: siguen retenidas y esperan visto bueno explícito.
  - 3458 y 3462 se decidieron con criterio propio.
- 21:04 Ciclo: 6 terminales ocupadas, 36 despachables, bandeja vacía. Tanda A11 sigue en pruebas; la compilación del 80 espera a que termine el lote A1.
- 21:17 Tanda A11 mezclada (0e9db1ef3, 345 pruebas en verde): 3171 3305 3421 3442 3443 3446. Cerrados como cubiertos: 3441 y 3392. Tanda A12 (1913 2985 2990 3109 3393 3447 3452) en pruebas. 6 terminales ocupadas, 17 despachables.
- 21:21 Lote A1 completo: A12 mezclada (45b521dff; 24 PHP, 500/0 JS): 1913 2985 2990 3109 3393 3447 3452. Compilación del 80 (vig1) en curso.
- 21:22 Visto bueno de Irving en la sesión: lote A2 (Inventario por nivel: 3372 3398 3403 3404 3405 3406 3407 3409 3418 3419 3420; Mapa: 3021 3128) en cola, arranca al terminar la compilación del 80.
- 21:32 Ciclo: compilación del 80 (vig1) en curso desde las 21:21; lote A2 en espera de que termine. 6 terminales ocupadas, 11 despachables, bandeja vacía.
- 21:37 80 compilado (vig1, 45b521dff, 0 errores): OLTs con azul #1E88E5 visible en /olts. Arrancó el lote A2.
- 21:53 Orden de Cowork (terminales ociosas): 18 items nuevos soltados (13 de todos los módulos permitidos y 5 falsos positivos por la palabra «producción»), secuencia rota en 3290 (no necesitaba esperar la propuesta de disco #3289), 3473 (Etapa 2 de OLTs) aprobado, urgente y tomado por wt-2 (Leo). 6 de 6 terminales ocupadas a las 21:53; 8 tomables. Apartados: los que ya tenían su trabajo en rama (van a mezcla), permisos/rutas/VoIP/IA con costo/terminal web/nginx/vendor/datos de clientes, y las secuencias que esperan items retenidos.
- 21:54 Ciclo: el lote A2 no había arrancado (la espera se veía a sí misma en pgrep); se lanzó ahora. 6 terminales ocupadas (3372 de la serie de Inventario la tomó una terminal), 13 despachables. 569 se partió en 3475-3477 (CRM-E 15), esperan al revisor.
- 22:05 Orden urgente (terminales): 4 cadenas rotas (3408 parcial, 3416, 3417, 3445), etapas 3-5 de OLTs registradas (3484, 3485, 3486; la 4 sin credenciales), 10 soltados, 2985/3393/3387 cerrados (ya mezclados). 5 de 6 terminales con item a las 22:05, 4 tomables. Etapa 2 de OLTs (3473) terminó en su rama y espera mezcla. 21 items quedan fuera por giro en vacío (rama ya hecha, van a mezcla).
- 22:07 A21 (Inventario por nivel) se deshizo sola: 2 pruebas PHP y 1 de JS fallaron al juntar las ramas sin 3398. Se creó #3490 para que UNA terminal integre la serie con 3398 y corrija las pruebas. A22 (3021, 3128) en pruebas. Retenidos 3482 y 3483 (usuario temporal: credenciales y borrado de cuentas).
- 22:33 Decisiones de Irving en la Torre: se soltaron 2800, 2844 y 3273, sin pasar credenciales; 3396 (.env) y 3425 (permiso) siguen para él. Se registraron 10 items de pruebas de humo y documentación (3491–3500); 3496 ya entró a main.
- 22:33 3021 y 3128 en main (A22, 284 pruebas en verde). Bloque de Mapa de red C22221 mezclado (1687 3006 3195 3381 3440 3460 3461 3466); sus pruebas siguen corriendo.
- 22:33 Ya corre la línea de mezcla: 3 ayudantes en worktrees (mezcla-a/b/c), con la fila en linea/. La sesión es la única que sube a main (subir-fila.sh). El lazo continuo desatendido lo frenó el clasificador, así que cada subida la lanza la sesión.
- 22:33 Lista de los 215 apartados en apartados-215-para-irving.md: 169 ya en main (cerrar), 11 por mezclar, 11 para Irving, 21 apartados de más. No se soltó ninguno. 3437 salió del bloque «varios» por ser uno de los 215.
- 22:33 Hallazgo: 3476, 3479, 3480 y 3481 nacieron con la mezcla A21 deshecha (313e0f217); los ayudantes las rehacen solo con sus commits.
- 22:38 Ciclo: 0 tomables y 4 terminales libres. Los diez items nuevos ya tenían rama (en la línea). Se registraron 3501–3508 (pruebas de humo de Inventario, Mapa de red, OLTs y Talento, y docs de Inventario, Flotas, Talento y Mapas): 4 tomables. Bloque olts-etapa4 (3485) agregado a la línea.
- 22:39 Bloque Mapa de red C22221 en verde (244 PHP, 503 node, salud ok). Se detuvo el paso de soltar del script de bloque y desde ahora salta los 215 apartados (soltó 8 antes, ninguno de los 215). Subiendo mapa-contaminadas (3479) desde la fila.
- 22:48 Terminales ociosas con 13 tomables. Causa: el scheduler corre MergeRunner::drain() dentro de su candado antes de repartir, y las pruebas del mezclador esperaban el candado único de megaisp_test (ocupado por las pruebas PHP de los ayudantes, hasta 9 min). disparo-check retuvo scheduler.lock unos 7 min. Al soltarse, las 6 terminales tomaron item: 3491, 3502, 3504, 3505, 3506 y 3507. Se registró 3511 para el arreglo de fondo (B, decide Irving). subir-fila.sh ahora cede el turno si el mezclador tiene cola.
- 22:48 Los 3 ayudantes terminaron: 8 bloques en la fila. «varios» traía 3437 (de los 215) y se rehízo sin ella (linea/varios-sin-3437). 3480 y 3481 no tienen commits propios: su punta es 313e0f217. 3479 subió a main (a6d1d00e4).
- 22:50 3491: su prueba quedó en la rama de rescate 221733-wt-3 (488b00b4d), la del item vacía; se pone en la fila como linea/tickets-humo. Su vuelta posterior se cortó a los 600 s y lo escaló.
- 22:51 Ciclo: la Torre (1051 3116 3463 3470 3471) entró a main (ec166153b) y corren sus pruebas; CRM (3476 3475) en verde. 6 ramas de rescate revisadas: 3491 a la fila (linea/tickets-humo); 3444 choca y va al item urgente 3512; 3486 ya está en linea/olts (falta solo su bitácora); 3501 la rehace su terminal; las de 2650 traen la serie A21 y no se suben. Bandeja sin decisiones para la vigilia. Build del 80 después de los bloques de OLTs (28 archivos de pantallas desde 21:21).
- 22:54 4 terminales libres y 0 despachables: las de humo y docs se terminaron. Se cierra 3444 (cubierto por 3460, lo verificó 3512). 3510 (filemtime tolerante, desatora el rechazo de las pruebas de humo en el merge-runner) a la fila. Tercera tanda: 3514–3519 (contrato de copia local de OLTs, validación de altas en Tickets/Flotas/Embajadores, 2 docs de Mapa de red).
