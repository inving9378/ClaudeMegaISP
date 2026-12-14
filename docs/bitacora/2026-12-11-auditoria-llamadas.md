## 2026-12-11 19:50 — Auditoría con bug hunter de toda la zona de llamadas

Pedido de Irving: «lanza una auditoría de bug hunter sobre toda esa zona de las llamadas». Cuatro
revisores en paralelo (plan de marcado y troncales, pantallas y rutas HTTP, asistente de voz María,
cómo salen las llamadas de Campañas), solo lectura. Lo claro se corrigió en la rama
`fix/auditoria-llamadas`, cada cosa con su prueba (y quitando el arreglo, la prueba falla).

### Corregido

1. El número de una extensión lleva solo dígitos: iba crudo dentro de `Dial(PJSIP/…)` (con
   `${SHELL(...)}` se ejecutaba un comando al timbrar el grupo) y es el id de su fila en Asterisk
   (con «servnet» se pisaba la línea de Campañas).
2. Las troncales y la línea de Campañas se reconocen solo por la IP del proveedor (`identify_by=ip`).
   Con `ip,username` cualquiera en internet entraba poniendo su nombre en el From (en el log de dev,
   cientos de intentos así). «Sincronizar» corrige las que ya existen, salvo si Asterisk no tiene la
   IP del proveedor (ahí avisa). Se revisó que ninguna llamada real del proveedor fue rechazada.
3. Lo que dice el cliente no entra solo a la base de conocimiento: las «correcciones del personal»
   se aplicaban solas aunque en la plática no hubiera hablado nadie del equipo (las llamadas del bot).
4. Campañas: con el add-on apagado ya no marca (antes el cron seguía y nadie podía pausar);
   «Pausar»/horario detienen la pasada en curso; un número que ya no está en la ficha no se marca
   (otra persona oía el nombre y el adeudo); dos fichas con el mismo teléfono no suenan a la vez;
   el identificador de llamada se revisa igual que el Originate; las «marcando» se resuelven aunque
   no haya campaña en horario; eliminar una de corte pide el permiso de corte; con un audio por
   llamada la pasada marca hasta 15.
5. Avisos de eliminar (Campañas y Sandbox) con `titleText`: el nombre se pintaba como HTML.
6. Plan de marcado: el pitido suena una vez por llamada (con «volver a timbrar» sonaba cada 5 s),
   la asistente se marca como intentada antes del pre-vuelo, los DID con «+» entran, los 900 no salen.
7. Listener de Campañas: un error de la base ya no lo tumba y la unit no tiene tope de arranques;
   índice en `cobranza_llamadas.ami_uniqueid`; audios con fecha al día al reusarse y escritos a un
   temporal (un worker muerto dejaba un WAV cortado).
8. Mi teléfono: «¿está en línea?» solo con teléfono y solo números; la ficha del que llama con tope
   de 30 por minuto y registro de quién vio cuál. Importador del queue_log, uno a la vez (KPIs
   duplicados).
9. Cambiar el número de una extensión actualiza la cola y el plan de sus grupos.
10. Asistente de voz: tope de 6 intentos fallidos en 24 h para decir el nombre del titular (antes se
    adivinaban los apellidos llamando varias veces); el log ya no guarda la plática ni números
    completos y rota por día (14 días).
11. Prueba de contexto de entrada de troncal al día con la auditoría anterior (fallaba en main).
12. Revisión de los arreglos con bug hunter (otro revisor, sin ver el razonamiento) — cuatro cosas
    corregidas antes de mezclar: la unit del listener con tope holgado (60 arranques en 10 min; sin
    tope y con Campañas apagado arrancaba cada 5 s para siempre); el UUID de la llamada lleva el
    número, en el log va solo su parte al azar; el tope de intentos de la asistente con ventana fija
    y sin contar «Probar asistente» (bloqueaba a un cliente real); el tope de «¿está en línea?» con
    contador propio (compartía el de Marketing y Seguridad por persona).

### Revisión

- Pruebas: los 37 archivos de VoIP, Campañas e IA, uno por uno, en `megaisp_test`: 37 de 37. Los
  del instalador: 26/26 (bot) y 30/30 (Campañas). Cada arreglo con prueba se quitó para ver que la
  prueba falla.
- Punta a punta en dev ya mezclado (`c09022002`), sin llamar a nadie: las 3 troncales vivas
  reconocidas solo por IP, el plan de marcado vivo con el pitido único, el bloqueo de 900 y los DID
  con «+»; «Probar conexión» de Campañas «Lista para llamar»; pantallas de Campañas, Sandbox,
  extensiones y KPIs en 200; avisos compilados como texto; asistente corriendo con el log nuevo sin
  números completos; índice nuevo en la base. 19 de 19.

### Aplicado en dev

Migración del índice, compilado, `queue:restart` (la asistente se reinició sola), `identify_by=ip`
en las 3 troncales vivas (solo esas filas; no se corrió «Sincronizar» completo porque quitaría la
troncal «Prueba» que usa Campañas) y plan de marcado regenerado con «Guardar» de la asistente sin
cambios. Sin publicar: va en la siguiente versión con el visto bueno de Irving. En prod, al
aplicarla: «Instalar dependencias» de VoIP (unit del listener y log del bot) y «Sincronizar» para
pasar las troncales existentes a solo IP.

### Para decisión de Irving (no se tocó)

- Campaña #3 de dev: activa con ~690 números reales pendientes; solo la detiene que dev no corre
  el cron.
- «Volver a timbrar» sin fin y el conmutador que no revisa si hay alguien disponible.
- «Buzón» como respaldo: no hay buzones dados de alta, la llamada se cuelga sin decir nada.
- Saludo de la asistente con el nombre antes de verificar; fichas con un solo apellido o apellidos
  de 2 letras (Uc, Ek).
- Contraseña SIP mínima de 4; ficha del que llama ligada a una llamada viva; aviso «no verificado»
  al pasar a una persona.
- Tope de canales que deja de contar las contestadas; llamada larga sin listener tomada como «no
  contestó»; doble marcado si se cae el AMI tras el Originate.
- En dev la cola de Atención a Clientes tiene miembros viejos (parte de por qué nadie pudo
  contestarle a Diana).
