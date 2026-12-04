## 2026-12-04 08:09 — Varias rutas por carpeta y la línea verde al cerrarse su orden (jefe de planta externa)

Pedidos del jefe de planta externa por WhatsApp (28-nov y 3-dic), pegados por David: «que al momento que se cierre la orden
de una ruta se ponga en verde la línea de la ruta», «agregar rutas en esta parte» (detalle de la carpeta) y «generar varias
rutas dentro de la misma carpeta y pueda generar más OT». David: «dale con el 1 y el 2 juntos».

### Servidor (rama `feat/varias-rutas-carpeta`, c28a664c6, merge 190139abb en main de dev)
- Antes: una ruta y una orden por carpeta (`talento_recorridos.ruta_trazada` / `ruta_trazada_m` / `ruta_tarea_id`).
- Tabla nueva `talento_carpeta_rutas` (migración aditiva `2026_12_04_100000`): número (no se reusa), nombre opcional,
  puntos, metros, `tarea_id` y borrado suave. Copia la ruta vieja de cada carpeta como «Ruta 1» sin tocar las columnas;
  la que se quitó después de sacarle orden queda como quitada, para que esa orden siga sabiendo de qué carpeta salió.
  En dev copió 4 (las 4 que había).
- API de la app: `POST /carpetas/{id}/rutas`, `PUT` y `DELETE /carpetas/{id}/rutas/{rutaId}`. El resumen trae
  `rutas[]` con la orden de cada una (estado, validada, a quién, estimado).
- Orden de una ruta: `ruta_id` (1.55) o `ruta_carpeta_id` (1.54, la primera). Una abierta por ruta; la descripción dice
  cuál («de la carpeta «X» (Ruta 2)»).
- Compatibilidad con la 1.54 o anterior: `ruta_trazada`, `ruta_trazada_m` y `ruta_orden` son los de la primera ruta y
  `POST /carpetas/{id}/ruta` cambia o quita la primera.
- `/mapa/ordenes` trae las rutas de la carpeta de cada orden con el estado de su orden.
- Carpeta completada sola: cuando las órdenes de todas sus rutas están cerradas; la ruta sin orden no la detiene.
- Durante el despliegue (código nuevo antes del migrate) las carpetas salen sin rutas en vez de fallar
  (`TalentoCarpetaRuta::disponible()`).

### App de campo 1.55 (TalentoEquipo 57c06e7 + versión 4b6fcb7, merge 9b9dc6c en master)
- Detalle de la carpeta: cada ruta con su medida, su orden, «Cambiar», «Quitar» y «Crear orden de la Ruta N»; abajo
  «Agregar otra ruta». La lista dice «2 rutas (450 m)».
- Mapa: la ruta con su orden cerrada («hecha», aunque falte validarla) sale verde y continua; las demás, naranja punteada.
  Revisado con el HTML del mapa en un navegador: verde #188038 continua, naranja punteada, y la forma vieja igual que antes.

### Pruebas (por archivo, `megaisp_test`)
- Nueva `CarpetaVariasRutasTest` 4/4: varias rutas con su orden y su estado, cambiar/quitar y la app vieja con la primera,
  carpeta completada con las órdenes de todas sus rutas, y la copia de la migración (dos veces, sin duplicar).
- Sin cambios: RutaComoOrden 2/2, CarpetasJefeApp 5/5, CarpetasCompletadasApp 3/3, MapaCarpetasApp 10/10,
  CarpetasArchivarYVariosApp 4/4, OrdenesDelAreaPlantaExterna 4/4, RecorridoGrabadoApp 5/5, TiempoEstimadoOrdenes 3/3,
  RevisionSupervisorApp 6/6, JornadaUbicacionApp 3/3.

### Que los colaboradores vean el mapa (tercer pedido)
Sin código: la pestaña Mapa ya sale a quien es del área «Planta externa» (o su supervisor), tiene «Mapa» en Roles → App de
campo o tiene gente a cargo. El 28-nov su gente usaba la 1.32 contra producción, que no tenía Mapa. Se le dio a David un
comando de solo lectura para producción que dice quién lo ve y de qué área es cada quien.

### APK 1.55
- `npm run build:apk` en /home/meganet/TalentoEquipo (master 9b9dc6c): 5 min (reusó lo compilado de la 1.54).
- versionCode 155 / 1.55, 56,897,462 bytes, MD5 ae616587…, misma firma (0fd4997e…). El bundle trae «Agregar otra ruta»,
  las rutas nuevas de la API y el mapa con la ruta verde (en UTF-16 dentro del bundle de Hermes, por los «»).
- `public/downloads/meganetV155.apk` (la descarga responde 200 con el tamaño completo), registrada con la migración
  `2026_12_04_150000`.
