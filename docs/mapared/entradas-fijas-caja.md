# Entradas fijas por caja (#3250)

Las entradas son de la CAJA, no de la charola. Las charolas (`mapared_devices` con `type=charole`) solo
ordenan el dibujo. `mapared_caja_entradas` es del prototipo caja-servicio (#1696) y **no** es este modelo.

## Cómo se guardan hoy

| Dato | Dónde | Qué es |
|---|---|---|
| Entrada con cable | `mapared_layers_routes` (`layer_id` = caja, `route_id` = cable) | `id` identifica la fila; `input` es el número; `lado` y `orden` la colocación |
| Entrada libre | sin fila | se deriva del número total de entradas de la caja |
| Número guardado en la caja | `mapared_layers.inputs` (6 por defecto) | sube cuando se agrega una entrada por arriba de él |
| Capacidad | `mapared_layers.capacidad_entradas` (#2177) | solo avisa al pasarse; no crea entradas |
| Por modelo | `mapared_modelos_caja.entradas` (#3275) | vacío = 6 |

## Referencias a mover al renumerar (F2)

Hay dos tipos de referencia. **Solo las del primero guardan el número** y hay que actualizarlas.

**Por número de entrada** (junto con `layer_id` = caja y el hilo del cable):

- `mapared_layers_routes.input`
- `mapared_devices_ports_connections.from_input` / `to_input`: solo cuando el extremo es un hilo
  (`MapaRedFiber`); en puertos vale 0. El número es el de la entrada de la caja `layer_id` de la conexión
  (comprobado en dev: `from_route_id` apunta a la fila cuyo `input` es ese `from_input`).
- `mapared_fibers_cut.current_input` (con `layer_id` y `fiber_id`); 0 = corte sin entrada (caja de servicio #1696).
- `mapared_layers.inputs`: el total de la caja.

**Por id de la fila de `mapared_layers_routes`** (no cambian al renumerar; sí si se borra o une una fila):

- `mapared_devices_ports_connections.from_route_id` / `to_route_id`, y `from_element` / `to_element`
  (`polyline-port-{hilo}-{fila}`)
- `mapared_fibers_cut.route_id`

Las `entrada_id` de `mapared_caja_hilos` (prototipo caja-servicio), `mapared_asignaciones_hilo`,
`mapared_site_entrada_cables` y `mapared_rutas_rejilla` (sites) son de **otra** numeración de ids: no se tocan.

Al renumerar hay que mover número de entrada, cortes y conexiones **en la misma transacción**, y en dos
pasos (número temporal) para que un intercambio 1↔2 no mezcle los hilos.

## Cuántas entradas tiene una caja

Un solo punto: `Support\NumeroEntradas`. Es el mayor entre:

1. las del modelo de caja (o 6 si no hay modelo o el modelo no lo indica),
2. `mapared_layers.inputs`,
3. el `input` más alto usado en `mapared_layers_routes`.

La pantalla recibe ese número como `inputs` y pinta 1..N. No se escribe nada en las cajas existentes.
Sitios, gabinetes y demás elementos conservan `mapared_layers.inputs` tal cual.

## Números repetidos

`createInput` y el alta con `selected_routes` rechazan (422) un número ya usado en la misma caja de
servicio o de empalme. No hay índice único en la base: quedan pares repetidos viejos que resuelve F2.

## Qué se ve en la charola (#3277)

- **Solo las charolas nuevas (#3311, decisión de Irving).** Las que existían al migrar llevan
  `mapared_devices.sin_entradas_fijas = 1` y se ven como antes de #3277 (sin tarjetas libres, sin estados de color o
  gris, con todas las fusiones de la caja y sin «Agregar entrada» en el «+»). Las que se crean después valen 0.
- Las charolas nuevas muestran las entradas 1..N: las libres caen en nones a la izquierda y pares a la derecha; las
  que tienen cable respetan el lado y el orden guardados (#2177).
- En color: tiene fusiones o hilos a equipo en la charola abierta (o ninguna fusión todavía). En gris: todo su uso
  está en otra charola («hilos en charola N»). Libre: borde azul punteado, se puede conectar un cable.
- La charola de una fusión sale del empalme de la caja (`charola_id`) o del splitter o cliente al que llega el hilo.
  Las fusiones hilo a hilo sin charola registrada se ven en todas las charolas.
- El «+» junto a las pestañas ofrece «Agregar entrada» (sube `mapared_layers.inputs` vía `entradas-colocacion`
  con `agregar_entrada`) y «Agregar charola».

## Renumerar (F2): `mapared:entradas-renumerar`

Simula por defecto. `--aplicar` escribe todo en una transacción y deja respaldo; `--deshacer` revierte el último
respaldo; `--caja=<id>` (repetible) limita a esas cajas. Csv y respaldo en `storage/app/mapared/renumerar/`
(fuera del repo, solo ids y conteos): `cambios-*.csv` (antes/después) y `revisar-*.csv` (a mano).

Orden nuevo: 1 = por donde llega la luz del site (`RutaLuzService::llegadasPorCaja`); 2 = la otra entrada del mismo
cable o, si el cable termina ahí, la que tiene más fusiones hilo a hilo con él; 3 en adelante en su orden actual.
La fila repetida (mismo cable y número) se une a la de menor id. Se quita `lado`/`orden` (manda nones/pares).

El número viejo queda en `mapared_layers_routes.input_anterior` (#3278; el primero que tuvo). Las relaciones siguen
por id de fila. `--deshacer` lo devuelve a como estaba.

Va a «revisar» y no se toca: sin luz trazable; la luz llega por varias entradas o no se sabe por cuál; continuidad
empatada; número guardado que no corresponde a su cable; o **la luz llega por el lado final de un cable que pasa**
(poner ese lado como 1 invertiría los segmentos del hilo: el número menor es el lado del inicio del trazo).

### Producción (lo corre Irving o el ingeniero de campo; nunca el circuito)

Usa el candado de producción del mapa (#2461). En el servidor, en `<ruta del proyecto>` y contra `<base de datos>`,
con el código ya desplegado:

0. Anotar en `docs/bitacora/` comando, base, respaldo y quién lo corre. `php artisan migrate --force` si falta
   `input_anterior` (aditiva).
1. **Simular:** `php artisan mapared:entradas-renumerar` y revisar los dos csv. Si hay motivos no explicados, parar.
2. **Respaldar:** `php artisan mapared:respaldar-tablas --para=mapared:entradas-renumerar`
3. `.env`: `MAPARED_PERMITIR_APLICAR_PRODUCCION=true`; luego `php artisan config:clear`.
4. **Aplicar:** `php artisan mapared:entradas-renumerar --aplicar --confirmar-produccion="APLICAR EN PRODUCCION"`
5. **Verificar:** repetir el paso 1 (debe dar «por cambiar: 0») y abrir cajas de `cambios-*.csv`. Conservar
   `respaldo-*.json`: sin él no hay `--deshacer`.
6. **Deshacer** (si algo falla): `php artisan mapared:entradas-renumerar --deshacer --confirmar-produccion="APLICAR EN PRODUCCION"`
7. Quitar la variable del `.env` y `php artisan config:clear`.

El reetiquetado físico en campo (columnas «antes» y «despues» del csv) lo decide Irving cuando se corra allá.
