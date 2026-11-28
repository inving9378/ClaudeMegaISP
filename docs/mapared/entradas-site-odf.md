# Entradas al site hacia el ODF por la parte trasera — propuesta de diseño (E1, #1678)

Paraguas #1677. Solo diseño: **sin código y sin migraciones aplicadas**. Todos los ejemplos son genéricos.

## 0. Qué se pide, en una frase

Cada entrada al site se dibuja como un **cable negro** (la chaqueta) que va de la entrada al ODF **por detrás del
equipo**. La troncal tiene N hilos y el hilo n ocupa el puerto `desfase + n` del ODF, siguiendo el orden de colores
(fila = buffer, columna = color de fibra, TIA-598 ya implementado en #1657/#1663). El cable termina con una llave al
costado de las filas que alimenta y una etiqueta «Troncal X · hilos 1-48 → B1–B4».

## 1. Mapeo hilo → puerto por colores

Con `n` = número de hilo (1..N) y `d` = desfase (primer puerto − 1, por defecto 0):

| Dato | Fórmula |
|---|---|
| puerto | `p = d + n` |
| fila / buffer | `ceil(p / 12)` (cuadrícula de 12 columnas, `data.buffer12`) |
| columna / fibra | `((p − 1) mod 12) + 1` → color según `colores-fibra.json` (`tia598_12`) |
| rango que ocupa | `d+1 … d+N` → buffers `ceil((d+1)/12) … ceil((d+N)/12)` |

Comportamiento por tamaño de troncal (con `d = 0`, ODF en modo buffer de 12 columnas):

| Hilos | Buffers (filas) | Notas |
|---|---|---|
| 12 | B1 | una fila completa |
| 24 | B1–B2 | |
| 48 | B1–B4 | |
| 96 | B1–B8 | |
| 144 | B1–B12 | ODF de 144 puertos o más |

Con desfase múltiplo de 12 la troncal arranca limpia en una fila (ej.: 48 hilos en B1–B4 y 24 hilos con `d = 48`
en B5–B6). Con desfase **no** múltiplo de 12 el rango empieza a media fila: es válido, y la llave cubre la fila
parcial (se advierte en el formulario, no se bloquea).

**ODF que no está en modo buffer** (`buffer12` apagado, `colores_hilo = ninguno`): la fórmula de puerto `p = d + n`
no cambia; solo cambia la presentación. Fila y columna salen de la cuadrícula real (`data.columns`) en vez de 12:
`fila = ceil(p / columns)`, `columna = ((p − 1) mod columns) + 1`; no hay color de fibra, el detalle muestra solo
el número de puerto y la etiqueta usa «filas X–Y» en lugar de «B1–B4». Misma función, el ancho de columna es parámetro.

La fórmula debe vivir **una sola vez** en el motor existente (`helper/disposicionRack.js` y su gemelo
`Support/DisposicionRack.php`), como `puertoDeHilo(n, desfase)` y `rangoDeTroncal(hilos, desfase, cuadricula)`,
para que el dibujo y el servidor no diverjan (mismo criterio que #1663).

## 2. Dónde se guarda

Hoy existe `mapared_site_entradas` (id, layer_id, nombre, lado, posicion, tipo, cable_id, notas) y, desde #1438,
`mapared_asignaciones_hilo` (hilo → puerto, únicos por hilo y por puerto, con `entrada_id`, `cable_id`, estado
planeado|instalado e historial). **Esta segunda tabla ya es el «hilo n → puerto p» real**; no hay que inventar otra.

Lo que falta es solo el **plan de entrada**: a qué ODF llega, desde qué puerto y cuántos hilos usa.

**Propuesta (sin migración): JSON en `mapared_devices.data` del ODF**, como se hizo con zona y sentido:

```json
"entradas_odf": [
  { "entrada_id": 12, "etiqueta": "Troncal A", "hilos": 48, "desfase": 0 },
  { "entrada_id": 13, "etiqueta": "Troncal B", "hilos": 24, "desfase": 48 }
]
```

- El **ODF destino** es el propio equipo que guarda el JSON (no hace falta columna).
- `entrada_id` es referencia blanda a `mapared_site_entradas.id`; `hilos` y `desfase` son el rango.
- Normalización en servidor con el gemelo PHP (como `data.disposicion`), escritura con `mapa_red.escribe:contenido-site`
  y registro en `MapaRedHistorial`. Sin permisos nuevos.

**Migración aditiva PROPUESTA (no aplicar; solo si el JSON se queda corto, p. ej. para consultar «qué ODF recibe la
entrada X» sin leer JSON):**

```php
Schema::table('mapared_site_entradas', function (Blueprint $t) {
    $t->unsignedBigInteger('odf_device_id')->nullable()->index();   // ODF destino (referencia blanda)
    $t->unsignedInteger('desfase')->default(0);                      // primer puerto - 1
    $t->unsignedInteger('hilos')->nullable();                        // N; null = los del cable
});
```

Recomendación: **empezar con el JSON** (cero migración, reversible). Pasar a columnas solo si aparece la necesidad de
consultar por entrada. El número de hilos real, cuando exista cable ligado, se toma de la troncal (§3), no se duplica.

## 3. Cómo evita chocar con #1597

#1597 (selección de troncales cercanas) aún no decide el modelo troncal/hilo; la guardia recomienda
`mapared_fibers` como fuente única del hilo.

**Se puede hacer ya, sin decidir #1597** (solo dibujo con datos de ejemplo/planeados):
- guardar el plan `entradas_odf` (etiqueta, hilos, desfase) a mano, sin ligar cable;
- dibujar cable negro, llave, etiqueta, resaltado y detalle hilo por hilo calculado con la fórmula (§1);
- validaciones (§4).

**Espera a #1597** (ligar hilos reales):
- tomar `hilos` y el color real del hilo desde `mapared_fibers` (`buffer`, `number`, `color`) en vez de la fórmula;
- crear `mapared_asignaciones_hilo` reales desde el plan.

Regla para no chocar: el plan guarda solo `entrada_id` y `desfase`; **nunca copia hilos**. Cuando #1597 decida, el
detalle cambia de fuente (fórmula → `mapared_fibers`) sin migrar nada del plan.

## 4. Reglas de validación

1. **Sin traslape**: dos troncales del mismo ODF no pueden ocupar el mismo puerto: para todo par,
   `[d1+1, d1+N1]` ∩ `[d2+1, d2+N2]` = ∅. Es la misma garantía que ya da el único `device_port_id` de
   `mapared_asignaciones_hilo`; el plan la verifica antes, con mensaje claro («Troncal B choca con Troncal A en B4»).
2. **No exceder el ODF**: `d + N ≤ total de puertos del ODF`.
3. **Desfase ≥ 0 y N ≥ 1**, enteros.
4. **Reconfigurar el ODF** (cambiar filas/columnas/buffer): solo **redibuja**. Los números de puerto no cambian de
   significado; si el rango deja de caber, el plan se **conserva**, se marca «excede el ODF» (rojo, sin borrar nada) y
   se pide al usuario ajustar. Nunca se renumera ni se tocan conexiones/hilos asignados.
5. Si el cable está en una asignación ya **instalada**, el plan no puede cambiar su desfase (se avisa).

## 5. Dibujo

- **Capas**: el cable negro va **debajo** de las placas de los equipos (orden de capas), con **borde fino claro**
  para distinguirse del fondo oscuro; se ve entre equipos y en los huecos, y entra «por detrás» del ODF.
- **Ruteo**: reutilizar `resources/js/composables/ruteoOrtogonal.js` (`rutearPorPasillos`, `PASO_CARRIL`) para ir de la
  entrada del site (lado + posición) al costado del ODF por los pasillos; las rutas persistidas de `mapared_rutas_rejilla`
  (con `entrada_id`) ya describen ese recorrido y se reutilizan si existen.
- **SvgConnections.vue**: se reutiliza para pintar la polilínea; E2 solo agrega un estilo «cable negro» (trazo ancho
  oscuro + borde claro), sin tocar el de los cables de puerto.
- **Llave/corchete**: en el costado del ODF, de la primera a la última fila del rango (`rangoDeTroncal`), con la
  etiqueta «Troncal X · hilos 1-48 → B1–B4».
- **Resaltado**: al pasar el cursor sobre el cable o la llave se resaltan las filas del tramo (reutiliza el resaltado
  de fila de `PlacaFrontal.vue`).
- **Detalle hilo por hilo**: panel (tabla n · color · puerto) con el color de `colorHiloBuffer` / `colores-fibra.json`.

**Archivos que tocaría E2** (mínimos y aditivos): `helper/disposicionRack.js` + `Support/DisposicionRack.php`
(fórmula y rango), un componente nuevo `components/others/EntradasOdfCapa.vue` (dibujo y detalle), el
formulario del ODF para capturar el plan (nuevo bloque en `components/devices/`, como `DisposicionPuertosCampos.vue`)
y el controlador de equipos para normalizar `data.entradas_odf`.

**Cómo no chocar con la cadena S5→S8 (#1666)**: esa cadena edita `PlacaFrontal.vue` y `SiteConfiguration.vue`.
E2 no los modifica salvo **una línea de montaje** del componente nuevo y una **prop** de resaltado, y se hace después de
que la cadena mezcle o en un commit pequeño aparte; todo lo demás va en archivos nuevos.

## 5b. Detalles del mockup aprobado por Irving (18-nov)

Obligatorios en el diseño (E1) y en el dibujo (E2/E3). Sustituyen o precisan lo de la sección 5 donde difieran.

1. **Trasera**: el ODF muestra una **franja oscura a la izquierda** del equipo con la leyenda «TRASERA». El cable negro
   llega a ella y su **último tramo va punteado** (pasa por detrás del equipo).
2. **Corchete**: el cable termina en un corchete que abarca **exactamente las filas que alimenta**, con la etiqueta
   «Troncal X · hilos 1-48 → B1–B4».
3. **Color de identificación por troncal**: tinta **solo** los puertos que alimenta y su corchete. El **cable siempre es
   negro** con borde fino claro (nunca toma el color de la troncal).
4. **Resaltado**: al pasar el cursor o hacer clic en una entrada o en su cable se resalta su tramo (sus filas, su corchete
   y sus puertos) y la **otra troncal se atenúa**.
5. **Detalle hilo por hilo**, debajo del dibujo: número de hilo, color de fibra (lista única `colores-fibra.json`,
   TIA-598) y puerto del ODF al que llega.
6. **Avisos**:
   - **Rojo**: dos troncales ocupan el mismo puerto.
   - **Rojo**: el rango pasa del último puerto del equipo.
   - **Ámbar**: el primer puerto no empieza en fila nueva (`(desfase mod columnas) ≠ 0`); el color del hilo ya no
     coincide con el de la columna.
7. **Desfase**: por defecto solo múltiplos de las columnas del buffer (12). Cualquier otro valor pide **confirmación
   explícita** y muestra el aviso ámbar. Esto precisa la pregunta 2 de la sección 6: sí se permite, pero con confirmación.
8. **Fuera de este paraguas** (items aparte, sin despachar): la vista trasera con columnas espejadas y las troncales con
   buffer incompleto.

**Datos de ejemplo genéricos para las pruebas de E2/E3** (ODF de 6 filas × 12 columnas = 72 puertos):

| Caso | Troncal(es) | Resultado esperado |
|---|---|---|
| Base | A: 48 hilos, desfase 0 · B: 24 hilos, desfase 48 | A → B1–B4, B → B5–B6; sin avisos |
| Ámbar | C: 24 hilos, desfase 6 | arranca en la mitad de la fila 1 (puerto 7); aviso ámbar |
| Choque | A (1–48) y D: 12 hilos, desfase 40 | puertos 41–48 en común; rojo |
| Excede | E: 24 hilos, desfase 60 | termina en el puerto 84 > 72; rojo |

## 6. Fases, riesgos y preguntas

| Fase | Contenido | Riesgo |
|---|---|---|
| E2 | Fórmula en el motor (JS+PHP) con pruebas; guardar y validar `data.entradas_odf`; formulario del plan | bajo: aditivo, sin migración |
| E3 | Dibujo (cable negro trasero, llave, etiqueta, resaltado, detalle); compuerta #1320 si hay endpoints | medio: choque de merge con S5→S8; rendimiento del SVG con muchas troncales |
| E4 (tras #1597) | Ligar hilos reales desde `mapared_fibers` y crear asignaciones | medio: depende de la decisión de #1597 |

**Preguntas para Irving (con recomendación):**
1. ¿Guardar el plan en JSON del ODF o en columnas de `mapared_site_entradas`? **Recomendación: JSON** (sin migración); columnas solo si hace falta consultar por entrada.
2. ¿Permitir desfase que no sea múltiplo de 12? **Recomendación: sí, con aviso ámbar y confirmación explícita** (múltiplos de 12 por defecto; ver 5b).
3. ¿Un traslape bloquea el guardado o solo avisa? **Recomendación: bloquear** (dos troncales en un puerto es un error físico).
4. ¿Esperar a #1597 para ligar hilos reales? **Recomendación: sí**; E2/E3 con plan y fórmula, E4 después.
5. ¿Qué hacer si el ODF se reconfigura y el rango ya no cabe? **Recomendación: conservar el plan y marcarlo en rojo**, sin renumerar.
