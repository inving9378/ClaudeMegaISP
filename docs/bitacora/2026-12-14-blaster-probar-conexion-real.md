## 2026-12-14 — Blaster: «Probar conexión» hace un intento de llamada real y no depende de VoIP

**Pedido de Irving:** «se supone que probar conexión es que intente autenticarse y enlazar y
comprobar que la conexión fue correcta y no hubo rechazo, no hay que checar voip porque nada de
esto depende de voip». Después: «ok solo procura que funcione».

**Qué estaba mal**
- Con usuario y contraseña, el paso 4 buscaba la cuenta registrada en una troncal de VoIP y
  mandaba a «VoIP → Troncales». La línea de Blaster es aparte: las llamadas nunca dependieron de
  eso, solo la prueba.
- Por IP, la prueba decía «Lista para llamar por IP» con solo un OPTIONS. El proveedor contesta el
  OPTIONS aunque rechace cada llamada: en prod salió «Lista» y cada llamada recibió 401.

**Qué se hizo**
1. `Sip\IntentoLlamada` (nuevo): un INVITE a `0000000000` con el remitente de la línea. Si el
   proveedor pide la cuenta (401/407) y la línea la tiene, contesta con digest MD5 (la contraseña
   no viaja). 401/407 otra vez, 402 o 403 = rechazada; otro error del número, 18x o 2xx =
   aceptada; 3xx o errores de forma = sin confirmar; nada en 8 s = sin respuesta. Se corta en
   cuanto contesta (ACK; CANCEL si suena; ACK + BYE si contestaran). Dice desde qué IP ve el
   proveedor la línea (el `received` de su Via).
2. Sale por la misma IP que Asterisk: si el transporte de la línea escucha en una sola IP, por
   esa; si escucha en todas, por la de la ruta (así le aplica la misma regla de NAT).
3. `PruebaLineaCampanas`: el paso 4 («entra») es el intento. Se quitó todo lo de troncales de
   VoIP. «Sin confirmar» aparece en neutro en la pantalla.
4. La ruta `/cobranza/voip/test` baja a 6 pruebas por minuto (cada una manda un intento).

**Probado**
- Unitarias: `IntentoLlamadaTest` (18, con un proveedor falso por UDP de verdad) y
  `PruebaLineaCampanasTest` (30); feature `LineaCampanasEncenderTest` (29). 25 de 25 mutaciones
  detectadas.
- En vivo desde dev contra el proveedor, con la línea como está (usuario y contraseña): «Lista
  para llamar» (401 → cuenta → 500 al número de ceros), en unos 170 ms. Forzando «por IP» sin
  cambiar nada guardado: «El proveedor no reconoce la IP» (401), que es lo que pasa en prod hoy.

**Pendiente**
- Publicar (pide el OK de Irving).
- Lo de por IP sigue esperando que el proveedor confirme qué IP autorizó.

## 2026-12-14 14:45 — Un 500 del proveedor ya no cuenta como «Lista para llamar»

**Qué pasó:** Irving llamó a Diana desde el Sandbox de dev (14:26) con la línea en usuario y
contraseña, y la llamada falló: «NO ANSWER» en 0 s. Asterisk no registró error de contraseña (la
de las 12:06, por IP, sí: «no auth ids»), o sea que la cuenta pasó y el proveedor rechazó la
llamada. «Probar conexión» decía «Lista para llamar», porque tomaba el «500 Service Unavailable»
que el proveedor le contesta al número de ceros como «solo falló el número».

**Arreglo:** solo cuenta como lista si empieza a sonar o si el proveedor contesta que el número no
existe (404, 410, 484, 485, 604). 5xx y 6xx = «El proveedor no deja pasar la llamada», con qué
hacer: por IP autorizada, o revisar la cuenta. 3xx y otros 4xx siguen «Sin confirmar».

**Probado:** `IntentoLlamadaTest` (19) y `PruebaLineaCampanasTest` (33); 5 de 5 mutaciones
detectadas. En vivo desde dev con la línea como la dejó Irving: «No va a poder llamar — El
proveedor no deja pasar la llamada (500)».

**Lo de fondo (no es de configuración nuestra):** con contraseña el proveedor acepta la cuenta
pero no deja llamar; por IP pide contraseña (no reconoce la IP con que ve a dev). Falta que el
proveedor confirme qué IP autorizó, o que la regla de la MikroTik saque a dev por esa IP.

## 2026-12-15 — «Probar conexión» valida la contraseña con un REGISTER que no da de alta nada

