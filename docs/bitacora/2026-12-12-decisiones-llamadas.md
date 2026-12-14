# 2026-12-12 / 13 — Decisiones de la auditoría de llamadas, según la lógica del negocio

## 2026-12-13 — Qué se decidió y qué quedó

Irving pidió («ok corrigelas conforme la logica del negocio») cerrar las decisiones de diseño que dejó
abiertas la segunda auditoría de la zona de llamadas (mezclada en dev en c09022002). Se trabajó en
cuatro ramas, cada una con sus pruebas, revisión con mutaciones (cada prueba nueva falla si se quita
el arreglo) y una pasada de bug hunter por rama; lo que encontró el bug hunter también se corrigió.

### Plan de marcado, troncales y grupos (`fix/decisiones-plan`)
- «Volver a timbrar» da como mucho 3 vueltas más y luego dice que no hay nadie; en Campañas regresa al
  menú, en lo demás cuelga.
- La tecla de Campañas que pasa a una cola sin nadie libre va a «nadie» en vez de esperar sin fin.
- El respaldo «buzón» ahora es «Dejar mensaje»: queda en la grabación de la llamada y el Dashboard lo
  marca («Solo con mensaje»).
- Toda llamada de la calle tiene a dónde ir: `from-trunk` y una troncal con grupo apagado o borrado
  caen al primer grupo activo; sin ninguno, avisan antes de colgar.
- No se puede borrar ni apagar el grupo que recibe las llamadas de una troncal ni el de la línea de
  Campañas; una troncal solo puede mandar a un grupo activo.
- La contraseña nueva de una extensión lleva al menos 12 caracteres.
- La vuelta de cada hora (`voip:reconciliar-estados`) pone las colas con los miembros de MegaISP.
- Sin DNS, la línea de Campañas se reconoce por el nombre del host.

### Campañas (`fix/decisiones-campanas`)
- Las contestadas que siguen en la línea ocupan canal, cuentan en «En curso» y al eliminar; con «los
  dos números» no se marca el otro mientras habla.
- Sin CDR se pregunta a la central si la llamada sigue viva antes de darla por no contestada.
- Una orden que pudo salir sin respuesta del AMI no se vuelve a marcar.
- `cobranza:llamada-prueba` deja filas de prueba (no parecen de un cliente) y revisa el identificador
  igual que el marcador.
- El Dashboard cuenta y pagina en la base de datos.

### Asistente de voz y «Mi teléfono» (`fix/decisiones-voz`)
- La verificación del titular llega a quien recibe la llamada («Verificado» / «Sin verificar»), de esa
  misma llamada (id de la asistente en el canal).
- La ficha del cliente: con el permiso de ver clientes, o en llamada con ese número en el propio
  teléfono (la que le pasa la central o la que él marcó ya contestada, con troncal).
- Apellidos de dos letras cuentan; fichas con menos de dos apellidos pasan a una persona; una lista de
  apellidos no adivina; el nombre de una empresa no se verifica por voz.
- Tope de procesos en el puerto 9099 y UUID en 2 segundos; la llamada que ya colgó deja de contar
  mientras se analiza.
- La llamada nace «en curso» y siempre queda cerrada; las interrumpidas se cierran solas.
- El análisis no obedece a quien llama (lo dicho va como datos) y «resuelta» la decide el código.
- 300 ms de silencio antes de hablar. El instalador borra el log viejo de María.
- Los errores en el log no llevan datos (tipo de falla y dónde).

### IA (`fix/decisiones-ia`)
- Los avisos automáticos de WhatsApp no cuentan como persona del equipo.
- Los avisos del historial de IA en el log no llevan lo que dijo el cliente.

### Se dejó igual, a propósito
- El saludo con el primer nombre («María sabe quién llama»).
- «Pausar» una campaña sin el permiso de corte.

### Revisión (bug hunter por rama) — también corregido
- Plan de marcado: el campo «contexto» `grupo-N` de una troncal también tiene que ser un grupo activo; una
  troncal «Solo salientes» no traba el grupo que le quedó guardado (y su error se ve); un nombre de más de
  80 caracteres ya no hace que la cola se vuelva a poner cada hora; el diagnóstico dice a dónde va de verdad
  lo que entra por una troncal; la prueba del plan revisa contexto por contexto.
