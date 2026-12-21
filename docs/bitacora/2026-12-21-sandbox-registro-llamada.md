# 2026-12-21 · Sandbox de Campañas: por qué falló una llamada, sin salir de ahí

## Qué pasó
En producción las llamadas del Sandbox fallan sin sonar y la pantalla solo decía «Falló». Para saber por qué había
que ir a Logs de terceros a buscar entre miles de líneas de ataques, y ahí no está: cuando el proveedor rechaza una
llamada, Asterisk no lo escribe en `messages.log`. La respuesta solo se veía en VoIP → Troncales → «Diagnóstico»,
que es de otro módulo y hay que encenderlo antes de llamar. El usuario pidió tenerlo en el Sandbox.

## Qué se hizo
- Cada prueba graba sola la conversación con el proveedor y la guarda al terminar, junto con lo que anotaron Asterisk
  y el sistema en ese rato (tabla nueva `cobranza_llamada_registros`, 30 días).
- La lista dice el motivo y el botón «Registro» abre todo, con «Copiar todo».
- El detalle está en `docs/modulos/cobranzablaster.md`, sección 6.

## Cómo se comprobó
Con un Asterisk 22.11 aparte y un proveedor SIP falso en la misma máquina (nada salió a la calle), el camino completo:
Sandbox → orden de marcar → eventos → registro.

| El proveedor | Qué dice el Sandbox |
|---|---|
| pide contraseña y contesta 500 | contestó «500 Service Unavailable»: es un error de su servidor |
| 403 | no permite la llamada: cuenta, IP o identificador |
| vuelve a pedir la contraseña | rechazó el usuario y la contraseña |
| 486 | el teléfono está ocupado |
| no contesta nada | no contestó: red, router o IP no reconocida |
| la línea no existe en Asterisk | no llegó a salir, con la línea del log que lo dice |
| su nombre no resuelve | la central no encontró el servidor: revisar servidor y proxy |

Lo que esa prueba corrigió, y las simuladas no veían: el código 480 al colgar lo pone Asterisk cuando se cansa de
esperar (no es del proveedor), y con solo el número del código no se le puede poner nombre: el proveedor puede decir
«500 Service Unavailable» y no «500 Server Internal Error».

Una revisión independiente encontró además, ya corregido y con prueba:
- Si la central no confirmaba la grabación, o no se podía leer, el motivo decía «no llegó a salir». No saber no es lo
  mismo que «no salió»: ahora lo dice así.
- La grabación podía quedarse encendida si la central no contestaba al apagarla. Queda anotado y el cron lo reintenta.
- Dos pruebas a la vez se podían apagar la grabación, y dos al mismo teléfono cambiarse la conversación.
- El 502 y el 503 también los pone Asterisk si no encuentra el servidor: sin conversación no se culpa al proveedor.

## Qué falta
- `config/ensayo.php` (base de ensayo anonimizada) no vacía `cobranza_llamada_registros`: agregarla cambia la huella
  aprobada y necesita el visto bueno de Irving. `deploy/henry/purgar-base-henry.php` ya la vacía.
- En producción, una llamada del Sandbox con la versión que traiga esto: su registro dirá qué contesta el proveedor.

## Hallazgo aparte: un teléfono ocupado salía como «Falló» (rama `fix/campanas-ocupado`)
Con Asterisk 22 el aviso de fin de marcado (`OriginateResponse`) de un ocupado trae Reason 0, igual que cualquier
rechazo. Solo la causa 17 al colgar dice que estaba ocupado. Las campañas y el Sandbox lo contaban como «Falló»; los
reintentos eran los mismos. Ahora cuenta como «Ocupado», llegue primero el aviso que llegue. Las llamadas de antes no se
cambian. Comprobado con el Asterisk aparte y `tests/Feature/CobranzaBlaster/OcupadoTest.php`.

## En producción no se guardaba la conversación (rama `fix/sandbox-registro-cola-sync`)
Con la V1.145 aplicada, la primera llamada del Sandbox en producción dijo «De esta llamada no se guardó la conversación
con el proveedor». En producción la cola es `sync` (`docs/config-critica-produccion.md`): el trabajo que guardaba el
registro se despachaba antes de marcar y ahí corría en el acto, no encontraba ninguna llamada terminada, y su «vuelve en
4 s» (`release`) no hace nada con `sync`. En dev hay worker y la cola sí esperaba; las pruebas tenían la cola falsa
(`Queue::fake`), así que tampoco lo vieron.

Ahora la prueba se anota en caché antes de marcar (`RegistroLlamada::esperar`) y `guardarPendientes()` guarda lo que
ya terminó. Lo llaman la pantalla del Sandbox (pregunta cada 4 s mientras falta alguno), un cron de cada minuto
(`cobranza:sandbox-registros`, que también apaga la grabación vencida; antes eso iba en el cron de cada 5 min) y el
trabajo en cola cuando hay worker. Si dos llegan a la vez, uno guarda y el otro no espera.

Pruebas nuevas en `SandboxRegistroTest`: la cola `sync` de producción, el cron y dos a la vez; las tres fallan sin el
arreglo.

Lo que encontró la revisión independiente del arreglo, corregido con su prueba:
- Si la central no enseñaba la conversación a tiempo, se guardaba «no se pudo leer» y no se volvía a pedir. Ahora se
  vuelve a pedir hasta el plazo (4 min); la pantalla espera a lo más 2 s por comando y 4 s por consulta (12-dic).
- Con la cola `sync`, despachar el trabajo dentro de la prueba guardaba las pruebas anteriores antes de marcar, y un
  error de una de ellas detenía la nueva. Con `sync` ya no se despacha: guardan la pantalla y el cron.
- Una prueba vieja a la que se le vencía la grabación (5 min) podía perder su conversación si otra la vaciaba antes.
  Ahora se graba 9 min (`SEGUNDOS_GRABANDO`) y se guarda de la más vieja a la más nueva.
- Un registro bueno se podía pisar con uno vacío si dos guardaban a la vez: el primero que se guarda se queda.
- Una prueba con error ya no detiene a las demás. En dev, si el trabajo falla, apaga la grabación vencida.

Queda sin arreglar, ya estaba antes y es raro: en una prueba con dos llamadas al mismo número, si la primera no llega a
mandar nada al proveedor, se queda con la conversación de la segunda (el lugar se cuenta por llamadas marcadas).