**Qué pasó.** Con la cuenta de Blaster, Servnet contestaba «503/500» al número de ceros y la prueba lo
tomaba como que el proveedor «aceptó el usuario y la contraseña» porque no la volvía a pedir. Se probó
con una cuenta que dio el usuario contra `sip.serv.net.mx`:

- intento de llamada con la contraseña buena: 401 → contraseña → 503;
- intento de llamada con una contraseña MALA: 401 → contraseña → 503 (igual);
- REGISTER con `Expires: 0`: 200 con la buena, 401 con la mala.

El intento de llamada no dice nada de la contraseña; el REGISTER sí.

**Qué se hizo** (rama `fix/blaster-probar-registro`, decisión del usuario en sesión: «sí» a cambiarlo):

1. `Sip\IntentoLlamada::validarCuenta()`: REGISTER a `sip:<servidor>` con `Expires: 0`, el Contact del
   puerto de prueba (nunca `*`) y el From/To con el From Domain de la línea. Contesta 401/407 con digest
   MD5 (`digest()` ahora recibe el método). Resultados: `aceptada` (2xx), `rechazada` (vuelve a pedirla,
   402, 403), `no_soporta` (404, 405, 5xx…, o un usuario que no cabe en una dirección SIP) y
   `sin_respuesta`. Se repite por UDP hasta la respuesta final, también después de un «Trying».
2. Paso 4 de `PruebaLineaCampanas`:
   - con usuario y contraseña, valida la cuenta con la que llama Asterisk (si la tiene completa; si no,
     la guardada). Si el proveedor no valida así, cae al intento de llamada, y ahí un 5xx queda
     «Sin confirmar» (antes decía que aceptó la cuenta);
   - por IP, sigue el intento sin contraseña: si no la pide, reconoce la IP, conteste lo que conteste
     al número de ceros. Si la pide, ya no aconseja «usa usuario y contraseña».
3. El resultado bueno se llama «Conexión correcta» (antes «Lista para llamar») y dice que la llamada se
   confirma en el Sandbox. La pantalla explica qué hace la prueba según la opción elegida.

**Pruebas:** `IntentoLlamadaTest` 29 (REGISTER con proveedor falso y por UDP real),
`PruebaLineaCampanasTest` 37 y `LineaCampanasEncenderTest` 29, en verde. 25 mutaciones, todas atrapadas
(Expires distinto de 0, `Contact: *`, digest con INVITE, insistir tras el rechazo, tomar respuestas de
otra llamada/método/CSeq, validar también por IP, no caer al intento, la clave de la base en vez de la de
Asterisk, volver a aconsejar usuario y contraseña por IP…). En vivo contra la línea de dev (cuenta nueva
en `sip.serv.net.mx`): «Conexión correcta»; con una contraseña mala, «rechazada (401)».

**¿Le quita el registro a otro equipo?** No. Se probó con la misma cuenta: un registro A hecho desde un
puerto, y luego la validación (REGISTER `Expires: 0`) desde otro puerto: A se quedó. Ojo: el registrador
de Servnet borra los registros que llegan desde la MISMA dirección (IP y puerto) sin mirar el Contact
(desde el mismo puerto, A se borró). Por eso la validación sale siempre de un puerto propio y nuevo.

**Revisión:** las fechas de los comentarios decían 14-dic; si la línea no tiene contraseña y el
proveedor no la pide, el texto ya no dice que aceptó «el usuario y la contraseña» (prueba nueva); y un
REGISTER aceptado sin pedir la contraseña no la comprueba: se cae al intento de llamada. Mutaciones
finales: 28, todas atrapadas.

**Llamada real (15-dic 09:43, dev, Sandbox a Diana):** con esa cuenta en `sip.serv.net.mx`, Servnet
pidió la contraseña, la aceptó, sonó (183 + 180), Diana contestó y la llamada duró 67 s; Servnet colgó con
BYE. «Probar conexión» había dicho «Conexión correcta». Con la cuenta y el servidor de antes
(`sip-proxy-02`) la llamada recibía 500 después de la contraseña (sin saber si era buena; esa cuenta no
se pudo validar): con la misma central, la cuenta y el servidor nuevos sí llaman.

**En dev:** la línea de Blaster quedó con esa cuenta en `sip.serv.net.mx` («Con usuario y contraseña»,
From User vacío = la cuenta), a pedido del usuario, para llamar a Diana desde el Sandbox. La cuenta no se
escribe en el repo.

