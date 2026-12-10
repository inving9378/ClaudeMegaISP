# 2026-12-03 — IA padre, IAs hijas y Base de conocimiento

## Pedido
Irving: hoy cada IA del negocio (WhatsApp, JARVIS, VoIP, Campañas…) se entrena por separado. Quiere:
- una **IA padre** con todo el conocimiento del negocio en la base;
- que cada IA del sistema sea una **hija**: hereda ese conocimiento, con su propia personalidad y sus límites;
- una sección **Base de conocimiento** dentro de Asistente IA para configurar a la padre y agregar o quitar
  conocimiento, con lo que ya saben las IAs cargado de fábrica.

No tiene nada que ver con el Circuito.

Sus decisiones:
1. **Niveles de conocimiento:** Público, Clientes, Interno y Confidencial. Cada hija ve hasta su nivel.
2. **Aprendizaje:** a mano («Entrenar en un tema») y automático.
   - Lo que viene del personal entra solo, marcado y se puede quitar.
   - Lo que dice un cliente nunca entra solo: va a Sugerencias.
3. **Cada sección que usa IA tiene una hija.** Sin hija, la sección no funciona.
4. **Campañas/VoIP:** se quedan como están; Irving va a explicar algo que quiere corregir. Queda en la Hoja de Ruta
   #2362.
5. **Historial:** todas las IAs que conversan, JARVIS incluido, dejan su plática en el módulo IA.
   - Lo ven super-administrador y DESARROLLADOR (permiso `ia_view_chats_ias`).

## Lo que se hizo (rama `ia/padre-base-conocimiento`)

### Tablas, semilla y orquestador — `1ebe70175`
- **Tablas:**
  - IA padre y base: `ia_padre`, `ia_conocimiento` (con versiones y búsqueda de texto completo) e
    `ia_conocimiento_versiones`;
  - hijas: `ia_hijas` e `ia_hija_secciones`;
  - aprendizaje: `ia_sugerencias`;
  - historial central: `ia_chats` e `ia_chat_mensajes`.
- **Permisos nuevos:** `ia_view_conocimiento`, `ia_manage_conocimiento`, `ia_manage_hijas` e `ia_view_chats_ias`.
  Se dan a super-administrador y a DESARROLLADOR.
- **Semilla (migración):** crea la padre y 11 hijas de fábrica, y a cada sección que **hoy funciona** le asigna su
  hija con el **mismo proveedor y modelo** que ya usaba.
  - Si dos secciones de una hija usaban modelos distintos, se crea una copia de la hija con el otro modelo
    («JARVIS · claude-haiku-4-5»), para que nada cambie.
  - Las secciones que hoy no tienen IA se quedan sin hija y siguen sin funcionar.
- **Fichas de fábrica:**
  - las guías de JARVIS, partidas por secciones, de nivel Interno;
  - la base de María, de nivel Clientes;
  - el conocimiento del agente de Marketing, de nivel Público;
  - 3 fichas básicas.
- **`IA::proveedorPara()`:** lo que no es del Circuito se resuelve por la hija de la sección; el Circuito sigue con
  Integraciones → Módulos IA.
- **Orquestador:**
  - arma «padre + hija + reglas del canal + las fichas que tienen que ver con la pregunta», hasta el nivel de la hija
    y dentro del tope de caracteres de la padre;
  - mientras la hija tenga apagado **«Usar la base de conocimiento»** (así nacen todas), devuelve nada y la sección
    sigue igual que antes.

### Conexiones — `b99fbbe9a`
- **JARVIS:**
  - copia de cada mensaje al historial;
  - con la base encendida, el bloque del Orquestador va primero (lo Confidencial solo con `ia-chat-consultar-todo`);
  - herramienta nueva `consultar_conocimiento`;
  - sus herramientas se pueden apagar desde la hija.
- **WhatsApp:**
  - soporte y agente de ventas abren y llenan su plática en el historial; los mensajes que manda una persona del
    equipo también entran, como «Persona del equipo»;
  - capacidades: contestar sola, crear prospecto, agendar instalación, leer comprobantes y verificar pagos.
  - Respeta la decisión del 28-sep: el cerebro de ventas no se mezcla con el de soporte; solo comparten
    `Support/HistorialWhatsApp`.
- **Marketing (agente con herramientas):** historial, bloque del Orquestador y herramientas limitadas por la hija.
- **María:** solo copia de sus llamadas al historial; su forma de contestar no cambió.
- **Chat de Asistente IA:** copia al historial.

### Aprendizaje, importación, API y Módulos IA — `821ecd1a2`
- **`ia:aprender-de-chats`:** cada hora, hasta el tope de la padre.
  - Entra solo y marcado «Aprendido», con su plática de origen: lo que contestó una persona del equipo y lo que un
    empleado le corrigió a JARVIS.
  - Va a Sugerencias:
    - lo que dijo un cliente;
    - las preguntas sin respuesta;
    - lo que trae teléfono, correo o número de cliente.
- **Entrenar:** texto, PDF, Word o Excel → fichas propuestas que se revisan antes de guardar.
- **`ia:historial-importar`** (cada 5 minutos hasta terminar): pasa al historial lo que ya se había hablado.
  - Fuentes: JARVIS, María, WhatsApp con IA, Marketing y el chat de Asistente IA.
  - Va por tandas y no duplica.
- **`asistente:aprender`** también actualiza las guías en la base.
- **Integraciones → Módulos IA:** lo que no es del Circuito se ve con su hija y se cambia en la Base de
  conocimiento.

