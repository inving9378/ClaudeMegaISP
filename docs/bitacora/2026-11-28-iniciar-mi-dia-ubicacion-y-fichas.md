## 2026-11-28 08:14 — «Iniciar mi día» en Hoy, ubicación del día para el encargado y todo el personal como colaborador (app 1.49)

**Pedido (David):**
1. Al crear un usuario o un admin en Administración debe salir como colaborador; si no, no entra a la app y no
   sale para asignarle órdenes (el jefe de planta externa: «si me llega un colaborador nuevo… se le da el rol de
   planta externa y ya sale directo para seleccionarlo»).
2. En la app debe verse la ubicación real de los colaboradores una vez inicien su día, tomada por GPS.
3. En la primera pantalla («Hoy») debe estar el botón de «Iniciar mi día».

Decisiones de David: la ubicación se manda **todo el día** (con la pantalla apagada, con aviso fijo en el
teléfono), y la ficha se crea también a **quienes ya existían** sin ficha.

**Cómo estaba:**
- La ficha de colaborador solo se creaba al guardar el usuario con `TALENTO_AUTOSYNC_USUARIOS` (apagado en dev
  y en producción) o la primera vez que la persona entraba a la app (desde el 19-nov). Quien nunca había abierto
  la app no salía en Talento ni para asignarle órdenes. En producción la app es la 1.32 y su servidor todavía
  exige la ficha para entrar.
- La entrada y salida estaba en Talento → Asistencia; en «Hoy» solo la tenían vendedor y mostrador.
- La app no mandaba la ubicación del día: el «Mapa en vivo» de la web (`talento_location_pings`) nunca recibía
  puntos.

**Servidor** (main de dev `93237ed15`, rama `feat/jornada-ubicacion-fichas`, commit `f5b50b44c`):
- `TalentoColaboradorSyncService::asegurarFicha()`: misma regla que la entrada a la app (todo el personal
  activo; no clientes ni «Solo lectura»; una ficha dada de baja no se rehace). Si la ficha no tenía departamento y
  el rol lo dice, se lo pone; uno ya puesto no se cambia. Sin el alta de RH (documentos, extensión).
- `UserController::store()` y `update()` la llaman siempre, después de la conexión automática (que sigue
  igual).
- Migración `2026_11_28_090000_fichas_colaborador_personal_sin_ficha`: crea la ficha a las cuentas activas del
  personal que no tenían. En dev: 12 (7 sin departamento, 2 Mostrador, 2 Ventas, 1 Planta externa). Solo agrega
  filas; el down() no las borra.
- `POST /talento/api/asistencia/ubicacion` (puntos en tandas de hasta 100, con hora del teléfono): se guardan en
  `talento_location_pings` solo con el día abierto y desde la entrada; responde `abierta` para que el teléfono
  deje de mandar.
- `GET /talento/api/equipo/ubicaciones`: la gente que ya inició su día (entrada sin salida de las últimas 18 h)
  con su último punto o, si aún no manda, donde marcó la entrada. Quien ve todo el personal en Talento
  (`talento.employees.view`, `talento.attendance.manage` o súper admin), a todos; un encargado, a su gente
  (`supervisor_id`). El perfil de la app trae `ve_gente`.
- Pruebas (por archivo, `megaisp_test`): `FichaColaboradorAlGuardarUsuarioTest` 5/5,
  `JornadaUbicacionAppTest` 3/3. Sin cambios: `CheckVendedorAditivoTest` 7/7, `UserControllerRoleGuardTest`
  3/3, `AccesoAppPersonalTest` 7/7, `CuentaActivaTalentoTest` 3/3, `ContratoApiTalentoMobileTest` 5/5,
  `SeccionesAppTest` 4/4, `AuthAppTalentoTest` 8/8, `RecorridoGrabadoAppTest` 5/5.

**App** (TalentoEquipo master `1a1d854`; versión 1.49 `928e73f`):
- «Hoy»: la tarjeta del día va arriba de las órdenes para todos: «Iniciar mi día» y, ya iniciado, «Terminar mi
  día» en el mismo renglón, con el aviso «Tu encargado ve tu ubicación hasta que termines tu día». Es la misma
  entrada y salida de siempre (misma ruta, mismo modo sin señal).
- Servicio de Android `JornadaService` (primer plano, tipo ubicación, como el del recorrido): desde «Iniciar mi
  día» guarda un punto si se movió 50 m o pasaron 2 minutos (GPS, y la red cuando el GPS no alcanza) y los manda
  él mismo cada minuto como máximo, con la pantalla apagada o la app cerrada; sin señal los guarda (hasta 1000) y
  los manda después. Para al terminar el día, al cerrar sesión, si la sesión ya no vale o si el servidor dice que el
  día ya no está abierto (pasados 30 min, para dar tiempo a que suba una entrada marcada sin señal). Al abrir la
  app se vuelve a prender con la sesión de ahora si el día sigue abierto.
- Mapa: capa «Mi gente (N)» para quien tiene `ve_gente`: cada persona con su nombre y un punto verde (ubicación
  de menos de 10 min), ámbar (hasta 30) o gris (más vieja); al tocarla, de hace cuánto es, a qué hora inició su día
  y la batería. Se actualiza cada minuto mientras se está en el mapa.
- Vista previa (react-native-web a 360 px): «Hoy» sin iniciar y con el día iniciado; la página del mapa con tres
  personas. eslint: 0 errores. El Kotlin no se compila en el servidor: lo compila David.

**Registro:** migración `2026_11_28_100000_registra_app_talento_149_para_descarga`. APK `public/downloads/meganetV149.apk` (56,791,474 B, MD5 61735557, firma 0fd4997e…, la misma de siempre), compilado por David con `!`; revisado que trae versionCode 149, el código nuevo y el servicio `JornadaService` declarado como servicio de ubicación.

**Pendiente:** probar en teléfono que el aviso fijo salga al iniciar el día y se quite al terminarlo, que el
encargado vea moverse a la persona con la pantalla de ella apagada, y cuánta batería gasta en un día de trabajo.
