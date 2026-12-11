## 2026-12-11 11:10 — Auditoría de VoIP con bug hunter (pedido de Irving)

Revisión del código de VoIP (add-on VoIP, `Core/Voice` y la parte de Campañas que habla con Asterisk) con las cacerías de claude-bughunter como lente: ejecución remota de comandos (RCE), control de acceso (IDOR), SSRF, SQL, rutas de archivo y la IA del bot de voz. Rama `fix/voip-inyeccion-asterisk`.

### Hallazgos corregidos

1. **Plan de marcado: un nombre ejecutaba comandos en el servidor (crítico).**
   - El nombre de una troncal o de un grupo de timbrado entraba tal cual en `megaisp_grupos.conf`, dentro de `NoOp(...)` y de comentarios.
   - En Asterisk, `NoOp(Grupo … ${SHELL(comando)} …)` ejecuta el comando cuando entra una llamada a ese grupo; basta con que alguien llame desde la calle. En dev están cargados `func_shell`, `app_system` y `func_curl`.
   - Un salto de línea agregaba además líneas propias al plan (otra extensión u otro contexto).
   - El servidor de la troncal iba dentro de `Dial()` sin validar.
   - Lo podía hacer cualquiera con permiso de crear o editar troncales o grupos.
   - Arreglo:
     - `TextoAsterisk::dato()` limpia los nombres (sin `${}`, `$[]`, paréntesis, comas, `;`, `\`, comillas ni saltos).
     - La salida a la calle solo se arma con un servidor que sea nombre o IPv4.
2. **Archivo de registraciones: un salto de línea creaba secciones de PJSIP (alto).**
   - `megaisp_registrations.conf` se escribía con nombre, proveedor, servidor y usuario tal cual.
   - Un salto de línea agregaba, por ejemplo, un endpoint sin contraseña que llama a costa de la cuenta.
   - Arreglo: `AsteriskProvisioningService::bloqueRegistracion()` valida servidor y usuario (si no valen, no escribe y avisa) y limpia el comentario.
3. **AMI de Campañas: el CallerID podía meter otra acción (alto).**
   - `callerid_nombre` y `callerid_numero` iban sin limpiar en cada Originate de campaña.
   - Un salto de línea cerraba la acción y empezaba otra en la conexión AMI.
   - Arreglo: `TextoAsterisk::callerId()` en `AmiConnectionService::resolveCallerId()`.
4. **Validación al guardar (defensa en profundidad):**
   - Troncales:
     - nombre y proveedor en una sola línea;
     - servidor solo nombre o IPv4 (sin «sip:», puerto ni espacios);
     - usuario SIP sin espacios ni caracteres especiales (se permite «@»).
   - Grupos: nombre en una sola línea.
   - Línea de Campañas:
     - usuario SIP con la misma regla;
     - CallerID en una sola línea;
     - número solo dígitos.
5. **«Mi teléfono → ficha» sin control de acceso (medio).**
   - Cualquier cuenta del personal, con o sin teléfono, sacaba nombre, correo, saldo, servicios y tickets de un cliente con solo su número.
   - El comentario del código decía que solo llegaba quien tiene teléfono asignado, pero no se revisaba.
   - Arreglo: 403 si el usuario no tiene una extensión activa.

### Revisado sin hallazgo

- Grabaciones: permiso propio y la ruta se confina con `realpath` a la carpeta de grabaciones.
- Bot de voz, AMI y ARI escuchan solo en 127.0.0.1.
- Todas las rutas de VoIP revisan permiso en el controlador (no pasan por `check_route_permission`); «Mi teléfono» es la única sin permiso, por diseño.
- Comandos de shell del instalador: argumentos con `escapeshellarg`.
- SQL: sin orden ni condiciones armadas con datos de la petición.
- `.env`: solo lo escribe el instalador con credenciales generadas.
- Variables del Originate (nombre del cliente, audio, opciones): ya se limpiaban.
- En dev ningún nombre, servidor, usuario ni CallerID guardado trae caracteres especiales: no hay rastro de que se haya aprovechado.

### Para decidir (no se tocó)

- **Bot de voz:** identifica al cliente solo por el número que llama, y el número se puede falsificar.
  - Con el número principal da saldo, referencia, fechas y plan sin otra verificación.
  - Con números secundarios pide el nombre, pero esa verificación la hace la IA y se puede convencer.
  - Decisión de Irving: si pedir un dato extra antes de dar información de la cuenta.
- **Extensiones:** el campo «contexto» es texto libre; quien edita extensiones puede ponerla en cualquier contexto del plan de marcado.
- **Troncal #5 de dev:** tiene un usuario con forma «usuario@dominio», que deja la registración como `sip:usuario@dominio@servidor` (está apagada).

### Pruebas

- `tests/Unit/VoIP/InyeccionAsteriskTest.php` (10 pruebas, nueva): nombres con `${SHELL(id)}`, `$[…]`, paréntesis, comas y saltos con secciones falsas; servidor y usuario con saltos; CallerID con otra acción AMI.
- Sin cambios en las de VoIP que ya existían: GrupoRespaldoRepetir, TroncalCampanas, ConmutadorCampanas, LlamadasSalientes, GrabacionTodasLasLlamadas, AsistenteVoz, PruebaLineaCampanas.
- Plan de marcado de dev armado en memoria con main y con la rama: idéntico byte por byte (solo cambia la hora de la cabecera). Bloques de registración de las 3 troncales: idénticos.
- Por HTTP, con la cuenta admin de dev, en una transacción que se deshizo y con candados para que nada llegara a Asterisk:
  - troncal con salto en nombre o proveedor, servidor «sip:…» o con salto, usuario con espacio → 422 en su campo;
  - grupo con salto → 422;
  - CallerID con otra acción AMI y número con letras → 422;
  - «ficha» sin teléfono → 403; con teléfono → 200.

## 2026-12-11 13:30 — Lo que quedó «para decidir», corregido (Irving: «corrige todo eso»)

### Bot de voz: los datos de la cuenta solo con el nombre del titular

- Antes: con el número principal daba saldo, referencia, fechas y plan solo por el número que llama (se puede falsificar). Con números adicionales pedía el nombre, pero lo revisaba la IA.
- Ahora la IA no recibe ningún dato de la cuenta (saldo, referencia, fechas, plan, estado ni nombre completo) hasta que quien llama dice, en una misma frase, el nombre del titular con sus dos apellidos (uno si la ficha solo tiene uno).
  - Lo revisa el código (`Voz\VerificacionTitular`), no la IA.
  - El nombre de pila solo no basta, porque el saludo ya lo dijo.
  - Se tolera una letra de diferencia en palabras de 5 letras o más (la transcripción confunde «Pérez» con «Peres»).
- Contra quien quiera adivinar (revisado con bug hunter sobre el propio cambio):
  - Con un solo apellido bastaba recitar los más comunes; por eso se piden los dos.
  - La frase admite a lo más 3 palabras ajenas al nombre, sin contar «soy», «a nombre de mi esposo» y similares: una lista de apellidos no pasa.
  - Con los dos apellidos iguales («Hernández Hernández») hay que decir los dos.
  - Solo cuentan las primeras 6 frases de quien llama.
- Sin verificar, la IA pide el nombre completo del titular. Si en su siguiente respuesta sigue sin ver los datos, no coincidió: lo dice y ofrece pasar con una persona. Para contratar o dudas generales atiende igual que antes.
- Aplica a la llamada real y a la consola de pruebas, porque las dos pasan por `ConversacionBotService::responder()`.
- `IABotCustomerService` devuelve aparte `nombres` y `apellidos`.

### Contextos de troncales y extensiones

- **Troncal:** el contexto era texto libre. Con «from-internal», cualquiera que llamara a ese número desde la calle podía marcar hacia afuera a costa de la cuenta.
  - Ahora solo acepta «from-trunk», el de la línea de Campañas (`voip.trunk_context`) o un grupo (`grupo-N`).
  - `Troncal::contextoEntrante()` manda a «from-trunk» cualquier otro valor ya guardado.
- **Extensión:** el contexto solo puede ser «Puede llamar a la calle» (from-internal) o «Solo internas» (from-internal-restringido). En la pantalla ya es una lista, no texto libre.
- CallerID de la extensión en una sola línea.
- En dev, todas las extensiones (50) y troncales (4) ya cumplen.

### Pruebas

- Nueva: `tests/Unit/VoIP/TitularYContextosTest.php` (10 pruebas).
- `AsistenteVozTest` (25) actualizada: sus datos de ejemplo van verificados, y la del número adicional ya no espera que la IA pregunte el nombre.
- Con 36 clientes reales de dev, en memoria y sin llamar a la IA:
  - sin decir el nombre, la IA no ve saldo, referencia ni nombre completo en ninguno;
  - con nombre y apellidos, la IA ve el saldo en los 36;
  - con solo el nombre de pila, o recitando 12 apellidos comunes, no lo ve en ninguno;
  - con nombre y un apellido, no lo ve en 35 (el otro tiene un solo apellido en su ficha).
- En 400 fichas de dev, solo 3 se verifican con nombre y un apellido: las que tienen un solo apellido.
- Por HTTP, en una transacción que se deshizo:
  - troncal con contexto «from-internal» o «cobranza-blaster» → 422;
  - troncal con «from-trunk» → se acepta;
  - extensión con «from-servnet» → 422;
  - extensión con CallerID de dos líneas → 422.

### Incidente de la prueba (corregido)

- La prueba por HTTP de «extensión válida» llegó a escribir en la base de Asterisk de dev (`asterisk_rt`) un teléfono de prueba (1999, con contraseña de prueba).
- Causa: esa conexión no entra en la transacción que se deshace, y el candado del script no cubría `provisionarExtension()`.
- Se borraron sus 3 filas (`ps_endpoints`, `ps_aors`, `ps_auths`) a los pocos minutos. Nunca se registró ningún aparato con él (0 contactos).

### Visto de paso (no se tocó)

- En dev, Asterisk tiene una extensión de 4 dígitos que MegaISP no conoce.
- «Revisar Asterisk» ya la lista como pendiente a propósito: no se borra por si algún teléfono la usa.
