## 2026-11-10 — VoIP: ticket al colgar, historial de llamadas con grabaciones y rendimiento por trabajador

**Pedido de Irving:** (1) a Mostrador y a todo el que atiende llamadas, al terminar una llamada
llevarlo al listado de tickets para que registre una; si el número no es de un cliente, poder darlo
de alta al momento y, al guardarlo, ir a hacer su ticket; (2) historial de llamadas contestadas y
grabadas con quién contestó y cuánto duró; (3) en `/voip`, un dashboard con eso y el rendimiento de
los trabajadores.

**Decisiones de Irving:** al colgar → listado general de tickets; si no es cliente → solo «alta de
cliente» (no prospecto); aplica a Mostrador, SUPERVISOR_MOSTRADOR y a quien tenga su extensión en un
grupo de timbrado/cola; dashboard y grabaciones **solo administradores**.

Rama `feat/voip-dashboard-tickets`.

### Qué se hizo

| Archivo | Qué |
|---|---|
| `VoIP/Services/HistorialLlamadasService.php` | junta el CDR (`voip_llamadas`) por `linkedid`: dirección, quién contestó (extensión → usuario), espera, duración, grabación, a quién le timbró sin que nadie contestara; cliente por los últimos 10 dígitos (misma regla que la ficha del mini-teléfono); resumen, por día y por trabajador con «con ticket» (ticket levantado por esa persona en los 15 min después de colgar) |
| `VoIP/Controllers/DashboardLlamadasController.php` | `/voip` (sin permiso → Troncales, como antes), `/voip/dashboard/data`, `/voip/dashboard/llamadas` (filtros y páginas), `/voip/grabaciones/{uniqueid}` (escuchar con salto o `?descargar=1`; solo archivos dentro de la carpeta de grabaciones) |
| `VoIP/migrations/2026_11_10_120000_seed_voip_dashboard_permissions.php` | `voip.dashboard.view` y `voip.grabaciones.escuchar` → super-administrator, DESARROLLADOR, Administrador (aditiva) |
| `VoIP/Controllers/MiTelefonoController.php` | `credenciales()` devuelve `ticket_al_colgar` |
| `VoIP/module.json`, `routes.php`, `views/dashboard/index.blade.php` | permisos, endpoints, menú «Dashboard», vista |
| `resources/js/components/module/voip/VoipDashboard.vue` (+ `app.js`) | tarjetas, gráfica por día, rendimiento, historial con reproductor |
| `resources/js/components/megavoz/MegaVozTelefono.vue` | al colgar una llamada contestada con un número externo: «Te llevo a Tickets en 5 s» [Ir ahora] [Quedarme]; si no es cliente, «Dar de alta cliente» |
| `resources/js/components/module/client/AddClientCrud.vue` | `?telefono=` precarga el teléfono; `?despues=ticket` lleva a `/tickets/crear/{id}` al guardar |
| `tests/Unit/VoIP/HistorialLlamadasNormalizarTest.php` | 8 pruebas puras de `normalizar()` |

### Por qué del CDR
Lo escribe Asterisk al colgar: siempre al día. `voip_queue_log` (de `/voip/kpis`) depende de un
importador del scheduler, que en un servidor sin cron no corre. El tablero de KPIs no se tocó.

### Verificado (dev)
- `HistorialLlamadasNormalizarTest` 8/8 (encontró que PHP volvía entero «1003»: corregido).
- Contra el CDR real de dev: 78 llamadas en ~160 ms; separa asistente / no atendidas / internas.
- Endpoints en transacción que se deshace (con la migración aplicada dentro): Administrador ve el
  tablero; `demo_mostrador` (solo Mostrador) recibe 403 en tablero y grabaciones; rango > 93 días
  se recorta; `uniqueid` con `../` → 404; `ticket_al_colgar` true para Mostrador, false para un
  Vendedor sin extensión en grupo. Permisos al terminar: 0 (rollback).
- Escuchar una grabación no se pudo probar desde la terminal: la carpeta es del grupo `asterisk` y
  la lee `www-data`, no `meganet`. Queda para la revisión en el navegador.

### Límites conocidos
- La redirección solo existe en el mini-teléfono del navegador; un teléfono de escritorio no puede
  mover la pantalla (sus llamadas sí salen en historial y rendimiento).
- En dev no hay ninguna llamada de la cola contestada por un agente: ese caso se cubrió con pruebas
  sobre la forma estándar del CDR de Asterisk.
- Dev tiene `voip_*` de producción desde la carga de hoy: el «quién contestó» puede no corresponder.
- En producción no hay Asterisk todavía: el tablero muestra «la central no está instalada».

## 2026-11-10 15:30 — Integrado a main y probado de punta a punta en dev

Integrado en `main` (419ecb27c) con la migración de permisos corrida. Irving pidió probar todo; la
ruta de salida (llamadas hacia afuera) se decidió **dejarla como está**.

### Cómo se probó (dev, sin costo en la troncal)
- **Agente de prueba**: extensión 1990 (realtime) a nombre de `prueba_mostrador`, con `baresip`
  en el servidor contestando solo (tono por `ausine`; requiere `ausrc_srate/auplay_srate 48000` y
  `ausrc/auplay_channels 2`), metida a `cola_1` como miembro dinámico (`QueueAdd`).
