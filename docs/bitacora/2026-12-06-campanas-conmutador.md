# Campañas: conmutador por campaña y a qué número se le llama

## 2026-12-06 15:10 — Conmutador y elección de número (pedido de Irving)

**Pedido:** en el alta y la edición de campañas, agregar funciones de conmutador (acciones tras
marcar un número: pasar a un grupo de timbrado, pasar a una extensión, escuchar promociones,
colgar) y, en la lista de clientes de la campaña, elegir uno de los dos números o los dos.

**Hecho (rama `campanas/conmutador`):**
1. Migración aditiva: columna json `cobranza_campanas.conmutador`.
2. `Services/ConmutadorCampana.php`: normaliza y valida las opciones, arma el texto del menú y de
   las promociones (vigentes de la app de clientes o texto propio) y las variables del canal.
3. `AmiConnectionService::originate` lleva variables extra, limpias de comas y saltos de línea.
4. `DialplanGeneratorService`: `[cobranza-blaster]` genérico (menú, teclas 0–9, grupo con
   `DIALPLAN_EXISTS`, extensión, promociones, colgar, repetir hasta 3 veces). `planCampanasAlDia()`
   regenera el plan si le falta la marca «plan-campanas: conmutador v1» (prod no necesita
   «Instalar dependencias»).
5. `BlastCampanaJob` y `ProbarCampanaJob` (Sandbox) generan las voces del conmutador y las mandan.
6. `HistorialLlamadasService::segundosContestada`: tiempo hablado de una llamada transferida.
7. A qué número: `AudienciaCampana::NUMEROS` / `numerosALlamar` / `numerosElegidos`;
   `CobranzaCampanaService::activar` y `cargarFilas` crean una llamada por número;
   `BlastCampanaJob::porMarcar` no marca los dos números de un cliente a la vez.
8. Pantalla: `CampanasConmutador.vue` (nuevo), sección en el formulario con «Escuchar»;
   revisión con «Se le llama al Teléfono / Teléfono 2 / Los dos» y casilla por número.

**Pruebas:**
- Unitarias (por archivo): Conmutador 12, Troncal 3, Audiencia 8, FijasTemporales 7, Blaster 47,
  HistorialCampanas 4, HistorialNormalizar 11, Estadisticas 6, CostoYClientes 5, Throttle 2, Voz 11,
  Grabacion 5, TroncalContextoEntrada 3, LlamadasSalientes 5 — todas OK.
- Punta a punta en dev por el kernel HTTP, con un usuario sin rol de administrador, en una
  transacción que se deshace y con `Bus::fake` (nadie recibe llamadas): ver la sección de abajo.
- El texto del menú de la pantalla es idéntico al del servidor (comparados con el mismo ejemplo).

**Decisiones:**
- «Los dos» = una llamada a cada número, cada una con sus reintentos; no a la vez.
- La elección por cliente se guarda solo si difiere de la de toda la lista.
- Una tecla cuyo grupo o extensión se desactivó después se salta (queda en el log).

### Prueba punta a punta en dev (30 de 30)
Por el kernel HTTP, con un usuario TECNICO al que se le dio un rol temporal con `cobranza.view` y
`cobranza.manage`, en una transacción que se deshace y con `Bus::fake` (nadie recibió llamadas):
1. Lista fija con 3 clientes con los dos números y 1 con solo el Teléfono 2: la lista trae los dos
   teléfonos; número no válido → 422 con su mensaje.
2. Activar con «Los dos» para toda la lista, uno solo con el Teléfono 2 y otro solo con el Teléfono:
   5 llamadas para 4 clientes, cada una al número correcto; la audiencia guarda `numero=ambos` y
   solo las 2 elecciones distintas; la lista de campañas no expone las elecciones (solo cuántas).
3. `BlastCampanaJob::porMarcar`: una llamada por cliente en el lote; mientras se le marca a uno, su
   otro número espera; al terminar, sale.
4. Conmutador: opciones del formulario (grupos, extensiones, promociones), alta normalizada (orden,
   frases), tecla repetida / grupo sin elegir / grupo inexistente / tecla o acción no válidas → 422
   con su mensaje; editar quitándolo y poniéndolo; a una ya activada se le cambia; las variables del
   canal (`COB_OP_1=grupo:<id>`, `COB_OP_0=colgar`…) sin comas ni saltos de línea.

