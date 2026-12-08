# 2026-12-04 · Campañas: fijas y temporales, periodo, eliminar y Sandbox

**Pedido de Irving:**
1. Toda campaña no activa se puede eliminar.
2. En la duración, elegir si es un día, un rango o diario.
3. Dos tipos de campaña:
   - **Fijas:** clientes específicos, sin importar su estado.
   - **Temporales:** por condiciones, porque cambian cada día.
4. Un Sandbox para llamar a clientes de prueba que **no se registren como clientes**.

**Decisiones de Irving:**
- Temporal de varios días: cada día se le llama a quien cumpla ese día, aunque ya se le haya llamado.
- Fija de varios días: se elige por campaña, «una vez» o «cada día».
- Sandbox: clientes falsos con número.

## Qué se hizo
- **Migración `2026_12_04_180000_campanas_fijas_temporales_y_sandbox`:**
  - En `cobranza_campanas`: `clase`, `periodo`, `repetir`, `ultima_carga` y `deleted_at`.
  - Tablas nuevas `cobranza_campana_clientes` (la lista fija) y `cobranza_sandbox_contactos`.
  - En `cobranza_llamadas`: `prueba` y `sandbox_contacto_id`, `client_id` puede quedar vacío, y el estado nuevo `sin_marcar`.
  - Las activadas de antes quedan «fija / una vez» con su lista (los clientes que se cargaron): hacen lo mismo que antes.
- **Carga diaria:** al abrir el horario de cada día, `BlastCampanaJob` → `CobranzaCampanaService::cargarJornada()`.
  - Cierra lo de días anteriores con su último resultado, o `sin_marcar` si no se alcanzó.
  - Carga la lista del día sin los que se quitaron al revisar.
- **Alta y edición:**
  - «Tipo de campaña» (Temporal / Fija) y periodo Un día / Rango / Diario.
  - En la fija: buscar clientes o pegar una lista (`CampanasFijos.vue`), y «Una vez / Cada día».
  - La revisión antes de llamar muestra la lista fija con cualquier estado.
- **Eliminar:** borrado lógico de toda campaña que no está activa. Llamadas y grabaciones se quedan.
- **Sandbox (`/cobranza/sandbox`, `SandboxController`, `ProbarCampanaJob`, `CobranzaSandbox.vue`):**
  - Clientes de prueba en su tabla.
  - Llamar ya con el mensaje y la voz de la campaña, con un solo intento.
  - Lista de resultados con grabación.
  - Las de prueba no cuentan en la campaña ni en el Dashboard.

## Pruebas
- Unitarias: `tests/Unit/VoIP/CampanasFijasTemporalesTest.php`, y las de Blaster, Audiencia, Estadísticas e Historial siguen en verde.
- De punta a punta contra la base de pruebas, dentro de una transacción que se deshace (51 comprobaciones):
  - alta por periodo;
  - temporal que carga y cierra día con día;
  - fija «una vez» y «cada día»;
  - eliminar;
  - buscar clientes;
  - Sandbox sin registrar clientes, con la central y la voz simuladas (no se marcó a nadie);
  - el marcador no toma las de prueba.

## Ojo
- El teléfono de `cobranza_sandbox_contactos` lo marcará la revisión de columnas del ensayo: son números de prueba que captura el equipo, no datos de clientes.

