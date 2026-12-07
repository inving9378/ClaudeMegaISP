# Planta externa: galería para el jefe, cierre a nombre de su gente, eliminar orden y tiempos por semana (app 1.57)

## 2026-12-07 13:49 — Pedidos del jefe de planta externa y lo que se hizo

**Pedido** (mensajes del jefe de planta externa reenviados por David):

1. Cerrar las órdenes que su gente ya hizo subiendo las fotos que le mandaron por WhatsApp: la app no dejaba elegir
   de la galería.
2. Al crear una orden, elegir a varias personas (hasta 6, p. ej. un tendido de cable).
3. Eliminar una orden suya que quedó duplicada: los técnicos crearon otra en el poste correcto (el suyo tenía un
   transformador) y no encontraba cómo borrar la suya.
4. Ver por día y por semana las horas productivas (en órdenes) y las de traslado, junto a «Iniciar mi día» y al
   terminarlo.
5. Para los bonos, más adelante: productividad, eficiencia (real contra estimado) y calidad (de las evidencias).

**Decisiones de David** (preguntadas antes de programar):
- Galería: solo el jefe de un área o quien tenga el permiso «Fotos de la galería» (la regla del 3-dic). Los
  técnicos siguen solo con la cámara (lo del 4-dic).
- Cuando el jefe sube fotos o cierra una orden de su gente, la orden sigue siendo del técnico (no la toma ni se suma).

### Qué se hizo

**Servidor** (main de dev `8d58517b7` y `d5a074411`; rama `feat/planta-externa-157`):
- **Galería:** `PermisosApp::galeria` vuelve a dar sí al supervisor de un área o con `talento.app.galeria`.
  - Sin eso, la subida responde 403 `GALERIA_SIN_PERMISO`.
  - La foto lleva el sello «De galería · tomada …». La fecha sale de la foto o la manda el teléfono, aunque sea de
    días atrás (las de WhatsApp llegan sin fecha en la foto); si no hay ninguna, dice «sin fecha de la foto».
  - Queda con `captured_in_app = false`.
  - En Roles y permisos el permiso deja de estar «en desuso».
- **A nombre de su gente:** `PlantaExterna::esJefe` (supervisor del área o `talento.recorridos.manage`) y
  `OrdenTrabajoUnifiedService::porSuGente`.
  - Al subir fotos, iniciar, continuar o cerrar una orden asignada a otra persona, el jefe no entra en `task_user`
    y no se le abre tramo de tiempo.
  - Queda `completed_by` y la línea «el jefe cerró la orden #N a nombre de quien la tiene asignada» en
    `activity_log`.
  - El detalle manda `a_nombre_de`.
  - Sin tramos, el tiempo real de esa orden queda vacío.
