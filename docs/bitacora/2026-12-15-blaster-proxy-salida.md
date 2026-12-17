## 2026-12-15 — Blaster: proxy de salida de la línea (Servnet sip-proxy-02)

**Qué pasó.** En dev, con una cuenta de Servnet:
- en `sip.serv.net.mx` la llamada real a Diana contestó (09:43, 67 s);
- con `sip-proxy-02.serv.net.mx` como servidor (pedido del usuario), la llamada falló (11:21): la plataforma
  de Servnet pidió la contraseña y después el propio proxy (Kamailio) contestó «500 Service Unavailable».
  Era el mismo 500 que recibió la llamada a Diana del 14-dic con la cuenta de antes.

Servnet explicó por correo (pegado por el usuario en sesión):
- `sip-proxy-02` es solo un **proxy de salida**: no registra ni autentica, solo cambia el
  número que se muestra en cada llamada;
- la autenticación la sigue haciendo `sip.serv.net.mx`, con el usuario y la contraseña de la troncal;
- el firewall del proxy solo admite las IPs que Servnet tiene dadas de alta (la que dev usa hacia afuera
  está entre ellas); nuevas IPs se agregan a mano;
- UDP 5060; las llamadas que entran no pasan por el proxy.

Con el proxy como servidor, la llamada iba dirigida al proxy (`sip:número@sip-proxy-02…`) y no tenía a
dónde seguir. Además, la opción «Por IP, sin contraseña» no aplica a este servicio: la contraseña sigue
siendo obligatoria. Eso explica el «no auth ids available» de prod del 14-dic: la línea iba sin contraseña.

**Qué se hizo** (rama `fix/blaster-proxy-salida`, pedido del usuario en sesión):

1. `voip_configuracion.sip_outbound_proxy` (migración aditiva): «servidor» o «servidor:puerto».
   `TextoAsterisk::hostYPuerto()` lo valida (nombre o IPv4, puerto 1–65535, sin «sip:», «;» ni espacios).
2. `VoiceGateway::configureTrunk` lo escribe en `ps_endpoints.outbound_proxy` como
   `sip:<proxy>:<puerto>^3Blr`: en las tablas realtime el «;» separa valores y Asterisk lee `^3B` como «;».
   Se probó escribirlo con «;» y Asterisk mostró solo «lr». Sin proxy queda null (lo quita).
3. Config. VoIP: campo «Proxy de salida · opcional». Guardar revisa la forma y el DNS.
4. «Probar conexión»: paso «El proxy de salida contesta» (OPTIONS al proxy); Asterisk tiene que tener
   el mismo proxy que la pantalla; el intento de llamada sale por el proxy, dirigido al servidor. La
   contraseña la valida el servidor de la cuenta. Por IP con proxy, si pide contraseña, el aviso dice que
   la pide el servidor de la cuenta y que se elija «Con usuario y contraseña».

**Prueba en dev antes del código:** la línea quedó en `sip.serv.net.mx` con la cuenta y el proxy puesto a
mano en Asterisk. Un intento al número de ceros salió como dice Servnet: `INVITE sip:<ceros>@sip.serv.net.mx`
mandado a la IP del proxy con `Route: <sip:sip-proxy-02.serv.net.mx:5060;lr>`, contraseña pedida por la
plataforma y contestada.

**Pruebas:** `PruebaLineaCampanasTest` 48, `LineaCampanasEncenderTest` 35, `LineaPorIpTest` 10,
`TroncalSinDnsTest` 2 e `InyeccionAsteriskTest` 14, en verde. La columna nueva se aplicó a `megaisp_test`
solo con su migración y con un candado (se detiene si la base no es la de pruebas). Mutaciones: 22, todas
atrapadas.

**Rebase:** la rama nació sobre un `main` que tenía la mezcla de #3058, y el circuito la sacó con un reset.
Se movieron solo los commits de esta rama encima del `main` actual, para no regresar #3058.

**En prod, después de aplicar la versión** (lo hace alguien con acceso a prod desde la pantalla, sin terminal):
Config. VoIP de Blaster →
- servidor `sip.serv.net.mx`;
- «Con usuario y contraseña», con la cuenta de la troncal;
- «Proxy de salida» `sip-proxy-02.serv.net.mx`;

y luego «Guardar y aplicar» y «Probar conexión».

## 2026-12-15 12:55 — Llamadas reales por el proxy: 500 del proxy después de la contraseña

Con la línea de dev armada desde la pantalla (servidor `sip.serv.net.mx`, la cuenta con contraseña, proxy
`sip-proxy-02.serv.net.mx`), las llamadas del Sandbox a Diana fallaron (12:47, dos teléfonos; 12:51):

- `INVITE sip:número@sip.serv.net.mx` mandado a la IP del proxy con `Route: <sip:sip-proxy-02.serv.net.mx:5060;lr>`;
- Servnet nos ve desde la IP que tiene autorizada (`received`, puerto 5060);
- la plataforma pide la contraseña (401, realm `sippysoft.com`) y la acepta;
- luego el propio proxy contesta «500 Service Unavailable» (`Server: kamailio 5.8.6`, con su propia
  etiqueta To; sin Reason ni Warning).

Se quitó el número fijo de «Número» (el servicio de identificador no lleva uno; con él iba en
`P-Asserted-Identity`) y falló igual (12:51). La misma cuenta, directo a `sip.serv.net.mx` sin proxy, sí
completó la llamada (09:43). Lo nuestro va como lo describió Servnet; el rechazo es del proxy. Falta que
Servnet diga si la cuenta está habilitada en el proxy o qué espera.

## 2026-12-16 10:30 — Sin la cuenta en el From también da 500

La línea pone la cuenta como remitente (`from_user`) cuando «From User» está vacío (decisión del 14-dic para
la línea por IP). Por el proxy, que es el que reescribe el remitente, se probó sin ella (`from_user` vacío a
mano en Asterisk): el From salió como `"Caller ID Meganet" <sip:asterisk@sip.serv.net.mx>`.

- 10:20 y 10:25: no cuentan. El 15-dic a las 16:47 se había guardado otra cuenta y el servidor
  `sip-proxy-02`; la plataforma rechaza la contraseña guardada de esa cuenta (validación por REGISTER: 401
  dos veces).
- 10:28, con la cuenta que la plataforma sí acepta (REGISTER 200), dirigida a `sip.serv.net.mx`, por el
  proxy (`Route`), sin la cuenta en el From: 401 de `Servnet_Softswitch` → INVITE autenticado → «500 Service
  Unavailable» del kamailio del proxy, igual que con la cuenta en el From.

El remitente no es la causa. Con todo lo que dijo Servnet aplicado, el rechazo sigue siendo de su proxy.

