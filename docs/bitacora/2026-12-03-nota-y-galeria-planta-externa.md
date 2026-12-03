## 2026-12-03 12:59 — Editar la nota de la orden y evidencias desde la galería (jefe de planta externa)

Pedidos del jefe de planta externa (por WhatsApp, 2-dic): editar la nota de las OT («por si al crearla olvidé, me
equivoqué o requiero agregarle algo») y «subir fotos desde mi galería para las evidencias que ya tengo». También pidió
un listado de cambios por versión: se le dio el de V1.111–V1.113 y queda como regla al publicar.

### Editar la nota (rama `feat/nota-orden-editable`, f6b763568)
- Decisión de David: quien la creó y su jefe, hasta que se valide.
- `OrdenPendienteService::puedeEditarNota`: sin validar ni cancelar (ToDo, InProgress o Done); la editan quien la
  creó, el supervisor del área del tipo, el supervisor directo del técnico, quien revisa los pines si es de planta
  externa (misma regla que «Cambiar a quién está asignada») y quien tiene `talento.ordenes.editar`.
- `editarNota`: con plantilla cambia solo el bloque NOTAS; sin plantilla, la descripción y el título como al crearla.
  Queda en la bitácora de la orden (`order.edited`, campo notas, de → a).
- Web: `PUT /talento/api/ordenes/{id}/nota` y «Editar nota» en el detalle. App: `PUT /talento/api/ots/{id}/nota-orden`.
- Prueba `NotaOrdenEditableTest` 6/6.

### Galería (rama `feat/evidencia-galeria`, 740c229ec)
- Decisión de David: con permiso y marcada.
- Permiso nuevo `talento.app.galeria` (App de campo → «Fotos de la galería»), migración `2026_12_03_120000` (solo
  super-administrator y DESARROLLADOR). El jefe de un área (su supervisor en Talento) lo tiene sin el permiso
  (`PermisosApp::galeria`); la app lo recibe en `app.galeria` del perfil.
- Sin permiso, `origen_captura=galeria` responde 403 `GALERIA_SIN_PERMISO`.
- La foto guarda la fecha y el lugar de su EXIF (`ExifFoto::leer`, el de los pines) o la fecha que manda el teléfono;
  `captured_in_app = false`; sello «De galería · tomada …» y «(al subir)» si el lugar no venía en la foto. Pasa la
  misma revisión de oscura/tapada/movida; el aviso «Foto de la galería» del revisor ya existía.
- Hallazgo: `captured_at` de las fotos de cámara guarda la hora del servidor (el `+` no reemplaza la llave). Se
  corrigió solo para la galería; lo de cámara queda en el item #2361 (requiere_irving).
- Prueba `EvidenciaGaleriaTest` 4/4 (arma una foto con EXIF de fecha y GPS).

### App de campo (TalentoEquipo master, sin compilar)
- `89309ee`: «Editar nota» en el detalle de la orden, con cola sin señal (regla `notaOrden`).
- `43b9f24`: botón «Galería» junto al disparador si `app.galeria`; misma revisión de calidad y logo;
  `react-native-image-picker` 8.3. La ubicación, la revisión y el logo quedaron en funciones compartidas.
- Falta compilar la 1.54 (se compila solo cuando se pide).

### Dev
- El jefe de planta externa quedó como supervisor del área «Planta externa» en dev (`EquiposService::cambiarSupervisor`);
  antes no tenía. En producción hay que hacer lo mismo en Talento → Equipos, o darle el permiso en Roles.
- Pruebas sin cambios en verde: alcance, edición, revisión, evidencias, sello, fotos al subir, potencia, avisos,
  carpetas, planta externa, permisos de la app.

## 2026-12-03 13:40 — Carpetas completadas y carpeta con su ruta (lo que faltaba de planta externa)

Revisión contra los pedidos del 25, 26, 27 y 30-nov y 2-dic: editar carpetas (nombre, 1.48), editar rutas (dibujar,
cambiar con «Deshacer», quitar; 1.45), archivar sin borrar (1.48), «Ya está hecho» (1.44) y lo de la 1.52 ya estaban.
Faltaban «que salgan como completadas» y «crear carpetas por rutas». David: «termina lo que falte».

### Completadas (rama `feat/carpetas-completadas`, cfd53d457)
- Migración aditiva `2026_12_03_140000`: `talento_recorridos.completada_at` / `completada_por` (dev y `megaisp_test`).
- `CarpetasCampoService::todoCerrado`: pines hechos, descartados o con orden validada o eliminada, y la orden de la ruta
  igual (lo que la app ya pintaba como «cerrado»). El resumen trae `todo_cerrado`, `completada_at` y `completada`.
- `POST /carpetas/{id}/completar` y `/reabrir`. La completada a mano no recibe pines (422) hasta reabrirla; la que se
  completó sola se reabre al ponerle un pin.
- Prueba `CarpetasCompletadasAppTest` 3/3; sin cambios: carpetas, jefe, mapa, ruta como orden, área, pines, recorrido.

### App 1.54 (TalentoEquipo 26f10a9, merge 8601940, sin compilar)
- «Mis carpetas»: abiertas arriba y «Completadas (N)» abajo (se abre al tocarla), con «completada el …» o «completada:
  todo está cerrado». En el detalle: «Marcar como completada» / «Reabrir». «Archivar» queda para lo que fue un error o ya
  no se usa.
- Nueva carpeta: «Crear y dibujar su ruta» (una carpeta por ruta; entra directo a dibujarla).
- Interpretación de «crear carpetas por rutas»: una carpeta por ruta. Si se quería varias rutas en una carpeta, es otro
  cambio (el modelo guarda una ruta por carpeta).

### De paso
- Dos pruebas viejas usaban un nombre de pila del personal activo (`JornadaUbicacionAppTest`,
  `CarpetasArchivarYVariosAppTest`): cambiado por «Tecnico» (merge d1b324ef7), en verde.
