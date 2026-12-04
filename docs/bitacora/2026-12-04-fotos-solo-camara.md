## 2026-12-04 09:29 — Evidencia solo con la cámara, el mismo sello en cada foto de campo y la app contra producción (app 1.56)

**Pedido (David, en el chat):**
- «quita las fotos de la galeria, que solo se puedan tomar o tener evidencias desde la camara y que se registre en cada
  foto el logo, tecnico, fecha, hora, ubicacion tanto para internos como externos». Vuelve a lo que pidió Irving el
  30-nov (solo cámara); la galería la había pedido el jefe de planta externa el 3-dic (1.54).
- A media tarea: «que los de planta externa trabajen igual contra prod, la app completa debe tirar contra prod no solo la
  parte de planta interna».

**Cómo estaba (revisado en todos los caminos por los que entra una foto):**

| Camino | Galería | Logo | Quién, fecha, hora y lugar |
|---|---|---|---|
| Evidencia de órdenes (app) | con permiso o siendo jefe de área (1.54) | la app (1.50) | el servidor, al pie |
| Evidencia desde el portal web (cámara del navegador) | no | no | dos franjas encimadas al pie (portal y servidor) |
| Foto del pin (planta externa, app) | no | no | texto de la app arriba (con el lugar del pin, no el del teléfono) |
| Inspección de calidad (app) | no | no | nada (nunca se ha usado) |
| Flujo de campo web (`/talento/campo`, fuera del menú) | archivo del equipo | no | «Meganet ISP · fecha · GPS», sin técnico (sin fotos en 180 días) |

**Servidor** (commit `cbcb03324`):
- `subirEvidencia` rechaza `origen_captura=galeria` a todos: 422 `SOLO_CAMARA`, «Solo se aceptan fotos tomadas en el
  momento con la cámara de la app.».
- `PermisosApp::galeria()` da falso. Con eso la 1.54 y la 1.55 dejan de enseñar el botón sin actualizarse.
- El permiso `talento.app.galeria` se queda en la base y ahora dice «Ya no se usa». Las fotos de galería que ya se
  subieron se quedan como están, con su aviso para el supervisor.
- `FotoComunService` puede poner el logo: el mismo archivo de la app (`resources/fotos/logo-marca.png`), al 16 % del
  lado corto y a un 3 % de la orilla. Lo pone donde la app no lo pone: cámara del portal web, inspección y flujo de campo
  web.
- Portal web: se quitó su franja propia (`quemarWatermark`). Queda el sello de `subirEvidencia`, igual que en la app.
- Pines: sello al pie «Pin N · «carpeta» · técnico / Meganet ISP · fecha hora · lat, lng» con el GPS del teléfono al
  tomar la foto (`foto_lat`/`foto_lng`, app 1.56). Sin él (1.55 o sin señal): el lugar del pin, marcado «(del pin)».
- Inspección y flujo de campo web: logo y sello con quién, fecha, hora y lugar.

**App 1.56** (TalentoEquipo master `09c8f94`):
- Sin «Galería» en la captura de evidencia.
- La foto del pin lleva el logo (`utils/logoFoto`, el mismo de la evidencia) en vez del texto. Manda el GPS del
  teléfono y se toma en calidad «balanced».
- Barra roja «Servidor de PRUEBAS…» encima de las pestañas cuando la app está en dev (dev.meganett.com.mx, .11 o .199).
  Al tocarla ofrece cambiar a producción. La configuración del servidor ya sale con `https://v1megaisp.meganett.com.mx`.

**Pruebas** (por archivo, `megaisp_test`):
- `FotosSoloCamaraTest` 4/4, que reemplaza a `EvidenciaGaleriaTest`:
  - la galería se rechaza sin permiso, con el permiso viejo y siendo jefe de área;
  - el sello lleva orden, técnico, fecha, hora y lugar;
  - el portal web lleva el logo del servidor y la app no (ya lo trae);
  - el pin lleva el sello con el GPS del teléfono, o «(del pin)» sin él.
- Sin cambios: EvidenciaFotoApp, EvidenciaFirmaApp, EvidenciaEliminarApp, FotoNoSirveAlSubir, EvidenciaRevision,
  EvidenciaRevisionR2, EvidenciaBloqueoCierre, AvisosSupervisorYVelocidad, DatosCierrePlantilla, PinesEncargadoApp,
  EvaluacionPines, CarpetasCompletadasApp, CarpetaVariasRutas, MapaCarpetasApp, CarpetasJefeApp, RecorridoGrabadoApp,
  RecorridosImportar, SelloDosRenglones, FotoComunService, FotoParaIa (unitaria) y PotenciaOnuCierre.
- Muestra visual del sello del servidor: logo arriba a la izquierda y los dos renglones al pie.

