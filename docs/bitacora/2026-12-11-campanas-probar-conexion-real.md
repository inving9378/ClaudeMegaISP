# Campañas/Blaster — «Probar conexión» ya prueba la línea de verdad

## 2026-12-11 — por qué decía «Registrada con Servnet» sin estarlo, y el arreglo

Irving: «por qué está pasando en Blaster que no valida la conexión real contra Asterisk».

**Lo que pasaba:**
- La línea de Campañas se guardó en dev con el servidor `sip-proxy-02.serv.net.` (le faltaba el «mx»). Ese nombre no existe en DNS y la línea quedó «Activa».
- «Probar conexión» decía «Registrada con Servnet — las campañas pueden llamar».
- **Causa:** la prueba leía el estado del endpoint `servnet` en ARI.
  - Asterisk nunca vigila esa línea: su contacto queda «NonQual», porque desde el 3-dic se carga en realtime sin recargar `res_pjsip`. Un `PJSIPQualify` a mano tampoco lo cambia.
  - Con un contacto sin vigilar, ARI da el endpoint «online» siempre.
  - La prueba no miraba el servidor, ni el usuario, ni la contraseña, ni si la cuenta estaba registrada. Daba lo mismo cualquier dato.
- **Además:** al guardar, un servidor que no resuelve solo dejaba un aviso en el log (`resolveProviderIps … devolvió vacío`), y la línea quedaba «Activa».

**El arreglo (`PruebaLineaCampanas`):** cuatro pasos, cada uno de algo real, solo consultas:
1. **El servidor existe:** DNS, o que sea una IP.
2. **Servnet contesta:** un OPTIONS SIP por UDP al servidor y puerto, desde esta central. Servnet contesta en ~2 ms con `200 Keepalive` o `200 OK`.
3. **Asterisk tiene la línea:** `pjsip show endpoint servnet` por la consola.
4. **La cuenta está registrada:**
   - Se lee `pjsip show registrations` y, de cada registro, `pjsip show auth` (usuario y contraseña tal como los tiene Asterisk).
   - El paso pasa si Asterisk tiene registrada la misma cuenta con Servnet y con la misma contraseña. Servnet solo deja llamar con una cuenta registrada desde esta IP (5-dic), y la línea de Campañas no se registra: lo hace la troncal de VoIP con esa cuenta.
   - La contraseña no sale en la respuesta.
   - Se lee de Asterisk y no de la base porque en dev las contraseñas de las troncales están cifradas con otra llave: `secret_plain` da null.

**Al guardar:** si el servidor no existe, responde 422 en el campo con el motivo, antes de tocar Asterisk.

**Pantalla:**
- El panel «Registro con Servnet» muestra el resultado («Lista para llamar» o «No va a poder llamar» con el motivo) y cada paso con su marca.
- Se quitaron «En Asterisk: Dada de alta» y «Estado: online», que no decían nada real.

**Prueba en dev, contra la Asterisk real (solo lectura):**
- Lo guardado hoy: «No va a poder llamar — No se encuentra «sip-proxy-02.serv.net.» en internet».
- Mismo usuario con el servidor completo: «Asterisk no tiene registrada esta cuenta». Es la cuenta que el 5-dic daba 500 siempre.
- La cuenta de la troncal «Prueba» con su contraseña: «Lista para llamar».
- La misma cuenta con otra contraseña: «Otra contraseña».
- Puerto equivocado: «no contestó en 3 s».
- Por HTTP, con el código de la rama y la cuenta de Irving: GET de la prueba 200 con los pasos; POST con el servidor mal escrito 422 y la fila sin cambios (en una transacción que se deshizo).

**Pruebas:** `tests/Unit/VoIP/PruebaLineaCampanasTest.php`, 14/14, sin base de datos. Incluye el caso del 11-dic y un OPTIONS real contra un servidor SIP falso local.

**Pendiente de Irving, en dev:** la línea de Campañas sigue con el servidor sin «mx» y con una cuenta que Asterisk no registra. Para que llame hay que poner el servidor completo y la cuenta (con su contraseña) de una troncal de VoIP registrada. «Probar conexión» lo confirma.

## 2026-12-11 10:25 — Revisión con cacería de bugs (Irving: «no me des por terminado nada hasta que no revises»)

**Hallazgos y arreglo** (rama `fix/campanas-linea-auth-asterisk`):

1. **Guardar sin contraseña dejaba la línea sin contraseña en Asterisk, sin avisar.**
   - En dev la contraseña guardada no se puede leer (se cifró con otra llave: «The MAC is invalid»). El accessor la da vacía, la pantalla no la marca como guardada y el guardado conservó «la guardada»: vacía.
   - Asterisk recibió `servnet-auth` sin contraseña y ni la carga (`pjsip show auth servnet-auth` → «Unable to find object»). Así quedó desde el guardado de las 09:46.
   - Ahora: sin contraseña escrita y sin una guardada que se pueda leer → 422 en el campo («Escribe la contraseña: no hay una guardada que se pueda usar.»). La pantalla lo dice bajo el campo.
2. **La prueba no miraba la cuenta con que llama la línea.** Comparaba la contraseña de la base contra las troncales; no lo que Asterisk tiene cargado.
   - Ahora el paso 3 sigue `pjsip show endpoint servnet` → `outbound_auth` → `pjsip show auth`. Falla si Asterisk no tiene esa cuenta, si no tiene contraseña o si es otra cuenta que la guardada.
   - El paso 4 compara la contraseña de la línea EN ASTERISK con la del registro. Si la línea está mal, el registro se revisa igual (sin comparar contraseña), para ver los dos problemas.
3. **Servidor con «sip:», puerto, espacios o saltos de línea.**
   - Va tal cual al contacto `sip:{host}:{puerto}` de Asterisk y al OPTIONS de la prueba.
   - Ahora solo se acepta un nombre o una IPv4 (`hostValido`).
4. **Límite en «Probar conexión»** (20 por minuto por usuario): la prueba dice si una contraseña coincide con la de una troncal de VoIP. La pantalla explica el 429.
5. IPv6 entre corchetes en el OPTIONS (antes fallaba callado).

**Revisado sin hallazgo (SSRF/inyección):**
- El OPTIONS solo sale al servidor ya guardado, por quien tiene `cobranza.configure`; Asterisk ya llamaba ahí.
- De la respuesta solo vuelve el código SIP con el mismo Call-ID.
- Un puerto cerrado tarda lo mismo que uno mudo (3 s): no sirve para escanear la red.
- Los comandos de consola solo llevan nombres que salen de Asterisk (`\S+`) o de la config.
- Nada del usuario llega a AMI.

**Prueba en dev, contra la Asterisk real (solo lectura):**
- Lo guardado hoy: «El servidor no existe» + «Asterisk no tiene la cuenta de la línea» + «Cuenta sin registrar».
- La troncal 2 (registrada) haciendo de línea: «Lista para llamar». Con otra cuenta: «Asterisk tiene otra cuenta». La contraseña nunca sale en la respuesta.
- Por HTTP con la cuenta de Irving, en una transacción que se deshizo y con candado para que nada llegara a Asterisk:
  - servidor sin «mx» → 422;
  - «sip:…» → 422;
  - con puerto → 422;
  - bien, sin contraseña → 422 en la contraseña;
  - 21 pruebas seguidas → 20×200 y la última 429.

**Pruebas:** `PruebaLineaCampanasTest` 19/19 (5 nuevas).
