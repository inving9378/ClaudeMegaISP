# Contrato — Ducto en el lienzo: agregar/quitar cable y entrada (tramo C de #1988 → #1990)

Rutas bajo `/mapa-red/api`. Lectura: `mapa_red_view`. Escritura: `mapa_red.escribe:contenido-site`.
Ejemplos genéricos. Reutiliza lo de #1976 (`docs/mapared/contrato-entradas-cables.md`); aquí solo lo nuevo.

## Cómo se ubica el punto del ducto en el mapa
1. Centro del site = `lat`/`lng` de la capa (o `coords.lat`/`coords.lng`).
2. Cuarto (`mapared_cuartos`): `ancho_px`, `alto_px`, `metros_por_px`. El lienzo tiene el origen arriba a la
   izquierda, y el cuarto se centra en el site. Punto de pared (igual que `puntoDeEntrada`, rejillasSite.js):
   `x = lado=derecha ? ancho_px : 0`, `y = min(posicion, alto_px)`.
3. Desplazamiento en metros desde el centro: `este = (x - ancho_px/2) * metros_por_px`,
   `sur = (y - alto_px/2) * metros_por_px`. Se convierte a lat/lng con proyección local equirectangular.
4. **Desviación:** si el site no tiene cuarto o `metros_por_px` (sin escala), se usa el punto del site
   (`"origen": "site"`). Con escala, `"origen": "pared"`.
Troncal «dibujada» = ruta de `mapared_layers` (`dialog=route`) con trazo (≥2 puntos). Distancia = mínima
punto→polilínea. La búsqueda de candidatas es un solo servicio: `Support/TroncalesCercanas` (#1903/#2060).

## 1. Troncales cercanas a un ducto — `GET /layers/{site}/entradas-site/{entrada}/troncales-cercanas?radio_m=&q=`
- `radio_m` (por defecto 200, máximo `mapared.troncales_cercanas.radio_max_m`): rango. Sin `q` se listan las del
  rango más las 20 más cercanas de fuera (hasta el radio máximo), marcadas `fuera_de_rango`.
- `q`: busca por nombre (sin mayúsculas ni acentos) a cualquier distancia, máximo 50.
```json
{
  "entrada": { "id": 12, "nombre": "Ducto 1" },
  "radio_m": 200, "radio_max_m": 1000, "busqueda": "",
  "origen": "pared",
  "punto": { "lat": 19.4326, "lng": -99.1332 },
  "troncales": [ { "ruta_id": 90, "cable_id": null, "nombre": "Troncal A", "tipo": "FO48", "hilos": 48,
                   "distancia_m": 35.2, "fuera_de_rango": false, "en_ducto": null } ],
  "vacio": false,
  "mensaje_vacio": null
}
```
Ordenadas por distancia. Las que ya están en un ducto del site traen `en_ducto: {entrada_id, nombre, este}`.
`vacio` = no hay ninguna libre dentro del rango (con `q`: ninguna coincide); `mensaje_vacio` dice el porqué.
`404` si la entrada no es del site; `422` si el site no tiene coordenadas. No crea nada.

## 2. Agregar cable — `POST /layers/{site}/entradas-site/{entrada}/cables`
Cuerpo `{ "cable_id": 7 }` (#1976) o `{ "ruta_id": 90 }` (#2060). Un cable solo en un ducto (422 si ya está en otro).
Con `ruta_id` (`Support/CableDeRuta`): usa el cable ligado a la ruta (`mapared_cables.ruta_layer_id`) o el del mismo
nombre si una sola ruta lleva ese nombre; si no hay, lo crea (nombre, hilos de `mapared_fibers`, trazo, liga). No
modifica cables existentes. `422` si la ruta no existe, no tiene trazo o no tiene hilos.

## 3. Quitar cable — vista previa `GET …/cables/{cable}/desconexion` y `DELETE …/cables/{cable}` (ya existen, #1976)
Cuerpo `{ "confirmar": true }`. Desconecta hilos en transacción con historial y quita el cable del ducto; **la troncal
(`mapared_cables`) no se borra**.

## 4. Quitar entrada — resumen `GET /layers/{site}/entradas-site/{entrada}/borrado` (amplía #1983)
Respuesta existente más: `"cables_sin_ducto": 2`, `"troncales_borradas": 0`. Borrado:
`DELETE /layers/{site}/entradas-site/{entrada}` (ya existe) con `accion=quitar|mover`; no borra troncales.

## Diálogos (componentes en `resources/js/components/module/mapared/components/others/`)
- `DialogoAgregarCable.vue` — props: `modelValue` (bool), `siteId`, `entrada` `{id,nombre,numero}`. Carga el punto 1.
  Buscador por nombre; lista `nombre` + `tipo · hilos · distancia` con marcas «fuera de rango» (pide confirmación) y
  «ya en …» (no elegible). Vacío: el motivo y «Ampliar a 500 m / 1 km». Nunca queda en blanco.
  Eventos: `update:modelValue`, `agregado` (payload `{entrada}` del POST).
- `ConfirmarQuitarCable.vue` — props: `modelValue`, `siteId`, `entradaId`, `cable` `{cable_id,nombre}`. Carga la vista
  previa y confirma con el DELETE. Eventos: `update:modelValue`, `quitado` (payload del DELETE).
- `ConfirmarQuitarEntrada.vue` — props: `modelValue`, `siteId`, `entrada` `{id,nombre}`. Carga el resumen; con cables
  pide quitar o mover (`accion`). Eventos: `update:modelValue`, `quitada`.
Los conecta el tramo B (#1992); este tramo no edita `SiteConfiguration.vue`.