## Hallazgo de paso: la URL de Campañas y su Dashboard
- **Qué pasaba:** las dos pantallas escribían la URL al cargar con `window.location.pathname`. Al llegar por el menú, spa-nav monta Vue antes de su `pushState`, así que esa escritura caía en la página anterior y le borraba su query: al volver con «atrás» llegaba sin sus filtros. La lista de Campañas además leía `window.location.search` y ponía el término de búsqueda en la URL (#9990815).
- **Arreglo (rama `campanas/url-spa`):** las dos usan `hook/useTableUrlState`, y la búsqueda va en `history.state`. Lo que va en la URL está en `resources/js/components/module/cobranza/urlLista.js`.
- **Pruebas:**
  - `tests/js/urlCampanas.test.mjs` (8).
  - En el navegador, imitando a spa-nav, 10 comprobaciones: con el código nuevo pasan todas; con el de antes fallan 6.

## 2026-12-04 16:30 — El Sandbox no le llamó a Diana (dev)

Irving probó una campaña en el Sandbox (dev) y la llamada no salió.

- **Causa:** en dev no existe la carpeta de audios `/var/lib/asterisk/sounds/cobranza`. La voz sí se generó (OpenAI contestó), pero no hubo dónde dejar el WAV para Asterisk y, sin voz, no se marca. La carpeta la deja «Instalar dependencias» de VoIP (paso 55, `lib/55-campanas.sh`); en dev ese instalador no corre a propósito, así que nunca se creó. Tampoco está el servicio `megaisp-campanas-ami`. La troncal `servnet` de dev está disponible (qualify OK).
- **En dev:** la carpeta pide root. Irving la crea con `sudo install -d -o asterisk -g asterisk -m 2770 /var/lib/asterisk/sounds/cobranza` (lo mismo que el paso 55). El listener de estados se corrió a mano una hora para la prueba.
- **Hallazgos arreglados** (rama `campanas/sandbox-motivos`):
  1. El Sandbox solo decía «No se pudo generar la voz de esta llamada»; el porqué quedaba en el log. Ahora `CobranzaTtsService::ultimoError()` lo guarda (carpeta que falta o no se puede escribir, ffmpeg o la IA) y `ProbarCampanaJob::motivoSinVoz()` lo pone en la llamada.
  2. Una llamada de prueba «marcando» sin noticias de Asterisk solo se resolvía con una campaña activa dentro de su horario (`BlastCampanaJob::recuperarSinNoticias` corre ahí). Sin ella se quedaba así para siempre y su cliente de prueba no se podía borrar. Ahora la lista del Sandbox (y borrar un cliente de prueba) las resuelve con el CDR: `recuperarSinNoticias(soloPruebas: true)`. Las de campaña no se tocan desde el Sandbox.
     Como ahora también la llama la pantalla (dos pestañas a la vez, o el listener resolviéndola en ese momento), solo se actualiza si sigue «marcando»: no se pisa un resultado ni se duplica el evento.
- **Pruebas:** `tests/Unit/VoIP/CampanasFijasTemporalesTest.php` (7, dos nuevas) y la prueba de punta a punta contra `megaisp_test` (58 bien; con el código de antes falla lo nuevo: el motivo no existe, la de prueba atorada se queda «marcando» y no deja borrar a su cliente de prueba).

## 2026-12-04 16:35 — Con la carpeta lista, la llamada fallaba: el canal de PJSIP estaba mal

Irving creó la carpeta de audios en dev y volvió a probar. La voz salió y el Originate se mandó, pero Asterisk respondió `OriginateResponse` Failure (Reason 0):

```
ERROR res_pjsip.c: Endpoint 'servnet': Could not create dialog to invalid URI '<número>'.  Is endpoint registered and reachable?
ERROR chan_pjsip.c: Failed to create outgoing session to endpoint 'servnet'
```

- **Causa:** `AmiConnectionService::originate()` marcaba a `PJSIP/servnet/<número>`, la forma de chan_sip. En PJSIP lo que va tras la diagonal es una URI, y un número suelto no lo es. Ninguna llamada de campaña podía salir desde el cambio a PJSIP. Las pruebas del 25-nov no lo vieron porque cambiaban el canal por uno `Local/…`. El mismo código está en prod.
- **Arreglo** (rama `campanas/marcar-pjsip`): `AmiConnectionService::canal()` marca como las salidas del plan de marcado (`DialplanGeneratorService::contextoSalida`), que sí funcionan: `PJSIP/servnet/sip:<número>@<host>:<puerto>` con el host y el puerto de Config. VoIP. Sin host, `PJSIP/<número>@servnet`. El teléfono va solo con dígitos porque viaja dentro de la orden al AMI.
- **Prueba:** `tests/Unit/VoIP/BlasterCampanasTest.php` (45, una nueva).

## 2026-12-04 16:40 — Con el canal ya válido, Servnet rechaza la llamada (500)

Con el arreglo del canal, la llamada a Diana (6700–6702) ya sale de la central. Registro SIP solo con Servnet (`pjsip set logger host`, log temporal de Asterisk, apagado al terminar):

```
==> INVITE sip:<número>@sip-proxy-02.serv.net.mx:5060
<== 100 Trying · 401 Unauthorized
==> INVITE (con autenticación)
<== 100 Trying · 500 Service Unavailable   (Server: kamailio 5.8.6, sin Reason)
```

- Servnet acepta la contraseña y rechaza la llamada. Pasa lo mismo con un número que no existe (prueba propia a `0000000000`, que no le suena a nadie), así que no depende del destino.
- La troncal de Campañas (Config. VoIP del módulo) es la cuenta `<cuenta-campañas>` en `sip-proxy-02.serv.net.mx`, sin registro en dev. La otra cuenta de Servnet es la troncal «Prueba» de VoIP (id 2, usuario = el DID, `sip.serv.net.mx`), apagada en dev para que prod reciba las llamadas. (Corregido abajo, 16:55: desde dev tampoco salió nunca una llamada por ella.)
- Pendiente de Irving: qué cuenta debe usar Campañas y si en prod la Config. VoIP del módulo es la misma. Desde dev no se puede saber si Servnet rechaza por la cuenta o porque no está registrada aquí.
- Los dos logs temporales (`/var/log/asterisk/cob-diag-claude*.log`) son de asterisk y llevan el teléfono de prueba; borrarlos pide root.

## 2026-12-04 16:55 — Con la cuenta de la troncal «Prueba»: Servnet tampoco la deja usar desde dev

Irving liberó la troncal «Prueba» en prod para probar por ella.
- En la Config. VoIP de Campañas de dev se puso esa cuenta. La contraseña se copió de la troncal, sin mostrarla. La anterior quedó respaldada fuera del repo.
- La llamada a Diana (6703) dio: `401` → INVITE con autenticación → `503 Service unavailable`, `Reason: Q.850 cause=41 "Temporary failure"`. Con un número que no existe pasa lo mismo.
- Se encendió la troncal en dev para registrarla. Cada REGISTER con autenticación recibe otro `401` (realm `sippysoft.com`), y a los 10 reintentos Asterisk se detiene («Maximum retries reached»).
- Irving confirmó la contraseña: es la que dev ya tenía. No es la contraseña.
- **Corrección (5-dic): desde dev SÍ salieron llamadas por Servnet.**
  - `2026-11-13-release-v190.md`: con la troncal registrada en test, una llamada a otro número contestó (180/200).
  - El 503 cause 63 del 12-nov fue por marcar al propio DID de la troncal.
  - Lo que sí es cierto: las pruebas punta a punta de Campañas (25 y 29-nov) usaron canales `Local/` y no la troncal.
- Dev ya salía entonces como `38.123.192.150` (NAT; su pública propia es `.199`), así que la IP no es lo que cambió. Mismo usuario, misma contraseña y misma IP: entre el 13-nov y hoy algo cambió del lado de Servnet (restricción de la cuenta, límite de registros, saldo), o prod no soltó el registro.
- En Asterisk, la llamada autenticada pasa la contraseña (cause 41 es de ruteo); solo el REGISTER recibe 401.
- Siguiente paso: Irving le pregunta a Servnet qué cambió desde el 13-nov, con los Call-ID de los intentos rechazados. Hasta entonces no se puede probar una llamada real a la calle desde dev.
- Nota técnica: provisionar una troncal necesita escribir en `/etc/asterisk/megaisp.d` (solo `asterisk` y `www-data`). Una sesión de terminal (meganet) no puede; se hace desde la pantalla de Troncales.

## 2026-12-05 13:50 — Llamadas del Sandbox «marcando» 10 minutos; y la línea volvió a la otra cuenta

- Las llamadas de Irving a las 13:36 (6704, 6705) se quedaron «marcando» 10 minutos y luego pasaron a «no contestó». El listener estaba caído en dev (se detiene con cada `queue:restart`). La central ya las tenía en el CDR desde el segundo 0: «NO ANSWER», 0 segundos (rechazadas sin timbrar).
- Arreglo (`BlastCampanaJob::recuperarSinNoticias`):
  - si la llamada ya tiene CDR (ya colgó), se toma de ahí pasado un minuto (`SEGUNDOS_PARA_EL_LISTENER`); el minuto es para que gane el listener, que trae más detalle;
  - sin CDR puede seguir timbrando o en curso, y se sigue esperando 10 minutos;
  - `eventoSegunCdr`: si ninguna fila del CDR duró ni un segundo, es «fallida», no «no contestó».
- Pruebas: `BlasterCampanasTest` 47 OK (2 nuevas). Integración contra `megaisp_test` 59 bien: una de prueba de hace 2 minutos sin CDR sigue «marcando».
- La línea de Campañas de dev volvió a `<cuenta-campañas>` en `sip-proxy-02` a las 13:35, desde la pantalla. Por eso 6707–6709 (13:46–13:47) dieron 500 cause 38, igual que el 4-dic. Con el listener encendido quedaron «fallida» al momento.

## 2026-12-05 14:10 — Prueba A/B: anunciar la IP del NAT no quita el 500

- Hipótesis: Asterisk anuncia la IP privada en Via/Contact/SDP (en `transport-udp` no hay `external_signaling_address`, `external_media_address` ni `local_net`, ni en dev ni en prod), y por eso `sip-proxy-02` contesta 500. Irving confirmó que el NAT de salida es `38.123.192.150`.
- Prueba: el mismo INVITE armado a mano, con la cuenta de la línea de Campañas (`<cuenta-campañas>`), a `0000000000`. Una vez anunciando `192.168.105.11` y otra `38.123.192.150`. Script fuera del repo, no imprime la contraseña.
- Resultado: las dos dan `401 → (con autenticación) → 500 Service Unavailable`, sin Reason. **La IP anunciada no es la causa.** No se cambió el instalador: no arreglaría esto y movería todas las llamadas de prod, que hoy sí tienen audio.
- Queda del lado de Servnet:
  - `<cuenta-campañas>` (sip-proxy-02): 500 después de autenticar.
  - La cuenta de la troncal «Prueba» (sip.serv.net.mx): REGISTER 401 y la llamada 503 cause 41. El 13-nov la misma cuenta registraba y llamaba desde dev.

## 2026-12-05 15:25 — La llamada de Campañas a Diana se contestó

- Irving registró en dev la troncal «Prueba» de VoIP (la liberó en prod). En la Config. VoIP de Campañas de dev se puso esa misma cuenta (`sip.serv.net.mx`, usuario = el DID); la anterior (`<cuenta-campañas>`) quedó respaldada fuera del repo.
- Prueba al número inexistente: Servnet ya no da 503, contesta `484 Address Incomplete` (cause 28): ya enruta.
- Llamada 6712 del Sandbox a Diana: contestada a los 13 s, 22 s hablados, `WaitExten` (esperando la tecla), con grabación y sin avisos de Asterisk.
- Conclusión: con esta cuenta Servnet solo deja llamar si está **registrada** desde la IP que llama. La línea de Campañas (endpoint `servnet`) no registra (`VoiceGateway`, a propósito). Sale porque la troncal de VoIP con la misma cuenta está registrada en el mismo servidor. `<cuenta-campañas>` en `sip-proxy-02` da 500 con cualquier IP.
- Para prod: la línea de Campañas tiene que usar la cuenta de una troncal de VoIP registrada en prod. Pendiente de Irving: qué troncal y cuenta usa prod. El arreglo del canal PJSIP (d9357c746) todavía no está publicado.
- 5-dic: Irving confirma que Diana oyó bien el mensaje de la campaña («si ya todo ok»). La prueba de punta a punta en dev queda cerrada.

## 2026-12-08 14:50 — La migración ya no se cae si falta la llave del cliente

- Encontrado al revisar la V1.122 antes de publicarla. Para dejar vacío `client_id`, la migración quitaba la llave `cobranza_llamadas_client_id_foreign` sin revisar que existiera.
- En dev y en pruebas la llave existe, pero de prod no se puede ver. Si allá faltara, el `migrate` real se caería a medias, y en prod solo se entra con versiones.
- Arreglo: `up()` y `down()` revisan la llave en `information_schema` y solo la quitan y la vuelven a poner si estaba. Donde no estaba, no se agrega.
- Prueba `tests/Feature/CobranzaBlaster/MigracionCampanasSinLlaveTest.php` (contra `megaisp_test`): corre de ida y de vuelta con la llave y sin ella, y deja la base como estaba. 19 comprobaciones. Con la migración de antes falla con «Can't DROP 'cobranza_llamadas_client_id_foreign'».
- En dev la migración ya estaba aplicada: no cambia nada ahí.
