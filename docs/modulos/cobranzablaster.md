# Módulo Campañas/Blaster (antes «Cobranza» / CobranzaBlaster)

> Llamadas automáticas por voz: cobranza a morosos, avisos, anuncios y corte por zona. Desde el 23-nov-2026 se llama «Campañas/Blaster» en el menú y las pantallas; por dentro sigue igual (carpeta `CobranzaBlaster`, rutas `/cobranza/*`, permisos `cobranza.*`, tablas `cobranza_*`).
>
> Robocalling por voz. `app/Modules/Addons/CobranzaBlaster/` · slug `addon-cobranza-blaster` (id 140) · addon activo.

**En simple:** es el sistema que llama por teléfono, en automático y con voz generada, a los clientes que deben dinero para recordarles que paguen.

## 0. En simple
Es el sistema que llama por teléfono, en automático y con voz generada, a los clientes que deben dinero para recordarles que paguen.

## 1. Qué es
Motor de **llamadas automáticas de cobranza** (robocall): arma campañas de morosos, origina las llamadas vía Asterisk (AMI) usando un mensaje leído por voz generada (OpenAI TTS), y registra el resultado de cada intento (contestada, ocupado, no contestó, fallida, pagada).

## 2. Para qué sirve
Le ahorra al equipo de cobranza el trabajo manual de marcar a cada cliente moroso: crea una campaña, el sistema carga automáticamente a los clientes con saldo vencido, los llama en el horario configurado y reintenta si no contestan. **No suspende el servicio:** desde el 25-nov-2026, agotar los intentos solo deja la llamada como «no contestó», «ocupado» o «fallida»; el corte por adeudo sigue siendo el de facturación. También expone la pantalla de configuración VoIP/SIP que usa el blaster para originar llamadas.

## 3. Cómo funciona
- **Modelos/tablas:**
  - `cobranza_campanas` (`CobranzaCampana`) — una campaña: estado (`borrador→activa→pausada/completada`), ventana horaria (`hora_inicio`/`hora_fin`), `max_intentos`, `minutos_entre_intentos`, `dias_vencimiento`, mensaje de audio, `color` (1–8, su color en el Dashboard).
  - `cobranza_llamadas` (`CobranzaLlamada`) — una llamada por cliente dentro de una campaña: teléfono, `intentos`, estado (`pendiente→marcando→contestada/no_contesto/ocupado/fallida/pagada/excluida`), `ami_channel`/`ami_uniqueid` (llave de correlación con Asterisk), `proximo_intento_at`.
  - `cobranza_llamada_eventos` (`CobranzaLlamadaEvento`) — bitácora cruda de cada evento AMI de una llamada (Originate/ANSWER/BUSY/NOANSWER/FAILED/DTMF/TRANSFER/HANGUP).
  - `voip_configuracion` (`VoipConfiguracion`) — fila única (id=1) con host/puerto/usuario/secreto SIP (secreto **cifrado en BD**), caller ID, estado de la troncal y la tarifa del proveedor (`tarifa_minuto`, `tarifa_cobro_segundos`, desde el 6-dic-2026).
