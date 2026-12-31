# VoIP › Troncales: «al cambiar la troncal tarda demasiado en actualizarse»

## 2026-12-29 10:56 — El registro con el proveedor se hace un segundo después de guardar

**Reporte:** en VoIP, al hacer algún cambio sobre la troncal, tarda demasiado en actualizarse.

**Qué pasaba.** Guardar una troncal regenera el plan de marcado, escribe sus datos en las tablas de
Asterisk y recarga el módulo de registraciones. Todo eso tarda milisegundos (medido en dev: la
recarga 0.00 s, preguntar el estado 0.002 s). Lo lento venía después: **recargar no hace que Asterisk
se vuelva a registrar con el proveedor** si el bloque de la troncal quedó escrito igual, y la
contraseña no va en ese bloque (vive en `ps_auths`). Además, cuando sí hay bloque nuevo, Asterisk
espera al azar de 1 a 10 s antes de registrarse.

Medido en un Asterisk 22.11 aislado (la versión de dev) contra un proveedor de prueba en la misma
máquina que acepta, rechaza, calla o contesta tarde según se le indique.

| Caso | Antes | Ahora |
|---|---|---|
| Troncal nueva, prendida, o con servidor o usuario nuevos | De 1 a 10 s al azar (en 5 pruebas: 4, 7, 1, 2 y 1 s; antes una de 9 s) | 1 s (6 de 6) |
| Contraseña mala que se corrige y se guarda | Nada hasta el siguiente reintento: 57 s | 1 s |
| Contraseña nueva en una troncal ya registrada | No se usa hasta la siguiente renovación (hasta 1 hora); si era mala, se sabía una hora después | Se prueba en 1 s; si es mala, «Rechazada» al momento |
| El proveedor contestó 403, o se agotaron los reintentos | Asterisk se rinde: guardar o «Aplicar en Asterisk» no reintentaban nunca (0 envíos) | 1 s al guardar o al pulsar «Aplicar en Asterisk» |
| Solo códecs o transporte, troncal registrada | No tocaba el registro | Igual: no lo toca |

Y en la pantalla, mientras Asterisk hacía el intento nuevo, la fila seguía mostrando el rechazo
anterior («No registra… lo vuelve a intentar cada minuto»), como si el cambio no hubiera servido; y
como «rechazada» no cuenta como «en camino», la siguiente revisión era a los 30 s.

**Arreglo.**
1. `bloqueRegistracion()` escribe `max_random_initial_delay=1`: un bloque nuevo o cambiado se
   registra un segundo después de la recarga. La espera al azar de Asterisk es para no mandar
   cientos de registros a la vez al arrancar; con un puñado de troncales no hace falta.
2. `AsteriskProvisioningService::registrarYa()`: `TroncalController::aplicar()` lo llama cuando el
   bloque quedó igual (`provisionar()` lo avisa con `registracion_igual`). Mira cómo tiene Asterisk
   la troncal y hace lo que toca:
   - registrada: nada, salvo que se guardó otra contraseña; entonces `PJSIPRegister` (da de baja el
     registro y lo pide de nuevo un segundo después);
   - rechazada con su reintento a 10 s o más, o sin ningún intento desde hace 70 s o más (se
     rindió, o se quedó atorada): **vuelve a cargar su bloque** (lo quita, recarga, lo pone y
     recarga). Asterisk tira el estado viejo sin mandarle nada al proveedor y el nuevo registra un
     segundo después;
   - con un intento que le tocaba hace menos de 70 s (se acaba de rendir, o su envío sigue en
     camino: no se distinguen): `PJSIPRegister`, nunca recargar el bloque;
   - recién cargada, o con su reintento a punto de salir: nada;
   - la central no contesta cómo está: no se toca a ciegas; queda anotada 15 minutos y lo hace la
     red de seguridad.
   Antes de quitar el bloque y antes de volver a ponerlo se relee la troncal de la base.
   Tope de 2 s por consulta a la central; nunca tumba el guardado. Escribir otra vez la misma
   contraseña cuenta como «aplicar», no como contraseña nueva.
