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
