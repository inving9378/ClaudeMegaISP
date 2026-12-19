## 2026-12-18 — El teléfono web vive en una sola pestaña

**Decisión del usuario.** De las dos opciones para que dos pestañas con la misma extensión no se quiten el
registro, eligió «una pestaña tiene el teléfono» (la otra era que timbren todas, que obligaba a cambiar Asterisk
y todos los puntos que marcan a una extensión).

**Problema.** Cada extensión acepta un solo registro (`max_contacts=1`, `remove_existing=yes`). Cada pestaña del
sistema abría su propio teléfono web (JsSIP) y se registraba: la nueva le quitaba el registro a la anterior, y al
cerrar o recargar la que quedó registrada, Asterisk borra el contacto en ese momento (lo vimos el 18-dic a las
09:45 con la 2012) y la extensión se quedaba sin teléfono hasta que la otra pestaña renovara (hasta unos 10 min),
aunque esa pestaña siguiera diciendo «En línea». En ese rato no le entraban llamadas.

**Cambio (solo navegador; no toca Asterisk ni el plan de marcado).**
- `resources/js/components/megavoz/turnoTelefono.js` (nuevo): las pestañas se turnan el teléfono con un
  candado del navegador (Web Locks), uno por extensión.
  - Solo la que lo tiene se registra; las demás esperan en fila.
  - Si se cierra o recarga, el navegador suelta el candado y la siguiente lo toma sola.
  - «Usar el teléfono aquí» se lo quita a la que lo tiene (`steal`); esa suelta su registro y vuelve a la fila.
  - La que lo tiene avisa a las demás (BroadcastChannel) si tiene una llamada; una pestaña nueva pregunta al abrir.
  - Sin Web Locks (navegador viejo), cada pestaña se registra como antes.
- `MegaVozTelefono.vue`:
  - espera su turno (`tomarTurno`) en vez de registrarse al montar;
  - al perderlo suelta el registro (`soltarUA`), y los avisos del registro soltado ya no pisan el estado;
  - en las demás pestañas, el panel dice «El teléfono está abierto en otra pestaña» con «Usar el teléfono aquí»
    (desactivado mientras la otra tiene una llamada); si le están llamando, se abre el panel y lo dice;
  - la burbuja va gris («Abierto en otra pestaña») y con el punto rojo si hay una llamada en la otra.
- `docs/modulos/voip.md`: cómo funciona ahora.

**Lo que sigue igual.** Con la misma extensión en dos navegadores o dos computadoras, siguen quitándose el
registro (el candado es del navegador): es una persona por teléfono web. El timbre suena en la pestaña que tiene
el teléfono; las demás solo lo muestran.

**Pruebas.** `tests/Unit/VoIP/TelefonoUnaPestanaJsTest.php` (6, Node con el candado y el canal reales: varias
instancias en el mismo proceso se comportan como pestañas):
- solo una se registra y al cerrarla la toma otra; otra extensión no espera;
- «Usar aquí» se lo quita a la que lo tiene, esa vuelve a la fila y el turno sigue el orden de la fila;
- las demás saben si hay una llamada, también una pestaña que se abre a media llamada;
- sin candado, se registra como antes;
- los métodos reales del teléfono: espera su turno, no se lo quita a una pestaña con llamada, suelta el registro
  y avisa a Extensiones/Grupos.

## 2026-12-18 — Revisión independiente y correcciones

Una revisión independiente del cambio encontró cosas reales. Todas quedaron corregidas, cada una con su prueba:

1. **Al dar F5, el teléfono se iba a la pestaña olvidada.** La fila es por orden de llegada: al recargar la
   pestaña donde se trabaja, el teléfono pasaba a la que llevaba más tiempo esperando, normalmente una de
   fondo donde el timbre puede no oírse. Ahora la pestaña que se abre o recarga a la vista se lo trae, salvo
   que la otra esté en una llamada (espera 300 ms la respuesta de la que lo tiene para saberlo).
2. **Las demás no sabían si la que lo tiene está conectada.** Además de la llamada, ahora se avisa la conexión.
   Si allá no está conectado, la burbuja sale en rojo y el panel lo dice.