3. Red de seguridad, `reanimarRegistros()`: a toda troncal encendida que lleve 70 s «Unregistered» y
   sin intento programado le vuelve a cargar el bloque (una vez cada 10 minutos por troncal), y hace
   lo que se quedó a deber al guardar. La corre `voip:aplicar-pendientes` cada minuto y la consulta
   de estado de la pantalla (una vez cada 30 s como mucho). Si la central no contesta, no hace nada.
4. `EstadoTroncales`: un rechazo anterior a la última vez que se aplicó la troncal no cuenta
   mientras Asterisk intenta de nuevo: la fila dice «Registrando…». Lee además el «ago» de la
   consola (`vencio_hace`).
5. Pantalla: después de un cambio en Asterisk pregunta el estado a los 1.5, 3, 5, 8 y 12 s y luego
   sigue con su cadencia. Las revisiones prontas caducan a los 30 s, no se gastan si hay otra
   consulta en camino y la pantalla deja de consultar al salir de ella.
6. De paso, en el controlador: relee la troncal antes de decidir (un alta sin el campo «activo» la
   creaba encendida y la mandaba a quitar de Asterisk) y, si otra persona la eliminó mientras
   tanto, no la vuelve a dar de alta ni truena: la pantalla recibe un 404 con el aviso (guardar,
   «Aplicar» y prender/apagar).

**Lo que corrigieron las revisiones independientes (tres, más una del último cambio).** La primera versión pedía el registro
(`PJSIPRegister`) en cada guardado. Cada revisión leyó el fuente de Asterisk 22.11 y lo que encontró
se reprodujo en el laboratorio antes de corregirlo.
- `PJSIPRegister` no registra «al instante»: da de baja y vuelve a registrar tras la espera inicial.
  Pedirlo además de un bloque nuevo era más lento (7, 2, 10, 8 y 10 s contra 4, 7, 1, 2 y 1 s) y
  dejaba unos segundos sin registro a una troncal sana por guardar los códecs. Ahora solo se usa en
  una troncal registrada a la que se le cambió la contraseña.
- Si el proveedor contesta la baja más tarde que esa espera, Asterisk descarta el registro nuevo y
  no lo reprograma. Reproducido: con la baja contestada 12 s tarde, 75 s después la troncal seguía
  «Unregistered (exp. 75s ago)» con 0 envíos.
- Con la espera fija en 1 s, **pedirlo otra vez no lo arregla** si el proveedor sigue lento.
  Reproducido con la baja contestada 3 s tarde: dos `PJSIPRegister` seguidos, 0 registros. Volver a
  cargar el bloque sí: registrada en 1.0 s y sin mandar ninguna baja (una troncal sin registro se
  destruye sin avisarle al proveedor). Por eso la red de seguridad y «Aplicar» recargan el bloque.
- La red no debe volverse un ciclo: un intento por dos direcciones de un proveedor dura hasta 64 s
  sin que haya nada atorado. De ahí los 70 s y los 10 minutos entre reanimaciones de una troncal.
- Sin saber cómo está la troncal (la central no contestó a tiempo) se pedía el registro igual, justo
  lo que podía tirar un registro sano con la central lenta. Ahora no se toca y queda anotada.
- Las revisiones prontas de la pantalla (1.5, 4 y 8 s) no cubrían los 10 s.
- Tercera revisión: recargar el bloque de una troncal **con un registro todavía en camino** podía
  dejarla «Registered» en Asterisk y sin contacto en el proveedor. Reproducido con un proveedor que
  tarda 3 s en cada respuesta: el estado viejo recibió su aceptación a los 4 s, el nuevo registró a
  los 5.6 s y a los 10 s llegó la baja del viejo; Asterisk decía «Registered (exp. 3581s)» y el
  proveedor ya no tenía el contacto. Con `PJSIPRegister` en la misma situación: registrada y con
  contacto. Por eso, con un intento de hace menos de 70 s se pide y no se recarga.
- También de la tercera: la contraseña nueva que se quedó a deber se perdía si antes de que la red
  la retomara alguien pulsaba «Aplicar»; la red podía reponer el bloque de una troncal apagada,
  eliminada o editada un instante antes (ahora relee la base); una troncal recién creada que
  Asterisk aún no programa aparece como «hace 1,700 millones de segundos» y se habría recargado; y
  un `PJSIPRegister` sin respuesta a tiempo se repetía después aunque ya hubiera salido.
