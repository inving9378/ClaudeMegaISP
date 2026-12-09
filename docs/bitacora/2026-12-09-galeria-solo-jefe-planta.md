# Galería de la app: solo el supervisor de Planta externa

## 2026-12-09 09:23 — La regla se amarra al supervisor del área Planta externa

**Pedido** (David, en el chat): un técnico de planta externa pidió subir evidencias de su galería porque vio que otro
técnico sí podía. Decisión de David: «el único que debe poder subir fotos a la galería es» el jefe de planta externa,
y «amarra la regla a solo el supervisor de planta externa».

**Qué pasaba en producción** (consulta de solo lectura hecha por la sesión de producción):
- El rol TECNICO tenía el permiso `talento.app.galeria`. Con la regla del 7-dic (supervisor de cualquier área o el
  permiso) los 8 técnicos activos tenían «Galería»; uno ya la usó el 8-dic en dos órdenes.
- El jefe no era supervisor de ningún área y no tenía el permiso: no tenía «Galería». Sus fotos de galería son del
  3-dic, antes de la regla.
- En la copia de dev (carga de prod del 10-nov) el rol TECNICO no tiene ese permiso: el cambio se hizo después en
  producción, desde Roles.

**Qué cambia** (rama `feat/galeria-solo-jefe-planta`):
- `PermisosApp::galeria`: solo el colaborador activo que es supervisor del área Planta externa
  (`PlantaExterna::area()`). El permiso `talento.app.galeria` y ser supervisor de otra área ya no la dan. La subida
  sigue respondiendo 403 `GALERIA_SIN_PERMISO` a los demás; la cámara sigue para todos.
- La app 1.57 no cambia: el botón depende de `app.galeria` del servidor.
- Roles → App → «Fotos de la galería» dice «Ya no se usa».

**Pruebas** (por archivo, `megaisp_test`):
- `FotosSoloCamaraTest`: sin nada, con el permiso y siendo supervisor de otra área se rechaza; el supervisor de
  Planta externa sí, marcada «De galería».
- `PlantaExternaJefeAppTest`: el técnico con el permiso en su rol ya no puede; el jefe sí.

**En producción, con esta versión:** el jefe tiene que ser el supervisor del área Planta externa (Talento → Equipos).
Hoy no lo es, así que sin eso nadie de campo tendría «Galería».
