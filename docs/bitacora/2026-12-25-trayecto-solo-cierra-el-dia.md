## 2026-12-25 09:27 — Planta externa: el trayecto solo deja de contar al terminar el día

**Pedido (David), sobre la V1.151 ya aplicada:** «de la única forma en que no debe contar es que se cierre el día».

La V1.151 dejaba tres huecos:
- el trayecto se podía terminar a mano desde «Hoy»;
- no arrancaba si el cierre de una orden subía tarde (sin señal) y la persona ya había iniciado otra;
- el primer traslado del día y el tiempo con la orden pausada no contaban.

**Ahora, en planta externa**, todo lo que no es orden cuenta como trayecto mientras el día esté abierto:

- **Al iniciar el día** (app) empieza solo el trayecto, desde donde marcó (`TrayectosService::alIniciarDia`). El jefe
  del área no, porque su día no es de órdenes (`cuentaTodoElDia` = del área y no jefe).
- **Al cerrar una orden** sigue empezando solo. Si el cierre sube tarde y ya había iniciado otra orden:
  - el reloj de la orden cerrada llega hasta la hora del cierre (`TiemposOrdenService::recortarAlCierre`, guardado
    solo después de pasar las revisiones de motivo, evidencia y potencia);
  - el trayecto va de ese cierre a la orden que ya había empezado (`abrirDesde`).
  - Antes, ese traslado se sumaba a la orden.
- **Al pausar una orden** empieza el trayecto, y «Continuar» o «Iniciar» lo detienen.
- **No se termina a mano:**
  - `POST /trayectos/terminar` responde 422 con «se detiene solo: al darle «Iniciar» en tu siguiente orden o al
    terminar tu día»;
  - `GET /trayectos/actual` manda `termina_a_mano: false`.
- Solo lo detienen iniciar o continuar una orden, o terminar el día (como antes).
- Sin día iniciado no corre (como antes).

**App (TalentoEquipo):**
- rama `feat/trayecto-solo-cierra-el-dia`, commit `3293ce3`;
- con `termina_a_mano: false`, «Hoy» ya no muestra «Terminar» y dice «Se detiene al iniciar o continuar una orden, o al
  terminar tu día»;
- el aviso al cerrar ya no dice «termínalo desde Hoy»;
- la 1.65 que ya está en los teléfonos sigue mostrando «Terminar», pero el servidor no lo deja y explica por qué.

**Pruebas** (megaisp_test, por nombre), `TrayectosPlantaExternaTest` 6/6:
- la del cierre tardío ahora espera el trayecto 09:40–10:00 y que la orden B cuente 30 min, no 50;
- nueva: día iniciado a las 08:00 → trayecto hasta iniciar A (08:40) → pausa 09:00–09:10 → cierre 09:30 → fin del día
  10:00; «Terminar» da 422; el jefe no arranca trayecto al iniciar su día y sí puede terminar el suyo.
- Corridas además, por nombre, 45 pruebas de PHP que tocan el cierre de órdenes, los relojes, el inicio de día o los
  trayectos: pasan todas salvo dos que ya fallaban igual en main sin este cambio:
  - `OrdenIncidenciaSupervisorTest` (4 con 403);
  - `Campana360CrudBackendTest` (Marketing, entró solo por la palabra «completar»).
- `OrigenDeMarcaTest` encontró que, con el esquema a medio migrar, arrancar el trayecto tumbaba «Iniciar mi día» (500).
  Ahora se protege: si el trayecto falla, se reporta y el día queda iniciado igual. Pasa 12/12.

## 2026-12-25 09:42 — La comida pausa el trayecto; app 1.66

Pedido de David: «sí, que la comida lo pause y compila la 1.66».

- Servidor:
  - «Salir a comer» termina el trayecto (motivo `comida`) y «Regresar de comer» lo vuelve a empezar
    (`alSalirAComer` / `alRegresarDeComer`);
  - durante la comida no arranca por ningún lado (`abrirDesde`); una salida a comer que sube tarde lo termina a esa
    hora;
  - «Comenzar trayecto» durante la comida responde 422;
  - si arrancar o terminar el trayecto falla, la comida se registra igual.
