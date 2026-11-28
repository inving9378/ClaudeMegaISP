# Contrato — Entradas con varios cables (servidor, #1976 → pantalla #1975)

Todas las rutas cuelgan de `/mapa-red/api`. Lectura: permiso de ver el mapa (`mapa_red_view`). Escritura:
mismo candado que `entradas-site` (`mapa_red.escribe:contenido-site`). Ejemplos genéricos.

## Modelo
Tabla puente aditiva `mapared_site_entrada_cables` (`id, layer_id, entrada_id, cable_id, orden`). Un cable solo
puede estar en UNA entrada por site (único `layer_id + cable_id`). `mapared_site_entradas.cable_id` se conserva:
es el primer cable de la entrada (espejo para lo que ya lo lee). Las «troncales» de una entrada son sus rutas
(`mapared_rutas_rejilla.entrada_id`).

## 1. Listar — `GET /layers/{site}/entradas-cables`
```json
{
  "entradas": [
    {
      "id": 12, "nombre": "Entrada norte", "lado": "izquierda", "posicion": 40, "tipo": "troncal",
      "cables": [
        { "cable_id": 7, "nombre": "TRONCAL-A", "orden": 1, "hilos": 48, "conectados": 24 }
      ],
      "troncales": [ { "connection_id": 301, "largo_px": 540 } ],
      "hilos": 48, "conectados": 24
    }
  ],
  "sin_entrada": {
    "cables": [ { "cable_id": 9, "nombre": "TRONCAL-B", "hilos": 12, "conectados": 12 } ],
    "troncales": [ { "connection_id": 302, "largo_px": 210 } ]
  }
}
```
`conectados` = hilos del cable con asignación a un puerto en este site. «Sin entrada» = cables con hilos
conectados en el site que ninguna entrada reclama, y rutas sin `entrada_id`.

## 2. Agregar cable — `POST /layers/{site}/entradas-site/{entrada}/cables`
Cuerpo: `{ "cable_id": 7 }`. Éxito `200`: `{ "entrada": { …misma forma que un elemento de «entradas» del punto 1… } }`.
`422` (`{"message": "...", "errors": {"cable_id": ["..."]}}`) si el cable no existe, ya está en esta entrada o ya
está en OTRA entrada del site (el mensaje dice cuál). Si algo falla no cambia nada.

## 3. Vista previa de quitar — `GET /layers/{site}/entradas-site/{entrada}/cables/{cable}/desconexion`
Solo lectura. `404` si el cable no está en esa entrada.
```json
{
  "cable": { "cable_id": 7, "nombre": "TRONCAL-A" },
  "entrada": { "id": 12, "nombre": "Entrada norte" },
  "troncales": [ { "connection_id": 301, "largo_px": 540 } ],
  "total_hilos": 24,
  "buffers": [ { "buffer": 1, "hilos": 12 }, { "buffer": 2, "hilos": 12 } ],
  "hilos": [ { "hilo_id": 55, "buffer": 1, "numero": 3, "puerto_id": 910, "puerto": "P3", "equipo_id": 40, "equipo": "ODF 1" } ],
  "resumen": "Quitar TRONCAL-A de «Entrada norte» desconecta 24 hilos (2 buffers) de 1 equipo (ODF 1)."
}
```

## 4. Quitar cable — `DELETE /layers/{site}/entradas-site/{entrada}/cables/{cable}`
Cuerpo: `{ "confirmar": true }` (obligatorio; sin él `422`, no cambia nada). En una sola transacción desconecta
los hilos del cable en el site (cara trasera / plan `entradas-odf`, con historial de asignaciones), quita la fila
puente y deja historial en `mapared_historial` (`entidad_tipo=site_entrada`, `campo=cables`).
Éxito `200`: `{ "desconectados": 24, "entrada": { … } , "deshacer": "<token|null>", "deshacer_segundos": 6 }`
(el token sirve con `POST /layers/{site}/asignaciones/deshacer` ya existente para reconectar hilos; el cable
vuelve a la entrada con el POST del punto 2).

## Backfill
`php artisan mapared:entradas-cables-backfill` (simulación por defecto, imprime conteos) · `--aplicar` escribe.
Idempotente: toma `cable_id` de cada entrada y el cable de las asignaciones ligadas a una entrada; lo que no se
puede asignar queda en «Sin entrada», no se inventa.

## #2037 — troncales conectadas a un organizador (solo lectura)

`App\Modules\Addons\MapaRed\Support\TroncalesOrganizador::delSite($site)` (consultas fijas por site). No escribe datos.

- Fuente 1: conexiones hilo → puerto del mapa viejo (`mapared_devices_ports_connections`) hacia un organizador u ODF
  del site. Ruta = cable con el mismo nombre; hilo = buffer corrido y número.
- Fuente 2: nombre normalizado igual (sin mayúsculas, acentos, espacios dobles, «ODF»/«ORGANIZADOR», «T-»/«TRONCAL»
  ni «FOnn»/«FOnn-n») → todo el cable, con `puerto_id: null` («puerto sin registrar»). Ambiguo: no marca, va en `avisos`.
- `entradas-cables`: `avisos`; cada cable conectado agrega `organizador`, `con_puerto`, `sin_puerto`, `libres`, y
  `conectados` cuenta esos hilos.
- `entradas-detalle`: `troncales_organizador` (`nombre`, `cable_id`, `capa_id`, `total`, `organizadores`, `hilos`) y `avisos`.
- Conexión trasera y asignación: esos hilos y los puertos con hilo del mapa viejo no se ofrecen.
