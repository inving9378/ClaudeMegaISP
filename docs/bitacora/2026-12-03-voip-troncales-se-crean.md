## 2026-12-03 — VoIP → Troncales: se quedaban «creando» y nunca se cargaban en Asterisk

Reporte de Irving: las troncales nuevas se quedan como creando, nunca se crean en el equipo y
«Sincronizar» tampoco lo arregla. Pidió revisarlo bien, también con impeccable.

### Causa (comprobada en dev)

- El puerto SIP de la central recibe un ataque: una sola IP manda ~40 intentos de registro por
  segundo con usuarios falsos (`No matching endpoint found`), ~2,400 por minuto. El log de Asterisk
  crece ~1 GB al día.
- Con eso las colas internas de PJSIP están saturadas. Guardar una troncal recargaba
  `res_pjsip.so` **completo**: esa recarga tardó **9 minutos**. Asterisk hace una recarga a la vez
  y a todas las demás les contesta «A reload is in progress».
- El código no leía esa respuesta: daba la troncal por «provisionada» aunque Asterisk nunca la
  hubiera cargado. La pantalla además preguntaba el estado con `PJSIPShowRegistrationsOutbound`,
  que con la central saturada no contesta en 12 s, y mostraba «Sin bloque en Asterisk» o un
  «Provisionada» falso.

Medido en dev con una troncal de prueba hacia 192.0.2.1 (TEST-NET, no existe), dada de alta y
quitada por un trabajo de cola como www-data:
- recargar solo `res_pjsip_outbound_registration.so` **sí** carga la registración nueva del archivo
  `#include` (confirmado con `pjsip show registrations`);
- con el ataque encima, dar de alta una registración tardó ~2 min (Asterisk espera su primer envío);
  quitarla, 0.03 s. Sin cambios en el archivo, 0.01 s;
- endpoints, auths, AORs e identify son realtime: no necesitan recarga.

### Qué se hizo

Backend (`app/Modules/Addons/VoIP/`, `app/Modules/Core/Voice/AmiClient.php`):
1. Nunca más recarga completa de PJSIP: solo el módulo de registraciones. También en la troncal
   de Campañas/Blaster (`VoipConfiguracionController`); `VoiceGateway::reloadPjsip()` marcado
   para no usarse.
2. `AmiClient::recargar()` distingue hecho / ocupado (reintenta) / aplicando (no contestó a
   tiempo: la recarga sigue) / error. `Events: off` en el login: la sesión solo recibe sus
   respuestas.
3. Recargas que no entran quedan marcadas y `voip:aplicar-pendientes` (cada minuto) las aplica.
4. `EstadoTroncales`: estado real de cada troncal con una sola consulta a la consola
   (`pjsip show registrations`, contesta al instante) + el motivo del log traducido (el proveedor
   no contesta, rechazó la contraseña, etc.). Ruta nueva `/voip/troncales/estados`.
5. Guardar, editar, borrar, prender/apagar y «Aplicar en Asterisk» dicen qué pasó en Asterisk.
   Una troncal con registro exige usuario y contraseña. Se corrigió `tiene_secret` (siempre salía
   falso) y las fallas de escritura del archivo de registraciones (antes calladas).
6. «Sincronizar con Asterisk» ya revisa que la registración esté cargada, no solo el endpoint.
7. `AtaquesSip`: cuenta los intentos del último minuto. El Diagnóstico y la pantalla lo avisan.

Instalador (paso 45, `lib/45-proteccion-sip.sh`, corre con «Instalar dependencias»):
- instala fail2ban y una jaula con su filtro `asterisk` (comprobado contra los ejemplos oficiales
  del paquete: reconoce las líneas de este ataque). Bloquea 24 h, en todos los puertos, a la IP
  que falle 20 veces en un minuto;
- nunca bloquea la red local ni a los proveedores de las troncales (`voip:ips-confiables`);
- bloquea con nftables (Debian 12 no trae iptables) y arregla la jaula de SSH de Debian si no hay
  `/var/log/auth.log` (si no, fail2ban no arranca);
- se prueba solo y, si algo falla, lo dice sin detener la instalación. Al desinstalar VoIP se
  quita la jaula.

Pantalla (`VoipTroncales.vue`), revisada con impeccable:
- evaluación inicial 16/40 (Nielsen). Dos revisiones independientes: diseño y medición en
  navegador con el detector;
