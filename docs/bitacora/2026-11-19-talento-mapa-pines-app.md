## 2026-11-19 13:20 — Mapa en la app, pines al encargado y orden desde el pin (app 1.36)

**Pedido (plática de David con el encargado de planta externa, 19-nov):** que los técnicos vean la red en la
app sin poder cambiarla; que dejen pines con lo que ven mal y los manden en una carpeta solo al encargado;
que él saque de cada pin la tarea (con prioridad y color) para una persona o cuadrilla; que cada técnico vea
en el mapa solo sus órdenes, con los colores de la plataforma. Prioridad suya: tareas y mapa.

**Servidor (rama `feat/talento-mapa-pines-app`):**
- `GET /talento/api/mapa/red` (app): rutas, cajas, empalmes, postes, sites, gabinetes, objetos KMZ y zonas
  de `mapared_layers`, en formato compacto (~950 KB, ~220 KB comprimido; se comprime en PHP porque nginx no
  comprime JSON). Sin notas internas ni clientes. Con `?version=` igual solo responde `sin_cambios`.
  `MapaCampoService`, caché de 12 h por versión (conteo + máx id + máx updated_at).
- `GET /talento/api/mapa/ordenes` (app): las órdenes de la persona (abiertas y las terminadas de 7 días) con
  ubicación: pin del que salió → coordenadas de su plantilla → caja → cliente → `tasks.geo_data`. Las que no
  tienen ninguna solo se cuentan (`sin_ubicacion`).
- Carpetas de pines (app): `GET/POST /talento/api/carpetas`, `GET /carpetas/categorias`,
  `POST /carpetas/{id}/pines` (lat, lng, precisión, categoría, descripción, foto opcional),
  `DELETE /carpetas/{id}/pines/{pin}`, `POST /carpetas/{id}/enviar`. Cada carpeta es un
  `talento_recorridos` con `fuente=app` (#1311): mismas tablas y misma pantalla web. Severidad = la sugerida
  por la categoría (o media). Foto reducida a 1600 px (`RecorridoImportService::agregarFotoAHallazgo`).
- Evaluación del encargado (#1312, `EvaluacionHallazgosService`): `POST /talento/api/ordenes` acepta
  `priority` (Alta/Media/Baja; si no, la de la plantilla) y `hallazgo_ids` (exige `talento.recorridos.manage`;
  solo pines pendientes de carpetas enviadas): liga `talento_hallazgo_ordenes`, marca el pin «convertido» y
  pone la orden en el lugar del pin (`tasks.geo_data`). `POST /recorridos/{id}/hallazgos/{hid}/descartar`
  con motivo. Sin pines por revisar, la carpeta queda «evaluado». `GET /recorridos/pin/{hid}/para-orden`.

**Web:** Recorridos: en cada pin de una carpeta enviada, «Crear orden» (abre Nueva orden con
`?desde_pin=ID` ya llenada: nota con categoría y descripción, fotos, prioridad por severidad y, si la
plantilla pide coordenadas, las del pin) y «Descartar»; muestra «Orden #N» o el motivo del descarte. Las
carpetas de la app no muestran ruta, distancia ni archivo original. Nueva orden pide la prioridad.

**App 1.36 (TalentoEquipo, rama `feat/mapa-pines`):** pestaña «Mapa» para técnicos (WebView con Leaflet 1.9.4
de unpkg y mosaicos de OpenStreetMap, como Mapa de red). La red se guarda en el teléfono con su versión. Mis
órdenes con los colores del calendario: urgente rojo, media naranja, baja azul; en proceso amarillo; hecha
verde. Dejar presionado pone un pin (categoría, qué está mal, foto opcional con marca); la carpeta se envía al
encargado. Capas Red/Mis órdenes/Mis pines, leyenda, centrar en mi ubicación, «Mis carpetas». El login
muestra el motivo del 403.

**No entra en esta versión:** grabar la ruta con paradas (necesita GPS en segundo plano y el aviso de
privacidad que pidió Irving antes de grabar rutas, #1314); el encargado creando la tarea desde la app (va
en la siguiente); pines sin conexión (hoy piden señal); aviso al encargado cuando llega una carpeta.

**Para producción:** dar `talento.recorridos.manage` al rol del encargado de planta externa para que vea las
carpetas y saque órdenes de los pines.

**Pruebas (megaisp_test, por nombre):** MapaCarpetasAppTest 5/5, EvaluacionPinesTest 5/5; regresión:
AsignacionEquipoOrdenesTest 10/10, DatosCierrePlantillaTest 3/3, RecorridosImportarTest 6/6,
GarantiaResponsableTest 4/4, OrdenPlantaExternaEditarTest 6/6, ChoqueAgendaOrdenesTest 9/9,
AgendaMediasHorasTest 6/6. La página del mapa se probó en Chromium móvil con la red de dev (3,143 rutas,
3,583 puntos, 247 zonas; ~3.8 s en dibujar sin GPU) y el «dejar presionado».