**Contra producción:**
- La app no tiene una parte amarrada a dev: cada teléfono guarda la dirección que se escribió en su configuración.
- En los últimos 10 días solo el jefe de planta externa usó la app contra dev (hoy 09:15). Su gente ya trabaja en
  producción.
- En dev tiene:
  - 4 carpetas vivas con 55 pines y 4 rutas;
  - 54 órdenes desde el 26-nov (46 por hacer y 8 hechas, sin cliente).
  Su gente no las ve.
- Falta:
  - que cambie su teléfono a producción (con la 1.56 basta tocar la barra roja);
  - decidir qué pasa con esos datos de dev, porque pasarlos sería una escritura en producción y la decide Irving.

**Lo que no se tocó:**
- La importación web de Geo Tracker (Recorridos): sube fotos de la cámara del teléfono y las ubica por EXIF. Es el
  levantamiento de una ruta, no evidencia de una orden. Se sigue permitiendo.
- Las fotos de sanciones y cursos, que sube el personal de oficina.

### APK 1.56
- `npm run build:apk` (master `09c8f94`): 2 min. versionCode 156 / 1.56, 56,894,918 bytes, MD5 cb13c17a…, misma firma
  (0fd4997e…).
- El bundle trae la barra de servidor de pruebas, la dirección de producción y `foto_lat`; ya no trae
  `launchImageLibrary`.
- `public/downloads/meganetV156.apk` (la descarga responde 200 con el tamaño completo), registrada con la migración
  `2026_12_04_180000`.

## 2026-12-04 09:44 — La foto del pin se revisa como la evidencia (oscura, tapada o movida)

**Pedido:** David, «dale con 1 y 2», para juntar todo en una sola versión (V1.117) y un solo APK (1.56).

**Antes:** a la evidencia de las órdenes se le rechazaba la foto oscura, tapada o movida en el teléfono y en el
servidor. A la foto del pin no se le revisaba nada.

**Ahora:**
- **Servidor** (commit `a8ee959f2`):
  - `EvidenciaFotoCalidad::motivoRechazo()` mide el centro de la foto; lo usan `fotoNoSirve` y el pin;
  - el pin con foto que no sirve responde 422 `FOTO_NO_SIRVE` y no se crea, con el mensaje «…o guarda el pin sin
    foto»;
  - usa el mismo interruptor que la evidencia (Configuración de evidencias) y los mínimos de siempre (40 y 40).
- **App** (TalentoEquipo master `edcf82c`):
  - `utils/calidadFoto` es la revisión compartida por la evidencia y el pin;
  - en el pin, si la foto no sirve, sale «Tomar otra» o «Sin foto», porque esa foto es opcional.
- **Pruebas:**
  - `FotoPinRevisionYHoraTest`: la foto oscura no crea el pin; con una buena o sin foto, sí; con el interruptor
    apagado, como antes;
  - `MapaCarpetasAppTest` apaga la revisión, porque sube una foto lisa;
  - las demás de fotos, evidencia, pines y carpetas pasan sin cambios.
- **APK 1.56 recompilado** (misma versión, todavía sin publicar; master `edcf82c`): 56,895,390 bytes, MD5 6d954554…,
  misma firma. Reemplaza a `public/downloads/meganetV156.apk`. Su registro (`2026_12_04_180000`) lleva el tamaño nuevo y
  la novedad del pin; en dev se deshizo y se corrió otra vez, porque era el último lote.

## 2026-12-04 10:12 — El pin no se guarda sin foto

**Pedido:** David: «el pin no se puede guardar sin foto». Corrige lo de la sección anterior, donde la foto del pin
seguía siendo opcional.

**Ahora:**
- **Servidor** (commit `67b03c479`): en `agregarPin`, `foto` pasa a `required` con el mensaje «Toma la foto del pin:
  sin foto no se guarda». Una app vieja (1.55 o anterior) que mande un pin sin foto recibe ese aviso y el pin no se
  crea. La revisión de oscura, tapada o movida queda igual.
- **App** (TalentoEquipo master `6a97473`, sigue siendo la 1.56):
  - el botón dice «Tomar foto»; «Guardar pin» sin foto avisa «Falta la foto»;
  - con foto, «Tomar otra» en vez de «Quitar foto»;
  - la foto que no sirve ofrece «Tomar otra» o «Cancelar».
- **No cambia:** la importación del archivo de Geo Tracker trae los puntos del recorrido tal como vienen en el archivo.
- **Pruebas:**
  - el trait `FotoDePinDePrueba` (una foto con detalle) se agregó a las 9 pruebas que crean pines;
  - `FotoPinRevisionYHoraTest` comprueba que sin foto no hay pin;
  - las 14 pruebas de carpetas y pines pasan.
- **APK 1.56 recompilado otra vez** (sin publicar todavía; master `6a97473`): 56,895,374 bytes, MD5 869c08fb…, misma
  firma. Reemplaza a `public/downloads/meganetV156.apk`; su registro lleva el tamaño y la novedad nuevos.