- **Flujo principal:**
  1. Se crea una campaña (`CampanaController@store`) y se activa (`activar`) → `CobranzaCampanaService::activarCampana()` carga los clientes morosos (saldo vencido, servicio activo, con teléfono) como filas `cobranza_llamadas` y despacha `BlastCampanaJob`.
  2. Cada 5 minutos (`cobranza:blast-activas`, cron en `Kernel.php`) se relanza `BlastCampanaJob` para todas las campañas `activa`. El job respeta la ventana horaria de la campaña, toma tantas llamadas pendientes como canales libres haya (los de la campaña o 10 por omisión, contando las en curso de todas las campañas), genera el audio del mensaje con `CobranzaTtsService` (OpenAI TTS → WAV 8kHz vía `ffmpeg`) y origina la llamada con `AmiConnectionService::originate()` sobre el canal PJSIP compartido `servnet`.
  3. El daemon `cobranza:ami-listener` (`AmiEventListenerCommand`, corre como el servicio systemd `megaisp-campanas-ami` que deja «Instalar dependencias» de VoIP en su paso 55, NO por cron) mantiene un socket abierto al AMI, filtra los eventos de sus propias llamadas (uniqueid `cob-*`) y despacha `ProcessCallResultJob`, que actualiza el estado de la llamada, registra el evento y decide si se reintenta. Ya no manda suspender el servicio (se quitó el 25-nov-2026, pedido de Irving).
  4. `VoipConfiguracionController` administra la troncal SIP: guarda la config y la provisiona en Asterisk **vía PJSIP Realtime** a través del servicio compartido `App\Modules\Core\Voice\VoiceGateway` (no escribe `sip.conf` directamente — eso quedó como método legado sin uso).
     - **Cómo se conecta la línea (desde el 14-dic-2026):** la línea de Blaster es aparte de las troncales de VoIP. En Config. VoIP se elige «Por IP, sin contraseña» (`voip_configuracion.por_ip`): sale por la IP privada de la central (`transport-udp`) y el NAT la lleva a la IP que reconoce el proveedor. Así la línea queda en Asterisk sin cuenta (sin `outbound_auth`), no se registra, el usuario es opcional y la contraseña que hubiera guardada se borra. «Probar conexión» revisa el servidor, que el proveedor conteste y que Asterisk tenga la línea por IP, y dice «Lista para llamar por IP»; que el proveedor acepte la IP solo se confirma llamando, con una llamada de prueba en el Sandbox. La otra opción, «Con usuario y contraseña», queda como estaba (la prueba pide que Asterisk tenga la cuenta registrada); para volver a ella hay que escribir la contraseña. La pantalla y la prueba ya no dicen «Servnet»: dicen «el proveedor».
- **Colas:** `BlastCampanaJob` y `ProcessCallResultJob` corren en la cola `cobranza`.
- **Nota de arquitectura (para quien retome el roadmap):** el módulo mantiene su **propio cliente AMI** (`AmiConnectionService`) para originar/leer llamadas, separado del `Core\Voice\AmiClient` que usa `VoiceGateway` solo para aprovisionar la troncal — es una duplicación menor, no un bug.

## 4. Qué EXPONE / qué CONSUME
**Expone**
- **Rutas web** bajo `/cobranza/*` (middleware `web`+`auth`; la autorización real es `auth()->user()->can(...)` dentro de cada controller, no `check_route_permission`): `/cobranza/campanas` (listar/crear), `/cobranza/campanas/{id}/activar|pausar`, `/cobranza/campanas/{id}/llamadas`, `/cobranza/voip` (config SIP) y `/cobranza/voip/test`.
- **3 permisos**: `cobranza.view`, `cobranza.manage`, `cobranza.configure`.
- **Menú** en el sidebar (Campañas / Config. VoIP), gateado por `cobranza.view`.
- No dispara eventos de Laravel ni tiene endpoints públicos/webhooks (el webhook antiguo `/webhooks/cobranza/ami-event` se **eliminó** por ser código muerto — el camino real siempre fue el daemon `cobranza:ami-listener`).

**Consume**
- **Asterisk AMI** (`env('AMI_HOST'/'AMI_PORT'/'AMI_USERNAME'/'AMI_SECRET'/'AMI_CONTEXT')`) — origina llamadas y lee eventos en tiempo real vía TCP directo.
- **OpenAI TTS** (`https://api.openai.com/v1/audio/speech`) — a través del Integration Hub compartido (`api_integrations` / trait `UsesApiIntegration`), no con key propia del módulo.
- **`App\Modules\Core\Voice\VoiceGateway`** — servicio compartido para aprovisionar/recargar la troncal PJSIP y consultar su estado (ARI, con AMI como respaldo).
- **Módulo Clientes** — lee `clients`/`client_main_information`/`invoices` para armar la lista de morosos. (Hasta el 25-nov-2026 también suspendía el servicio con `SuspendService` al agotar los intentos; ya no.)
- **`ffmpeg`** (binario del sistema) — convierte el audio MP3 generado por TTS a WAV 8kHz mono que entiende Asterisk.

