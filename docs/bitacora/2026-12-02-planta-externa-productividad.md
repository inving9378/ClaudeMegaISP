# Planta externa: órdenes del área, tiempos estimados, rutas como orden, trayectos y medir distancias

## 2026-12-02 09:47 — Arranque

**Pedido del jefe de planta externa** (capturas y audios del 30-nov, más una llamada). David dio el OK para hacerlo
completo, en este orden:

0. **«Iniciar recorrido» cerraba la app** (1.49 y 1.51, Android 13 o más).
   - Causa: `request(PERMISSIONS.ANDROID.POST_NOTIFICATIONS)`. Esa constante no existe en react-native-permissions 5;
     llegaba `null` al módulo nativo, que lanzaba un NullPointerException.
   - Corregido en la app con `requestNotifications` (TalentoEquipo 4d767c5 / merge 9dadef3). Sale en la 1.52.
1. **Órdenes y carpetas del área:**
   - Los técnicos de planta externa ven las carpetas del jefe, sin poder modificarlas, y todas las órdenes abiertas del
     área.
   - Cualquiera del área puede iniciar y cerrar una orden; queda registrado quién la hizo.
   - El jefe puede cambiar a quién está asignada.
2. **Tiempo estimado contra tiempo real:**
   - Al crear la orden se pone una duración en lugar de una hora.
   - El tiempo real corre desde el inicio hasta el cierre, sin contar las pausas.
   - Si se pasan del estimado, el motivo es obligatorio.
   - El pin muestra a quién está asignada y su estimado.
   - En la web, un reporte de lo estimado contra lo real.
3. **La ruta de una carpeta como orden de trabajo:** con los metros, las características de la fibra, un estimado en
   horas o días y varias personas.
4. **Trayecto:**
   - Al cerrar una orden, «Comenzar trayecto».
   - Se pausa al iniciar la siguiente orden y el último se cierra al terminar el día.
   - Resumen del día: jornada, órdenes, trayectos y otros.
5. **Herramienta para medir distancias** en el mapa de la app.

**Decisiones tomadas en la propuesta** (David dijo «sí, hazlo completo en ese orden»):
- Lo ven todos los técnicos del área, no solo a quien se le asignó.
- El motivo es obligatorio aunque se pasen un minuto del estimado.
- En una orden de varios días, el tiempo cuenta solo mientras está iniciada; se pausa al terminar el día.

Worktree: `/var/www/megaisp-planta`.

## 2026-12-02 10:24 — Los cinco puntos, en main de dev (app 1.52 en master, sin compilar)

### 1. Órdenes y carpetas del área

- **Ayudante:** `Support/PlantaExterna` decide quién es del área con la misma regla que la pestaña Mapa: su área o
  su departamento, y el supervisor del área.
- **Acceso a la orden:** `OrdenTrabajoUnifiedService::resolveTask` también resuelve una orden de planta externa para
  cualquiera del área.
  - Reprogramar y cancelar siguen siendo solo de quien la tiene asignada.
- **Quien la trabaja sin tenerla asignada** (`sumarAlEquipo`):
  - si nadie la había empezado, la **toma**: queda como responsable en lugar del asignado y los auxiliares se quedan;
  - si ya iba en curso, **se suma** como auxiliar.
  - Queda en `activity_log`.
  - Así no se duplica el pago: quien no la hizo deja de estar en `task_user` cuando otro la toma.
- **Mapa** (`/mapa/ordenes`): quien es del área ve todas las de planta externa, con `puede_trabajar`.
- **Carpetas:** `GET /carpetas` devuelve además `del_area`, solo para ver:
  - las carpetas del jefe o del supervisor del área;
  - las carpetas de donde salieron sus órdenes.
- **Reasignar desde la app:** `POST /ots/{id}/reasignar`. Lo usan quien revisa carpetas, en órdenes de planta
  externa, o quien administra órdenes.
- **App:**
  - la sección «De mi encargado y de mis órdenes»;
  - el aviso «No es tuya: si la inicias, pasa a tu nombre»;
  - «Cambiar a quién está asignada».

### 2. Tiempo estimado contra real