- **Eliminar desde la app:** `DELETE /talento/api/ots/{id}` con motivo (creada por error, duplicada, cliente
  canceló u otro). Usa la misma regla y el mismo servicio que «Eliminar» de la web (#1225):
  - permiso `talento.ordenes.eliminar`;
  - orden abierta y suya: la creó, es de su gente o es de planta externa y él es el jefe.

  El pin de la orden eliminada queda «Eliminada» y cuenta como cerrado para la carpeta (eso ya existía).
- **Tiempos:** `TrayectosService::rango` suma por persona varios días:
  - horas en órdenes, traslados, otros y jornada;
  - eficiencia: estimado contra real de las órdenes que cerró;
  - calidad: el promedio de estrellas de las órdenes validadas en esos días.

  Endpoints:
  - `GET /talento/api/recorridos/productividad?desde&hasta` (web, hasta 31 días);
  - `GET /talento/api/tiempos/mio` (hoy y la semana) y `GET /talento/api/tiempos/equipo` (app);
  - `/me` manda `ve_tiempos`.

  **Solo mide: no calcula ningún bono.**
- **Calidad:** las órdenes de planta externa piden las estrellas (1 a 5) al validar
  (`CalificacionTrabajoService::pide`). Sin `bono_calificacion` en la regla del puesto, solo se guardan y se ven.
- **Web:** Órdenes de trabajo → Tiempos con «Día / Semana». Por persona: horas, reparto, eficiencia y calidad; al
  abrirla, cada día.

**App 1.57** (TalentoEquipo master `9d4798e`, rama `feat/1.57-jefe-planta`):
- Botón «Galería» en la evidencia con el permiso.
- En el detalle de la orden, el aviso «lo haces a su nombre» y «Eliminar orden» con motivo.
- Junto a «Iniciar mi día»: horas en órdenes y traslados de hoy y de la semana; al terminar el día, el resumen.
- «Tiempos de mi gente» en Hoy para el jefe: día o semana, con eficiencia y calidad.
- Revisada en react-native-web, claro y oscuro, sin errores. Al pasar de Día a Semana fallaba (los datos del día no
  traen los días); quedó corregido antes de compilar.

**Varias personas (punto 2):** no lleva código.
- La app ya lo tiene desde la 1.48: «Varias personas», un responsable y hasta 5 ayudantes (6 en total).
- En producción no sale porque `UNIFICACION_ORDENES_EQUIPO` y `UNIFICACION_PARTICIPANTES_D8` vienen apagados por
  omisión.
- Por la regla de la Fase E (`2026-11-12-item-1200-fase-e.md`), se encienden junto con
  `UNIFICACION_PORCENTAJES_ROL_D8B`: si no, una orden de equipo multiplica el pago.
- También hace falta que su gente esté en el área «Planta externa» (la opción pide al menos 2).
- Es decisión de Irving: toca el pago.

### Pruebas

- Nuevas: `PlantaExternaJefeAppTest` 4/4.
- `FotosSoloCamaraTest` 4/4, con la regla nueva.
- Siguen en verde (archivo por archivo, contra `megaisp_test`):
  - `OrdenesDelAreaPlantaExternaTest`, `TrayectosPlantaExternaTest`, `TiempoEstimadoOrdenesTest`;
  - `CalificacionTrabajoTest`, `OrdenesEliminarAbiertasTest`, `RutaComoOrdenTest`;
  - `CarpetasArchivarYVariosAppTest`, `CarpetasJefeAppTest`, `CarpetasCompletadasAppTest`, `CarpetaVariasRutasTest`;
  - `EvidenciaEliminarAppTest`, `EvidenciaRevisionTest`, `AlcanceAccionesOrdenesSupervisorTest`;
  - `EvaluacionPinesTest`, `PinesEncargadoAppTest`, `MapaCarpetasAppTest`;
  - `AvisosSupervisorYVelocidadTest`, `DatosCierrePlantillaTest`;
  - `ContratoApiTalentoMobileTest`, `RolesPantallaTest`.
- Web «Tiempos → Semana» revisada en el puerto 80, claro y oscuro, sin errores de consola.

### Pendiente

- **Producción:** publicar la versión. Para «Varias personas», Irving decide encender los tres interruptores y poner
  a su gente en el área. Si el jefe no es supervisor del área en prod, darle «Fotos de la galería» y
  `talento.ordenes.eliminar` (Administrador ya lo trae).

## 2026-12-07 14:37 — APK 1.57 compilado y registrado para descarga

- El APK lo compiló David (`npm run build:apk` en `/home/meganet/TalentoEquipo`); a la sesión se lo bloqueó el permiso
  de compilaciones pesadas. Versión dentro del APK: 1.57, código 157, 56,915,926 bytes.
- Copiado a `public/downloads/meganetV157.apk` (fuera de git, igual que las anteriores).
- Registrado con `2026_12_07_150000_registra_app_talento_157_para_descarga.php`, aplicada en dev.
- La primera compilación web del ajuste de «Tiempos» se cortó a los 25 min: un `mix watch` de la mañana seguía
  vivo en el worktree y quitaba CPU. Se detuvo; la segunda compilación tardó 18 min y la vista quedó revisada en
  el 80, en claro y en oscuro.