## 5. Dashboard de campañas (`/cobranza/dashboard`, desde el 4-dic-2026)
Menú Campañas/Blaster → **Dashboard** (o el botón «Dashboard» de la página de Campañas). Pide `cobranza.view`; escuchar grabaciones pide además `voip.grabaciones.escuchar`. Ya no lista todas las llamadas de la central (eso está en VoIP → Dashboard): son las **estadísticas de las campañas**.
- **Rango de fechas:** Hoy, 7 días (por omisión), 30 días, Este mes, Mes pasado, o desde/hasta a mano (hasta un año).
- **Campañas:** arriba, una por chip con su color y cuántas llamadas hizo en el rango; se eligen una o varias, o «Todas». «+ Otra campaña…» agrega una que no marcó en el rango.
- **Cifras del rango:** llamadas realizadas (a cuántos clientes), contestadas (y % de las que terminaron), no contestaron (ocupado, fallaron), clientes que contestaron, cuánto escucharon en promedio (si se puede leer la central) y el saldo consumido.
- **Gráficas:** por día, apilada por campaña con su color (realizadas o contestadas; clic en un día filtra la lista), y «¿A qué hora contestan?» (% de contestadas por hora).
- **Por campaña:** una fila por campaña con realizadas, contestadas, no contestaron, clientes que contestaron, marcaron 1, cuánto escucharon, saldo consumido y el avance de hoy (por marcar, ya pagaron).
- **Llamadas:** cada vez que se marcó (un intento), con fecha, campaña, cliente, teléfono, número de intento, tiempo hablado, saldo consumido y resultado; filtros Contestaron / No contestaron / Ocupado / Fallaron, «Marcaron 1», «Solo con grabación», búsqueda por cliente o teléfono, y reproductor.
- **Color de cada campaña:** `cobranza_campanas.color` (1–8). Una campaña nueva toma el color que menos usan las otras; se cambia en «Color en el Dashboard» al crearla o editarla. La lista de Campañas lo muestra junto al nombre.
- **De dónde salen los números:** la bitácora `cobranza_llamada_eventos` (cada «Originate» es un intento; su resultado es ANSWER/BUSY/NOANSWER/FAILED; DTMF = marcó 1). Duración y grabación, del CDR de la central. Cálculo en `Services/EstadisticasCampanas.php`, probado en `tests/Unit/VoIP/EstadisticasCampanasTest.php`.
- **Saldo consumido (desde el 6-dic-2026):** cuánto le cobra el proveedor a cada llamada. Es el tiempo hablado (desde que contestan) redondeado a su paso de cobro, por la tarifa por minuto. Las que no se contestaron cuestan $0. Sale en las cifras (total y promedio por contestada), en cada campaña, en cada llamada y en cada cliente.
  - La tarifa se pone en Campañas/Blaster → **Config. VoIP** → «Costo de las llamadas»: pesos por minuto y cómo cobra (por minuto completo, cada 30 s, cada 6 s o por segundo). Se guarda sola, sin volver a aplicar la troncal, y pide `cobranza.configure`. Vive en `voip_configuracion.tarifa_minuto` / `tarifa_cobro_segundos`.
  - Sin tarifa, el costo sale «—» y la cifra dice «sin tarifa». Es un cálculo con la tarifa de hoy: lo que cobra el proveedor está en su estado de cuenta.
- **Clientes (desde el 6-dic-2026):** un renglón por cliente y campaña, con filtros **Contestaron / No contestaron / Todos** y búsqueda. Trae cómo terminó (si contestó alguna vez, «Contestó»; si no, cómo terminó la última), cuántas llamadas se le hicieron, la última, el tiempo hablado, el saldo consumido y, en campañas de deudores, lo que debía. Clic en el número de llamadas muestra sus llamadas abajo.
- **Página de cada campaña (desde el 6-dic-2026):** en la lista de Campañas, la acción **Ver** (ojo) abre en otra pestaña `/cobranza/campanas/{id}/ver`. Es el mismo tablero fijo en esa campaña, por omisión «Toda la campaña» (desde que se creó). Los clientes van arriba, después de las cifras. Pide `cobranza.view`.
- Pruebas del costo y de los clientes: `tests/Unit/VoIP/CostoYClientesCampanasTest.php`.

## 6. Tipos de campaña, periodo, eliminar y Sandbox (desde el 4-dic-2026)
- **Temporal o fija** (`cobranza_campanas.clase`):
  - **Temporal:** a quién se le llama sale de **condiciones** (estado del cliente, zona, caja, «solo los que deben»). Cada día que llama arma la lista de ese día con quien las cumpla, aunque ya se le haya llamado antes. Lo de días anteriores que quedó pendiente se cierra con su último resultado o como «No se alcanzó» (`sin_marcar`).
  - **Fija:** clientes **elegidos uno por uno**, sin importar su estado (también cancelados). La lista vive en `cobranza_campana_clientes`. En el alta se buscan por nombre, número de cliente o teléfono, o se pega una columna de números de cliente.
  - Con más de un día, la fija elige **«Una vez»** (a cada cliente una vez en todo el periodo, `repetir=una_vez`) o **«Cada día»** (toda la lista cada día, `cada_dia`).
