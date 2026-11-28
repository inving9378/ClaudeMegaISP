## 2026-11-20 08:28 — El mapa de la app solo para planta externa y su supervisor (app 1.37)

**Pedido:** lo que marcan los técnicos de planta externa no lo deben ver los de planta interna; el mapa es
solo de planta externa y del supervisor que les hace el recorrido.

**Qué se veía:** la pestaña «Mapa» de la 1.36 salía a todo técnico (planta interna incluida). Los pines ya
eran solo de quien los ponía (cada técnico ve sus carpetas; el supervisor las recibe en la web), pero
planta interna veía la red y podía mandar sus propios pines.

**Qué pasa ahora:**
- `MapaCampoService::veMapa`: ve el mapa quien tiene departamento «Planta externa» en su ficha de Talento
  o el permiso `talento.recorridos.manage` (el que revisa las carpetas en Recorridos).
- El perfil de la app (`/talento/api/me`) manda `ve_mapa`; las rutas `/mapa/*` y `/carpetas*` responden
  403 «El mapa es solo para planta externa.» a los demás (también si usan la 1.36).
- App 1.37 (TalentoEquipo `091e4b2` + `2a11d68`): la pestaña sale con `ve_mapa`.
- Se decide por el departamento porque en la base (copia de prod) todos los técnicos tienen el rol
  `TECNICO`; el rol no distingue planta externa de interna.

**Commits:** `7112c4713` (regla y pruebas), `e98c1046a` (registro 1.37), merge `abf09b530`.
**Pruebas:** `MapaCarpetasAppTest` (6) y `EvaluacionPinesTest` (5) en verde, contra `megaisp_test`.
**APK:** `public/downloads/meganetV137.apk`, 56,647,062 bytes, versionCode 137, misma firma que la 1.36.
Migración `2026_11_20_120000` corrida en dev; `/talento/api/app/latest` anuncia la 1.37.

**Para producción (Irving):**
- Dar `talento.recorridos.manage` al rol del encargado de planta externa (ve las carpetas y el mapa).
- Revisar que los técnicos de planta externa tengan «Planta externa» como departamento en su ficha; en la
  copia de prod hay 3 así, 1 con «TECNICO PI» y 1 con «Campo».

## 2026-11-21 13:26 — Planta externa: el encargado revisa los pines desde la app, plantillas y aviso (app 1.38)

**Pedido:** terminar la parte de planta externa para que la prueben (plática del encargado del 19-nov).

**Hecho:**
- `MapaCampoService::veMapa` pasa a la regla del área «Planta externa» (`Support/AreaColaborador`: área
  asignada o por departamento, la de Equipos), su supervisor (`talento_areas.supervisor_colaborador_id`) y
  quien tiene `talento.recorridos.manage`. Quien revisa ve en el mapa todas las órdenes de planta externa
  (`mia` y `asignados` en `/mapa/ordenes`).
- `TalentoMobilePinesController` (`/talento/api/pines/*`): por revisar, para-orden, catálogo (tipos de planta
  externa con plantillas y sus campos de creación, equipos y personas con la regla de store()), descartar,
  fotos. La orden sale del mismo `TalentoWorkOrderController::store` (POST `/pines/ordenes`, `can:talento.recorridos.manage`).
- `/me` manda `puede_revisar_pines` y `pines_por_revisar`.
- Aviso al teléfono (FCM, `sendPushToUser`) al enviar una carpeta: supervisor del área y jefe directo del
  técnico, si tienen el permiso de Recorridos.
- Migración `2026_11_20_150000`: «Montaje de fibra óptica» con tabla de potencias y fotos de antes y
  después; «Habilitar caja» con splitter 1x8/1x16. Por nombre; cada orden guarda su copia de campos.
- App 1.38 (TalentoEquipo `259d878` + `db2da40`): capa «Por revisar» con «!», pantalla Revisar pin
  (foto, crear orden, descartar), insignia en la pestaña Mapa.

**Commits:** `cc576922c`, `15b0fb7d4` (merge `4fd93e640`), aviso `750dfb7e3`, registro 1.38 `147df61f4`.
**Pruebas:** `PinesEncargadoAppTest` 6/6, `MapaCarpetasAppTest` 6/6, `EvaluacionPinesTest` 5/5,
`AccesoAppPersonalTest` 7/7. Humo con datos de dev en transacción deshecha (técnico demo pone y envía pin;
administrador lo ve, crea la orden de «Habilitar caja» con la plantilla real; los dos la ven en el mapa).
Foto del pin por el puerto 80: 200 image/jpeg; sin sesión 401. Página del mapa probada en Chromium móvil.
**APK:** `meganetV138.apk`, 56,664,450 bytes, versionCode 138, misma firma.

**Queda de planta externa:**
- Grabar la ruta con paradas (#1313) y pines sin señal (#1310): Irving decidió antes el aviso de
  privacidad (#1314, texto legal y declaración en Google Play) y la base sin conexión de la app.
- Bonos: esperan los ~50 criterios del encargado.
- Colores: hoy lo pendiente sale por prioridad (rojo urgente, naranja media, azul baja), como la web.

**Para producción (Irving):** `talento.recorridos.manage` al rol del encargado; poner al encargado como
supervisor del área «Planta externa» en Equipos (para el aviso); revisar el departamento o área de los técnicos.