- Al corregir lo anterior salió una más: las troncales que ya existen tienen el bloque escrito por
  la versión anterior. Para esas basta escribir el de hoy (Asterisk ve un bloque distinto y la
  registra él solo), con una recarga en vez de dos.
- Revisión del último cambio (sin hallazgos graves): si un cambio de contraseña deja a la troncal
  sin intento (proveedor lento) y la red la había reanimado hace menos de 10 minutos, esperaba esos
  10 minutos; ahora no. Si la base falla justo entre quitar el bloque y reponerlo, el bloque vuelve
  con lo que se tenía. Y el margen para no recargar un reintento que está por salir subió de 5 a
  10 s, para que la recarga no coincida con el envío.

**Cómo se probó.**
- El código real de la rama contra el Asterisk aislado (lo único de laboratorio: el puerto del
  proveedor de prueba). Troncal nueva → registrada en 1.0 s. Registrada + solo códecs → 0 bajas y
  0 altas en el proveedor. Registrada + contraseña nueva buena → registrada de nuevo en 1.0 s.
  Contraseña nueva que el proveedor rechaza con 403 (Asterisk se rinde) y se corrige enseguida →
  registrada en 1.0 s. Contraseña nueva mala (401, con reintento al minuto) → «Rejected» al momento;
  corregida → 1.0 s, 0 bajas. Proveedor que contesta la baja 3 s tarde + contraseña nueva → queda
  sin registro (lo esperado); pasados 70 s, lo que hace la red de seguridad → registrada en 1.0 s,
  0 bajas. Proveedor que tarda 3 s en cada respuesta + guardar otra vez con el primer registro en
  camino → Asterisk «Registered» y el proveedor con el contacto. La llamada de la app tarda
  0.002–0.019 s.
- `tests/Feature/VoIP/TroncalRegistrarYaTest.php` (47 pruebas): qué se le manda a Asterisk en cada
  estado (incluidos los bordes de 10 s y de 69/70 s), que entre quitar y poner el bloque Asterisk lo
  ve sin él y que el bloque vuelve siempre al archivo aunque algo truene a medias, central que no
  contesta, está ocupada o falla, lo que queda anotado y cuándo se borra, bloque de una versión
  anterior o perdido, archivo que no se puede escribir, y cuándo el bloque cuenta como igual
  (archivo real en una carpeta temporal).
- `tests/Feature/VoIP/TroncalRegistraAlGuardarTest.php` (25 pruebas): cada camino de la pantalla
  (crear, contraseña nueva o repetida, servidor/usuario, códecs, nombre, prender/apagar, «Aplicar»,
  troncal eliminada a medio guardado), la red de seguridad con troncales en la base (umbral de
  70 s, 10 minutos entre reanimaciones, lo que se quedó a deber, central caída, troncal apagada,
  eliminada o editada mientras la red miraba) y un recorrido de punta a punta con el servicio de
  verdad: pantalla → controlador → tablas de Asterisk y archivo.
- `tests/Unit/VoIP/EstadoTroncalesTest.php` (12 pruebas, 2 nuevas o ampliadas): el «ago» y el
  rechazo anterior al cambio.
- `tests/Unit/VoIP/TroncalesRevisionProntaVueTest.php` (11 pruebas): las esperas que programa la pantalla, en
  Node con los métodos reales del componente.
- Mutaciones: quitar o torcer cada parte del arreglo hace fallar alguna prueba.

**A saber.**
- Al guardar otra contraseña en una troncal **registrada**, Asterisk da de baja el registro y lo
  pide de nuevo un segundo después. Las llamadas en curso no se cortan; una llamada de la calle que
  llegue en ese segundo puede no entrar. Si el proveedor tarda más de un segundo en contestar esa
  baja, la troncal se queda sin registro hasta que la red de seguridad le recarga el bloque (entre
  70 s y 2 minutos). Lo mismo si se corrige la contraseña en el primer minuto después de un 403 con
  un proveedor así de lento; y cada «Aplicar» pulsado en ese rato reinicia la cuenta de los 70 s. No se evita con los medios de Asterisk: la alternativa (recargar el bloque de
  una troncal registrada) manda la baja y el alta por caminos distintos y, si llegan al revés,
  Asterisk diría «Registrada» sin estarlo.
