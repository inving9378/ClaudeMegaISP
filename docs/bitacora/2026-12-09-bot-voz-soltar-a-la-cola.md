## 2026-12-09 11:40 — Al pasar a un grupo, la llamada se colgaba (el bot de voz cerraba mal)

**Pedido de Irving:** desde el Sandbox de Campañas, con el conmutador ya guardado: «cuando se
tocan las opciones cuelga, no hace más nada».

### Qué pasaba

- La tecla 1 pasa al grupo «Atención a Clientes» (`grupo-1`). El plan del grupo primero le
  ofrece la llamada al bot de voz (`AudioSocket` en 127.0.0.1:9099) y, si el bot no la toma,
  sigue a la cola.
- El bot la declinó: `megavoz-bot-voz.log` dice «fuera del piloto/horario, se declina (sigue a
  la cola)». Pero el evento Hangup del listener la muestra colgada en la prioridad 15 (el
  `AudioSocket`), sin llegar a la 16.
- Causa: al declinar, el bot cerraba el socket con el audio del canal sin leer. Linux manda RST
  en vez de un cierre normal. `app_audiosocket` lo toma como error («Conexión reinicializada por
  la máquina remota», o no puede mandar el audio), regresa -1 y Asterisk cuelga.
- Lo mismo al pasar a una persona después de platicar (`cerrar()` sin más).
- En dev, desde el 30-nov, las 33 llamadas que entraron a un grupo se cortaron así a los ~2 s.
  Ninguna llegó a la cola. Hasta el 13-nov, cuando aún no estaba el bot, sí llegaban.
- La prueba del 29-nov («un cierre normal sigue a la cola») fue con un canal Local sin audio.
  Por eso no se vio.

### Comprobado en la Asterisk 22 aislada del scratchpad (no llama a nadie)

- Contexto `prueba-as` + servidor de prueba en el puerto 9199:
  - cerrar con audio → «Failed to read header from AudioSocket because: Conexión reinicializada»
    y cuelga;
  - cerrar sin audio → sigue (el caso del 29-nov);
  - con el arreglo → sigue, con y sin audio.
- El comando real del bot (`voip:bot-voz-escuchar`) con las clases de la copia también sigue al
  plan de marcado.

### Qué se cambió (rama `fix/bot-voz-soltar-a-la-cola`)

- `AudioSocketServer::soltar()`:
  - manda el aviso de colgar (0x00): `AudioSocket()` regresa 0 y sigue al plan de marcado;
  - lee lo que llegue hasta que Asterisk cierre, y luego cierra;
  - tope de 2 s; si ya colgaron, solo cierra.
- `AudioSocketServer::soltarConexion()`: lo mismo para una conexión sin envolver.
- `BotVozEscucharCommand` lo usa:
  - al declinar (piloto/horario y líneas ocupadas);
  - al pasar a una persona;
  - en el `finally` del proceso hijo (declinó, falló o tronó).
- `colgarLlamada()` (al despedirse) sigue mandando el aviso de error: esa sí debe colgar.
- Pruebas (`tests/Unit/VoIP/AudioSocketAsistenteTest.php`, por TCP de verdad, con un «Asterisk»
  en otro proceso), 17/17 en 5 corridas:
  - cerrar con audio sin leer le llega como error;
  - `soltar()` avisa y espera;
  - `soltarConexion()` avisa;
  - si ya colgaron, solo cierra;
  - no pasa del tope.
- `AsistenteVozTest`: 25/25.

### Producción

- Si en prod corre el servicio del bot (`megaisp-bot-voz`) con piloto u horario, a los clientes
  que llaman a un grupo fuera de eso se les cuelga igual. Esto sale con la siguiente versión.
- Al aplicarla, el servicio se reinicia solo con el código nuevo (el deploy hace `queue:restart`).
