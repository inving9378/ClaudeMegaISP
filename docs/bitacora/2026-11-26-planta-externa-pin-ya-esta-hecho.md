## 2026-11-26 08:02 — Pin de planta externa: «Ya está hecho» cierra el pin sin orden (app 1.44)

**Pedido:** el jefe de planta externa preguntó cómo cerrar los pines que ya están realizados. La única salida para un
pin cuyo trabajo ya se hizo, sin sacar orden, era «Descartar», y el nombre confundía: no lo descarta, lo cierra.
Se propuso el botón y se pidió agregarlo.

**Servidor** (rama `feat/pin-ya-esta-hecho`):
- Estado nuevo del pin: `hecho` (cabe en `talento_hallazgos.estado` varchar(12); sin migración de esquema). La nota
  opcional va en `motivo_descarte`, igual que el motivo al descartar. Cuenta para dejar la carpeta «Evaluada».
- `EvaluacionHallazgosService::marcarHecho()`; `porRevisar()` dice «Ese pin ya se cerró como hecho.» si se intenta
  otra vez, descartarlo o sacarle orden.
- App: `POST /talento/api/pines/{hid}/hecho {nota?}` (solo quien revisa pines). Web: `POST
  /talento/api/recorridos/{id}/hallazgos/{hid}/hecho` (`talento.recorridos.manage`, cubierta por
  `/talento/api/recorridos/**`).
- Talento → Recorridos (web): botón «Ya está hecho» entre «Crear orden» y «Descartar»; el pin cerrado dice «Ya estaba
  hecho: nota» en verde.

**App 1.44** (TalentoEquipo, rama `feat/pin-ya-esta-hecho`):
- Revisar pin: «Ya está hecho» (verde) entre «Crear orden» y «Descartar el pin»; abre «¿Ya está hecho?» con la nota
  opcional y «Cerrar el pin». Si ya se cerró: «Este pin ya se cerró como hecho.» en verde.
- Mapa: el pin cerrado sale verde como una orden hecha; al tocarlo dice «El encargado lo cerró: ya estaba hecho.».
- Vista previa con react-native-web a 360 px: botón, ventana con la nota, guardado (manda la nota, recarga y regresa) y
  pantalla del pin ya cerrado, sin errores en consola.

**Ojo:** un pin cerrado como hecho no genera orden, así que no suma puntos a nadie. Si el trabajo lo hizo un técnico
y debe contarle, se saca la orden y se cierra como siempre.

**APK** `public/downloads/meganetV144.apk`: 56,745,390 bytes, MD5 d8e9df4a…, versionCode 144, misma firma (0fd4997e…).
Registro `2026_11_26_090000_registra_app_talento_144_para_descarga`: deja activa la 1.44 con su novedad.

**Pruebas** (por archivo, contra `megaisp_test`): `PinesEncargadoAppTest` 10/10 (nuevas: cerrar desde la app sin
nota, no se cierra dos veces ni se descarta después; el técnico no lo cierra y ve su pin como «hecho»),
`EvaluacionPinesTest` 6/6 (nueva: desde la web con nota, la carpeta queda evaluada y ya no sale orden),
`MapaCarpetasAppTest` 9/9, `RecorridosImportarTest` 6/6.

**Falta:** que el jefe de planta externa actualice a la 1.44 y lo pruebe; publicar la versión (Irving).

## 2026-11-26 10:07 — Registro de la 1.44 y compilación de la web

- El primer `php artisan migrate --force` lo cortó el sistema por falta de memoria mientras esperaba detrás de
  pruebas de otras sesiones. Al volver a correrlo aplicó `2026_11_26_090000_registra_app_talento_144_para_descarga`
  (la 1.44 ya sale en Dispositivos) y, de paso, `2026_11_25_190000_add_ruta_layer_id_to_mapared_cables`, que otra
  sesión ya había dejado en main.
- Web compilada en modo prod (`deploy/circuito/npm-build.sh`, 20.6 min con prioridad baja). El `app.js` servido en
  el puerto 80 trae el botón «Ya está hecho» de Talento → Recorridos.