- Las troncales ya cargadas reciben el bloque nuevo (y se registran de nuevo, una vez) la próxima
  vez que se guardan o se aplican; mientras tanto siguen con la espera de 1 a 10 s.
- `max_random_initial_delay` existe desde Asterisk 16.27/18.13/20.0; el instalador pone la 22.
- El archivo de registraciones se lee y se vuelve a escribir entero en cada cambio, sin candado
  entre la lectura y la escritura (ya era así). Dos guardados de troncales distintas en el mismo
  milisegundo podrían pisarse; con el uso real de la pantalla no se ha visto.
- No se pudo probar por la pantalla de dev contra un proveedor que conteste: el registro de una
  troncal siempre va al puerto 5060 del servidor configurado (el campo «puerto» no entra en la
  registración) y en dev ese puerto es del propio Asterisk. En dev se probó el recorrido de la
  pantalla con una troncal hacia una dirección que no contesta.

**Hallazgo aparte (sin construir: es una decisión).** Cuando el proveedor deja de contestar,
Asterisk reintenta 10 veces y se rinde para siempre («Maximum retries reached»): al volver el
proveedor no envía nada (0 envíos en 40 s en la prueba). Con el bloque actual son unos 15 minutos de
caída; después hay que pulsar «Aplicar en Asterisk» en la troncal. Subir los reintentos del bloque
(`max_retries`) lo arregla, pero entonces una troncal con la contraseña mal escrita le insiste al
proveedor cada minuto sin fin, y hay proveedores que bloquean la dirección por eso. La otra opción es
que la red de seguridad reanime, cada 10 minutos, solo a la que se rindió porque el proveedor no
contestaba. Queda para decidir.

## 2026-12-29 13:10 — Mezclado a dev, probado por la pantalla y publicado en la V1.155

- **En dev:** main `23f1495e6` (dos integraciones de la rama) y la pantalla compilada.
- **Por la pantalla de dev, con una troncal de prueba propia hacia una dirección que no existe**
  (se creó y se eliminó por la aplicación; las tres troncales de dev siguen apagadas y sin tocar):
  - Alta: respuesta en 0.3 s. La central la cargó con la espera inicial de 1 s y dos segundos
    después el registro ya había salido.
  - Tras quedar «Rechazada» con el reintento a 58 s, guardar solo la contraseña (0.4 s) hizo que la
    central lo intentara enseguida, sin esperar ese minuto.
  - Solo el DID: no toca la central. Solo códecs: el bloque queda igual y no se recarga.
  - Otro usuario (bloque nuevo): 2 s. Prender: 0.8 s. «Aplicar en Asterisk»: 0.6 s.
  - Al apagarla con el interruptor, la pantalla consultó el estado a los 1.5, 3.2, 6.3, 9.5 y
    13.7 s y la mostró «Apagada»; la central dejó de listarla.
  - Borrar: la central dejó de listarla y no quedó nada suyo en las tablas de Asterisk. El archivo
    de registraciones no se pudo leer con el usuario de la sesión; que la central ya no la liste
    después de recargar es la comprobación que hay. Tardó 5.4 s, una sola medición con la máquina
    cargada; el borrado no cambió en este trabajo y no se investigó.
  - Lo que no se pudo ver en dev: «Registrada». No hay un proveedor que conteste al alcance de la
    pantalla de dev; eso se midió en la central aislada.
- **Mutaciones sobre el código final (`32318a04b`):** del grupo sin base de datos, 35 de 36
  detectadas. La que queda es equivalente (con datos inválidos, `provisionarRegistracion` valida
  igual y el resultado no cambia). La que se había escapado («la recién cargada se recarga») ya se
  detecta con el caso de 10 s. Del grupo con base de datos, 8 de 8 detectadas
  (terminó a las 13:19).
- **Publicado:** V1.155-29.12.2026. Ver `2026-12-29-release-v1155.md`. En producción: aplicar la
  versión y F5; no hace falta «Instalar dependencias».
- La decisión de la troncal que se rinde (arriba, «Hallazgo aparte») sigue abierta.