- rediseño: el estado real va primero, en palabras («Registrada», «Cargando en Asterisk…»,
  «No registra» + motivo + «Aplicar en Asterisk»), y se actualiza solo (cada 5 s mientras algo
  va en camino);
- guardar ya no se queda en «Guardando…». El formulario se cierra al guardar; mientras guarda no
  se puede cerrar a medias. Con un 504 vuelve a leer la lista antes de dejar reintentar (evita
  duplicados);
- formulario por grupos (proveedor, llamadas, opciones técnicas escondidas), etiquetas para
  lector de pantalla, interruptores que se usan con teclado, foco que regresa, contraste ≥ 6:1
  en claro y oscuro, tarjetas en celular, aviso de ataque con qué hacer.

### Pruebas

- `tests/Unit/VoIP/EstadoTroncalesTest.php` (nueva, sin base): 9 bien. Existentes de VoIP
  (Diagnóstico, Sincronizador, Troncal de Campañas): bien.
- Instalador: `test-45-proteccion-sip.sh` 26 bien; `test-flujo-completo.sh` 50 bien;
  `test-40-proxy-ws.sh` 40 bien; `test-55-campanas.sh` 29 bien.
- Pantalla en navegador (harness con datos inventados): 40 bien. Incluye: claro/oscuro,
  1440/390 px, alta con la central bajo ataque hasta «Registrada», alta lenta, 504 en HTML,
  validación, teclado y nombres accesibles.

### Pendiente

- En prod: publicar versión (solo con OK de Irving) → «Buscar actualizaciones» → en Módulos,
  VoIP → «Instalar dependencias» (instala la protección) → F5.
- Dev sigue bajo el ataque: el instalador no corre en dev (`abort_if_dev_server`).

## 2026-12-04 — Prueba de punta a punta en dev y reintento sin depender del programador

Integrado a main el 3-dic (merge 66f21b215, guía de JARVIS c2f8e1aad).

Prueba con el código ya en main y el Asterisk de dev (bajo el mismo ataque, que esa noche subió a
~8,000 intentos por minuto). Una troncal con registro hacia 192.0.2.1 (TEST-NET, no existe) se dio de
alta como lo hace la pantalla: `Troncal::create` + `provisionar()` en un trabajo de cola.
- La recarga contestó «aplicando». Asterisk la cargó sola y apareció en `pjsip show registrations`
  (después como «Rejected», lo esperado: ese destino no contesta).
- Baja: 0.06 s, sin restos en Asterisk ni en `ps_*`.

Hueco que salió de la prueba: la marca de «recarga pendiente» solo la quitaba
`voip:aplicar-pendientes`, que corre con el programador de Laravel. En dev el programador no corre,
y en prod el cron de `schedule:run` sigue «por verificar» (CLAUDE.md). Sin él, una recarga que
Asterisk rechazó por estar ocupado nunca se reintentaba, y cualquier troncal sin cargar decía
«Cargando en Asterisk…» para siempre: la queja original.

Arreglo:
1. La pantalla de Troncales, al revisar el estado (`/voip/troncales/estados`), reintenta lo pendiente
   desde hace un minuto o más, una vez por minuto como mucho entre todos
   (`AsteriskProvisioningService::aplicarPendientesSiToca`). El comando usa el mismo método.
2. La marca guarda cuándo quedó pendiente por primera vez; los reintentos no la mueven.
3. Con 10 minutos o más pendiente, la troncal ya no dice «Cargando…»: dice cuánto lleva y ofrece
   «Aplicar en Asterisk». El Diagnóstico dice desde hace cuánto está pendiente cada recarga.

Pruebas: `EstadoTroncalesTest` 11 bien (2 nuevas: la marca no se mueve; reintento una vez por minuto y
solo con marcas de un minuto o más). Diagnóstico, Sincronizador y Troncal de Campañas: bien. Contra
el Asterisk de dev: una marca de hace 3 min se reintentó en 0.01 s y se quitó; el segundo intento del
mismo minuto esperó.

Hallazgo de paso, fuera de este trabajo (toca dinero): los puntos de Talento por llamadas nunca se
leen (`Carbon\Carbon` contra `Illuminate\Support\Carbon`) → Hoja de Ruta #2371.