3. **Doble clic en «Usar el teléfono aquí».** Podía dejar dos teléfonos vivos en la misma pestaña.
   - Hay un solo pedido a la vez, y el turno repetido no arranca otro teléfono.
   - `iniciarUA` detiene el teléfono anterior.
   - Un teléfono ya soltado no toma llamadas.
   - Si a un pedido le quitan el turno antes de que le llegue, no arranca nada cuando llega tarde.
4. **Si el teléfono no arranca, ya no se lo pasan en bucle.** Antes cualquier error contaba como «me lo
   quitaron» y se volvía a pedir al instante; ahora se reintenta en 30 s. Si a una pestaña le ganan el
   «Usar aquí», vuelve a la fila en ese momento.
5. **El panel que abrió una llamada ya no se queda abierto.** Se cierra solo al contestar o colgar en la
   pestaña que tiene el teléfono, si lo abrió la llamada. Si la persona lo cerró mientras sonaba, no se reabre.
6. **Riesgos del navegador:**
   - una pestaña congelada por ahorro de energía sale de la fila y vuelve al despertar;
   - al guardar la página para «Atrás» (bfcache) suelta el teléfono, y al volver pide su turno.

**Pruebas.** `TelefonoUnaPestanaJsTest` pasó de 8 a 17 pruebas. Usan un candado que entrega el turno con
retraso, como el navegador; el de Node lo entrega en el mismo instante y escondía la ventana del doble clic.
Las corridas de node tienen tope de 30 s, para que un bucle falle en vez de colgar.

**Mutaciones.** Se corrieron 25 sobre lo nuevo y se repitieron las 14 originales contra el código revisado.

## 2026-12-18 — Segunda revisión: el teléfono se queda donde está

Una segunda revisión independiente encontró que el punto 1 de la revisión anterior traía dos problemas:
- Al abrir una pestaña nueva a la vista, por ejemplo con un enlace que abre otra pestaña, esta se traía el teléfono. La pestaña donde se trabajaba quedaba al final de la fila, así que al cerrar la nueva el teléfono se iba a una pestaña olvidada.
- La pestaña nueva tomaba como permiso que la otra no contestara en 300 ms. Si la otra tardaba, o una llamada empezaba en ese rato, se la quitaba y cortaba la llamada.

**Decisión del usuario:** el teléfono se queda donde está. No se mueve solo; para moverlo se pulsa «Usar el teléfono aquí». La otra opción era que siguiera a la pestaña que se ve, con una reconexión en cada cambio de pestaña. A cambio:
- cuando entra una llamada, también suena la pestaña que se está viendo, porque la que tiene el teléfono puede estar olvidada al fondo, donde el navegador a veces no deja sonar;
- el panel dice a qué pestaña ir para contestar.

**Otros hallazgos corregidos:**
1. **Pestaña fuera de la fila.** Si a una pestaña le concedían el candado y se lo quitaban antes de que le llegara el turno, se quedaba fuera de la fila para siempre: no limpiaba su espera. Ahora vuelve a la fila.
2. **«Conectando…» para siempre.** Si no hay conexión con la central, JsSIP no avisa «registrationFailed» sino «disconnected», y el teléfono se quedaba en «Conectando…». Ahora dice «No se pudo conectar» (las demás pestañas lo ven en rojo) y vuelve a «En línea» al reconectar.
3. **Detalles:**
   - el punto del panel y el texto usan el mismo estado que la burbuja: «En otra pestaña, sin conexión»;
   - al tomar el teléfono se olvida el rojo viejo de la otra;
   - si la persona cierra el panel y lo vuelve a abrir, la llamada ya no se lo cierra.

**Pruebas y mutaciones.** `TelefonoUnaPestanaJsTest` tiene 18 pruebas. Una nueva comprueba que abrir una pestaña a la vista no se lleva el teléfono; otra, que el turno quitado al llegar vuelve a la fila. Se corrieron 10 mutaciones sobre lo nuevo.
