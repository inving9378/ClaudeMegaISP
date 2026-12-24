## 2026-12-24 — VoIP: extensiones que no suenan y llamadas que «no se enteran» de que contestaron

**Qué se reportó:** al llamar a una extensión a veces ni suena, y a veces suena, contestan y la ventana sigue diciendo que está
timbrando (más de 10 segundos hablando sin que el sistema se dé cuenta).

**Qué era y qué se hizo** (una rama por arreglo, cada una con su prueba):
1. **Contestar se quedaba en «Llamada entrante…»** mientras el navegador abría el micrófono. Si el permiso se había dado «solo esta
   vez», el navegador lo vuelve a pedir en un aviso junto a la dirección, que casi nadie ve: la persona hablaba y la llamada no estaba
   contestada. Ahora dice «Contestando…» al instante, avisa a los 1.5 s qué falta y dónde aceptarlo, y el panel lo advierte antes de
   que llegue la llamada (`fix/telefono-web-contestar`).
2. **La siguiente vuelta del grupo se rechazaba**: 2 segundos después de terminar una llamada el teléfono web seguía «ocupado» con el
   mensaje de fin (`fix/telefono-web-vuelta-siguiente`).
3. **El teléfono web se quedaba desconectado sin avisar**: un registro fallido no se reintentaba y un enlace muerto no se notaba; la
   lista lo seguía mostrando «Conectada» hasta 10 minutos. Ahora pregunta cada 30 s, se reconecta solo y la lista ya no cuenta como
   conectada a la que dejó de contestar (`fix/telefono-web-registro`, `fix/telefono-web-latido`, `fix/voip-conectada-real`).
4. **Sonaba sin sonido**: en una página sin tocar el navegador no deja sonar. Parpadea el título de la pestaña y, con los avisos
   activados, sale la notificación del sistema (`fix/telefono-web-timbre`).
5. **Colas con todos timbrando**: la segunda llamada encontraba «nadie libre» y se iba al respaldo sin sonar. Ahora espera su turno
   (`fix/grupo-ocupado-timbrando`). **Toca una decisión del 12-dic** («sin nadie libre no entra»): se conserva para todos en llamada
   o desconectados; solo cambia cuando alguno está timbrando. Revisarlo antes de publicar.
6. **Campañas**: la llamada que pasa a un asesor ya dice quién la atendió (`fix/campanas-quien-contesto`).
7. **De paso**: una extensión creada sin contexto llegaba incompleta a la central (`fix/extension-nueva-sin-contexto`).

**Cómo se probó:** pruebas automáticas de cada arreglo; el teléfono web en un navegador real contra la central de dev, con extensiones
de prueba propias (contestar con el micrófono tardando 14 s, segunda vuelta a 250 ms, enlace mudo, marcar, página sin tocar); las
reglas de la cola en un Asterisk aparte de la misma versión, con cada combinación de estados.

**Revisión independiente** (otra lectura del código, sin las conclusiones de quien lo escribió): nada grave. Encontró y se corrigió
(`fix/telefono-web-revision`, `fix/voip-conectada-sin-cargar-ami`):
- Con la central lenta, el latido volvía a armar el teléfono cada 40 s sin freno. Ahora se espacia (1, 2 y 5 minutos).
- Un reintento de registro que ya no hacía falta provocaba armar un teléfono de más; y si entraba una llamada mientras se rearmaba,
  el reintento se perdía.
- «El servidor de audio no contesta» se quedaba marcado hasta recargar la página.
- «Conectadas» le preguntaba a la consola de la central en cada consulta de cada pantalla. Ahora comparten la respuesta 5 s.
- De antes: los fallos de micrófono y de audio que reporta la librería salían con el mensaje genérico.

**Probado en dev de punta a punta** con un grupo-cola temporal y una extensión de prueba: dos llamadas seguidas al grupo; la
segunda esperó en la cola («2 llamadas, miembro timbrando») y sonó en cuanto terminó la primera. Antes se iba al respaldo.

**A saber:**
- La notificación del sistema no se pudo ver en la prueba con navegador (sin pantalla no las muestra): queda cubierta solo por su
  prueba automática. Conviene verla una vez en una computadora real.
- En prod hace falta aplicar la versión, «Instalar dependencias» de VoIP (regenera el plan de marcado de los grupos) y recargar la
  página (F5) en cada computadora. El plan de Campañas se regenera solo.
- Una lección para las pruebas del teléfono web: Vue envuelve los objetos que se guardan en el componente; comparar «es el mismo
  objeto» falla aunque lo sea. Las pruebas en Node ya lo imitan (`comoVue`), porque así se escapó un error que solo se vio en el navegador.
- Los números 1998 y 1999 son servicios de la central: el alta de extensiones todavía deja usarlos y esa extensión no recibiría llamadas.
- Sin corte por falta de audio (`rtp_timeout`): un teléfono web que desaparece a media llamada con un servicio de la central (prueba de
  eco) deja la llamada viva y la extensión «en uso». Las pruebas de este trabajo dejaron cinco así en dev (ya colgadas). Ponerlo es una
  decisión aparte: en teléfonos físicos con supresión de silencio podría cortar llamadas buenas.
