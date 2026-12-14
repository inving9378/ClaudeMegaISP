## 2026-12-14 11:32 — Mapa de planta externa verificado; aviso de pin nuevo al que está al frente; galería; app 1.62

Pedido de David con la V1.135 aplicándose en prod: verificar el mapa aparte de planta externa (crear pines, «eliminar»,
cerrar y editar carpetas, cerrar pines), que cada pin le avise a quien crea las tareas («al que esté al frente de planta
externa; si mañana se va, debe seguir todo funcionando igual») y que los técnicos no suban fotos de la galería.
Decisiones de David: aviso por notificación de la app (1.62) y el jefe ve el pin desde que se crea.

**Verificación contra dev (HTTP, cuentas demo y prueba_admin como jefe; 40 pasos):** 37 bien a la primera.
- Técnico del área: pestaña de trabajo + Cobertura, sin galería; red = cobertura. Vendedor: Cobertura sí, carpetas 403.
  Jefe: red completa (774 rutas, 1,982 puntos).
- Técnico: crea carpeta, pin sin foto rechazado, pin con foto, quita pin, renombra, graba ruta, envía.
- Jefe: ve el pin sin que se envíe la carpeta, saca la orden (el técnico ya no puede quitar ese pin), cierra un pin como
  hecho, descarta otro; la carpeta enviada con todo revisado queda evaluada. En la suya: pin, dibuja/cambia/quita ruta,
  renombra, completa (no acepta pines), reabre, archiva (sale de la lista, queda en Archivadas) y desarchiva. El técnico
  no puede editar la del jefe (404).
- Galería: el técnico recibe 403 GALERIA_SIN_PERMISO al subir evidencia de galería en la orden (probado aparte).
- El aviso le llega a quien está al frente (en dev, el supervisor del área) con el pin nuevo; no al técnico ni a otro
  administrador con el permiso.
- **Las 2 que fallaron son un hallazgo, no un error del código:** un técnico SIN área ve el mapa de trabajo y abre
  carpetas porque el rol TECNICO tiene «App de campo → Mapa» (talento.app.mapa) en la copia de prod del 10-dic (13
  personas; también SUPERVISOR_MOSTRADOR). La migración de ese permiso solo lo dio a super-administrator y DESARROLLADOR:
  se asignó a mano en Roles y permisos. Decisión pendiente de configuración en prod.
- Limpieza verificada en 0: orden 1977 y sus filas, notificación, carpetas 18–20, pines 172–177, fotos (borradas por la
  cola como www-data), puntos, ruta y los 4 tokens.

**Cambios (main de dev):**
- dfe06368f — TalentoAreaObserver: quien queda de supervisor del área Planta externa recibe talento.recorridos.manage
  (solo se agrega). Galería, pin sin foto y red completa ya dependían de ser el supervisor del área.
- 18c9615f2 — «Por revisar» incluye pines de carpetas sin enviar (no archivadas/completadas; las propias del jefe no);
  GET /talento/api/avisos → pines (últimos 3 días) para el supervisor del área y el jefe directo que revisa pines; al
  enviar una carpeta ya revisada queda evaluada.
- 96ee122ac — la ruta de evidencia del portal web aplica la misma regla de galería que la app.
- Merge f8a56b416. App: e419a9e (TalentoEquipo, merge 986e286), 1.62 (versionCode 162, 56,933,154 bytes) en
  public/downloads/meganetV162.apk; registro 351526b40 (merge dc34b6f4b), migrado en dev.

**Pruebas (base _test aparte; megaisp_test sigue vacía, #2985):** AvisoPinJefePlantaExternaTest 5/5 (nueva);
PinesEncargadoAppTest 10/10 y EvaluacionPinesTest 6/6 (actualizadas a la regla nueva); FotosSoloCamaraTest 6/6 (nueva
del portal web); y sin cambios: MapaCarpetas 12, CarpetasJefe 5, CarpetasArchivar 4, CarpetasCompletadas 3,
CarpetaVariasRutas 4, PlantaExternaJefe 4, OrdenesDelArea 4, AreasEquipos 20, FotoPinRevision 2, RecorridoGrabado 5,
Cuadrilla 6, TrasladoCarpetas 3, Trayectos 2, DatosCierre 3, JornadaComida 2, RevisionSupervisor 6.
CorreccionEvidenciasTest falla 5/7 con 403 también en main sin estos cambios → registrado como #2994.

**Prod:** ya aplicó la actualización (ofrece la app 1.61 a la 1.60). Estos cambios y la 1.62 necesitan la siguiente
versión (V1.136). El push viejo (fcm/send con server key) ya no funciona en Google: los avisos van por la app (/avisos).