- Campañas: un canal colgado en la central ya no deja la llamada «marcando» para siempre (tope de 2 h); antes
  de darla por no contestada se vuelve a leer el CDR; un error al marcar no la devuelve a la fila si la orden
  pudo salir; el Sandbox ya no le pregunta a la central (consulta cada 4 s) y el cron le pregunta con espera
  de 2 s; la prueba del Dashboard revisa el orden de las campañas de cada día.
- Asistente de voz: una lista de apellidos de dos letras ya no adivina al titular y el nombre de una empresa
  no se verifica por voz; la ficha sin permiso exige llamada unida y con troncal (marcar y colgar, o llamarse
  de otro teléfono de la casa, ya no basta); el «Verificado» sale de la llamada en curso (`BOT_UUID`), no de
  la última de ese número; al marcar, la ventana vuelve a pedir la ficha cuando contestan; la llamada que ya
  colgó no ocupa lugar en el tope mientras se analiza.
- IA: el log del historial no lleva lo que dijo el cliente.

### Pruebas y revisión
- Cada arreglo con su prueba; cada prueba nueva revisada con una mutación (falla si se quita el arreglo). Una
  mutación pasó la primera vez (la prueba de «marcar y colgar» no traía la troncal que ya suena): se corrigió
  la prueba.
- Archivos completos, uno por uno, en `megaisp_test`: todos en verde (VoIP: TitularYContextos, AsistenteVoz,
  BotVozServicio, AudioSocketAsistente, AuditoriaLlamadas, DecisionesVoz, GrupoEntradaReglas,
  GrupoEntradaTroncal, EntradaSinGrupoActivo, TroncalContextoEntrada, ColasAlDia, GruposTimbradoErroresVue,
  TroncalesErroresVue, DiagnosticoPlanEntrada, DiagnosticoLlamadas; Campañas: LlamadaVivaSinCdr,
  OriginateSinRespuesta, CanalesEnUso, LlamadaPruebaComando, DashboardSql, AuditoriaEnvio,
  LineaCampanasEncender; IA: BaseConocimiento).

### En dev
- Mezclado en main (merges 1bf00223a, dcfc39cf8, 889e43708, d6cd47d0b), 2 migraciones aditivas
  (`titular_verificado` y el estado «en curso»), compilado, asistente reiniciado con el código nuevo, plan de
  marcado regenerado, cola «Atención a Clientes» puesta al día (`voip:reconciliar-estados`).
- Prueba de punta a punta en dev (solo lectura, sin llamadas): plan de marcado vivo, asistente, pantallas,
  diagnóstico, Sandbox y compilado, todo bien.
- Guías de JARVIS regeneradas (voip, cobranzablaster).

### Visto y no corregido (para decidir)
- El formulario de troncales sigue mandando el grupo de entrada escondido de una troncal «Solo salientes»;
  limpiarlo o ignorarlo en el servidor es decisión de Irving.
- La llamada de prueba del técnico y la del Sandbox marcan «fallida» toda respuesta que no sea éxito,
  aunque la orden pudo salir (nunca llaman dos veces; solo el resultado puede quedar mal anotado).

### Pendiente
- Publicar: espera el visto bueno de Irving. En prod, después de aplicar: «Instalar dependencias» de VoIP y F5.

## 2026-12-14 07:40 — Segunda revisión (bughunter) de lo corregido

Irving preguntó si ya no quedaban fallos. Se corrieron las 31 pruebas sobre main mezclado (todas en verde) y
otra cacería de bugs, de solo lectura, sobre lo corregido después de la primera revisión, con un agente para
plan y Campañas y otro para voz.

### Encontrado y corregido
- **Importante — «Verificado» nunca salía.** El plan deja el id de la llamada con la asistente con guiones
  (`BOT_UUID`, 8-4-4-4-12) y la asistente lo guarda como llega por AudioSocket, en hexadecimal sin guiones.
  La ficha los comparaba tal cual y nunca coincidían: toda llamada salía «sin asistente». No daba un
  «Verificado» falso, pero la función no servía. La prueba no lo vio porque usaba el mismo id inventado de
  los dos lados; ahora usa el formato real de cada uno.
- A quien ya ve clientes, la ficha esperaba a la central para poner el sello (hasta los plazos completos de
  AMI). Ahora se le pregunta con un tope de 1.5 s (`AmiClient::conEspera`); sin permiso se espera lo de siempre.
