# Caja de servicio · Presupuesto óptico — contrato de vista (#1744, S11-a)

Contrato de la sección «Presupuesto» de la ventana de la caja de servicio. El backend es el de S10 (#1706; ver
`docs/mapared/caja-servicio.md` § Presupuesto óptico). Lógica pura de la vista: `resources/js/components/module/mapared/helper/presupuestoCaja.js`
(probada con `tests/Unit/js/presupuestoCaja.fixture.json` + `presupuestoCaja.harness.mjs` vía `tests/Unit/MapaRedPresupuestoCajaJsTest.php`).
La UI (componente Vue) es de S11-b; aquí no se toca `CajaServicio.vue`.

## 1. Qué muestra
1. **Resumen**: potencia *esperada* (dBm), *declarada* (última medición de caja a 1490 nm), *desviación* = declarada − esperada y
   **semáforo**: verde ≤ ±1.0 dB, ámbar ≤ ±2.0 dB, rojo más allá (bordes inclusivos; tolerancias en `tolerancias_db` de la respuesta).
   Sin declarada no hay desviación ni semáforo (gris «Sin declarada»). Si `exacta=false` o hay `motivo`, se avisa que el cálculo es una cota / no hay ruta.
2. **Ruta OLT → caja con pérdida por tramo**: tabla `filasCalculo()` — concepto, pérdida, pérdida acumulada, potencia tras el paso y **origen** de cada valor.
3. **Historial de declaradas**: `historial_declarada` (fecha, técnico, valor, nota).
4. **Alertas** (`alertas[]`): desviación ámbar/roja y declarada bajo la sensibilidad de la ONU.

## 2. Cálculo tramo a tramo (`pasos[]`)
`concepto` ∈ `pon`, `latiguillo_olt`, `frontal_trasera`, `fusion_pigtail`, `troncal`, `empalme_intermedio`, `empalme_caja`, `splitter`, `drop`.
Esperada = PON − Σ pérdidas. Cada paso trae `perdida_db`, `perdida_acumulada_db`, `potencia_dbm` y `origen`:
`catalogo` (valor por defecto de `CatalogoOptico`) · `capturado` (dato del técnico) · `automatico` (longitud del trazo) · `olt` (lectura de la OLT) · `sin_dato` (se cuenta 0, marcado).
`detalle`: splitter → `relacion` («1:2»), troncal → `longitud_m`, `longitud_origen`, `atenuacion_db_km`; organizador con excepción → `motivo`.

## 3. Capturas (una función de URL por acción)
| Captura | Función | Método y cuerpo | Permiso |
|---|---|---|---|
| Leer presupuesto | `urlPresupuesto(layerId)` | GET | `mapa_red.caja.presupuesto.view` |
| Potencia del puerto PON | `urlPuertoPon(portId)` | PUT `{potencia_dbm}` (null la quita). Origen `capturado`; si la OLT entrega `tx_dbm` gana y se marca `olt` | `…presupuesto.editar` |
| Organizador frontal-trasera / fusión | `urlOrganizador(deviceId)` | PUT `{frontal_trasera_db, fusion_pigtail_db}` | `…presupuesto.editar` |
| Excepción por puerto (gana al organizador) | `urlExcepcionPuerto(portId)` | PUT `{frontal_trasera_db, fusion_pigtail_db, motivo}`; **el motivo es obligatorio** (`validarExcepcionPuerto`) | `…presupuesto.editar` |
| Troncal: longitud automática / ajuste manual / atenuación propia | `urlTroncal(cableId)` | PUT `{longitud_manual_m, atenuacion_db_km}`; la manual gana a la automática; null vuelve a automática / global | `…presupuesto.editar` |
| Declarar potencia de la caja | `urlDeclarada(layerId)` | POST `{dbm, nota}` (`validarDeclarada`: −60 a 10 dBm) | `mapa_red.caja.declarada.crear` |

`accionesPermitidas(can)` traduce los tres permisos a `{ver, editar, declarar}` para mostrar/ocultar controles. Las escrituras llevan el middleware
`mapa_red.escribe:caja-servicio` (S10). Este item no crea permisos ni rutas: ya los registró S10.

## 4. Fixture y pruebas
La fixture es ficticia (sin datos reales). Cubre: semáforo con bordes, formatos de dB/dBm, filas del cálculo (concepto con detalle, motivo, `sin_dato`),
resumen con y sin ruta, origen de la potencia PON, validaciones, alertas, permisos y URLs.