- Web (Tiempos de campo): el trayecto que termina en la comida dice «salida a comer» en lugar de «donde terminó».
- App 1.66 (TalentoEquipo):
  - master `c6e04cf` (commit `eb132d4`, sobre `3293ce3`);
  - en la comida, «Hoy» no ofrece «Comenzar trayecto»;
  - versión 1.66 (166) igual en `build.gradle` y `config.js`.
- Pruebas: `TrayectosPlantaExternaTest` 7/7 (nueva: trayecto 08:00–13:00 «comida», regreso 14:00, fin del día
  14:30). También pasan `JornadaComidaAppTest`, `OrigenDeMarcaTest`, `ContratoApiTalentoMobileTest`,
  `RecorridoGrabadoAppTest` y `PlantaExternaJefeAppTest`. TiemposCampo.vue compila con `@vue/compiler-sfc`.
- APK 1.66:
  - `npm run build:apk` (3 min 44 s), `public/downloads/meganetV166.apk` (archivo nuevo; la 1.65 sigue igual);
  - 56,946,726 bytes, MD5 `e65610d0…`, el mismo por https://dev.meganett.com.mx;
  - dentro: versionCode 166 / 1.66 y los textos nuevos; misma firma que la 1.65 (`0fd4997e…`): se instala encima.
- Registro: migración `2026_12_25_120000_registra_app_talento_166_para_descarga`, igual que la de la 1.65. Probada en dev
  dentro de una transacción que se deshace: activa 166, repetir no duplica, `down()` vuelve a la 165.
- Para producción falta una versión sobre la V1.152 (la última publicada) con estos cambios y esta migración.

## 2026-12-25 11:59 — V1.153 armada sobre la V1.152 (sin publicar)

Pedido de David: «sí, arma la V1.153 sobre la V1.152».

- La V1.152 es la última publicada (GitHub y `releases` revisados antes de armar y otra vez antes de etiquetar).
- 10 archivos, todos iguales a main:
  - los 7 de código y prueba eran iguales en la V1.152 y en main antes del cambio del 25-dic, así que entran con
    `git checkout main --`, sin parches a mano;
  - la migración de la 1.66, esta bitácora y las dos entradas del 24-dic que faltaban en la del 24.
- Las clases que usan (`PlantaExterna`, `HechoEn`, modelos de Talento) son iguales en la V1.152 y en main.
- `write-tree` + `commit-tree -p V1.152` → `748f53277`; etiqueta anotada y rama `release/V1.153-25.12.2026`
  locales.
- En el árbol armado pasan las 35 pruebas por nombre (megaisp_test): trayectos, comida, origen de la marca,
  asistencia, jefe de planta externa, contrato de la API, cierres, carpetas, potencia y puntos por horas.
- Las 504 líneas nuevas, cruzadas contra 16,092 nombres de usuarios y clientes: sin coincidencias reales; sin
  correos, teléfonos ni llaves.
- Fila probada con `--probar` (gastó el #285); scripts e instructivo de producción en
  `/home/meganet/respaldos/release-v1153/`.
- **Falta:** el OK de David para publicarla (`publicar.sh`), luego `merge -s ours` de la etiqueta a main, y que se
  aplique en producción con «Buscar actualizaciones».

## 2026-12-25 12:26 — V1.153 publicada

Con el OK de David en el chat («sí, publica la V1.153»), `publicar.sh` corrió completo desde la sesión:
- etiqueta `V1.153-25.12.2026` y rama `release/V1.153-25.12.2026` en GitHub (main no se subió);
- fila `releases` #286 con sus notas, firmada por la cuenta del sistema;
- GitHub Release 497603802, `deployment_logs` #184; `releases/latest` = V1.153-25.12.2026.
- Juntada con main con `merge -s ours` (`97b7b317b`, sin cambios de archivos).
- **Falta (en producción):** «Buscar actualizaciones». Instructivo en
  `/home/meganet/respaldos/release-v1153/actualizar-produccion.txt`. Al aplicarla, a quien tiene la app 1.65 le sale
  la 1.66.
