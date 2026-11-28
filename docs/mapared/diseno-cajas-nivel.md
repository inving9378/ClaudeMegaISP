# Mapa de Red — Diseño del modelo de cajas de empalme y de 1.er / 2.º nivel

Item #1622 · 2026-11-17 · **Solo diagnóstico y propuesta.** Sin código ni migraciones aplicadas; todas las
migraciones de este documento son *propuestas* aditivas y reversibles. Conteos tomados en dev (solo lectura),
datos genéricos. Parte de: #1602/#1603 (F0 seguimiento de luz), #1597 (comparación `mapared_fibers` vs
`mapared_hilos`), #1615 (zonas por puerto PON) y #1608 (capa `FuenteDatosOlt`).

---

## 0. Resumen y decisiones que se piden

Recomendación general: **construir sobre el modelo viejo** (el que tiene los datos), con **cero o muy pocas
migraciones**, y dejar el modelo MR-14 (`mapared_splitters`, `mapared_empalmes`, `mapared_enlaces_servicio`,
hoy con 0 filas) como destino futuro, no como punto de partida (decisión 1 de #1603).

| # | Tema | Recomendación | ¿Migración? |
|---|------|---------------|-------------|
| 1 | Número de caja por zona | Un solo formato `Z{n}C{m}`, correlativo atómico por zona; validar único por zona; **se guarda en `data.name`** (ya lo es) y se asigna con `NomenclaturaService` | No (fase A) |
| 2 | Tipo y nivel de caja | **Inferido** por profundidad del splitter (ya lo hace `RedGraphService`) y **cacheado opcional** en una columna `nivel_caja` | Opcional (fase C) |
| 3 | Tipo y razón del splitter | Ligar `mapared_devices.data` del splitter con `mapared_tipo_splitter` por una columna `tipo_splitter_id` | Sí, 1 columna |
| 4 | Entradas y salidas de caja | Mandan `mapared_fibers` (+ `mapared_fibers_cut` + conexiones `fusion`/`linea`); `mapared_hilos` no se sincroniza | No (fase B) / 1 tabla de pérdidas (fase D) |
| 5 | QR por caja | Código corto en columna indexada; ficha móvil de solo lectura **con login** | Sí, 1 columna |
| 6 | Enchufe con la ruta de luz y la nomenclatura del cliente | Caminador PON → splitter 2.º nivel → caja; cliente = `zona + caja + puerto` ya existe como `<distrito><n>Z<n>C<n>:<n>` | No |

**Hallazgo importante de datos:** la columna `mapared_layers.level` **no es el nivel de la caja**: es el nivel de
zoom del mapa (1,668 de 1,830 cajas de servicio y 168 de 294 cajas de empalme tienen `1000000`, el valor por
defecto). No debe reutilizarse para "1.er/2.º nivel".

---

## 1. Lo que ya existe (estado verificado en dev)

| Pieza | Dónde vive | Conteo dev |
|---|---|---|
| Caja de servicio (NAP) | `mapared_layers` `dialog='service_box'`, `type='marker'` | 1,830 |
| Caja de empalme (mufa) | `mapared_layers` `dialog='junction_box'`, `type='marker'` | 294 |
| Nombre de la caja | `data.name` (columna virtual `nombre_gen`, #1444) | 2,124 con nombre |
| Bandeja | `mapared_devices` `type='charole'`, `layer_id` = caja | 6,389 |
| Splitter | `mapared_devices` `type='splitter'`, `layer_id` = caja, `parent_id` = bandeja, razón en `data.ports` | 1,138 (16 puertos: 633 · 8: 498 · 32: 7) |
| Puertos | `mapared_devices_ports` (con `zone`, `client_id`) | 21,691 |
| Hilos (modelo viejo) | `mapared_fibers` (`fiber_id` = id de la ruta, `buffer`, `number`, `color`) | 18,994 |
| Cortes | `mapared_fibers_cut` | 3,832 |
| Conexiones | `mapared_devices_ports_connections`; `data.type` = `fusion` 4,322 · `linea` 653 · sin tipo 4,242 | 9,217 |
| Catálogo tipo de caja | `mapared_tipo_caja` (NAP 8, NAP 16, Mufa 24 fusiones), **sin liga** a ninguna caja | 3 |
| Catálogo tipo de splitter | `mapared_tipo_splitter` (balanceados 1:2…1:128 y desbalanceados) con `perdida_db` | 14 |
| Modelo MR-14 | `mapared_splitters` (con `nivel`, `puerto_entrada_padre_id`), `mapared_empalmes`, `mapared_enlaces_servicio`, `mapared_correlativos` | **0 filas** |
| Calculador de pérdidas | `OpticalBudgetService` (lee MR-14, por eso hoy no calcula) | — |
| Grafo de red | `RedGraphService` (caminador, ya maneja `nivel` 1/2 de MR-14) | — |
| Nomenclatura | `NomenclaturaService`: `NAP-{ZONA}-{N}`, `T-…`, `D-…`, correlativo atómico (`lockForUpdate`) | `mapared_correlativos` vacía |

Calidad de los datos heredados (impacta toda la propuesta):

- Solo **900 de 2,124** cajas (899 de servicio, 1 de empalme) tienen nombre con el patrón `Z{n}C{m}`; **1,224** no
  (nombres libres, vacíos o de otro formato).
- Nombres `Z{n}C{m}` **repetidos**: 67 nombres usados por 136 cajas.
  Ya hay hoy dos cajas con el mismo "C2" en la misma zona.
- **1,036** de 1,830 NAP tienen al menos un splitter dentro; solo 64 de 294 mufas lo tienen. Esto confirma lo
  de #1603: el splitter de 1.er nivel suele estar en **mufas**, no en NAP, y no todas las mufas tienen uno cargado.
- `data.zone` y `data.tipo_caja_id` no existen en ninguna caja: la zona de una caja **hoy no está guardada**,
  solo va implícita en el nombre.
- El tipo de las cajas (NAP 8/16, mufa) lo da el diálogo (`service_box`/`junction_box`) y la cantidad de puertos
  de los splitters, no un catálogo.

---

## 2. Propuestas

### 2.1 Número de caja por zona («C2 de la zona Z25»)

**Qué guardar.** La caja ya lleva su nombre en `data.name`. La propuesta es **no inventar columna nueva para el
nombre**, sino normalizar el contenido: `Z{zona}C{n}` donde `n` es correlativo **por zona**. La zona de la caja
se guarda además en una columna propia (ver abajo) para validar y buscar sin parsear texto.

**Cómo se asigna.** Reutilizar `NomenclaturaService::siguienteCorrelativo(zona, 'caja')` (contador atómico,
`mapared_correlativos`, ya probado para NAP/troncal/drop). Se agrega el tipo `'caja'` y se **siembra** el contador
con el máximo `n` existente por zona la primera vez (un comando de backfill de solo lectura primero, con vista
previa; nunca renumera cajas ya existentes).

**Cómo se valida.**
1. Único `(zona, n)` entre `service_box` y `junction_box` juntas (hoy 67 nombres chocan).
2. Al editar el nombre a mano: se acepta, pero si es `Z{n}C{m}` y ya existe en esa zona → rechazo con el id de la
   caja que lo tiene.
3. Los nombres que no siguen el patrón (1,224) quedan como «sin número normalizado»: **no se bloquean**, se listan en
   un panel de pendientes (igual que el panel «Zonas PON» de #1615: proponer faltantes / reproponer con vista previa).

**Zona de la caja.** Tomada del puerto PON (`mapared_devices_ports.zone`, #1615) del que cuelga: la zona la manda la
ruta de luz (§2.6), no un texto. Mientras no exista el caminador, se deduce del prefijo del nombre.

**Propuesta de tablas/columnas (aditiva, reversible):**

```sql
-- Fase A (opcional si se quiere búsqueda indexada; el nombre ya está en nombre_gen)
alter table mapared_layers add column zona_caja varchar(32) null;          -- 'Z25'
alter table mapared_layers add column numero_caja int unsigned null;       -- 2
create index mapared_layers_zona_numero_idx on mapared_layers (zona_caja, numero_caja);
-- down(): dropIndex + dropColumn de las dos columnas.
```

Sin `UNIQUE` en BD (los 136 duplicados heredados lo impedirían); la unicidad se valida en servicio y se hace
`UNIQUE` solo cuando el panel de pendientes llegue a 0 repetidas. Alternativa sin migración: dejar todo en
`data.name` y validar por `nombre_gen` (ya indexado); es lo que recomiendo para la **primera entrega**.

**Riesgos:** nombres repetidos heredados; cajas sin zona deducible; cajas importadas con nombre libre; concurrencia
(resuelta por el `lockForUpdate`); mover una caja de zona no debe renumerar nada solo (misma regla de #1615).

### 2.2 Tipo y nivel de caja (empalme / 1.er nivel / 2.º nivel)

**Observación clave.** En el modelo viejo **el nivel no es de la caja, es del splitter**, y lo da la profundidad en la
ruta de luz: PON → … → splitter A → … → splitter B → … → cliente. La primera aparición es 1.er nivel, la
siguiente 2.º. `RedGraphService` ya calcula `nivel` para MR-14 y sabe caminar por niveles (`AbanicoPonNivelesTest`,
#1555). Una caja **hereda** el nivel de los splitters que contiene; una mufa sin splitter es de **empalme puro**.

**Propuesta (híbrida, recomendada):**
- **Tipo** (`empalme` | `servicio`): ya lo da `dialog` (`junction_box` / `service_box`). No guardar nada.
- **Nivel**: **inferido** por la profundidad del splitter al caminar (fuente de verdad), y **cacheado** en la caja
  solo si el rendimiento lo pide (la compuerta #1320 mide el costo). Una caja puede tener splitters de niveles
  distintos (NAP con 1.er y 2.º) → el valor es la lista, no un escalar; para filtrar/rotular se guarda el **mínimo**
  (el más cercano al PON).
- Estados derivados que la ficha debe mostrar: `empalme` (sin splitter), `N1`, `N2`, `N1+N2`, `sin_clasificar`
  (splitter sin camino al PON).

**Cuándo hace falta columna** (decisión 2 de #1603, opción B): solo si se quiere que el técnico **fije** el nivel a
mano cuando el grafo está incompleto (cadena rota, 49 de 160 puertos PON completos en dev). Propuesta:

```sql
alter table mapared_layers add column nivel_caja tinyint unsigned null;    -- 1, 2, … ; null = inferir
alter table mapared_layers add column nivel_origen enum('inferido','manual') null;
-- down(): dropColumn de ambas.
```

Regla: `manual` gana sobre `inferido`; el recálculo nunca pisa un `manual`.

**Riesgos:** con 1,036 NAP con splitter y cadena rota en muchos, el nivel inferido saldrá `sin_clasificar` en una parte
grande; no renombrar `level` (es zoom).

### 2.3 Tipo y razón del splitter

Hoy el splitter solo tiene `data.ports` (8/16/32). **Propuesta:** ligar con el catálogo existente
`mapared_tipo_splitter` (que ya tiene razón, número de puertos y pérdida):

```sql
alter table mapared_devices add column tipo_splitter_id bigint unsigned null;  -- FK lógica a mapared_tipo_splitter
create index mapared_devices_tipo_splitter_idx on mapared_devices (tipo_splitter_id);
-- down(): dropIndex + dropColumn.
```

Backfill sugerido (nunca automático, con vista previa): `data.ports = 8` → «1:8» (id 3); `16` → «1:16» (id 4);
`32` → «1:32» (id 5). Los 1,138 splitters actuales quedarían cubiertos por 3 tipos. Los desbalanceados
(50/50 … 1/99) se eligen a mano: tienen `perdida_paso_db` y `perdida_derivacion_db` en vez de `perdida_db`, y
solo el técnico sabe cuál usó. La **pérdida** (F4 de #1603) sale del catálogo: `perdida_db` (balanceado) o
paso/derivación por la salida usada.

`mapared_splitters` (MR-14) queda como destino futuro: su `nivel` y `puerto_entrada_padre_id` se llenarían desde el
caminador cuando se migre.

**Riesgos:** splitters con puertos distintos de 8/16/32 o `data.ports` ausente; un splitter ya conectado no debe
cambiar de razón sin avisar (cambia el presupuesto óptico).

### 2.4 Entradas y salidas de la caja

Según #1597, **manda `mapared_fibers`** (ocupación real = existe conexión; cortes en `mapared_fibers_cut`;
trazo en las rutas). `mapared_hilos` (12,320 filas, todas «libre») no está sincronizada con las conexiones y no
debe ser la fuente de «qué entra y qué sale».

Derivación sin migración (lectura): para una caja `L`
- **Entradas** = hilos (`mapared_fibers`) de las rutas que terminan en `L` o pasan por `L`, con conexión
  hacia un puerto/bandeja de `L` (conexiones de `mapared_devices_ports_connections` con `layer_id = L`).
- **Salidas** = hilos de rutas que parten de `L`, más los puertos de salida de sus splitters (`mapared_devices_ports`).
- **Fusión** = conexión fiber↔fiber con `data.type='fusion'` (4,322); **línea** (`linea`, 653) = tramo continuo.
- **Corte** = fila en `mapared_fibers_cut` con `layer_id = L`.

Lo que falta es la **pérdida de la fusión** (hoy `null`). Propuesta aditiva (fase D, junto con F4 de #1603):

```sql
-- pérdida por fusión sin tocar la conexión existente
alter table mapared_devices_ports_connections add column perdida_db decimal(5,2) null;
-- down(): dropColumn.
```

con valor por defecto de configuración (`config('mapared.perdida_fusion_db')`, p. ej. 0.10) cuando está `null`, y la
tabla `mapared_empalmes` de MR-14 queda sin usar hasta la migración completa.

**Riesgos:** rutas importadas de KMZ (2,207) no tienen hilos; cajas sin coordenadas (las 2,124 con coordenadas hoy,
pero las futuras importaciones pueden venir sin ellas); cajas sin ruta asociada → entradas vacías.

### 2.5 QR por caja

- **Código corto**: `codigo_qr` de 8 caracteres (base32 sin ambiguos), único, **no secuencial**, que no revela datos
  de cliente. Distinto del nombre `Z25C2` (que sí puede repetirse en importaciones).
  ```sql
  alter table mapared_layers add column codigo_qr char(8) null;
  create unique index mapared_layers_codigo_qr_uq on mapared_layers (codigo_qr);
  -- down(): dropIndex + dropColumn.
  ```
  Se genera al primer pedido de impresión (perezoso), nunca masivo.
- **Ficha móvil de solo lectura, con login** (decisión 3 de #1603, A): `GET /mapa-red/c/{codigo}` con permiso
  `mapa_red_view`. Muestra: nombre `Z25C2`, tipo, nivel (§2.2), splitters con razón y puertos libres/ocupados,
  entradas/salidas (§2.4), última potencia medida (F7) y foto. Sin edición.
- **App del personal**: su escáner hoy solo llena el campo de serie y **no hay endpoint de red** en la app. Fase
  aparte: un endpoint `GET /api/app/red/caja/{codigo}` con el token de la app y que el escáner, al leer
  `…/c/{codigo}`, abra la ficha.
- **Riesgos:** el mapa no está adaptado a teléfono (la ficha debe ser una vista propia, no el mapa); etiquetas
  impresas con QR que apunta a un host cambiante → usar una ruta relativa corta y el dominio configurado; código
  QR público por token queda **descartado** (decisión 3, opción A).

### 2.6 Enchufe con la ruta de luz y con la nomenclatura del cliente

**Ruta de luz (F1 de #1603).** El caminador baja PON → ODF/troncal → mufas (empalme y splitter N1) → NAP
(splitter N2) → puerto del cliente. Cada *salto* es `{tipo, caja_id, splitter_id|null, nivel, hilo, pérdida}`; la
**caja de 2.º nivel** es el último nodo antes del cliente y el que lleva el QR/ficha. El nivel de §2.2 sale de
contar splitters en ese recorrido, así que **comparten el mismo caminador** (no hay segunda lógica): un solo
servicio expone «camino del PON» y «ficha de la caja» y reutiliza `RedGraphService`.

**Nomenclatura del cliente.** Patrón vigente `<distrito><n>Z<n>C<n>:<n>` (82,698 de 91,914 en dev, #1615) =
**zona + caja + puerto**. Con §2.1 cada pieza queda respaldada: `Z<n>` = `mapared_devices_ports.zone` del puerto
PON, `C<n>` = `numero_caja` de la caja (o su `data.name`), `:<n>` = puerto de salida del splitter. Propuesta: **la
nomenclatura se deriva, no se captura**, y cualquier diferencia entre la derivada y la del cliente se lista como
«fuera de nomenclatura» (nunca se reescribe sola).

---

## 3. Fases ordenadas (cada una cierra sola, aditiva y reversible)

| Fase | Contenido | Migración | Depende de |
|---|---|---|---|
| **A** | Servicio de número de caja (`NomenclaturaService` tipo `caja`), validación de único por zona, panel de pendientes (1,224 sin patrón · 67 repetidos) con proponer/confirmar | Ninguna | — |
| **B** | Servicio «ficha de caja» solo lectura: tipo, nivel **inferido**, splitters, entradas/salidas desde `mapared_fibers` | Ninguna | F1 caminador (#1603) |
| **C** | `tipo_splitter_id` + backfill con vista previa (8/16/32) y, si hace falta, `nivel_caja`/`nivel_origen` | 1–2 columnas | A, B |
| **D** | Pérdidas: catálogo por razón del splitter, pérdida por fusión, valor por defecto | 1 columna | C, F4 de #1603 |
| **E** | QR por caja: `codigo_qr`, ruta `/mapa-red/c/{codigo}`, etiquetas imprimibles | 1 columna + índice único | B |
| **F** | App del personal: endpoint de red y escáner abre la ficha | Ninguna (código en la app) | E |
| **G** | Medición del técnico ligada a caja/puerto (`mapared_orden_elementos` o columna nueva; decisión 4 de #1603) | A decidir | E, F |

Orden de menor a mayor riesgo; A y B pueden arrancar ya (mismo criterio que F1/F2 de #1603).

---

## 4. Riesgos transversales

- **Datos heredados**: 1,224 de 2,124 cajas sin nombre `Z{n}C{m}`; 67 nombres repetidos (136 cajas). Nada se renumera
  solo; todo cambio pasa por vista previa + confirmación (misma regla de #1615).
- **Cadena rota**: solo 49 de 160 puertos PON con cadena completa → el nivel inferido saldrá `sin_clasificar`
  en buena parte; de ahí la columna manual opcional.
- **`level` ≠ nivel de caja**: es zoom; reutilizarlo rompería el mapa.
- **Dos modelos de hilo**: toda lectura nueva va contra `mapared_fibers`; MR-11/MR-14 se tocan solo al migrar.
- **Cajas sin coordenadas** o con coordenadas por defecto: el QR y la ficha deben funcionar sin mapa.
- **Rendimiento**: la compuerta #1320 (`RendimientoApiTest`) debe correrse al implementar cada fase; el caminador por
  niveles ya demostró pocas consultas en #1555.
- **Permisos**: ficha en solo lectura con `mapa_red_view`; las acciones de asignación usan el middleware de
  escritura del site existente; permisos nuevos solo vía `givePermissionTo` en su propia migración.
- **Producción**: nada de esto se aplica allá sin bitácora previa y SQL revisado por Irving.

## 5. Preguntas abiertas para Irving

1. ¿Se acepta **inferir** el nivel (recomendado) y agregar la columna manual solo si hace falta?
2. ¿El número de caja debe ser **único por zona** o por **site**/distrito? (hoy el prefijo de distrito vive en el
   nombre del cliente, no en la caja.)
3. ¿Aprobada la ficha del QR **con login** (decisión 3 de #1603)?
4. ¿Qué hacer con los 1,224 nombres no normalizados: dejarlos, o proponer renombrado por lotes con vista previa?

## 6. Compuerta #1320

Documento nuevo, sin código: no cambia ninguna consulta ni endpoint. Antes/después: sin variación. `RendimientoApiTest`
sigue roja por una causa ajena (middleware `SoloLectura`, #1599); no se corrió ni se subieron metas.