### Pantallas — `1eb156cc8`
Mismo mundo visual que la página de Campañas (impeccable, 25-nov): estilos propios, sin componentes de Quasar, claro
y oscuro.
- **Asistente IA → Base de conocimiento:**
  - una **escalera de niveles** arriba: cuántas fichas hay en cada nivel y qué IAs llegan hasta ahí;
  - pestañas: IA padre · Conocimiento · Hijas · Entrenar · Sugerencias.
- **Asistente IA → Chats de las IAs:**
  - lista de pláticas con filtros (por canal, IA, estado, fechas y búsqueda en lo que se dijo);
  - la plática con quién habló, qué IA atendió, si pasó con una persona y qué se aprendió de ahí.

### Fase 4: comparación con la IA real y cierre
- **Comparación** en dev con la IA real, todo dentro de una transacción que se deshace. Se hicieron las mismas preguntas
  con la base apagada y encendida a JARVIS (gpt-6-luna) y a Soporte, Ventas y Marketing (claude-sonnet-5-5).
  - Con la base encendida contestan igual o mejor:
    - la privacidad es precisa: el saldo solo al titular;
    - siguen las fichas de fallas;
    - no inventan promociones;
    - no sueltan datos internos.
  - Soporte tarda unos 2–3 s más.
  - Que JARVIS a veces diga «no encontré planes» pasa también con la base apagada: Hoja de Ruta #2363.
- **Las 4 que conversan con gente nacen con la base encendida** (migración `2026_12_03_100400`):
  - JARVIS, Soporte por WhatsApp, Agente de ventas y Agente de Marketing, y sus copias por modelo.
  - María y la Voz de Campañas siguen apagadas hasta que Irving explique lo de VoIP (#2362).
  - Se apagan en Asistente IA → Base de conocimiento → Hijas.
- **Regla nueva del canal WhatsApp:** la IA no dice que ya pasó la plática a una persona si no lo hizo con una de sus
  herramientas. En la comparación, Soporte lo prometía sin hacerlo; ahora dice que un asesor lo va a revisar.
- **De la plática a su origen** (Chats de las IAs):
  - una plática de WhatsApp tiene «Abrir la conversación en WhatsApp», que abre el panel ya filtrado y con esa
    conversación abierta;
  - una llamada de María trae su grabación para escucharla ahí mismo, si quien la ve tiene permiso de escuchar
    grabaciones. Se busca en el registro de llamadas por el teléfono y la hora. En dev no hay llamadas reales de
    María, así que eso solo se probó sin permiso.
- **Mensajes viejos:** 16 avisos todavía mandaban a «Integraciones → Módulos IA» para asignar la IA. Ahora mandan a
  «Asistente IA → Base de conocimiento → Hijas». Los del circuito y los de «se cobra en Módulos IA» quedan igual.
- **Error real encontrado y corregido:** los Claude nuevos rechazan el parámetro `temperature` con «temperature is
  deprecated for this model».
  - Afectaba a: Opus 4.7 en adelante, todos los 5.x, Fable y Mythos.
  - Con `claude-sonnet-5-5`, el aprendizaje automático fallaba sin avisar (solo quedaba en el log). El Agente de
    Marketing también la mandaba.
  - Ahora el adaptador de Claude solo la manda a los modelos que la aceptan (Claude 3 y la familia 4 hasta 4.6).
  - Con la IA real, el aprendizaje de una plática de JARVIS dejó 4 preguntas sin respuesta en Sugerencias.

## Cómo se probó
- `tests/Feature/IA/BaseConocimientoTest.php`: 11 pruebas en `megaisp_test`. Cubren:
  - semilla con el mismo modelo y copia de hija;
  - niveles e interruptor;
  - versiones y restaurar;
  - historial sin duplicados;
  - guías;
  - aprendizaje con la IA simulada;
  - sección sin hija y Hub;
  - JARVIS en el historial;
  - datos personales.
- Prueba nueva: el detalle de una plática trae sus mensajes, y una plática importada conserva su fecha.
- Fase 4, 3 pruebas más (15 en total):
  - la liga de WhatsApp y que la grabación de María no salga sin permiso;
  - qué hijas enciende la migración: `jarvisito` no cuenta como copia, María queda apagada;
  - que a `claude-sonnet-5-5` no se le manda `temperature` y a `claude-haiku-4-5` sí.
- Liga a WhatsApp probada en el navegador: abre el panel con la conversación ficticia ya abierta.
- Pantallas: capturas automáticas sobre `megaisp_test` con integraciones y pláticas de prueba.
  - En claro y oscuro, a 1440, 1024 y 390 px.
  - Sin errores en consola ni desbordes.
- Lo que la revisión encontró y se corrigió:
  - La plática no abría: el conteo de mensajes pisaba la lista.
  - Las pláticas importadas salían como de hoy: ahora sus fechas las ponen el primer y el último mensaje.
  - Las capacidades de JARVIS eran párrafos: ahora tienen nombre corto, detalle y grupos plegables con su
    conteo.
  - El aviso de secciones sin hija ocupaba media pantalla: ahora se pliega.
  - Los extractos de las fichas mostraban markdown.
  - Los filtros de Chats no cabían en el celular.

## En producción
Todo llega con la versión: migraciones (tablas, permisos y semilla) y programador. No hay pasos a mano.
- Después de aplicar: F5.
- Con la base de conocimiento encendida nacen JARVIS, Soporte por WhatsApp, el Agente de ventas y el Agente de
  Marketing. Las demás, María y Campañas incluidas, nacen apagadas.
- El aprendizaje automático nace encendido: revisa 30 pláticas por hora y gasta tokens. Se apaga en la pestaña
  IA padre.
- Para que lea PDF al entrenar hace falta `pdftotext`, que ya instala «Instalar dependencias» de Asistente IA.