- Verificación por voz:
  - si un apellido del titular es palabra común («Lo», «Su»), decirlas todas lo acertaba; para ese titular
    ninguna es libre;
  - «te», «ni», «ha», «he», «va», «da» y «pa» ya no cuentan como ajenas, porque dejaban fuera al titular real
    al hablar normal;
  - los sufijos de empresa se quitan solo al final («Sa Pereira» es una persona) y se agregan AC y RI.
- Troncales:
  - «grupo-07» pasaba la validación, pero el plan solo define «grupo-7»; ahora va sin ceros;
  - una troncal «Solo salientes» que pasa a recibir ya no se lleva su grupo apagado: el grupo que ya tenía
    solo se respeta si la troncal ya recibía llamadas. Esto cierra lo que estaba «para decidir»: el grupo
    escondido de una troncal «Solo salientes» ya no puede volver a recibir llamadas si está apagado.

### Pruebas
- Mutaciones: 11 de 11 atrapadas (9 de voz, ficha y AMI; 2 de troncales).
- Archivos completos en `megaisp_test`, uno por uno: 18 de 18 en verde (VoIP: TitularYContextos, AsistenteVoz,
  AudioSocketAsistente, DecisionesVoz, AuditoriaLlamadas, BotVozServicio, EstadoTroncales, PruebaLineaCampanas,
  TroncalSinDns, AmiEspera (nueva), GrupoEntradaReglas, GrupoEntradaTroncal, TroncalContextoEntrada,
  EntradaSinGrupoActivo, DiagnosticoPlanEntrada, TroncalesErroresVue, TroncalCampanas, InyeccionAsterisk).
- Antes, sobre main mezclado: los 31 archivos de la primera vuelta, todos en verde.

### En dev
- Mezclado en main (merges 9c024b84b y 340618f75). Sin migraciones ni cambios de pantalla: cachés limpias y
  `queue:restart`; la asistente reinició con el código nuevo.
- Prueba de punta a punta en dev (solo lectura, sin llamadas): todo bien, más tres revisiones nuevas: con una
  conversación real de dev, el id del plan ahora la encuentra; la central contesta con el tope; «grupo-07» se
  rechaza. En dev no hay troncales guardadas con «grupo-0N» ni «Solo salientes» con grupo de entrada.
- Guía de JARVIS de VoIP regenerada. Se había quedado sin la sección de «Mi teléfono» y decía que la asistente
  estaba «en construcción parcial», por una frase vieja de la introducción de `docs/modulos/voip.md`: se
  corrigió esa frase y se agregó una nota en `entrenamiento.json`. La guía tiene un tope de 5000 caracteres
  (igual para todos los módulos) y VoIP ya lo llena: cada regeneración deja fuera algo menor. Esta vez quedó
  fuera la regla del grupo activo, que el formulario explica al rechazar.

### Visto y no corregido (para decidir)
- El formulario de troncales sigue mandando el grupo escondido de una troncal «Solo salientes». Ya no puede
  volver a recibir llamadas con un grupo apagado; limpiarlo del todo sigue siendo decisión de Irving.
- La llamada de prueba del técnico y la del Sandbox (sin cambio desde la entrada anterior).
- Subir el tope de las guías de JARVIS (5000 caracteres) es decisión de Irving: cambia el contexto de todos
  los módulos.

### Pendiente
- Probar «Verificado» con una llamada real: alguien tiene que llamar, contestar la asistente y decir su nombre.
- Publicar: espera el visto bueno de Irving. En prod, después de aplicar: «Instalar dependencias» de VoIP y F5.

## 2026-12-14 08:20 — Lo que quedaba para decidir, corregido («corrige todo lo que tienes que corregir primero»)

### Corregido
- **Troncal «Solo salientes»:** ya no guarda grupo de entrada. El servidor no valida el campo escondido y lo
  limpia al guardar. Antes ese grupo no estaba protegido (se podía apagar o borrar) y, con el formulario
  abierto, editar la troncal fallaba en un campo que no se ve. Una «Solo salientes» que pasa a recibir sin
  mandar grupo (JARVIS o una petición sin el campo) tampoco se queda con el escondido: va a from-trunk.
  Las de antes lo pierden al guardarse; mientras, no pueden volver a recibir con un grupo apagado.