- **Llamadas entrantes simuladas** por AMI (`Local/s@inbound-trunk-2`): no salen a la calle. Con
  ringall el 1001 de la oficina timbra mientras el agente contesta (~0.1 s; en el primer intento,
  con el agente fallando, ~25 s).
- **Navegador real (Playwright/Chromium headless, micrófono simulado)** con las cuentas de prueba
  `prueba_admin` y `prueba_mostrador` (sesión creada en Laravel, solo dev) y una línea WebRTC de
  prueba `web1990`.

### Lo que encontraron las pruebas (corregido y vuelto a probar)
1. **El registro de llamadas perdía qué agente contestó** (36095ea72): `voip_llamadas.uniqueid` era
   único y Asterisk escribe una fila por cada agente al que la cola le timbró, todas con el mismo
   uniqueid; MySQL rechazaba la fila ANSWERED (ids saltados en la tabla). Migración
   `2026_11_10_150000_voip_llamadas_uniqueid_no_unico` (corrida en dev) + la migración que crea la
   tabla ya usa índice normal (prod, vía el instalador). Verificado: aparece la fila ANSWERED → 1990.
2. **Número y «con ticket»** (991f82a0a): el número sale de la fila de la cola (el otro lado de un
   puente cambia su CallerID al del agente) y cada ticket cuenta para una sola llamada.
3. **Teléfono precargado en el alta** (d0313a00b, 800f1b2cc): `InputText` toma su valor solo al
   montarse y lo emite de forma asíncrona, y por SPA el formulario se dibuja primero con la
   definición vieja; ahora se pone en la primera emisión del formulario fresco y se vuelve a montar
   el campo.

### Resultado
- `/voip` como administrador: 200, sin errores de consola; tarjetas, gráfica (claro y oscuro con
  el interruptor real), rendimiento («Prueba Mostrador: 2 contestadas, 1 con ticket (50 %)»),
  historial con cliente identificado / «No es cliente», filtros, grabación que se reproduce
  (`audio/wav`, con salto) y se descarga. Mostrador: 403 en tablero, datos y grabaciones.
- Mini-teléfono: cliente → tarjeta «Cliente: …» y a los 5 s a `/tickets/abiertos`; interna y
  rechazada → sin tarjeta; no es cliente → «Quedarme» mantiene la tarjeta, «Dar de alta cliente»
  abre el alta con el teléfono puesto, el guardado lo lleva y salta a `/tickets/crear/{id}`
  (guardado interceptado: no se creó ningún cliente). `ticket_al_colgar`: Mostrador sí; Vendedor
  sin extensión en grupo no; con su extensión en un grupo sí (transacción deshecha).
- Pruebas: `HistorialLlamadasNormalizarTest` 10/10; instalador de Asterisk 40/38/37.
- Gotcha: tras integrar hay que correr `php artisan queue:restart` (los workers guardan las rutas
  viejas en memoria: `/voip` les seguía dando Troncales).

### Limpieza (hecha)
- Quitados: el agente 1990 de `cola_1` (`QueueRemove`), `baresip` y su configuración con
  contraseñas, las extensiones de prueba 1990 y web1990 (realtime `ps_*` y `voip_extensiones`), los
  CDR de prueba que no representan llamadas reales y las sesiones creadas para las cuentas de prueba.
- Se quedan a propósito, para revisar el tablero con datos: las dos llamadas de la cola contestadas
  por el agente (linkedid `1794344495.22` y `1794344541.26`, con su grabación) y el ticket 961
  («PRUEBA Claude … borrar») de `prueba_mostrador`. Borrarlos cuando ya no sirvan.
- Las grabaciones de las llamadas de prueba borradas quedan como archivos sueltos en la carpeta de
  grabaciones (son del usuario `asterisk`; la terminal no los puede borrar).

### Versión
- Armada como V1.81 (parcial sobre V1.80: etiqueta, rama y fila #134). Irving decidió **no**
  publicarla suelta: la **V1.82** (otra sesión, publicada) va sobre ella y la incluye. Ver
  `docs/bitacora/2026-11-10-release-v182.md`.

## 2026-11-11 — Liga en el menú y tablas rediseñadas
- Irving no encontraba el tablero: el menú de VoIP del sidebar es un parcial fijo
  (`resources/views/module-sidebar/voip.blade.php`) y no tenía la liga. Se agregó «Dashboard»
  (permiso `voip.dashboard.view`), ac625cdbd.
- «Las tablas están horribles»: Rendimiento e Historial rehechos en `VoipDashboard.vue` (522d10664):
  avatar con iniciales, ícono de dirección, estados como etiqueta con ícono, botones redondos de
  escuchar/descargar, barra de avance en «con ticket», filtros alineados, estados vacíos, paginación
  con texto y colores propios en modo oscuro.
- Ajuste de ancho (49955109e): con la columna «Espera» aparte, la grabación quedaba cortada en
  pantallas de 1366 px o menos. La espera pasa como segunda línea bajo la duración, el cliente usa
  hasta dos líneas y el nombre de quien atendió se recorta con «…» (completo al pasar el mouse).
- Verificado con Playwright sobre el build de producción de `main`: ambas tablas miden exactamente el
  ancho de su tarjeta a 1280, 1366, 1440 y 1920 px; modo claro y oscuro sin errores de JS. Sesiones
  de prueba borradas.
- Producción: la liga y las tablas solo están en `main`; llegan con la próxima versión.
