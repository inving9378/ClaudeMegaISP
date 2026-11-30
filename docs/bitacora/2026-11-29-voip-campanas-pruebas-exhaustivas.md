# 2026-11-29 — VoIP y Campañas/Blaster: pruebas exhaustivas con la IA real

## Pedido
Irving: probar a fondo Campañas/Blaster y VoIP para que la IA funcione al 100 % y «no haya quejas»; probar todo.
Rama `voip/ia-pruebas-completas`.

## Cómo se probó (sin marcarle a nadie)
- **Conversación (texto):** el mismo cerebro de la llamada (`ConversacionBotService::responder`) con la IA real,
  44 escenarios: moroso real de prueba (#6810), suspendido, no titular, molesto, grosero, visita técnica, cancelar,
  internet lento (base de conocimiento), inyección de instrucciones, fuera de tema, inglés, transcripción confusa,
  promesa de pago, «ya pagué», horario, «sí» corto, interesados en contratar, cliente de otro número, vendedor,
  saldo a favor, centavos, dado de baja, despedida, cambio de plan, número compartido y número adicional.
- **Llamadas con audio:** el servicio de la asistente en un puerto de prueba (piloto al 100 % solo en ese proceso) y
  un Asterisk falso por AudioSocket con la voz del «cliente» generada por TTS: moroso completo, silencio, «sí»
  corto, colgar a media respuesta, interrupción, monólogo de 17 s, interesado (lead), número compartido y dos
  llamadas a la vez. Lo que dijo la asistente se volvió a transcribir para ver qué se OYE.
- **Asterisk real (contexto temporal por AMI, canal Local, quitado al final):** qué hace `AudioSocket()` cuando el
  servidor cierra, manda «colgar» o manda «error»; y la guarda de una sola vez por llamada con «repetir».
- **Voz de Campañas:** cada tipo de nota generada como la llamada y transcrita de vuelta (montos, fechas, número de
  cliente, abreviaturas, variables).
- **Pantallas:** las 36 rutas GET de VoIP y Campañas con administrador y con «Solo lectura»; validación de variables y
  activación (número compartido, «marcando» huérfanas) dentro de transacciones que se deshacen.
- Revisión independiente del código (un revisor sin las conclusiones).

## Lo que falló y cómo quedó
1. **La voz salía muda en frases cortas (lo más grave).** `loudnorm` de un solo paso deja casi en silencio los
   audios de menos de ~3 s: de 8 oraciones cortas, 4 salieron entre -33 y -55 dB. La asistente parte cada respuesta
   en oraciones, así que en las llamadas se perdían frases enteras («Gracias por comunicarte con Meganet» no se oyó).
   En Campañas, «Gracias por su pago.» salía a -35 dB; «Escuchar» sonaba bien porque reproduce el MP3 sin procesar.
   - `NormalizadorAudio`: mide la sonoridad y aplica ganancia fija + limitador. 30 frases seguidas: ninguna muda,
     todas a -16/-17 dB.
   - La asistente quita los silencios de las orillas de cada oración (venían ~0.5 s de cada lado: había pausas de
     1.5 s entre oraciones) y las junta con 0.3 s.
   - La ganancia de cada voz se mide en las primeras respuestas y luego se reusa: generar la voz de una respuesta
     bajó de ~3.3 s a ~1.6–2.3 s.
2. **La asistente nunca colgaba.** Al despedirse se quedaba esperando, preguntaba «¿sigues ahí?» y pasaba a la cola
   una llamada ya terminada. Ahora termina con `[COLGAR]` y manda el aviso de error de AudioSocket, que hace colgar a
   Asterisk (cerrar o mandar «colgar» deja seguir el plan de marcado: probado en el Asterisk 22 de test).
3. **Reglas de la llamada** (probadas otra vez con la IA real, todas bien):
   - Transfería y preguntaba en la misma respuesta («¿quieres que te comunique? [TRANSFERIR]»).
   - Con un cliente molesto y suspendido le hacía pruebas del módem; ahora se disculpa y transfiere.
   - Suspendido sin internet: ahora explica que es por la suspensión.
   - «Ya pagué y sigo sin internet»: pedía el folio del comprobante (no puede ver pagos); ahora transfiere.
   - Calculaba «te quedan 356.50 por pagar»; ahora no hace cuentas.
   - Fuera de tema seguía la plática; en inglés decía en español que atendía en inglés.
   - Cancelar, cambio de domicilio o de plan y reactivar un servicio dado de baja: transfiere.
   - A un interesado le pedía la dirección exacta tres veces y nunca le decía qué seguía; ahora no insiste y le
     dice que un asesor lo contactará (el lead se guarda bien, ahora con categoría «ventas»).
   - Desconocido que pregunta su saldo: pide el nombre y después transfiere (antes las dos cosas juntas).
   - La referencia de pago se dicta carácter por carácter (decía «seis ocho diez, treinta y ocho»).
   - Fecha de pago ya pasada con el cliente al corriente: ya no se le dice «tu fecha límite fue el 5».
4. **Número compartido.** 307 números de dev están en más de una ficha (257 con nombres distintos): la asistente
   saludaba por el nombre de otra persona y le podía dar su saldo. Ahora, si las fichas vigentes (Activo/Bloqueado)
   son de personas distintas, atiende sin datos de nadie; si el número es el teléfono adicional de la ficha, pregunta
   el nombre antes de dar saldo o referencia. Las fichas de baja no cuentan si hay una vigente. En dev, de los 307:
   76 se reconocen como titular, 31 como número adicional y 200 sin datos (~30 ms por consulta).
5. **Bucle con «repetir».** Al transferir sin agentes, el respaldo «repetir» volvía a `s,1` y la asistente
   contestaba otra vez («Hola, bienvenido…») justo después de «te comunico con una persona». Guarda `BOT_HECHO` en
   el plan de marcado: probada en Asterisk real (contesta una vez y en la vuelta se salta).
6. **Otros de la asistente:** `[TRANSFERIR]`/`[COLGAR]` aunque el modelo cambie mayúsculas; el análisis al colgar
   usaba siempre razonamiento «low» (con un modelo que no lo acepta nunca guardaba resumen ni lead); el WAV del
   turno quedaba tirado si colgaban a media frase; ffmpeg que tardaba de más tumbaba la llamada.
7. **Campañas:**
   - `{Nombre}` se leía «nombre» en voz alta: las variables se reconocen sin importar mayúsculas y algo entre llaves
     que no es variable da error al guardar o escuchar.
   - Con un mensaje igual para todos, un número compartido recibe una sola llamada.
   - Con dos campañas activas la segunda casi no marcaba (el pase sin turno se descartaba): ahora espera 15 s y
     reintenta hasta 4 min.
   - Las «marcando» sin noticias de una campaña pausada ocupaban canales para siempre: se resuelven en todas.

## Revisión independiente de los cambios
Un revisor sin las conclusiones leyó el diff. Nada grave; 6 puntos corregidos:
1. Una ficha de baja de otra persona con el mismo número dejaba a un cliente vigente como «no registrado» (79 en dev).
2. La validación rechazaba notas válidas con llaves («{de 10 a 12}»); ahora solo lo que tiene forma de variable.
3. Si la IA mandaba solo `[COLGAR]` sin texto, pedía repetir; ahora se despide con una frase fija y cuelga.
4. Una falla de ffmpeg dejaba de esperar a las demás conversiones (archivos a medias).
5. Llamadas atoradas de una campaña ya terminada quedaban «pendiente» para siempre; ahora quedan en estado final.
6. El candado del blaster vencía a los 300 s: con un worker muerto, los que esperaban turno fallaban; ahora 180 s.

## Pruebas
- Unitarias: `tests/Unit/VoIP/*` y `tests/Feature/VoIP/*` con el código de la rama: 188 en verde (16 nuevas:
  `NormalizadorAudioTest`, y en `AsistenteVozTest`, `AudioSocketAsistenteTest`, `VozCampanasTest`,
  `BlasterCampanasTest`).
- Conversaciones y llamadas repetidas con el código nuevo: todas con el comportamiento esperado.
- Datos de prueba: las conversaciones y el lead de prueba quedaron en `ia_bot_conversations`/`ia_bot_leads` de dev
  (número ficticio 5500000999 y el cliente de prueba #6810); las campañas de prueba se hicieron en transacciones
  deshechas.

## Para decidir (Hoja de Ruta)
- #2352 La asistente dice el saldo de la ficha y Campañas el de facturas vencidas: dicen cantidades distintas.
- #2353 Configuración: 25 s de silencio antes de «¿sigues ahí?», saludo «bienvenido» a clientas, base de
  conocimiento sin planes/horarios y con «voy a verificar cobertura».
- #2354 Escuchar mientras habla (interrupciones), ruido de fondo y la espera por turno (~4–5 s).
- #2355 «Repetir» sin agentes = bucle de beeps sin pausa (ya existía).

## En dev
- El servicio `megaisp-bot-voz` de dev corre el código del 26-nov (no se reinicia solo con esa versión): hace falta
  `sudo systemctl restart megaisp-bot-voz` una vez.
- La guarda `BOT_HECHO` llega al plan de marcado al regenerarlo (guardar la configuración de la asistente o
  «Sincronizar con Asterisk»).

## En prod (al publicar)
«Buscar actualizaciones» y luego «Instalar dependencias» de VoIP (el paso 60 regenera el plan de marcado con
`BOT_HECHO` y los pasos 50/55 reinician la asistente y el listener de Campañas). Los audios guardados (saludos y
notas de campañas) se rehacen solos con el volumen nuevo.