- **Periodo** (`periodo`):
  - **Un día:** solo ese día.
  - **Rango:** del día al día. El «hasta» es obligatorio; sin «desde», empieza al activarla.
  - **Diario:** todos los días, sin fin, hasta pausarla.
  - Las que cargan cada día (temporales y fijas «cada día») cargan su lista al abrir el horario de cada día (`BlastCampanaJob` → `CobranzaCampanaService::cargarJornada`, `ultima_carga`). En la lista de campañas, el avance de las activas es el **de hoy**.
- **Campañas de antes de este cambio:** las que ya se habían activado quedaron «fija / una vez» con su lista de siempre (hacen lo mismo que antes); sin fecha fin quedaron «diario». Los borradores quedaron temporales: uno sin fecha fin pide elegirla antes de activarse.
- **Eliminar:** toda campaña que **no está activa** (en pausa, borrador o terminada). Es un borrado lógico (`deleted_at`): sale de la lista y del Dashboard, sus llamadas se quedan en la base y las grabaciones en VoIP. Con una llamada en curso pide esperar.
- **Sandbox** (`/cobranza/sandbox`, menú Campañas/Blaster → Sandbox, pide `cobranza.manage`):
  - **Clientes de prueba:** nombre, teléfono, n.º de cliente y saldo inventados. **No son clientes:** viven en `cobranza_sandbox_contactos` y no se registran en Clientes. Si el teléfono también está en la ficha de un cliente real, se avisa.
  - **Probar:** se elige cualquier campaña (también borradores) y hasta 10 clientes de prueba, y se les llama ya, con el mensaje y la voz de la campaña y un solo intento (`ProbarCampanaJob`, el mismo candado que el marcador).
  - **Lo que no cuentan:** las llamadas de prueba (`cobranza_llamadas.prueba = 1`, sin `client_id`) no cuentan en la campaña, en el resumen ni en el Dashboard. En VoIP → Dashboard salen como «Sandbox · campaña».
  - **Resultados:** la lista muestra cómo le fue a cada una (contestó, no contestó, falló y por qué, si marcó 1, duración y grabación).
  - **Si no sale:** el motivo dice qué falta. Sin voz no se marca, y la lista dice por qué no se generó: falta la carpeta de audios del servidor (`/var/lib/asterisk/sounds/cobranza`), no se puede escribir en ella, ffmpeg o la IA «Voz de Campañas». Lo del servidor lo deja «Instalar dependencias» de VoIP (paso 55); en dev ese instalador no corre y la carpeta se crea a mano. Una de prueba que se queda «Marcando» más de 10 min sin noticias de la central (sin el servicio `megaisp-campanas-ami`) se cierra al ver la lista con lo que diga el CDR, aunque no haya campañas activas. Si la central no responde a la orden de marcar (14-dic), la llamada pudo salir: queda «Marcando» y se resuelve igual, en vez de darse por «Fallida»; lo mismo con la llamada de prueba del técnico (`cobranza:llamada-prueba`). «Fallida» solo cuando la orden no llegó a la central o la central dijo que no.
- Pruebas: `tests/Unit/VoIP/CampanasFijasTemporalesTest.php`.