- **Migración:** `tasks.estimado_minutos`, `minutos_reales` y `motivo_excedido`, más la tabla
  `talento_orden_tiempos` (tramos por persona).
- **Reloj** (`TiemposOrdenService`):
  - corre al iniciar o continuar, y con la primera foto;
  - se detiene al pausar, cerrar, iniciar otra orden, comenzar un trayecto, terminar el día o pedir cancelar.
  - El tiempo real es la unión de los tramos: tres personas juntas cuentan una vez y las noches no cuentan.
- **Cierre:** si se pasó del estimado, aunque sea un minuto, regresa 422 `MOTIVO_EXCEDIDO` hasta que manden el
  motivo. Se revisa antes de leer la ONU.
- **Estimado:**
  - se captura al crear (`store`, que usan la web y la app) y al editar una orden pendiente;
  - si no se escribe, se toma el de la plantilla (`estimated_minutes` estaba guardado y nadie lo usaba).
- **Dónde se ve:** en el pin, en la orden del mapa, en el detalle de la app y en el de la web.
- **App:** «Tiempo» en el detalle (pausar o continuar), el modal del motivo al cerrar, y el tiempo estimado al crear la
  orden desde un pin.

### 3. La ruta como orden

- `talento_recorridos.ruta_tarea_id` liga la carpeta con la orden de su ruta.
- `store` acepta `ruta_carpeta_id`:
  - la orden lleva «Ruta a seguir: N m de la carpeta …» y queda en el inicio de la ruta;
  - solo una orden abierta por ruta.
- En el mapa, la orden de la ruta lleva `de_ruta` y quien la recibe ve la ruta.
- La carpeta muestra `ruta_orden`.
- **App:** «Crear orden de la ruta» en la carpeta. Usa la misma pantalla que crear orden desde un pin, en modo ruta:
  características, estimado en días y varias personas.

### 4. Trayectos y el día

- **Tabla** `talento_trayectos`.
- **Servidor:**
  - `POST /trayectos/iniciar`: sin orden de origen, toma la última que cerró hoy;
  - `POST /trayectos/terminar`;
  - `GET /trayectos/actual`;
  - el trayecto termina solo al iniciar o continuar una orden, en el lugar de la orden, o al terminar el día.
- **Resumen del día:** `GET /talento/api/recorridos/productividad`, para el jefe o quien administra órdenes. Da
  jornada, órdenes, trayectos y otros, más el detalle por orden y por trayecto (desde → hasta, minutos y metros en línea
  recta).
- **App:**
  - «Comenzar trayecto» al cerrar una orden;
  - un aviso en «Hoy» (en trayecto / comenzar);
  - funciona sin señal.
- **Web:** la vista «Tiempos» en Órdenes de trabajo.

### 5. Medir distancias en el mapa de la app

- Una regla flotante: se toca el mapa punto por punto, o «Donde estoy», y va sumando la distancia. No se guarda.

### Pruebas

`OrdenesDelAreaPlantaExternaTest` 4, `TiempoEstimadoOrdenesTest` 3, `RutaComoOrdenTest` 2 y
`TrayectosPlantaExternaTest` 2: todas en verde. Además siguen en verde `CarpetasArchivarYVariosAppTest` (se
actualizó a la regla nueva), `ContratoApiTalentoMobileTest`, `AlcanceAccionesOrdenesSupervisorTest`,
`CancelarOrdenTecnicoTest` y `EquipoOrdenAppTest`.

Ya fallaban igual en main antes de estos cambios: `OrdenIncidenciaSupervisorTest`, `AreasEquiposPlantaExternaTest`
(borrador de mantenimiento), `OrdenesEditarEliminarTest` y `OrdenPlantaExternaEditarTest`, estas dos con 403.

### Migraciones en dev

`2026_12_02_120000_tiempos_de_orden`, `2026_12_02_150000_ruta_tarea_en_carpetas` y
`2026_12_02_170000_create_talento_trayectos_table`. Todas aditivas.

### Pendiente

- Compilar la APK 1.52 cuando lo pida David.
- Después, registrarla para descarga con su migración.
