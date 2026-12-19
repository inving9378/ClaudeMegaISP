## 2026-12-17 21:30 — Pedidos del jefe de planta externa: puntos por horas, varias personas de otras áreas, mapa satélite y subir sin señal

Persona: david. Solo dev; nada sube a producción sin el visto bueno de Irving. Sin item del roadmap: se registra aquí
para no lanzar al circuito un item que repita el trabajo.

### Lo que se pidió

1. **Puntos para las bonificaciones.** Desde 2027 la semana laboral será de 46 horas, así que la meta es de 46 puntos
   por semana.
   - Cada orden terminada y validada vale sus horas estimadas: 1 h 30 min son 1.5 puntos.
   - Si se cierra antes, cuenta igual lo estimado; lo ahorrado es la eficiencia.
   - La calidad viene después.
2. **App sin señal.** Las evidencias no subían donde no había datos o la señal era débil. Lo hecho sin conexión debe
   subir solo al volver la señal.
3. **«Varias personas».** Al crear una orden con «varias personas» no se podía elegir a un colaborador del
   departamento de Ventas.
4. **Mapa de la app.** Vista satélite y poder girar el mapa.

### 1. Puntos por horas — servidor (`feat/puntos-horas-semana`, 527ab4ae1, mezclado en 370ce7492)

- `PuntosHorasService` toma la semana de pago (`PayWeek`, sábado 18:00 a sábado 18:00) por fecha de validación, igual
  que la liquidación. Para cada integrante de la orden (`task_user`: responsable y auxiliares) suma
  `estimado_minutos / 60`.
  - **Por validar:** terminadas en la semana que siguen sin validar. Se muestran aparte.
  - **Horas ahorradas:** estimado menos real (`minutos_reales`) de las validadas que tienen los dos tiempos.
  - **No dan puntos:** las órdenes sin tiempo estimado (se cuentan para que el jefe las vea) y la garantía de un
    trabajo propio (`garantia_de_tarea_id`).
  - **Meta:** en `settings.talento_meta_puntos_semana`, 46 por omisión. La cambia quien tiene
    `talento.work_orders.manage`.
- Rutas:
  - Web: `GET /talento/api/recorridos/puntos-semana?semana=` y `PUT …/meta`. Las cubre la regla de ruta
    `talento.recorridos.*` y el controlador pide `veTiempos`.
  - App: `GET /talento/api/tiempos/puntos`.
  - `GET /tiempos/mio` ahora trae también `puntos`.
- Pantalla: pestaña **«Puntos»** en Tiempos de campo (`PuntosSemanaCampo.vue`).
  - Por persona: puntos contra la meta con barra, faltan, por validar, horas ahorradas, órdenes y «sin tiempo
    estimado».
  - El detalle muestra las órdenes una por una.
- **Solo mide.** No toca `countBillableUnits` ni la liquidación; el monto del bono se decide después.
- Dato de la copia de producción en dev: de 89 órdenes validadas desde el 15-nov, solo 10 traen tiempo estimado. Para
  que los puntos sirvan, el jefe tiene que poner el estimado al crear cada orden. Hoy ninguna plantilla de tipo propone
  uno: `estimated_minutes` está vacío en las 3 plantillas.
- **Reloj dudoso** (`fix/puntos-reloj-dudoso`): al revisar la pestaña en el navegador, una persona salía con 34 h
  ahorradas.
  - En las 10 órdenes con estimado de la semana 5→12 dic, el reloj se inició minutos antes de cerrar: 8 h estimadas
    con 2 min reales, y un solo tramo por orden con motivo «cierre».
  - Ahora, si el real es menor a la cuarta parte de lo estimado, la orden da sus puntos pero no entra a las horas
    ahorradas. Se cuenta aparte como «reloj dudoso», en la web y en la app del jefe.
  - Para que la eficiencia sea real, cada quien tiene que iniciar la orden al llegar.
  - La eficiencia de la pestaña «Semana», que ya existía, usa el mismo dato sin ese filtro y también sale inflada.
    No se tocó.
- Revisión en el navegador (Chromium sin pantalla, usuario temporal borrado al final):
  - la pestaña carga sin errores y la API responde 200;
  - la semana de pago se ve como «sáb 12 de dic 18:00 a sáb 19 de dic 18:00»;
  - la meta se puede editar y el detalle por orden abre.

### 2. «Varias personas» con gente de otra área (`feat/varias-personas-otras-areas`, f5d7c4a90, mezclado en 04a4543f3)