### Revisión de la pantalla (arnés con datos inventados)
- Capturas en claro, oscuro y celular del formulario y de la revisión.
- Bug encontrado y corregido (271611162): el «Escuchar» del conmutador salía siempre apagado
  (`disabled=""` cuenta como desactivado en Vue 3). El selector «Se le llama al» ahora marca el de
  toda la lista aunque haya elegidos uno por uno.
- Editar y duplicar copian el conmutador sin tocar la fila original; una nueva empieza sin él.

### Dev
- Mezclado en main (b16b77d5b, guía de JARVIS 0e31789c0, ajustes 857746a3d); migración corrida
  con `--path`; frontend compilado; `queue:restart`.
- El plan de marcado de dev se regenera solo con la primera llamada de una campaña con conmutador.

**Pendiente:** prueba con llamada real desde Sandbox (Irving con Diana) y el OK para publicar.

## 2026-12-06 15:45 — Revisión a fondo (5 pasadas) y bordes

Pedido de Irving: «revisale 5 veces, y haz todas las pruebas y edge cases que se te ocurran».

### 1. Plan de marcado en una Asterisk 22 aparte
Se cargó el plan generado en una instancia privada de Asterisk (carpeta temporal, sin SIP ni AMI,
apagada al terminar) y se recorrieron los casos con canales Local y teclas de verdad (SendDTMF):
mensaje sin conmutador, opciones sin marcar, tecla durante el mensaje, 2 → promociones → 0, `*`,
tecla sin opción, grupo, grupo que ya no existe, extensión caída, extensión que contesta y cuelga,
extensión ocupada, promociones sin voz, destino vacío o con letras, cliente sin teléfono.
- **Bug corregido (ddefdc3e5):** si el cliente no marcaba, la llamada se colgaba tras oír las
  opciones una vez. Un `WaitExten` que se agota sigue a la prioridad de abajo (no va a «t») y abajo
  había `Hangup()`. Ahora repite hasta tres veces y se despide; contador vacío = 0. Marca del plan
  «conmutador v2»: la central con la v1 lo regenera sola.
- **Lo que se había dicho mal:** al pasar a un grupo la llamada NO vuelve a las opciones; hace lo que
  el grupo tenga de respaldo. El formulario ahora lo dice debajo de cada opción; texto de ayuda y
  documentación corregidos. La extensión sí: 30 s, aviso y vuelve a las opciones.
- **Bug corregido (d0a006135, VoIP):** un grupo con respaldo «volver a timbrar» repetía sin pausa
  cuando nadie podía timbrar (extensiones desconectadas, sin miembros, cola sin agentes): 8,564
  vueltas en 2 s, CPU y log creciendo. Pasaba también con llamadas que entran. Ahora cada vuelta dura
  al menos 5 s con tono de timbre; si sí timbró, repite de inmediato como antes. En dev los dos grupos
  tienen ese respaldo.

### 2. Bordes por HTTP real (28 de 28, `scratchpad/conm/bordes.php`)
10 opciones sí, 11 no; frase de 120 sí, 121 no; promociones al límite (con ñ) sí, de más no; sin
opciones o solo texto de promociones → sin conmutador; no-objeto, destino «abc» o negativo, tecla
10 o `*`, tecla repetida como texto y número → 422; destino en promociones/colgar se ignora; orden
del teclado; frase con «Para», coma y salto de línea se limpia; HTML se guarda como texto; grupo o
extensión apagados → 422 en su tecla; apagado después de guardar → su tecla se salta y el menú ya
no la dice; editarla así pide otro.

### 3. Pantalla
Aviso «Si nadie contesta…» por opción en claro, oscuro y celular, sin errores de consola.

### 4. Números y marcador
Pausada → reanudar conserva la elección por cliente (no pasa por el diálogo); `cargarJornada` usa la
elección guardada; dos marcadores a la vez imposibles (`WithoutOverlapping`); si falla la voz del
conmutador no se marca y el programador reintenta; el Sandbox lo dice.
- **Bug corregido (e1bfec5f5):** los audios compartidos (`slot_*.wav`: mensaje igual para todos y
  voces del conmutador) no se borraban nunca. Ahora tras 30 días sin usarse; la limpieza va antes de
  generar las voces.

### 5. Regresiones
e2e 30/30 y bordes 28/28 con todo junto; 19 archivos de pruebas (178) en verde; el plan combinado
carga sin errores. Una campaña sin conmutador se porta como antes (el «1» ya no decía nada útil).

**Para decidir (Irving):** las llamadas de campaña que pasan a un grupo no suman puntos en Talento ni
muestran en el historial qué extensión atendió (se clasifican como «campaña», sin grupo).