- **Sandbox y prueba del técnico (`cobranza:llamada-prueba`):** si la central no responde a la orden de marcar,
  la llamada pudo salir: queda «marcando» con su uniqueid y la resuelve el CDR o la central, como en el
  marcador. «Fallida» solo si la orden no llegó o la central dijo que no
  (`BlastCampanaJob::queSeSabeDeLaOrden`). La lista del Sandbox ya no le pone «La central no aceptó la
  llamada» a una que se quedó sin respuesta (el aviso se quedaba aunque terminara «Contestó»).
- **Guía de JARVIS de VoIP:** cada módulo puede tener su propio tope (`entrenamiento.json →
  max_caracteres_guia_por_modulo`); VoIP con 7000, los demás siguen con 5000 y su huella no cambia. La guía
  regenerada trae todo: «Mi teléfono» y «Verificado», reasignar una extensión, grupo activo, «nadie contesta»,
  «Solo salientes». Ninguna sección pasa de los 4000 caracteres en los que la base de conocimiento corta.
  También se regeneró la de Campañas (cambió su documentación).

### Revisión
- Cacería de bugs aparte sobre los tres cambios: sin fallos en troncales ni en la guía; en el Sandbox, el
  aviso rojo de arriba (corregido) y un detalle que se deja así: en dev, sin `schedule:run`, una prueba sin
  respuesta y sin CDR tarda hasta 2 horas en resolverse (la pantalla no le pregunta a la central, decisión
  del 12-dic para no esperar en cada consulta); en prod el cron la resuelve en 10 a 15 minutos.
- Mutaciones: 10 de 11 atrapadas; la que pasa (limpiar el grupo al crear) es equivalente: `exclude_if` ya
  quita el campo.
- Pruebas en `megaisp_test`: GrupoEntradaReglas, GrupoEntradaTroncal, OriginateSinRespuesta,
  LlamadaPruebaComando, AuditoriaEnvio, LlamadaVivaSinCdr, TopeGuia: todas en verde.

### En dev
- Mezclado en main (9b6771b04, 5b603c873, b75c50bea). Sin migraciones ni pantallas: cachés limpias y
  `queue:restart`.

### Pendiente
- Probar «Verificado» con una llamada real.
- Publicar: espera el visto bueno de Irving. En prod, después de aplicar: «Instalar dependencias» de VoIP y F5.

## 2026-12-14 09:40 — Revisión 4 («revisa de nuevo»): todo lo de llamadas sin publicar, desde V1.132

Tres revisores independientes, cada uno con una zona: plan de marcado y troncales; Campañas; asistente de
voz, ficha de «Mi teléfono» y AMI. Antes de corregir: los 53 archivos de pruebas de VoIP y Campañas en
verde sobre main limpio, dev sin errores de llamadas en los registros, migraciones corridas, compilado al
día, sin llamadas atoradas y Asterisk igual al sistema.

### Corregido (importante)
- **Campañas — a un cliente se le podía marcar mientras ya estaba en una llamada.** La pasada solo veía la
  misma campaña y el mismo cliente: con dos campañas activas a la vez la segunda marcaba a los mismos
  clientes mientras la primera seguía sonando, y una ficha con el número de otra que estaba hablando sonaba
  en la pasada siguiente. Ahora se salta a todo cliente y número en la línea, de cualquier campaña o prueba
  (`BlastCampanaJob::porMarcar`).
- **Asistente de voz — el tope diario se podía saltar.** Con la cuenta topada, la frase correcta se rechazaba
  en un turno y en el siguiente, ya en el historial, verificaba. El tope va primero.

### Corregido (menor)
- Apagar el add-on de Campañas a media pasada detiene las que faltan. La revisión (add-on, línea, campaña)
  se hace justo antes de marcar, después de armar la voz de esa llamada. En el Sandbox, igual.
- Contador de intentos de la asistente con candado y vencimiento propio (la caché de archivos perdía intentos
  con llamadas a la vez y podía dejar una cuenta bloqueada para siempre).
- Una ficha cuyos apellidos terminan en sufijo de empresa no se verifica por voz aunque antes del sufijo
  haya dos palabras, también escrito con puntos («S.A. de C.V.», «A.C.»).
- «Mi teléfono»: la ficha de la llamada anterior que llega tarde ya no se pone en la nueva.
- «Dejó mensaje» solo si empieza a hablar (`WaitForNoise`); quien colgaba al oír el aviso salía marcado.
- El nombre de la extensión va limpio a la cola de Asterisk (agente del `queue_log`, separado por «|»).
- Un dato técnico vacío en Troncales o Grupos toma su valor de siempre (antes, error 500).
- «Sincronizar con Asterisk» le pone a una troncal sin IPs las de su servidor (antes pedía «vuelve a
  guardarla», y eso no la arreglaba).
