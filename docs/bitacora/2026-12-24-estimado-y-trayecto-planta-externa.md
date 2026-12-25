# 2026-12-24 — Planta externa: estimado obligatorio al crear y trayecto que empieza solo al cerrar

## 2026-12-24 11:18 — Decisiones de David y lo que se hizo

**Decisiones**, a partir de lo que faltaba de los pedidos del jefe de planta externa:
1. **Tiempo estimado:** las horas no se ponen en las plantillas. El jefe las pone al crear cada orden, y es obligatorio.
2. **Trayecto:** la orden se inicia al llegar. El recorrido se mide solo: «Iniciar» lo detiene, y vuelve a correr
   al terminar la orden, de camino a la siguiente.
3. **Hora de las fotos:** se guarda la de la foto. Ya era así desde el 4-dic (#2361): la hora del teléfono, salvo que
   sea sospechosa (más de 10 min adelante o más de 72 h atrás).
4. **«Varias personas»:** solo en planta externa. Así quedó el 16-dic; no hay nada que cambiar.
5. **Velocidad por cliente:** ya se hizo el 16-dic (el plan y «Medir ahora», en el detalle de la ONU y en Mapa de red).
   Va en la V1.150, publicada y todavía sin aplicar en producción.
6. **Aviso de potencia contra la caja:** le llega al jefe directo y al supervisor del área. Si no hay supervisor, a
   la supervisora de Mostrador. «Avisar siempre a» se deja vacío. La parte de la supervisora de Mostrador también
   va en la V1.150.

**1. Tiempo estimado obligatorio en planta externa**
- Servidor:
  - una orden de un tipo de planta externa no se crea sin estimado. Vale el escrito o el de la plantilla.
  - al editarla, el estimado se puede cambiar, pero no quitar.
  - Las órdenes de otros tipos (instalaciones, soporte) siguen igual.
- Web («Nueva orden»): el campo lleva asterisco y dice «Elige el tiempo»; sin él, la orden no se crea.
- App 1.65 (Revisar pin, carpeta y ruta):
  - pide el tiempo antes de mandar;
  - con la 1.64, el servidor rechaza la orden y la app muestra el mensaje.

**2. Trayecto automático**
- Al cerrar una orden de planta externa, el trayecto a la siguiente empieza solo, a la hora del cierre:
  - empieza para quienes la estaban trabajando y para quien la cierra;
  - no empieza para el jefe cuando la cierra a nombre de otro;
  - termina, como antes, al iniciar la siguiente orden, al terminar el día o a mano desde «Hoy».
- No empieza en cuatro casos:
  - sin el día iniciado;
  - si la persona ya está en otra orden;
  - si ya va en un trayecto;
  - si ya hizo algo después de esa hora. Así, un cierre que llega tarde por la cola sin señal no le corta la orden
    que ya empezó.
- «Comenzar trayecto»:
  - en la 1.64, el que sale al cerrar sigue el mismo trayecto en vez de empezar otro, y le pone la ubicación de
    donde sale;
  - la 1.65 ya no lo pregunta: dice que el trayecto ya empezó.
- El cierre responde `trayecto_iniciado`.

**Pruebas** (megaisp_test, por nombre de archivo):
- Nuevas en `TrayectosPlantaExternaTest`:
  - el trayecto empieza solo al cerrar y se detiene al iniciar la siguiente;
  - no empieza sin el día iniciado ni con un cierre que llega tarde;
  - no se crea una orden sin estimado ni se le quita.
- Ajustes a pruebas que ya fallaban antes de este cambio:
  - Ocho archivos tomaban «el primer proyecto» y la base de pruebas no tiene ninguno; el tipo salía sin proyecto y la
    orden no se creaba. Ahora crean uno de prueba dentro de su transacción, como ya lo hacían otras pruebas.
  - Las órdenes de planta externa de las pruebas llevan su estimado.
- Resultados, todos en verde:
  - TrayectosPlantaExterna 5/5, con 3 casos nuevos;
  - TiempoEstimadoOrdenes 3/3 (antes 0/3);
  - OrdenPlantaExternaEditar 6/6 (antes 0/6);
  - OrdenesDelAreaPlantaExterna 4/4 (antes 0/4);
  - AsignarTecnicosMostrador 5/5;
  - CarpetaVariasRutas 4/4;
  - CarpetasArchivarYVariosApp 4/4;
  - AsignacionEquipoOrdenes 11/11;
  - EquipoOrdenApp 4/4 (antes 0/4);
  - RutaComoOrden 2/2;
  - PinesEncargadoApp 10/10;
  - CuadrillaPlantaExterna 6/6;
  - CarpetasJefeApp 5/5;
  - PlantaExternaJefeApp 5/5;
  - PuntosHorasSemana 6/6;
  - AlcanceOrdenesSupervisor 4/4;
  - OrdenCajaTrabajada 2/2.
- La pantalla web compila con `@vue/compiler-sfc` sin errores.

**Commits:** app de campo `30b367d` (rama `feat/1.65-estimado-trayecto`); servidor en la rama
`feat/planta-estimado-y-trayecto`.

## 2026-12-24 11:28 — Mezclado y compilado en el 80

- Servidor:
  - commit `7b1cf0ee7`, merge `45e9c3077` en main de dev;
  - compilación de producción del 80 (`npm-build.sh`) sin errores, con los dos avisos de siempre;
  - el 80 sirve `talento.3c16f625.js` (200) con «Elige el tiempo» y la nota de obligatorio.
- App de campo: master `0b71077` (rama `30b367d`), versión 1.65 (165), **sin compilar**.
- Para producción falta:
  - compilar la 1.65 y registrarla para descarga;
  - armar una versión sobre la V1.150. Cinco archivos del servidor están igual que en ella; del controlador de la app
    se llevan solo las dos líneas de `trayecto_iniciado`, porque main trae otros cambios ahí.
- Comando de solo lectura para revisar en producción el supervisor del área «Planta externa» (punto 10), probado en dev
  con la sangría del pegado:
  - área, si está activa y quién es su supervisor;
  - si ese supervisor ve los pines;
  - cuánta gente tiene el área y cuántas personas no tienen jefe directo.
  - En dev (copia de prod del 10-dic): área activa, con supervisor que ve los pines, 9 personas, 6 sin jefe directo.

## 2026-12-24 13:59 — App 1.65 compilada y V1.151 armada (sin publicar)

Pedido de David: «sí, compila la 1.65 y arma la V1.151».

- **APK 1.65:**
  - `npm run build:apk` desde master `0b71077` (4 min 20 s);
  - `public/downloads/meganetV165.apk`, archivo nuevo (la 1.64 sigue igual), 56,946,382 bytes, MD5 `68912dc2…`;
    por https://dev.meganett.com.mx sale el mismo MD5;
  - dentro: versionCode 165 / 1.65 y los textos «Falta el tiempo estimado», «Tiempo estimado (obligatorio)» y
    «Tu trayecto a la siguiente orden ya empezó»;
  - misma firma que la 1.64 (certificado SHA-256 `0fd4997e…`, con `apksigner`): se instala encima.
- **Registro:** migración `2026_12_24_140000_registra_app_talento_165_para_descarga`, igual que la de la 1.64. Deja
  activa la 1.65 con `apk_url` por el dominio y sus dos novedades delante de las anteriores. Si ya hay una 165 o más
  nueva no hace nada; `down()` vuelve a activar la 1.64. Probada contra dev dentro de una transacción que se deshace:
  activa 165, repetir `up()` no duplica, `down()` regresa a la 164.
- **V1.151-24.12.2026**, sobre la V1.150 (la última publicada; GitHub y `releases` revisados antes de etiquetar):
  - 21 archivos: los 19 del cambio y la bitácora, iguales a main, más la migración de la 1.65;
  - `TalentoMobileApiController` es el archivo de la V1.150 más las dos líneas de `trayecto_iniciado`;
  - `write-tree` + `commit-tree -p V1.150` → `0bcde2080`; etiqueta anotada y rama `release/V1.151-24.12.2026`
    locales;
  - en el árbol armado pasan las 17 pruebas por nombre (megaisp_test) y `php -l`;
  - las 358 líneas nuevas, cruzadas contra 16,092 nombres de usuarios y clientes: sin coincidencias reales; sin
    correos, teléfonos ni llaves;
  - fila probada con `--probar` (gastó el #281); scripts en `/home/meganet/respaldos/release-v1151/`.
- **Falta:** el OK de David para publicarla (`publicar.sh`), luego `merge -s ours` de la etiqueta a main, y que Irving
  la aplique en producción con «Buscar actualizaciones».

## 2026-12-24 14:04 — V1.151 publicada

Con el OK de David en el chat («sí, publica la V1.151»), `publicar.sh` corrió completo desde la sesión:

- etiqueta `V1.151-24.12.2026` y rama `release/V1.151-24.12.2026` en GitHub (commit `0bcde2080`, padre V1.150);
- fila `releases` #282 con sus notas, firmada por la cuenta del sistema;
- GitHub Release 496560203 (`releases/latest` = V1.151), `deployment_logs` #182;
- `merge -s ours` de la etiqueta a main: `ffd3d999a`, sin cambiar archivos.

**Falta (Irving, en producción):** «Buscar actualizaciones». Al aplicarla entra también lo de la V1.150, que sigue sin
aplicar. Corre la migración que registra la app 1.65; desde ese momento los teléfonos con la 1.64 ven «Actualizar».
Para revisarlo sin login: `GET https://v1megaisp.meganett.com.mx/talento/api/app/latest?version_code=164` debe
responder `"version_code":165` (antes de aplicarla, `false`).
