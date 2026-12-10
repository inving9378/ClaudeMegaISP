## 2026-12-10 08:00 — El jefe de planta externa pone pines sin foto

**Pedido (por WhatsApp, del jefe de planta externa):** para poner un pin la app le pide tomar la foto, pero él no
está en campo: saca las órdenes desde donde esté.

**Antes:** desde el 4-dic la foto del pin es obligatoria para todos (la app no deja guardar sin ella y el servidor
responde 422 «Toma la foto del pin: sin foto no se guarda.»).

**Ahora:**
- Servidor: `PermisosApp::pinSinFoto()` (la misma regla que la galería: solo el supervisor del área Planta externa
  en Talento → Equipos). Para él, `foto` es opcional en `POST /talento/api/carpetas/{id}/pines`; la revisión de
  foto oscura/movida solo corre si viene foto. El perfil (`/talento/api/me`) manda `app.pin_sin_foto`.
- App 1.58 (TalentoEquipo, rama feat/1.58-pin-sin-foto): `NuevoPinModal` recibe `fotoOpcional` del perfil; al
  jefe le dice «Tomar foto (opcional)» y guarda sin ella. A los demás no les cambia nada. Con la app 1.57 el jefe
  sigue viendo la foto obligatoria (la app la exige antes de mandar): hace falta la 1.58.
- Nada más depende de la foto del pin (enviar la carpeta y revisar el pin ya aceptaban pines sin foto).

**Pruebas (megaisp_test, por archivo):** FotosSoloCamaraTest (5, nueva:
`test_solo_el_supervisor_de_planta_externa_pone_un_pin_sin_foto`), CarpetasCompletadasAppTest,
CarpetasArchivarYVariosAppTest, PlantaExternaJefeAppTest y RecorridoGrabadoAppTest: verdes.

## 2026-12-10 08:05 — App 1.58 compilada y dada de alta en dev

- Compilada en master de TalentoEquipo (e175ff3), versionCode 158. APK en `public/downloads/meganetV158.apk`
  (56,916,026 bytes, md5 3a016d0f…), responde 200 por la LAN y por dev.meganett.com.mx.
- Registrada en `talento_app_releases` con la migración
  `2026_12_10_090000_registra_app_talento_158_para_descarga` (activa, no obligatoria, la 1.57 queda inactiva).
- En dev el jefe sale con `pin_sin_foto=true` y un técnico con `false`.
- Producción: el cambio del servidor no está publicado; falta armar la versión cuando se pida.