## 7. Conmutador y a qué número se le llama (desde el 6-dic-2026)
- **Conmutador** (opcional, sección «Conmutador» al crear o editar una campaña, también ya activa):
  - Después del mensaje el cliente oye sus opciones, por ejemplo «Para hablar con un asesor, marque 1. Para escuchar nuestras promociones, marque 2». El texto se arma solo con lo que se escribe en cada opción; se oye con «Escuchar» y la voz de la campaña.
  - Cada **tecla** (0 a 9, sin repetir) hace una cosa:
    - **Pasar a un grupo de timbrado:** suenan las extensiones del grupo (VoIP → Grupos), como una llamada que entra. Ya no vuelve a las opciones: si nadie contesta, hace lo que el grupo tenga de respaldo (colgar, dejar un mensaje que queda en la grabación, o volver a timbrar hasta 3 veces más y luego regresar a las opciones); el formulario lo dice debajo de la opción. Si el grupo es una cola sin nadie libre, la tecla va directo a «nadie puede atenderle» (`QUEUE_MEMBER(cola_N,ready)`).
    - **Pasar a una extensión:** suena esa extensión 30 segundos; si no contesta (o está ocupada o desconectada), se le dice «En este momento nadie puede atenderle» y vuelve a las opciones.
    - **Escuchar las promociones:** se leen las vigentes de Configuración → Portal cliente → Promociones (hasta 5), o el texto que se escriba en la campaña. Sin promociones dice «Por ahora no tenemos promociones». Después vuelve a las opciones.
    - **Colgar:** se despide y cuelga.
  - Puede marcar mientras oye el mensaje. Si no marca, las opciones se repiten hasta tres veces y se despide. Una tecla sin opción también repite las opciones.
  - Quien contesta en el grupo o la extensión ve el número y el nombre del cliente. Al colgar la persona que atendió, termina la llamada.
  - Un grupo que ya no existe en la central (se borró o desactivó después de lanzar la campaña) se trata como «nadie contesta» de la extensión: aviso y vuelve a las opciones.
  - Un grupo o una extensión que se desactiva después deja de ofrecerse (la tecla se salta y queda en el log); al guardar la campaña se pide elegir otro.
  - Se guarda en `cobranza_campanas.conmutador` (json: `opciones` [{tecla, accion, destino, frase}] y `promociones`). Lo normaliza y valida `Services/ConmutadorCampana.php`.
  - **Cómo llega a la central:** cada llamada lleva las opciones como variables del canal (`COB_MENU`, `COB_OP_<tecla>` = `grupo:<id>` / `extension:<número>` / `promociones` / `colgar`, `COB_PROMOS`, `COB_ADIOS`, `COB_NADIE`), limpias de comas y saltos de línea (`AmiConnectionService::lineasVariables`). El contexto `[cobranza-blaster]` del plan de marcado es uno solo para todas las campañas (`DialplanGeneratorService::planConmutador`). Si al marcar el plan no lo trae (marca «plan-campanas: conmutador v3»; la v1 colgaba al agotarse la espera en vez de repetir las opciones y la v2 pasaba a colas sin nadie libre), se regenera solo; no hace falta «Instalar dependencias».
  - Las voces del menú, de las promociones y de la despedida se generan una vez y se reutilizan mientras el texto y la voz no cambien. Sin esas voces no se marca (el cliente no sabría qué tecla marcar).
  - **Tiempo hablado de una llamada transferida:** desde que el cliente contestó hasta que colgó, aunque la central la registre en varias filas (`HistorialLlamadasService::segundosContestada`).
- **A qué número se le llama** (al revisar la lista antes de llamar):
  - «Se le llama al **Teléfono** / **Teléfono 2** / **Los dos**» para toda la lista (aparece si alguien tiene los dos) y, en cada renglón, una casilla por número para cambiarlo cliente por cliente. Por omisión, el Teléfono.
  - Si al cliente le falta el número elegido, se le llama al otro. Un cliente entra a la lista con cualquiera de sus dos teléfonos de 10 dígitos.
  - **Los dos:** una llamada por número, cada una con sus reintentos. Los dos números de un cliente no suenan a la vez: el segundo sale cuando termina el primero (`BlastCampanaJob::porMarcar`).
  - En ningún caso se le marca a un cliente ni a un número que ya está en una llamada, sea de esta campaña, de otra o de una prueba: espera a que cuelgue y sale en otra pasada. Si se apaga el add-on, se desactiva la línea o se pausa la campaña a media pasada, las que faltan esperan sin gastar intento.
  - Se guarda en la audiencia de la campaña (`audiencia.numero` y `audiencia.numeros` = los clientes que van distinto). Las que cargan cada día lo vuelven a usar; quien entra después va con el de toda la lista.
  - El Excel de la lista trae los dos teléfonos y a cuál se le llama.
- Pruebas: `tests/Unit/VoIP/ConmutadorCampanasTest.php` y `tests/Unit/VoIP/TroncalCampanasTest.php`.

---
_Doc viva generada por el Circuito CC (pool de documentación del sistema). Read-only sobre el código, aditiva. Sin secretos._