- **Causa:** el colaborador es del departamento de Ventas, sin área de Talento. «Varias personas» listaba solo la gente
  del área del tipo, y el servidor rechazaba a cualquiera de fuera.
- **Arreglo:** el **líder** sigue siendo del área. Los **auxiliares** pueden ser de cualquier área.
  - `equipos-asignables` trae aparte `otras_personas`, filtradas por el alcance del supervisor.
  - En la web hay un bloque «Otras áreas (solo de auxiliar)».
  - En la app (1.63) hay un grupo «Otras áreas (de auxiliar)».
- No se le cambió el área a nadie.

### 3. App 1.63 (`/home/meganet/TalentoEquipo`, master 03c31a5)

- **Mapa** (`feat/mapa-satelite-giro`, 66ace11):
  - Botón Satélite/Mapa: imagen de Esri World Imagery con calles y lugares encima, sin llave. La elección se guarda.
  - Giro con dos dedos (leaflet-rotate 0.2.8) y una brújula que aparece al girar; tocarla regresa el norte arriba.
  - Probado en Chromium sin pantalla: cambia a satélite, gira 45° con 1 m de error de ida y vuelta, la brújula vuelve
    a 0 y no hay errores de página.
- **Sin señal** (`feat/sin-senal-subida`, fa3b2c1). El motor de pendientes ya existía (1.40). Se corrigieron tres
  huecos:
  1. Solo subía con la app abierta. Ahora también sube en la revisión de fondo cada ~15 min, aunque la app esté
     cerrada (`react-native-background-fetch`, que ya estaba instalado).
  2. Una foto que Android borró de la caché fallaba como «sin red» para siempre y atoraba todo lo que venía detrás.
     Ahora se revisa que la imagen exista antes de mandarla. Si no existe, queda en «Por subir» con el motivo y lo
     demás sigue.
  3. Una foto pesa cerca de 1 MB (1600 px, calidad 90) y con señal débil no subía en 60 s. Ahora cada intento le da
     más tiempo: 60, 120 y hasta 180 s.
- **Varias personas de otras áreas** (`feat/varias-otras-areas`, c34bbc6).
- **Puntos** (`feat/puntos-semana-app`, 528311a):
  - cada quien ve en su tarjeta de jornada «Puntos de la semana: X de 46»;
  - el jefe los ve por persona en «Tiempos del equipo» → Semana.
- versionCode 163 / versionName 1.63 (a46c6af). **Falta compilar el APK** (lo compila David) y registrarlo en
  `talento_app_releases` con su tamaño.

### Pruebas (base `megaisp_test`)

- `PuntosHorasSemanaTest` (nueva, 5 pruebas) + `TrayectosPlantaExternaTest` + `PlantaExternaJefeAppTest`: OK, 11
  pruebas, 112 aserciones.
- Sobre main ya mezclado, con `AsignacionEquipoOrdenesTest` y `CuadrillaPlantaExternaTest`: 21 OK.
  - Las 7 que suben fotos de pin dieron 500 desde el checkout principal: `storage/app/talento/recorridos` es
    `www-data` 700 y la sesión corre como otro usuario.
  - En el worktree, con el mismo código de main: OK, 8 pruebas, 95 aserciones.
- **Fallo previo:** `PinesEncargadoAppTest::test_al_enviar_la_carpeta_le_llega_el_aviso_al_supervisor_del_area` da
  422 porque `megaisp_test` no tiene categorías de hallazgo activas. No tiene relación con este cambio.
- Pruebas que tomaban `project_id` de `projects` (vacía en una base recién creada) ahora crean un proyecto sintético
  si no hay ninguno.
- **Frontend:** `npm-build.sh` en modo prod sobre main, para el puerto 80.

## 2026-12-19 09:30 — APK 1.63 compilado y registrado para descarga

- APK compilado desde master 03c31a5 de la app de campo: versionCode 163, 56,945,210 bytes, MD5 8725e2e8431ab194478db50ae2180833.
  Copiado a public/downloads/meganetV163.apk (se sirve con el mismo tamaño).
- Registro: migración 2026_12_19_120000_registra_app_talento_163_para_descarga (merge 6cf439c80), corrida en dev.
  /talento/api/app/latest responde 1.63 con sus cuatro novedades delante de las anteriores; la 1.62 queda inactiva.
- Falta: publicar la versión del servidor con los puntos, auxiliares de otras áreas y este registro (ninguna versión
  publicada los trae; la V1.140 se cerró antes), y aplicarla en producción con el visto bueno de Irving.
