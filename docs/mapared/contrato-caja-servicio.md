# Contrato — Caja de servicio: modelo de datos (tramo a de #2010, item #2011)

Los tramos b (#2012, cálculo) y c (#2013, API) construyen contra este contrato. Todo es ADITIVO sobre
`2026_11_18_200000_create_mapared_caja_servicio_tables` (#1696). Sin FK reales (convención del módulo). Datos genéricos.

## Lo que ya existe y se reutiliza (no se duplica)
- `mapared_caja_entradas` (layer_id, `lado` izq|der, posicion, ruta_id).
- `mapared_caja_hilos` (un hilo `fiber_id` en una entrada; estado linea|fusion|corte|split). **Un `caja_hilo` = un extremo de hilo en una entrada.**
- `mapared_caja_salidas` (puerto de splitter: estado, cliente_id, drop_id). `splitter_id` = `mapared_devices` type `splitter`.
- `mapared_devices` type `charole` = la charola; type `splitter` = el splitter. `mapared_fibers` = fuente única de hilos.

## Tablas y columnas nuevas
### `mapared_caja_entradas` (+2 columnas nulas)
- `troncal_id` → `mapared_caja_troncales.id`; `extremo` `a`|`b`. Único (`troncal_id`,`extremo`).

### `mapared_caja_troncales` (nueva) — una troncal = UN cable, aunque entre por dos entradas
- `layer_id` (caja), `ruta_id` (mapared_layers route), `nombre` null. Único (`layer_id`,`ruta_id`).
- Extremo A y B = las dos entradas con ese `troncal_id` (`extremo` a / b). Sin duplicar cable ni hilos: los hilos son los de `ruta_id`.

### `mapared_caja_splitters` (nueva) — splitter dentro de una charola
- `layer_id`, `splitter_id` (device splitter, único), `charola_id` (device charole, null), `ratio` `1:2|1:4|1:8|1:16|1:32`,
  `perdida_insercion_db` null (null = usar sugerida de config), `estimado` bool default true.
- Puerto 0 = entrada; 1..N = salidas (coinciden con `mapared_caja_salidas.salida`).

### `mapared_caja_empalmes` (nueva)
- `layer_id`, `charola_id` null, `union` `buffer_buffer|hilo_hilo|hilo_splitter`, `tipo` `fusion|mecanico|conector`,
  `perdida_db` decimal(5,2), `estimado` bool (true si no hay medida real y se usó la sugerida de config),
  `medido_por` (users.id) null, `medido_en` timestamp null, `grupo` string null (junta los 12 empalmes de un buffer-buffer), `nota`.

### `mapared_caja_empalme_extremos` (nueva) — los dos extremos de cada empalme
- `empalme_id`, `orden` 1|2, y UNO de: `caja_hilo_id` (extremo de hilo) **o** (`splitter_id`,`splitter_puerto`) (puerto de splitter).
- Únicos: `caja_hilo_id` (**un hilo no puede estar en dos empalmes**) y (`splitter_id`,`splitter_puerto`).
- Validado además en servidor (`Support\EmpalmesCaja`) con mensaje claro.

## Config (editable, no fijo en código) — `config/mapared.php` → `caja_servicio`
- `perdida_empalme_db`: fusion 0.1, mecanico 0.3, conector 0.5. `perdida_splitter_db` por ratio: 1:2 3.7, 1:4 7.2, 1:8 10.5, 1:16 13.8, 1:32 17.2.
- Env: `MAPARED_CAJA_PERDIDA_FUSION`, `…_MECANICO`, `…_CONECTOR`.

## Paso de largo
No se guarda: un `caja_hilo` sin fila en `mapared_caja_empalme_extremos` es continuo entre entrada A y B (lo calcula el tramo b).

## Ejemplo de derivación (punto 5) en filas
Caja con troncal «Troncal A» (`ruta_id`=R) en dos entradas: E1 izq (extremo a), E2 der (extremo b); `mapared_caja_troncales(R)`.
Charola C1; splitter S 1:8 en C1 (`mapared_caja_splitters`, ratio 1:8).
1. Buffer azul, hilo 12: corte. Empalme `hilo_splitter`, `fusion`: extremos (`caja_hilo` hilo12@E1) ↔ (S, puerto 0). hilo12@E2 queda libre (sin fila).
2. Buffer naranja, hilos azul/naranja/verde/café, lado izq (E1): 4 empalmes `hilo_splitter`: (naranja·azul@E1)↔(S,1), (naranja·naranja@E1)↔(S,2), (naranja·verde@E1)↔(S,3), (naranja·café@E1)↔(S,4).
3. Mismos 4 hilos lado der (E2): (…@E2)↔(S,5), (S,6), (S,7), (S,8).
4. Los otros 11 hilos del azul y 8 del naranja: sin filas → pasan de largo.
Supuesto: todo en la misma charola C1 (`charola_id`=C1 en los 9 empalmes y en `mapared_caja_splitters`).

## API (tramo c, #2013) — `/mapa-red/api/cajas/{layerId}/…`
Permisos: los de `PermisoCaja` (empalme = fusión, charola, splitter, corte, entrada-troncal); lectura = `mapa_red.caja.view`; escritura bajo el candado `caja-servicio`. Todo en transacción y con `mapared_historial`.
- `GET completa` — entradas por lado (troncal/extremo, buffers, hilos con `empalme_id`), charolas, splitters (puertos, `empalme_id`), empalmes y `calculos` (enganche: `CajaCalculoService::calcular` del tramo b; null si no existe).
- `GET sugerir-libre?entrada_id=&buffer=&splitter_id=` — siguiente hilo y puerto libres.
- `POST empalmes` · `PUT/DELETE empalmes/{id}` · `POST empalmes/buffer` (12 con 12 solos) · `POST charolas` · `POST splitters` · `POST cortes` (`hilo_id`, `distancia_m`) · `POST cables` (crea buffers/hilos TIA-598 si la troncal no los tiene).
- Migración nueva: `mapared_caja_hilos.corte_distancia_m` (nula, aditiva).