- El contexto de cada grupo recibe la llamada que trae el número marcado (troncal con contexto «grupo-N»).

### Se deja así
- `cobranza:llamada-prueba` y el Sandbox no revisan si el número de prueba está en una llamada de una
  campaña: son números controlados; si está ocupado, la prueba sale fallida.

### Verificación
- Mutaciones: 18 de 18 atrapadas (dos pruebas se afinaron porque al principio no las atrapaban).
- Revisión independiente de las correcciones: sin regresiones; encontró el sufijo con puntos (corregido).
- Ronda: 54 archivos de pruebas de VoIP y Campañas en verde con las tres ramas juntas; las de voz otra vez
  tras el último cambio.
- En dev: mezclado (f77774582, a54346479, 84e8ed402), cachés, `queue:restart`, compilado (la ficha), plan
  de marcado regenerado por la cola (el archivo es del usuario web) y cargado en Asterisk (`_X.` en el grupo),
  la cola puesta al día una vez (los teléfonos web tienen signos que ahora se limpian; en prod lo hace solo
  el ajuste de cada hora), prueba de punta a punta 29 de 29 y «Sincronizar» en modo revisar sin nada nuevo.
- Guías de JARVIS de VoIP y Campañas regeneradas (nota nueva de Campañas: a quien está en una llamada no se
  le marca). Ninguna sección pasa de 4000 caracteres.

### Pendiente
- Probar «Verificado» con una llamada real.
- Publicar: espera el visto bueno de Irving. En prod, después de aplicar: «Instalar dependencias» de VoIP y F5.

## 2026-12-14 10:50 — Blaster: línea aparte, por IP, sin contraseña

**Qué pasó.** Irving configuró en dev la línea de Blaster (Config. VoIP de Campañas) con el servidor del
proveedor, un usuario y sin contraseña. «Probar conexión» decía «No va a poder llamar: cuenta sin
registrar» y le sugería usar una troncal de VoIP. Dos fallas nuestras:
- La prueba suponía siempre una cuenta con contraseña registrada (decisión del 5-dic, con la cuenta
  anterior) y comparaba la línea con las troncales de Servnet de VoIP → Troncales.
- La pantalla no dejaba guardar sin contraseña: vacía conservaba la anterior, así que Asterisk tenía la
  línea con la contraseña vieja.

**Decisión de Irving.** Blaster es una línea aparte de las troncales de Servnet. Sale por la IP privada
de la central (`transport-udp`, sin IP externa anunciada) y el NAT la lleva a la IP que reconoce el
proveedor. No lleva contraseña ni registro.

**Cambio** (main 35b751b90, solo dev):
- Config. VoIP: «Cómo se conecta la línea»: «Por IP, sin contraseña» o «Con usuario y contraseña»
  (`voip_configuracion.por_ip`, migración aditiva, por omisión como estaba).
- Por IP: Asterisk sin cuenta ni `outbound_auth` (se quita la que hubiera), sin registro, usuario
  opcional y la contraseña guardada se borra. Activar la línea no pide contraseña. El transporte no
  cambia.
- «Probar conexión» por IP: servidor, que el proveedor conteste y que Asterisk tenga la línea sin cuenta;
  «Lista para llamar por IP». Que el proveedor acepte la IP no se da por probado: ese paso queda «sin
  probar» y pide una llamada de prueba en el Sandbox.
- La pantalla y la prueba de Blaster ya no dicen «Servnet», dicen «el proveedor».

**Verificación.** Pruebas nuevas en `PruebaLineaCampanasTest`, `LineaCampanasEncenderTest`,
`LineaPorIpTest` (gateway real en tablas temporales) y `LineaPorIpVueTest`; 19 de 19 mutaciones
atrapadas; los 14 archivos de Campañas y de la línea en verde. En dev: migración aplicada, cachés,
`queue:restart` y compilado. Guía de JARVIS de Campañas regenerada (se recuperó con una nota el tema de
Teléfono / Teléfono 2 / Los dos, que la regeneración había soltado).

**Pendiente.** En dev, elegir «Por IP, sin contraseña» en la línea de Blaster, guardar y probar con una
llamada del Sandbox. Sin publicar.
